<?php

namespace App\Services;

use App\Models\InvoiceDraft;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class StripeSandbox
{
    public function enabled(): bool
    {
        return app()->environment('staging') && config('services.stripe_sandbox.mode') === 'test'
            && str_starts_with((string) config('services.stripe_sandbox.secret'), 'sk_test_');
    }

    private function call(string $path, array $fields = [], ?string $key = null): array
    {
        if (!$this->enabled()) throw new RuntimeException('Sandbox disabled.');
        $http = Http::asForm()->withToken(config('services.stripe_sandbox.secret'))
            ->withoutRedirecting()->connectTimeout(5)->timeout(15);
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $http->withOptions(['curl'=>[CURLOPT_SSL_OPTIONS=>CURLSSLOPT_NATIVE_CA]]);
        }
        $url = 'https://api.stripe.com/v1/'.$path;
        $response = $key ? $http->withHeaders(['Idempotency-Key'=>$key])->post($url, $fields) : $http->get($url);
        if (!$response->successful() || $response->json('livemode') !== false) {
            throw new RuntimeException('Stripe test request failed at '.explode('/', $path)[0].' (HTTP '.$response->status().').');
        }
        return $response->json();
    }

    public function preview(InvoiceDraft $draft): array
    {
        if (!$this->enabled() || $draft->payment_id || $draft->recorded_at || $draft->amount_cents <= 0) {
            throw new RuntimeException('Select an open positive test draft.');
        }
        return $this->hosted($draft);
    }

    public function hosted(InvoiceDraft $draft, ?string $requestId = null, int $tax = 0): array
    {
        $this->call('balance');
        // Only generic descriptions and integer amounts leave staging.
        $items = [];
        foreach ($draft->lines as $index => $line) {
            $items[] = ['Service '.($index+1), (int) ($line['value_cents'] ?? $line['subtotal_cents'])];
        }
        if ($discount = Discounts::total($draft->lines)) $items[] = ['Discounts', -$discount];
        if ($draft->warranty_cents) $items[] = ['Warranty coverage', -$draft->warranty_cents];
        if ($draft->credit_cents) $items[] = ['Courtesy credit', -$draft->credit_cents];
        if (array_sum(array_column($items, 1)) !== $draft->amount_cents) throw new RuntimeException('Inconsistent subtotal.');
        if ($tax) $items[] = ['Sales tax (test)', $tax];
        $total = $draft->amount_cents + $tax;
        $key = $requestId ? 'shoreline-request-'.$requestId
            : 'shoreline-preview-'.hash('sha256', json_encode([$draft->id,$draft->version,$items]));
        $customer = $this->call('customers', ['name'=>'Shoreline Sandbox', 'email'=>'sandbox@example.test'], $key.'-customer');
        $invoice = $this->call('invoices', [
            'customer'=>$customer['id'], 'collection_method'=>'send_invoice', 'days_until_due'=>30,
            'auto_advance'=>'false', 'pending_invoice_items_behavior'=>'exclude', 'currency'=>'usd',
            'metadata[shoreline_preview]'=>$requestId ? 'no' : 'yes',
            'description'=>$requestId ? 'Shoreline Stack test invoice.' : 'Shoreline Stack sandbox preview. Test only.',
        ], $key.'-invoice');
        $id = $invoice['id'];
        foreach ($items as $n => [$description,$amount]) {
            $this->call('invoiceitems', ['invoice'=>$id,'customer'=>$customer['id'],'currency'=>'usd',
                'description'=>$description, 'amount'=>$amount], $key.'-line-'.$n);
        }
        $this->verify($this->call('invoices/'.$id), $total);
        $final = $this->call('invoices/'.$id.'/finalize', ['auto_advance'=>'false'], $key.'-final');
        $this->verify($final, $total);
        if (!preg_match('/^in_[A-Za-z0-9_]{1,125}$/D', (string)$id) || ($final['id'] ?? null) !== $id ||
            $final['status'] !== 'open' || !preg_match('~^https://invoice\.stripe\.com/i/[a-zA-Z0-9_/-]+(?:[?#][^\s]*)?$~D', (string)($final['hosted_invoice_url'] ?? ''))) {
            throw new RuntimeException('No hosted test invoice.');
        }
        return ['id'=>$id,'total'=>$final['total'],'url'=>$final['hosted_invoice_url']];
    }

    private function verify(array $invoice, int $amount): void
    {
        if ($invoice['currency'] !== 'usd' || $invoice['total'] !== $amount ||
            $invoice['amount_due'] !== $amount || $invoice['auto_advance'] !== false) {
            throw new RuntimeException('Unexpected test invoice totals or collection settings.');
        }
    }
}
