<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrganizationController extends Controller
{
    public function save(Request $request, ?int $customer = null): RedirectResponse
    {
        $admin = $customer !== null;
        abort_unless($admin === (bool) $request->user()->is_admin, 403);
        $data = $request->validate([
            'name' => 'required|string|max:160',
            'website' => \App\Support\ProjectLinks::webAddress(),
            'industry' => 'nullable|string|max:120',
            'phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:120',
            'region' => 'nullable|string|max:120',
            'postal_code' => 'nullable|string|max:32',
            'country' => 'nullable|string|max:120',
            'owner_id' => 'missing',
            'active' => 'missing',
        ]);
        $id = $request->integer('organization_id');
        DB::transaction(function () use ($customer, $request, $id, $data) {
            $owner = User::where('is_admin', false)->lockForUpdate()->findOrFail($customer ?? $request->user()->id);
            $current = $owner->organization()->first();
            if (($current?->id ?? 0) !== $id) {
                throw ValidationException::withMessages(['name' => 'The account type changed. Reload before saving.']);
            }
            if ($current) {
                $current->update($data);
            } else {
                $current = $owner->organization()->create($data);
            }
            $owner->forceFill(['company'=>$current->name,'company_website'=>$current->website])->save();
        });

        $message = $id ? 'Organization saved.' : 'Converted to an organization.';
        return $admin ? back()->with('admin_notice', $message)
            : to_route('profile')->with('account_status', $message);
    }

    public function revert(Request $request, int $customer, int $organization): RedirectResponse
    {
        $request->validate(['confirm' => 'required|accepted']);
        DB::transaction(function () use ($request, $customer, $organization) {
            $owner = User::where('is_admin', false)->lockForUpdate()->findOrFail($customer);
            $owner->organization()->findOrFail($organization)->forceFill([
                'active' => null, 'archived_at' => now(), 'archived_by' => $request->user()->id,
            ])->save();
            $owner->forceFill(['company'=>null,'company_website'=>null])->save();
        });

        return back()->with('admin_notice', 'Returned to individual. Organization details archived.');
    }
}
