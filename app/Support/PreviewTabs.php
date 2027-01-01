<?php

namespace App\Support;

final class PreviewTabs
{
    public static function enabled(): bool
    {
        return app()->environment('staging') && config('app.url') === 'http://127.0.0.1:8190';
    }

    public static function base(bool $staff = false): string
    {
        if (!self::enabled()) return rtrim(config('app.url'), '/');
        return $staff ? 'http://admin.localhost:8190' : 'http://customer.localhost:8190';
    }
}
