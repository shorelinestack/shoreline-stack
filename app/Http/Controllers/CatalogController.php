<?php

namespace App\Http\Controllers;

use App\Support\Usd;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class CatalogController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Catalog', [
            'discountCatalog'=>DB::table('discounts')->orderBy('description')->get(),
            'services' => DB::table('service_catalog')->orderBy('name')->orderBy('id')
                ->get(['id', 'code', 'name', 'unit', 'rate_cents', 'active', 'tax_note']),
            'notice' => session('admin_notice'),
        ]);
    }

    public function discount(Request $request): RedirectResponse
    {
        $data = $request->validate(\App\Services\Discounts::RULES);
        \App\Services\Discounts::amount(10000,$data);
        DB::table('discounts')->insert($data);
        return back()->with('admin_notice','Discount created.');
    }

    public function archiveDiscount(int $id): RedirectResponse
    {
        DB::transaction(function () use ($id) {
            DB::table('discounts')->where('id',$id)->update(['active'=>false]);
            DB::table('customer_discounts')->where('discount_id',$id)->delete();
        });
        return back()->with('admin_notice','Discount retired. Existing documents retain their prices.');
    }

    public function defaults(Request $request, int $id): RedirectResponse
    {
        $ids = $request->validate([
            'ids'=>'present|array|list|max:100',
            'ids.*'=>['integer','distinct',Rule::exists('discounts','id')->where('active',true)],
        ])['ids'];
        DB::transaction(function () use ($id,$ids) {
            \App\Models\User::where('is_admin',false)->lockForUpdate()->findOrFail($id);
            DB::table('customer_discounts')->where('user_id',$id)->delete();
            foreach ($ids as $discount) {
                DB::table('customer_discounts')->insert(['user_id'=>$id,'discount_id'=>$discount]);
            }
        });
        return back()->with('admin_notice','Defaults saved for new estimates.');
    }

    public function save(Request $request, ?int $id = null): RedirectResponse
    {
        if ($id !== null) {
            abort_unless(DB::table('service_catalog')->where('id', $id)->exists(), 404);
        }
        if (is_string($request->input('code'))) {
            $request->merge(['code' => strtoupper(trim($request->input('code')))]);
        }
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/D', Rule::unique('service_catalog')->ignore($id)],
            'name' => 'required|string|max:120',
            'unit' => 'required|in:fixed,hour,month',
            'rate' => 'present|nullable|string',
            'tax_note' => 'nullable|string|max:500',
            'active' => 'missing',
            'rate_cents' => 'missing',
        ], ['code.regex' => 'Start with a letter or number. Use letters, numbers, dashes and underscores only.']);

        try {
            $data['rate_cents'] = $data['rate'] === null ? null : Usd::cents($data['rate']);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['rate' => $error->getMessage()]);
        }
        unset($data['rate']);
        $data['updated_at'] = now();
        try {
            if ($id === null) {
                DB::table('service_catalog')->insert($data + ['created_at' => now()]);
            } else {
                DB::table('service_catalog')->where('id', $id)->update($data);
            }
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'This service code is already in use.']);
        }

        return to_route('admin.catalog')->with('admin_notice', $data['name'].($id === null ? ' added.' : ' updated.'));
    }

    public function availability(Request $request, int $id): RedirectResponse
    {
        $request->validate(['active' => 'required|boolean']);
        $item = DB::table('service_catalog')->where('id', $id);
        $service = $item->first();
        abort_unless($service, 404);
        $active = $request->boolean('active');
        $item->update(['active' => $active, 'updated_at' => now()]);

        return to_route('admin.catalog')->with('admin_notice', $service->name.($active ? ' restored.' : ' archived.'));
    }
}
