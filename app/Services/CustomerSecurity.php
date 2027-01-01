<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CustomerSecurity
{
    public static function accessMode(): string
    {
        if (config('app.inquiry_only')) return 'inquiry';
        $attributes = request()->attributes;
        if (!$attributes->has('customer_access_mode')) {
            $mode = self::policy()->access_mode ?? (app()->isProduction() ? 'inquiry' : 'open');
            $attributes->set('customer_access_mode', $mode);
        }
        return $attributes->get('customer_access_mode');
    }

    public static function emailAvailable(): bool
    {
        return config('app.env') !== 'production' || !in_array(config('mail.default'), ['array', 'log'], true);
    }

    public static function policy(): object
    {
        return DB::table('customer_security')->find(1);
    }

    public static function pending(Request $request): ?string
    {
        $user = $request->user();
        if (!$user || $user->is_admin) return null;
        $policy = self::policy();
        if ($policy->require_email && !$user->hasVerifiedEmail()) return 'email';
        if ($policy->require_totp && $request->session()->get('security.passed') !== "$user->id:$policy->revision") {
            return 'totp';
        }
        return null;
    }
}
