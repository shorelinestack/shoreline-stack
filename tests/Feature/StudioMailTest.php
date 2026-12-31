<?php

namespace Tests\Feature;

use App\Events\WorkChanged;
use App\Models\User;
use App\Notifications\StudioNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class StudioMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_inquiry_renders_two_private_emails_without_external_delivery(): void
    {
        config(['mail.default' => 'array', 'mail.studio' => 'studio@example.test']);
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->post('/requests', [
            'name' => 'Sample customer', 'email' => 'customer@example.test',
            'message' => 'Sensitive business description', 'type' => 'quote',
        ])->assertRedirect('/contact');

        $messages = $transport->messages();
        $this->assertCount(2, $messages);
        foreach (['studio@example.test', 'customer@example.test'] as $index => $address) {
            $mail = $messages[$index]->getOriginalMessage();
            $this->assertSame($address, $mail->getTo()[0]->getAddress());
            $this->assertStringNotContainsString('Sensitive business description', $mail->getHtmlBody());
            $this->assertStringContainsString('Open Shoreline Stack', $mail->getHtmlBody());
        }
    }

    public function test_work_notifications_only_reach_the_expected_party(): void
    {
        Notification::fake();
        config(['mail.studio' => 'studio@example.test']);
        $customer = User::factory()->create();
        foreach (['estimate_sent', 'estimate_accepted', 'estimate_declined', 'project_updated', 'payment_requested', 'payment_paid', 'milestone_updated', 'studio_comment', 'customer_comment'] as $type) {
            event(new WorkChanged($type, $customer->id, 1));
        }
        Notification::assertCount(9);
        Notification::assertSentOnDemand(StudioNotice::class, function ($notice, $channels, $notifiable) {
            return $notice->subject === 'Estimate accepted' && $notifiable->routes['mail'] === 'studio@example.test';
        });
        Notification::assertSentOnDemand(StudioNotice::class, function ($notice, $channels, $notifiable) use ($customer) {
            return $notice->subject === 'Payment recorded' && $notifiable->routes['mail'] === $customer->email;
        });
        $customer->forceFill(['is_active' => false])->save();
        event(new WorkChanged('project_updated', $customer->id, 2));
        Notification::assertCount(9);
    }
}
