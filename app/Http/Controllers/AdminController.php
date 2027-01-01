<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    public const STATUSES = ['new', 'contacted', 'consultation_scheduled', 'awaiting_customer', 'estimating', 'estimate_sent', 'converted', 'closed', 'archived', 'spam'];

    public function taxExport(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            $write = static function (array $values) use ($out) {
                // Prevent spreadsheet formula evaluation of user-entered fields.
                fputcsv($out, array_map(static fn ($v) => is_string($v) && preg_match('/^[\s\x00-\x1f]*[=+@-]/', $v)
                    ? "'".$v : $v, $values), ',', '"', '');
            };
            $write(['Local invoice ID','Project ID','Recorded','Marked paid','Label','Jurisdiction','Treatment','Subtotal USD','Sales tax USD','Total USD','Reviewer ID','Review basis']);
            $usd = static fn (int $cents) => number_format($cents / 100, 2, '.', '');
            foreach (DB::table('payments')->orderBy('id')->lazyById() as $i) {
                $write([$i->id,$i->project_id,$i->created_at,$i->paid_at,$i->label,$i->tax_jurisdiction,
                    $i->tax_treatment ?? 'unreviewed',
                    $i->tax_cents === null ? null : $usd($i->amount_cents - $i->tax_cents),
                    $i->tax_cents === null ? null : $usd($i->tax_cents),$usd($i->amount_cents),
                    $i->tax_reviewer_id,$i->tax_basis]);
            }
            fclose($out);
        }, 'shoreline-invoice-tax.csv', ['Content-Type'=>'text/csv', 'Cache-Control'=>'private, no-store']);
    }

    public function webhooks(Request $request): Response
    {
        $filters = $request->validate(['provider'=>'nullable|string|max:48','status'=>'nullable|in:processed,review,reviewed,ignored,failed,received']);
        $events = \App\Models\WebhookEvent::select(['id','provider','environment','event_type','event_id','status','deliveries','result','created_at','processed_at']);
        foreach ($filters as $key => $value) {
            if ($value) $events->where($key,$value);
        }
        $records = $events->latest('id')->simplePaginate(25)->withQueryString();
        $records->each(function ($event) {
            $event->manual_review = $event->provider === 'stripe' && $event->status === 'review'
                && \App\Services\WebhookInbox::reviewReason($event->event_type) !== null;
        });
        return Inertia::render('Webhooks', [
            'records'=>$records,
            'providers'=>\App\Models\WebhookEvent::distinct()->pluck('provider'),
            'filters'=>$filters, 'days'=>\App\Models\WebhookEvent::retention(),
        ]);
    }

    public function reviewWebhook(Request $request, int $id): RedirectResponse
    {
        $event = \App\Models\WebhookEvent::where('provider','stripe')->findOrFail($id);
        abort_unless(\App\Services\WebhookInbox::reviewReason($event->event_type), 404);
        $updated = $event->newQuery()->whereKey($id)->where('status','review')->whereNull('processed_at')
            ->update(['status'=>'reviewed','processed_at'=>now(),
                'result'=>'Reviewed by admin #'.$request->user()->id.'. No automatic balance adjustment.']);
        abort_unless($updated, 409);
        return back();
    }

    public function retryWebhook(int $id, \App\Services\WebhookInbox $inbox): RedirectResponse
    {
        \App\Models\WebhookEvent::whereNull('processed_at')->findOrFail($id);
        $inbox->process($id);
        return back();
    }

    public function ledger(Request $request, string $section): Response
    {
        if ($section === 'settings') {
            return Inertia::render('Ledger', [
                'section' => $section,
                'accessMode' => \App\Services\CustomerSecurity::accessMode(),
                'accessOverride' => (bool) config('app.inquiry_only'),
                'accessNotice' => session('access_notice'),
                'security' => \App\Services\CustomerSecurity::policy(),
                'simulatedMail' => in_array(config('mail.default'), ['log', 'array']),
                'notice' => session('admin_notice'),
            ]);
        }
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'changes'=>'sometimes|boolean', 'awaiting'=>'sometimes|boolean', 'drafts'=>'sometimes|boolean', 'open' => 'sometimes|boolean']);
        $query = DB::table('estimates as e')->join('users as u', 'u.id', '=', 'e.user_id');
        $query->select('u.name', 'e.user_id', 'e.title');
        if ($section === 'estimates' && $request->boolean('drafts')) {
            $query = DB::table('estimate_drafts as e')->join('users as u','u.id','=','e.user_id')
                ->whereNull('e.archived_at')
                ->selectRaw("u.name, e.user_id, e.title, e.id, e.estimate_id, e.pending_version, 'draft' as status, e.updated_at as date, NULL as amount_cents")
                ->orderByDesc('e.updated_at');
        } elseif ($section === 'estimates') {
            $query->selectSub(DB::table('estimate_drafts')->select('pending_version')->whereColumn('estimate_id','e.id'),'pending_version');
            $query->addSelect('e.current_version','e.project_id', 'e.id', 'e.status', 'e.amount_cents', 'e.due_date as date')->orderByDesc('e.id');
            if ($request->boolean('awaiting')) $query->where('e.status','accepted');
            elseif ($request->boolean('changes')) $query->where('e.status','needs_revision');
            elseif ($request->boolean('open')) $query->where('e.status', 'pending');
        } else {
            $query = \App\Models\Project::ledger()->join('users as u', 'u.id', '=', 'p.user_id')
                ->select('u.name', 'p.user_id', 'p.title', 'p.id as project_id');
            if ($section === 'projects') {
                $query->addSelect('p.id', 'p.status', DB::raw('COALESCE(approved.budget, 0) AS amount_cents'), 'approved.due_date as date')->orderByDesc('p.id');
                if ($request->boolean('open')) $query->whereNotIn('p.status', ['completed', 'cancelled']);
            } else {
                $columns = ['id','project_id','estimate_id','label','amount_cents','gross_cents','credit_cents','warranty_cents','credit_label'];
                $issued = DB::table('payments')->select($columns)->addSelect('paid_at','created_at')
                    ->selectRaw("CASE WHEN paid_at IS NULL THEN 'unpaid' ELSE 'paid' END AS status");
                if ($section === 'invoices' && !$request->boolean('open')) {
                    $issued->unionAll(DB::table('invoice_drafts')->whereNotNull('recorded_at')
                        ->select($columns)->selectRaw("NULL AS paid_at, recorded_at AS created_at, 'no_charge' AS status"));
                }
                if ($section === 'invoices' && $request->boolean('drafts')) {
                    $issued = DB::table('invoice_drafts')->whereNull('recorded_at')->whereNull('payment_id')->whereNull('cancelled_at')
                        ->select($columns)->selectRaw("NULL AS paid_at, updated_at AS created_at, 'draft' AS status");
                }
                $query->joinSub($issued,'i','i.project_id','=','p.id')
                    ->addSelect('i.id','i.estimate_id','i.label','i.amount_cents','i.paid_at','i.status','i.gross_cents',
                        'i.credit_cents','i.warranty_cents','i.credit_label');
                if ($section === 'payments') {
                    $query->whereNotNull('i.paid_at')->addSelect('i.paid_at as date')->orderByDesc('i.paid_at');
                } else {
                    $query->addSelect('i.created_at as date')->orderByDesc('i.created_at')->orderBy('i.status');
                    if ($request->boolean('open')) $query->whereNull('i.paid_at');
                }
                $query->orderByDesc('i.id');
            }
        }
        if ($request->filled('q')) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->where('u.name', 'like', $term)->orWhere($section === 'estimates' ? 'e.title' : 'p.title', 'like', $term)
                ->when(in_array($section, ['invoices','payments']), fn ($q) => $q->orWhere('i.label','like',$term)));
        }
        $credits = $section === 'invoices' && !$request->boolean('drafts') ? (clone $query)->reorder()
            ->select(DB::raw('COALESCE(SUM(i.warranty_cents),0) AS warranty, COALESCE(SUM(i.credit_cents),0) AS other'))->first() : null;
        return Inertia::render('Ledger', [
            'credits' => $credits,
            'section' => $section, 'filters' => $filters,
            'records' => $query->simplePaginate(15)->withQueryString(),
        ]);
    }

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'view' => 'sometimes|in:customers,inquiries',
            'type' => 'nullable|in:individual,organization',
            'q' => 'nullable|string|max:100',
            'status' => ['nullable', Rule::in(self::STATUSES)],
        ]);
        $customers = ($filters['view'] ?? 'inquiries') === 'customers';
        $query = $customers
            ? User::with('organization')->where('is_admin', false)
                ->select('id', 'name', 'email', 'company', 'phone', 'is_active', 'admin_notes')
            : DB::table('inquiries')->when($filters['status'] ?? null,
                fn ($query, $status) => $query->where('status', $status),
                fn ($query) => $query->whereNotIn('status', ['archived', 'spam']));

        if ($customers && !empty($filters['type'])) {
            $filters['type'] === 'organization' ? $query->has('organization') : $query->doesntHave('organization');
        }
        if (($filters['q'] ?? '') !== '') {
            $term = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->where('name', 'like', $term)
                ->orWhere('email', 'like', $term)
                ->when(!$customers && preg_match('/^(?:INQ-|#)0*([0-9]+)$/i', $filters['q'], $match),
                    fn ($q) => $q->orWhere('id', (int) $match[1]))
                ->orWhere($customers ? 'company' : 'message', 'like', $term)
                ->when($customers, fn ($q) => $q->orWhereHas('organization', fn ($org) => $org->where('name', 'like', $term))));
        }

        return Inertia::render('Admin', [
            'filters' => $filters,
            'statuses' => self::STATUSES,
            'counts' => [
                'inquiries' => DB::table('inquiries')->where('status', 'new')->count(),
                'estimates' => DB::table('estimates')->where('status', 'pending')->count(),
                'awaiting' => DB::table('estimates')->where('status', 'accepted')->count(),
                'projects' => DB::table('projects')->whereNotIn('status', ['completed', 'cancelled'])->count(),
                'payments' => DB::table('payments')->whereNull('paid_at')->count(),
                'collected' => (int) DB::table('payments')->whereNotNull('paid_at')->sum('amount_cents'),
                'sales_tax' => (int) DB::table('payments')->whereNotNull('paid_at')->sum('tax_cents'),
                'drafts' => DB::table('invoice_drafts')->whereNull('cancelled_at')->whereNull('recorded_at')->whereNull('payment_id')->count(),
                'outstanding' => (int) DB::table('payments')->whereNull('paid_at')->sum('amount_cents'),
            ],
            'accounts' => $customers ? [] : DB::table('users')->where('is_admin', false)
                ->orderBy('name')->get(['id', 'name', 'email', 'is_active']),
            'records' => $query->orderByDesc('id')->simplePaginate(12)->withQueryString()
                ->through(fn ($row) => $customers ? $row->makeVisible('admin_notes') : $row),
            'notice' => session('admin_notice'),
        ]);
    }

    public function saveCustomer(Request $request, ?int $id = null): RedirectResponse
    {
        $user = $id === null ? new User : User::where('is_admin', false)->findOrFail($id);
        $fields = $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:254', Rule::unique('users')->ignore($user)],
            ...\App\Support\CustomerDetails::rules($request),
            'admin_notes' => 'nullable|string|max:4000',
            'is_active' => 'sometimes|boolean',
            'is_admin' => 'missing',
            'password' => 'missing',
        ]);

        $workspace = $id === null && $request->input('return_to') === 'work';
        $project = null;
        if ($workspace) {
            $fields['is_active'] = true;
            $details = $request->validate([
                'title' => 'nullable|required_with:start_date,production_url,preview_url|string|max:160',
                'start_date' => 'nullable|date_format:Y-m-d',
                ...\App\Support\ProjectLinks::rules(),
            ]);
            if (!empty($details['title'])) {
                $project = (new \App\Models\Project)->forceFill($details);
            }
        }

        $emailChanged = $user->exists && $fields['email'] !== $user->email;
        DB::transaction(function () use ($fields, $user, $emailChanged, $project) {
            if ($user->exists && ($emailChanged || !($fields['is_active'] ?? $user->is_active))) {
                Password::deleteToken($user);
                $user->invalidateSessions();
            }
            if (!$user->exists || $emailChanged) {
                // The customer sets a password by proving access to their own mailbox.
                $user->password = Str::random(48);
                $user->email_verified_at = null;
            }
            if ($user->exists) User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            \App\Support\CustomerDetails::save($user, $fields);
            if ($project) {
                $user->projects()->save($project);
            }
        });

        $notice = $project ? 'Customer and project created.' : ($id === null ? 'Customer created.' : 'Customer updated.');
        if ($id === null) {
            $notice .= app(\App\Services\StudioMail::class)->setup($user);
        } elseif ($emailChanged) {
            $notice .= ' Ask the customer to use Forgot password to set a password.';
        }

        if ($workspace) {
            return to_route($project && $request->boolean('add_estimate') ? 'estimates.create' : 'work', ['customer' => $user->id, 'project' => $project?->id])
                ->with('work_notice', $notice);
        }

        return ($id === null ? redirect('/admin/customers/'.$user->id) : back())->with('admin_notice', $notice);
    }

    public function updateInquiry(Request $request, int $id): RedirectResponse
    {
        $fields = $request->validate([
            'status' => ['required', Rule::in(self::STATUSES)],
            'employee_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_admin', 1)->where('is_active', 1)],
            'admin_notes' => 'nullable|string|max:4000',
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_admin', 0)],
        ]);

        DB::transaction(function () use ($fields, $id) {
            $inquiry = DB::table('inquiries')->where('id', $id)->lockForUpdate()->first();
            abort_if(!$inquiry, 404);
            if (array_key_exists('user_id', $fields) && (int) $fields['user_id'] !== (int) $inquiry->user_id) {
                if ($inquiry->project_id || DB::table('estimates')->where('inquiry_id', $id)->whereIn('status', ['pending', 'needs_revision', 'accepted', 'converted'])->exists()) {
                    throw ValidationException::withMessages(['user_id' => 'A project or estimate links this inquiry to its customer.']);
                }
                if ($fields['user_id'] !== null && !User::whereKey($fields['user_id'])->where('is_active', true)->exists()) {
                    throw ValidationException::withMessages(['user_id' => 'Choose an active customer.']);
                }
            }
            \App\Services\InquiryHistory::recordChanges($id, $inquiry, $fields);
            DB::table('inquiries')->where('id', $id)->update($fields + ['updated_at' => now()]);
        });

        return redirect('/admin/inquiries/'.$id)->with('admin_notice', 'Inquiry updated.');
    }
}
