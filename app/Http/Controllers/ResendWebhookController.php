<?php

namespace App\Http\Controllers;

use App\Models\WebhookEvent;
use App\Services\WebhookInbox;
use Illuminate\Http\Request;
use Resend\Exceptions\WebhookSignatureVerificationException;
use Resend\WebhookSignature;

final class ResendWebhookController
{
    public function __invoke(Request $request, WebhookInbox $inbox)
    {
        $secret = (string) config('services.resend.webhook_secret');
        if (!str_starts_with($secret, 'whsec_') || strlen((string) base64_decode(substr($secret, 6), true)) < 16) {
            return response('', 404);
        }

        $raw = $request->getContent();
        if (strlen($raw) > 524288) {
            return response('', 413);
        }

        $id = (string) $request->header('svix-id');
        $signature = (string) $request->header('svix-signature');
        if (!preg_match('/^[a-zA-Z0-9_-]{1,180}$/D', $id) || preg_match('/(?:^| )v1(?: |$)/', $signature)) {
            return response('', 400);
        }

        try {
            WebhookSignature::verify($raw, [
                'svix-id' => $id,
                'svix-timestamp' => (string) $request->header('svix-timestamp'),
                'svix-signature' => $signature,
            ], $secret);
            $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (WebhookSignatureVerificationException|\JsonException) {
            return response('', 400);
        }

        $type = $data['type'] ?? null;
        if (!is_string($type) || !preg_match('/^[a-z0-9_.]{1,150}$/D', $type)) {
            return response('', 400);
        }
        if (!str_starts_with($type, 'email.')) {
            return response('', 204);
        }
        if (!is_string($data['data']['email_id'] ?? null) || trim($data['data']['email_id']) === '') {
            return response('', 400);
        }

        $event = WebhookEvent::firstOrCreate([
            'provider' => 'resend', 'environment' => app()->environment(), 'event_id' => $id,
        ], ['event_type' => $type, 'payload' => $raw]);
        $event->increment('deliveries');

        return response('', $inbox->process($event->id) ? 200 : 503);
    }
}
