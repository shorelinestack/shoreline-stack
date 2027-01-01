<?php

namespace App\Support;

use Closure;

final class ProjectLinks
{
    public static function rules(): array
    {
        $url = self::webAddress();
        return ['production_url' => $url, 'preview_url' => $url];
    }

    public static function webAddress(): array
    {
        return ['bail', 'nullable', 'string', 'max:2048', 'url:http,https',
            static function (string $field, string $value, Closure $fail): void {
                $parts = parse_url($value);
                if (empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                    || str_contains($value, '\\') || preg_match('/[\x00-\x20\x7f]/', $value)) {
                    $fail('Use a web address without embedded credentials or spaces.');
                }
            },
        ];
    }
}
