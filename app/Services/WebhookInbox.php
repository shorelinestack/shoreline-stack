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

    public static function reviewReason(string $type): ?string
    {
        // Keep exceptions visible until reconciled. A failed attempt can be retried,
        // and a refund can be partial, so neither should automatically reverse payment.
        return match ($type) {
            'invoice.payment_failed' => 'Payment attempt failed. Check the latest invoice status in Stripe.',
            'invoice.voided' => 'Invoice voided. Reconcile the outstanding balance before reissuing.',
            'invoice.marked_uncollectible' => 'Invoice marked uncollectible. Review the project balance.',
            'charge.refunded', 'refund.created', 'refund.updated', 'refund.failed' =>
                'Check the refund status and amount in Stripe before adjusting the invoice.',
            default => null,
        };
    }

    private function stripe(WebhookEvent $event): array
    {
        $review = self::reviewReason($event->event_type);
        if ($review !== null) return ['review', $review];
        if ($event->event_type !== 'invoice.paid') return ['ignored','Unsupported event type'];
        $data = json_decode($event->payload, true, 512, JSON_THROW_ON_ERROR);
        $invoice = $data['data']['object'] ?? [];
        $url = $invoice['hosted_invoice_url'] ?? null;
        if (!app(StripeSandbox::class)->enabled() || $event->environment !== 'test' ||
            ($data['livemode'] ?? null) !== false || ($invoice['livemode'] ?? null) !== false ||
            ($invoice['object'] ?? '') !== 'invoice' || ($invoice['status'] ?? '') !== 'paid' ||
            ($invoice['currency'] ?? '') !== 'usd' || ($invoice['amount_remaining'] ?? null) !== 0) {
            return ['review','Unexpected mode, invoice status or currency'];
        }
        // Stripe can rotate hosted URL tokens between finalization and payment.
        $id = $invoice['id'] ?? null;
        $payment = is_string($id) && preg_match('/^in_[A-Za-z0-9_]{1,125}$/D', $id)
            ? Payment::where('stripe_invoice_id', $id)->lockForUpdate()->first() : null;
        if ($payment && $payment->stripe_invoice_id !== $id) return ['review','Invoice identifier mismatch'];
        if (!$payment && is_string($url) && str_starts_with($url, 'https://invoice.stripe.com/i/')) {
            $key = hash('sha256', parse_url($url, PHP_URL_PATH));
            $payment = Payment::whereNull('stripe_invoice_id')->where('invoice_key',$key)->lockForUpdate()->first();
        }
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
