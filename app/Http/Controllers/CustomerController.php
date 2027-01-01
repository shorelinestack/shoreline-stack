<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function show(Request $request, int $id): Response
    {
        $tab = $request->query('tab', 'overview');
        abort_unless(in_array($tab, ['overview', 'inquiries', 'estimates', 'projects', 'billing', 'notes', 'activity'], true), 404);
        $fields = ['id', 'name', 'email', 'phone', 'company', 'company_website', 'created_at', 'is_active', 'email_verified_at'];
        if ($tab === 'notes') {
            $fields[] = 'admin_notes';
        }
        $user = User::where('is_admin', false)->with('organization')->findOrFail($id, $fields);
        $inquiries = DB::table('inquiries')->where('user_id', $id);
        $estimates = DB::table('estimates')->where('user_id', $id);
        $projects = \App\Models\Project::ledger()->where('p.user_id', $id);
        $billing = (clone $projects)->join('payments as i', 'i.project_id', '=', 'p.id');

        $records = match ($tab) {
            'inquiries' => (clone $inquiries)->select('id', 'type', 'message', 'status', 'created_at')->latest('id'),
            'estimates' => (clone $estimates)->select('id', 'current_version', 'project_id', 'title', 'amount_cents', 'due_date', 'status')->latest('id'),
            'projects' => (clone $projects)->select('p.id', 'p.title', DB::raw('COALESCE(approved.budget, 0) AS amount_cents'), 'approved.due_date', 'p.status')->latest('p.id'),
            'billing' => (clone $billing)->select('i.id', 'i.project_id', 'i.label', 'p.title', 'i.amount_cents', 'i.paid_at', 'i.created_at')->latest('i.id'),
            'activity', 'overview' => (clone $inquiries)->selectRaw("'Inquiry received' as event, id, type as title, created_at as occurred_at, NULL as project_id")
                ->unionAll((clone $estimates)->selectRaw("'Estimate sent', id, title, created_at, NULL"))
                ->unionAll((clone $estimates)->whereNotNull('decided_at')
                    ->selectRaw("CASE WHEN status IN ('accepted','converted') THEN 'Estimate accepted' WHEN status IN ('needs_revision','revised') THEN 'Changes requested' ELSE 'Estimate declined' END, id, title, decided_at, NULL"))
                ->unionAll((clone $projects)->selectRaw("'Project created', p.id, p.title, p.created_at, p.id"))
                ->unionAll((clone $projects)->join('project_updates as u', 'u.project_id', '=', 'p.id')
                    ->selectRaw("'Project update', u.id, p.title, u.created_at, p.id"))
                ->unionAll((clone $billing)->selectRaw("'Invoice issued', i.id, i.label, i.created_at, p.id"))
                ->unionAll((clone $billing)->whereNotNull('i.paid_at')->selectRaw("'Payment recorded', i.id, i.label, i.paid_at, p.id"))
                ->orderByDesc('occurred_at')->orderByDesc('id')->orderBy('event'),
            default => null,
        };

        return Inertia::render('Customer', [
            'discountCatalog'=>DB::table('discounts')->where('active',true)->orderBy('description')->get(),
            'defaultDiscounts'=>DB::table('customer_discounts')->join('discounts','discount_id','=','discounts.id')
                ->where('user_id',$id)->where('active',true)->pluck('discount_id'),
            'customer' => $user->makeVisible('admin_notes'),
            'tab' => $tab,
            'notice' => session('admin_notice'),
            'summary' => [
                'inquiries' => $inquiries->count(),
                'pending' => $estimates->where('status', 'pending')->count(),
                'active' => $projects->whereNotIn('p.status', ['completed', 'cancelled'])->count(),
                'due' => (int) (clone $billing)->whereNull('i.paid_at')->sum('i.amount_cents'),
                'paid' => (int) $billing->whereNotNull('i.paid_at')->sum('i.amount_cents'),
                'paired' => DB::table('customer_factors')->where('user_id', $id)->exists(),
            ],
            'records' => $records?->simplePaginate($tab === 'overview' ? 5 : 15)->withQueryString(),
        ]);
    }

    public function notes(Request $request, int $id): RedirectResponse
    {
        $user = User::where('is_admin', false)->findOrFail($id);
        $fields = $request->validate(['admin_notes' => 'present|nullable|string|max:4000']);
        $user->forceFill($fields)->save();

        return to_route('admin.customer', ['id' => $id, 'tab' => 'notes'])->with('admin_notice', 'Private notes saved.');
    }
}
