<?php

namespace App\Services;

use App\Notifications\StudioNotice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

final class AdminDigest
{
    public const SCHEDULES = [
        15 => '*/15 * * * *', 30 => '*/30 * * * *', 60 => '0 * * * *',
        120 => '0 */2 * * *', 240 => '0 */4 * * *', 720 => '0 */12 * * *', 1440 => '0 0 * * *',
    ];

    private const LABELS = [
        'inquiry' => ['new inquiry', 'new inquiries'],
        'estimate_sent' => ['new estimate sent', 'new estimates sent'],
        'estimate_revised' => ['revised estimate sent', 'revised estimates sent'],
        'estimate_accepted' => ['estimate accepted', 'estimates accepted'],
        'estimate_declined' => ['estimate declined', 'estimates declined'],
        'estimate_reopened' => ['estimate reopened', 'estimates reopened'],
        'estimate_needs_revision' => ['revision requested', 'revisions requested'],
        'customer_comment' => ['customer comment', 'customer comments'],
    ];

    public static function collect(string $kind): bool
    {
        if (!isset(self::SCHEDULES[config('mail.admin_digest_minutes')], self::LABELS[$kind])) {
            return false;
        }
        try {
            DB::table('admin_digest_counts')->insertOrIgnore(['kind'=>$kind]);
            return DB::table('admin_digest_counts')->where('kind',$kind)->increment('pending') === 1;
        } catch (\Throwable $e) {
            Log::error('Admin digest unavailable', ['exception_type'=>$e::class]);
            return false;
        }
    }

    public static function deliver(): void
    {
        Cache::lock('studio-admin-digest', 600)->get(function () {
            $counts = DB::table('admin_digest_counts')->where('pending','>',0)->pluck('pending','kind');
            if ($counts->isEmpty()) return;
            if (app()->isProduction() && in_array(config('mail.default'), ['array','log'], true)) {
                throw new \RuntimeException('Admin summary retained because production mail is simulated.');
            }

            $lines = [];
            foreach (self::LABELS as $kind => $labels) {
                $count = (int) ($counts[$kind] ?? 0);
                if ($count) $lines[] = $count.' '.$labels[$count === 1 ? 0 : 1];
            }
            if (!$lines) return;
            // Let delivery exceptions propagate. A later run retries the pending counts.
            Notification::route('mail', config('mail.studio'))->notify(
                new StudioNotice('Shoreline Stack activity summary', implode("\n", $lines), '/admin', true)
            );
            // Keep arrivals that occurred while the mail provider was responding.
            DB::transaction(function () use ($counts) {
                foreach ($counts as $kind => $count) {
                    DB::table('admin_digest_counts')->where('kind',$kind)->decrement('pending',(int)$count);
                }
            });
        });
    }
}
