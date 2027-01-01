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

    public function test_digest_keeps_customer_mail_immediate_and_groups_only_nonempty_intervals(): void
    {
        config(['mail.default'=>'array','mail.studio'=>'studio@example.test','mail.admin_digest_minutes'=>30]);
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $customer = User::factory()->create();
        $mail = app(\App\Services\StudioMail::class);
        foreach ([3388,3389] as $id) $mail->inquiry($id,$customer->email);
        event(new WorkChanged('estimate_sent',$customer->id,1));
        event(new WorkChanged('estimate_sent',$customer->id,1,true));
        event(new WorkChanged('estimate_accepted',$customer->id,1));
        event(new WorkChanged('customer_comment',$customer->id,2));
        $this->assertCount(4,$transport->messages());
        foreach ($transport->messages() as $sent) {
            $this->assertSame($customer->email,$sent->getOriginalMessage()->getTo()[0]->getAddress());
        }
        $this->artisan('studio:admin-digest')->assertSuccessful();
        $this->artisan('studio:admin-digest')->assertSuccessful();
        $this->assertCount(5,$transport->messages());
        $digest = $transport->messages()->last()->getOriginalMessage();
        $this->assertSame('studio@example.test',$digest->getTo()[0]->getAddress());
        foreach (['2 new inquiries','1 new estimate sent','1 revised estimate sent','1 estimate accepted','1 customer comment','/admin'] as $text) {
            $this->assertStringContainsString($text,$digest->getHtmlBody());
        }
        $this->assertStringNotContainsString($customer->email,$digest->getHtmlBody());
        $this->assertStringNotContainsString('INQ-',$digest->getHtmlBody());
    }

    public function test_failed_digest_keeps_counts_and_concurrent_arrivals_survive_success(): void
    {
        config(['mail.admin_digest_minutes'=>30]);
        \App\Services\AdminDigest::collect('inquiry');
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('Unavailable'));
        try {
            \App\Services\AdminDigest::deliver();
            $this->fail('Expected transport failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Unavailable',$e->getMessage());
        }
        $this->assertDatabaseHas('admin_digest_counts',['kind'=>'inquiry','pending'=>1]);
        Notification::shouldReceive('send')->once()->andReturnUsing(function () {
            \App\Services\AdminDigest::collect('inquiry');
        });
        \App\Services\AdminDigest::deliver();
        $this->assertDatabaseHas('admin_digest_counts',['kind'=>'inquiry','pending'=>1]);
    }

    public function test_production_simulation_cannot_consume_pending_counts(): void
    {
        config(['mail.default'=>'array','mail.admin_digest_minutes'=>30]);
        $this->app['env']='production';
        \App\Services\AdminDigest::collect('inquiry');
        try {
            \App\Services\AdminDigest::deliver();
            $this->fail('Simulated production delivery should stop.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('retained',$e->getMessage());
        }
        $this->assertDatabaseHas('admin_digest_counts',['pending'=>1]);
    }
}
