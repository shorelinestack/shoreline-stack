<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\CustomerSetup;
use App\Notifications\StudioNotice;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

final class StudioMail
{
    // Call only after the customer and any related work have committed.
    public function setup(User $customer): string
    {
        if (!$customer->wasRecentlyCreated || !$customer->is_active || $customer->is_admin) return '';
        if (config('app.inquiry_only') || (method_exists(CustomerSecurity::class, 'accessMode') && CustomerSecurity::accessMode() === 'inquiry')) return ' Customer access is paused. No setup email sent.';
        if (!CustomerSecurity::emailAvailable()) return ' Account setup email is disabled.';

        try {
            $result = Password::sendResetLink([
                'id'=>$customer->id, 'email'=>$customer->email, 'is_active'=>true, 'is_admin'=>false,
            ], function (User $user, string $token) {
                $user->notify(new CustomerSetup($token));
            });
            if ($result === Password::RESET_LINK_SENT) {
                return match (config('mail.default')) {
                    'array','log' => ' Account setup email simulated.',
                    'mailpit' => ' Account setup email submitted to Mailpit.',
                    default => ' Account setup email submitted.',
                };
            }
        } catch (\Throwable $exception) {
            Log::error('Account setup email failed', ['user_id'=>$customer->id, 'exception_type'=>$exception::class]);
        }

        return ' Setup email could not be confirmed. Ask the customer to use Forgot password.';
    }

    public function inquiry(int $id, string $email): void
    {
        $reference = sprintf('INQ-%05d', $id);
        if (!AdminDigest::collect('inquiry')) {
            $this->send(config('mail.studio'), 'New inquiry '.$reference, 'A new request is ready to review.', '/admin');
        }
        $this->send($email, 'Shoreline Stack received your request', "Your reference is $reference. We’ll review your request and reply by email.", '/');
    }

    public function send(string $email, string $subject, string $message, string $path): void
    {
        try {
            Notification::route('mail', $email)->notify(new StudioNotice($subject, $message, $path, strcasecmp($email, config('mail.studio')) === 0));
        } catch (\Throwable $exception) {
            // A notification failure must not prompt a duplicate submission.
            Log::error('Studio notification failed', ['subject' => $subject, 'exception_type' => $exception::class]);
        }
    }
}
