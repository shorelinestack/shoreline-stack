<?php

namespace App\Listeners;

use App\Events\WorkChanged;
use App\Models\User;
use App\Services\StudioMail;
use App\Services\AdminDigest;

final class NotifyWorkChange
{
    public function handle(WorkChanged $event): void
    {
        [$subject, $studio] = match ($event->type) {
            'estimate_sent' => ['Your estimate is ready', false],
            'estimate_accepted' => ['Estimate accepted', true],
            'estimate_reopened' => ['Estimate reopened', true],
            'estimate_needs_revision' => ['Customer requested estimate changes', true],
            'estimate_declined' => ['Estimate declined', true],
            'milestone_updated' => ['Project milestone updated', false],
            'studio_comment' => ['New comment from Shoreline Stack', false],
            'customer_comment' => ['New customer feedback', true],
            'project_updated' => ['Project update', false],
            'payment_requested' => ['Your invoice is ready', false],
            'payment_paid' => ['Payment recorded', false],
        };
        if ($studio && AdminDigest::collect($event->type)) return;
        if ($event->type === 'estimate_sent') {
            AdminDigest::collect($event->revision ? 'estimate_revised' : 'estimate_sent');
        }
        if (!$studio && (\App\Services\CustomerSecurity::accessMode() === 'inquiry')) return;
        $recipient = $studio ? config('mail.studio') : User::where('is_active', true)->whereKey($event->userId)->value('email');
        if ($recipient) {
            $projectEvent = in_array($event->type, ['milestone_updated','studio_comment','customer_comment'], true);
            $path = $projectEvent ? '/work?project='.$event->id.($studio ? '&customer='.$event->userId : '') : '/work';
            if (str_starts_with($event->type, 'estimate_')) $path = '/work/estimates/'.$event->id;
            app(StudioMail::class)->send($recipient, $subject, 'Sign in to review the details in your workspace.', $path);
        }
    }
}
