<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;

final class WebhookInbox
{
    public function process(int $id): bool
    {
        try {
            DB::transaction(function () use ($id) {
                $event = WebhookEvent::lockForUpdate()->findOrFail($id);
                if ($event->processed_at) return;
                [$status, $result] = match ($event->provider) {
                    'stripe' => $this->stripe($event),
                    'resend' => match ($event->event_type) {
                        'email.sent', 'email.delivered' => ['processed', 'Delivery update recorded'],
                        'email.failed', 'email.bounced', 'email.complained', 'email.suppressed',
                        'email.delivery_delayed' => ['processed', 'Check delivery in Resend'],
                        default => ['ignored', 'Unsupported event type'],
                    },
                    default => ['review','No handler configured'],
                };
                $event->status = $status;
                $event->result = $result;
                if (in_array($status,['processed','ignored'])) $event->processed_at = now();
                $event->save();
            });
            return true;
        } catch (\Throwable $e) {
            WebhookEvent::whereKey($id)->whereNull('processed_at')
                ->update(['status'=>'failed','result'=>'Processing failed. Retry after checking configuration.']);
            return false;
        }
    }

    private function stripe(WebhookEvent $event): array
    {
        if ($event->event_type !== 'invoice.paid') return ['ignored','Unsupported event type'];
        $data = json_decode($event->payload, true, 512, JSON_THROW_ON_ERROR);
        $invoice = $data['data']['object'] ?? [];
        $url = $invoice['hosted_invoice_url'] ?? null;
        if (!app(StripeSandbox::class)->enabled() || $event->environment !== 'test' ||
            ($data['livemode'] ?? null) !== false || ($invoice['livemode'] ?? null) !== false ||
            ($invoice['object'] ?? '') !== 'invoice' || ($invoice['status'] ?? '') !== 'paid' ||
            ($invoice['currency'] ?? '') !== 'usd' || ($invoice['amount_remaining'] ?? null) !== 0 ||
            !is_string($url) || !str_starts_with($url, 'https://invoice.stripe.com/i/')) {
            return ['review','Unexpected mode, invoice status, currency or hosted link'];
        }
        $key = hash('sha256',parse_url($url, PHP_URL_PATH));
        $payment = Payment::where('invoice_key',$key)->lockForUpdate()->first();
        if (!$payment) {
            if (($invoice['metadata']['shoreline_preview'] ?? '') === 'yes') {
                return ['processed','Sandbox preview paid. No customer invoice issued.'];
            }
            return ['review','No matching hosted invoice'];
        }
        if (($invoice['amount_paid'] ?? null) !== $payment->amount_cents ||
            ($invoice['total'] ?? null) !== $payment->amount_cents) {
            return ['review','Payment amount differs from the local invoice'];
        }
        if ($payment->paid_at) return ['ignored','Invoice already paid'];
        app(ProjectWorkflow::class)->markPaid($payment->id);
        return ['processed','Recorded payment for invoice #'.$payment->id];
    }
}
