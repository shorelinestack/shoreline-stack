<?php

namespace App\Console\Commands;

use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;

final class ResendCheck extends Command
{
    protected $signature = 'shoreline:resend-check {--send= : Send one real test to this address from local staging}';
    protected $description = 'Check sender and reply routing offline unless --send is specified';

    public function handle(): int
    {
        $to = $this->option('send');
        $key = 're_offline';
        if ($to !== null) {
            if (!app()->environment('staging') || app()->configurationIsCached() ||
                !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                $this->error('Use uncached local staging and one valid recipient.');
                return self::FAILURE;
            }
            $path = base_path('private/resend.env');
            try {
                $key = is_readable($path) ? Dotenv::parse(file_get_contents($path))['RESEND_API_KEY'] ?? '' : '';
            } catch (\Throwable) {
                $key = '';
            }
            if (!preg_match('/^re_[a-zA-Z0-9_-]{12,}$/D', $key)) {
                $this->error('Check RESEND_API_KEY in private/resend.env.');
                return self::FAILURE;
            }
        }

        try {
            config(['mail.mailers.resend_check' => array_merge(config('mail.mailers.resend'), ['key' => $key])]);
            Mail::purge('resend_check');
            $mailer = Mail::mailer('resend_check');
            if ($to === null) {
                $mailer->setSymfonyTransport(new ArrayTransport);
            }
            $sent = $mailer->raw('This is a Shoreline Stack delivery test. Replies go to our contact inbox.',
                fn ($message) => $message->to($to ?? 'offline@example.com')
                    ->subject('Shoreline Stack mail check '.now()->utc()->toIso8601String()));
            $message = $sent->getOriginalMessage();
            $this->line('From '.$message->getFrom()[0]->getAddress());
            $this->line('Reply-To '.$message->getReplyTo()[0]->getAddress());
            $this->info($to === null ? 'Offline check complete. Nothing sent.' : 'Submitted. Verify delivery in Resend and the recipient inbox.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Check failed. Check Resend logs before retrying.');
            return self::FAILURE;
        } finally {
            Mail::purge('resend_check');
            config(['mail.mailers.resend_check' => null]);
        }
    }
}
