<?php

namespace App\Services;

use App\Notifications\StudioNotice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

final class StudioMail
{
    public function inquiry(int $id, string $email): void
    {
        $reference = sprintf('INQ-%05d', $id);
        $this->send(config('mail.studio'), 'New inquiry '.$reference, 'A new request is ready to review.', '/admin');
        $this->send($email, 'Shoreline Stack received your request', "Your reference is $reference. We’ll review your request and reply by email.", '/');
    }

    public function send(string $email, string $subject, string $message, string $path): void
    {
        try {
            Notification::route('mail', $email)->notify(new StudioNotice($subject, $message, $path));
        } catch (\Throwable $exception) {
            // A notification failure must not prompt a duplicate submission.
            Log::error('Studio notification failed', ['subject' => $subject, 'exception_type' => $exception::class]);
        }
    }
}
