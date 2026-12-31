<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use phpseclib3\Crypt\RSA;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class GraphTransportTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->file = tempnam(sys_get_temp_dir(), 'graph');
        static $key;
        $key ??= RSA::createKey(2048)->toString('PKCS8');
        file_put_contents($this->file, $key);
        config([
            'mail.from.address' => 'contact@shorelinestack.com',
            'mail.mailers.graph.sender' => 'contact@shorelinestack.com',
            'mail.mailers.graph.client' => (string) Str::uuid(),
            'mail.mailers.graph.tenant' => (string) Str::uuid(),
            'mail.mailers.graph.key' => $this->file,
            'mail.mailers.graph.certificate' => __FILE__,
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->file)) {
            unlink($this->file);
        }
        parent::tearDown();
    }

    private function sendMail(): void
    {
        Mail::mailer('graph')->html('<b>Example</b>', fn ($m) => $m->to('guest@example.org')->replyTo('reply@example.org')->subject('Test')->attachData('data', 'test.txt'));
    }

    public function test_mime_and_token_reuse(): void
    {
        Http::fakeSequence()->push(['access_token' => 'test', 'expires_in' => 3600])->push('', 202)->push('', 202);
        $this->sendMail();
        $this->sendMail();
        Http::assertSentCount(3);
        $request = Http::recorded()[1][0];
        $this->assertSame('https://graph.microsoft.com/v1.0/users/contact%40shorelinestack.com/sendMail', $request->url());
        $this->assertTrue($request->hasHeader('Authorization', 'Bearer test'));
        $mime = base64_decode($request->body(), true);
        foreach (['<b>Example</b>', 'guest@example.org', 'reply@example.org', 'test.txt'] as $part) {
            $this->assertStringContainsString($part, $mime);
        }
    }

    public function test_refresh_on_unauthorized_once(): void
    {
        Http::fakeSequence()->push(['access_token' => 'old'])->push('', 401)->push(['access_token' => 'new'])->push('', 202);
        $this->sendMail();
        Http::assertSentCount(4);
        $this->assertTrue(Http::recorded()[3][0]->hasHeader('Authorization', 'Bearer new'));
    }

    public function test_forbidden_is_not_retried(): void
    {
        Http::fakeSequence()->push(['access_token' => 'test'])->push('', 403);
        try {
            $this->sendMail();
            $this->fail();
        } catch (TransportException $e) {
            $this->assertStringContainsString('403', $e->getMessage());
        }
        Http::assertSentCount(2);
    }

    public function test_rejects_other_sender_before_authentication(): void
    {
        Http::fake();
        config(['mail.from.address' => 'other@example.org']);
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('sender must match');
        $this->sendMail();
    }
}
