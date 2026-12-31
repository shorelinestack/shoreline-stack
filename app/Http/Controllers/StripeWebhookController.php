<?php

namespace App\Http\Controllers;

use App\Models\WebhookEvent;
use App\Services\StripeSandbox;
use App\Services\WebhookInbox;
use Illuminate\Http\Request;
use Stripe\Webhook;

final class StripeWebhookController
{
    public function __invoke(Request $request, StripeSandbox $stripe, WebhookInbox $inbox)
    {
        $secret = config('services.stripe_sandbox.webhook_secret');
        abort_unless($stripe->enabled() && str_starts_with((string)$secret, 'whsec_'), 404);
        $raw = $request->getContent();
        if (strlen($raw) > 2097152) return response('',413);
        try {
            Webhook::constructEvent($raw, (string)$request->header('Stripe-Signature'), $secret);
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Stripe\Exception\SignatureVerificationException|\UnexpectedValueException|\JsonException $e) {
            return response('',400);
        }
        if (($data['livemode'] ?? null) !== false || isset($data['account']) ||
            !is_string($data['id'] ?? null) || !preg_match('/^evt_[a-zA-Z0-9_]{1,175}$/D',$data['id']) ||
            !is_string($data['type'] ?? null) || !preg_match('/^[a-z0-9_.]{1,150}$/D',$data['type'])) {
            return response('',400);
        }
        $event = WebhookEvent::firstOrCreate([
            'provider'=>'stripe','environment'=>'test','event_id'=>$data['id'],
        ], ['event_type'=>$data['type'],'payload'=>$raw]);
        $event->increment('deliveries');
        return response('', $inbox->process($event->id) ? 200 : 503);
    }
}
