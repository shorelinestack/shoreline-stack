<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

final class CustomerDetails
{
    public static function rules(Request $request): array
    {
        $site = $request->input('company_website');
        if (is_string($site) && preg_match('/^[a-z0-9-]+[.]/i', $site) && !str_contains($site, '://')) {
            $request->merge(['company_website'=>'https://'.$site]);
        }

        return [
            'company'=>'nullable|string|max:160',
            'company_website'=>ProjectLinks::webAddress(),
            'phone'=>'nullable|string|max:40',
        ];
    }

    // Caller holds the user write lock. Established companies use Organization settings.
    public static function save(User $user, array $fields): void
    {
        if ($user->exists && ($organization = $user->organization()->first())) {
            if (blank($organization->website) && filled($fields['company_website'] ?? null)) {
                $organization->update(['website'=>$fields['company_website']]);
                $user->company_website = $organization->website;
            }
            unset($fields['company'], $fields['company_website']);
        }
        $user->forceFill($fields)->save();
        if (!$user->is_admin && filled($fields['company'] ?? null)) {
            $user->organization()->create(['name'=>$user->company, 'website'=>$user->company_website]);
        }
    }
}
