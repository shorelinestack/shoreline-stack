<?php

namespace Tests\Feature;

use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResendTest extends TestCase
{
    use RefreshDatabase;

    public function test_offline_check_and_real_send_guard(): void
    {
        $this->artisan('shoreline:resend-check')
            ->expectsOutput('From notifications@mail.shorelinestack.com')
            ->expectsOutput('Reply-To contact@shorelinestack.com')
            ->expectsOutput('Offline check complete. Nothing sent.')
            ->assertSuccessful();
        $this->artisan('shoreline:resend-check', ['--send' => 'user@example.com'])->assertFailed();
    }

    public function test_resend_disabled_and_invalid_events_are_not_saved(): void
    {
        config(['services.resend.webhook_secret' => null]);
        $this->postJson('/api/resend/webhook')->assertNotFound();
        $this->deliver('{}', time(), 'v1')->assertStatus(400);
        $this->deliver('{}', time(), 'v1,invalid')->assertStatus(400);
        $this->deliver('invalid', time())->assertStatus(400);
        $this->deliver('{"type":"email.sent"}', time())->assertStatus(400);
        $this->deliver('{"type":"email.sent","data":{"email_id":"abc"}}', time()-600)->assertStatus(400);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_delivery_events_are_encrypted_and_deduplicated(): void
    {
        $body = '{"type":"email.delivered","data":{"email_id":"abc","to":["user@example.com"]}}';
        $this->deliver($body, time())->assertOk();
        $this->deliver($body, time())->assertOk();
        $event = WebhookEvent::sole();
        $this->assertSame('processed', $event->status);
        $this->assertSame(2, (int) $event->deliveries);
        $this->assertSame($body, $event->payload);
        $this->assertStringNotContainsString('user@example.com', $event->getRawOriginal('payload'));
        $this->assertArrayNotHasKey('payload', $event->toArray());
    }

    private function deliver(string $body, int $time, ?string $signature = null)
    {
        $key = str_repeat('x', 32);
        config(['services.resend.webhook_secret' => 'whsec_'.base64_encode($key)]);
        return $this->call('POST', '/api/resend/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_SVIX_ID' => 'msg_test',
            'HTTP_SVIX_TIMESTAMP' => (string) $time,
            'HTTP_SVIX_SIGNATURE' => $signature ?? 'v1,'.base64_encode(hash_hmac('sha256', "msg_test.$time.$body", $key, true)),
        ], $body);
    }
}
