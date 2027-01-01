<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class StudioNotice extends Notification
{
    public function __construct(
        public readonly string $subject,
        public readonly string $message,
        public readonly string $path,
        public readonly bool $staff = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject)
            ->line($this->message)
            ->action('Open Shoreline Stack', \App\Support\PreviewTabs::base($this->staff).$this->path);
    }
}
