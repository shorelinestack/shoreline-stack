<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class CustomerSetup extends Notification
{
    public function __construct(private readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $base = \App\Support\PreviewTabs::base();
        $url = $base.route('password.reset', [
            'token'=>$this->token, 'email'=>$notifiable->email, 'setup'=>1,
        ], false);
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Set up your Shoreline Stack account')
            ->line('We created a customer account for you. Choose a password to review estimates, follow projects and view invoices.')
            ->action('Set Up Your Account', $url)
            ->line("This link works once and expires in {$minutes} minutes.")
            ->line("If it expires, use [Forgot password]({$base}/forgot-password) to get a new link.")
            ->line('If you weren’t expecting this email, you can ignore it.');
    }
}
