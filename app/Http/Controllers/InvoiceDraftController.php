<?php

namespace App\Http\Controllers;

use App\Models\InvoiceDraft;
use App\Models\Project;
use App\Services\ServiceLines;
use App\Services\InvoiceCredit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceDraftController extends Controller
{
    public function services()
    {
        return response()->json(['data'=>DB::table('service_catalog')->where('active',true)
            ->orderBy('code')->get(['id','code','name','unit','rate_cents'])]);
    }

    public function project(int $project)
    {
        $p = Project::findOrFail($project);
        return response()->json(['data'=>['id'=>$p->id,'title'=>$p->title,
            'estimates'=>$p->estimates()->where('status','converted')->get(['id','title','amount_cents']),
            'remaining_cents'=>$p->remainingCents(), 'status'=>$p->status]]);
    }

    public function index(Request $request)
    {
        $request->validate(['project_id'=>'sometimes|integer|min:1']);
        return InvoiceDraft::whereNull('payment_id')->whereNull('cancelled_at')->whereNull('recorded_at')->when($request->has('project_id'),
            fn ($q)=>$q->where('project_id',$request->integer('project_id')))
            ->orderByDesc('id')->simplePaginate(50)->withQueryString();
    }

    public function show(int $id)
    {
        return response()->json(['data'=>InvoiceDraft::findOrFail($id)]);
    }

    public function cancel(Request $request, int $id)
    {
        $request->validate(['version'=>'required|integer|min:1']);
        $draft = InvoiceDraft::findOrFail($id);
        $updated = InvoiceDraft::whereKey($id)->whereNull('cancelled_at')->whereNull('recorded_at')
            ->whereNull('payment_id')->where('version', $request->integer('version'))
            ->update(['cancelled_at'=>now(), 'version'=>DB::raw('version+1')]);
        if (!$updated) {
            throw ValidationException::withMessages(['cancel'=>'Draft changed or was finalized. Refresh before cancelling.']);
        }
        return to_route('work',['customer'=>$draft->project->user_id, 'project'=>$draft->project_id])
            ->with('work_notice','Private draft cancelled. No customer notification was sent.');
    }

    public function stripePreview(Request $request, int $id, \App\Services\StripeSandbox $stripe)
    {
        abort_unless($stripe->enabled(), 404);
        $request->validate(['version'=>'required|integer|min:1']);
        $draft = InvoiceDraft::whereNull('payment_id')->whereNull('cancelled_at')->whereNull('recorded_at')->findOrFail($id);
        abort_unless($draft->version === $request->integer('version') && $draft->amount_cents > 0, 409);
        try {
            return response()->json($stripe->preview($draft));
        } catch (\RuntimeException | \Illuminate\Http\Client\ConnectionException $error) {
            return response()->json(['message'=>'Stripe could not verify this test invoice.'], 502);
        }
    }

    public function record(Request $request, int $id)
    {
        $request->validate(['version'=>'required|integer|min:1']);
        $project = DB::transaction(function () use ($id, $request) {
            $project = Project::lockForUpdate()->findOrFail(InvoiceDraft::findOrFail($id)->project_id);
            $draft = InvoiceDraft::lockForUpdate()->findOrFail($id);
            if ($draft->cancelled_at || $draft->version !== $request->integer('version') || $draft->payment_id ||
                $draft->amount_cents !== 0 || !$draft->gross_cents ||
                $draft->gross_cents != $draft->warranty_cents + $draft->credit_cents + \App\Services\Discounts::total($draft->lines) ||
                in_array($project->status, ['completed','cancelled'], true) ||
                !DB::table('users')->where('id',$project->user_id)->where('is_active',true)->exists()) {
                throw ValidationException::withMessages(['version'=>'Review the latest fully credited draft before recording.']);
            }
            $project->checkInvoiceEstimate($draft->estimate_id, 0);
            if (!$draft->recorded_at) $draft->forceFill(['recorded_at'=>now()])->save();
            return $project;
        });
        return to_route('work',['customer'=>$project->user_id,'project'=>$project->id])
            ->with('work_notice','No-charge invoice recorded in the customer portal. No payment requested.');
    }

    public function save(Request $request, ?int $id = null)
    {
        $api = $request->is('api/*');
        $rules = [
            'estimate_id'=>'nullable|integer|min:1',
            ...ServiceLines::INVOICE_RULES,
            ...InvoiceCredit::RULES,
            'lines'=>($id ? 'sometimes' : 'required').'|array|list|min:1|max:25',
            'label'=>($id ? 'sometimes|' : '').'required|string|max:100',
        ];
        if ($id) {
            $rules['version'] = 'required|integer|min:1';
            if (!$api) $rules['project_id'] = 'sometimes|integer|min:1';
        } else {
            $rules['request_id'] = 'required|uuid';
            $rules['project_id'] = 'required|integer|min:1';
        }
        $unknown = array_diff_key($request->all(),$rules);
        if ($unknown) {
            throw ValidationException::withMessages(array_fill_keys(array_keys($unknown),'Unsupported draft field.'));
        }
        $data = $request->validate($rules);
        if ($id && !array_intersect(['estimate_id','label','lines','credit_amount','credit_label'],array_keys($data))) {
            throw ValidationException::withMessages(['label'=>'Supply a label or replacement lines.']);
        }
        [$draft,$user] = DB::transaction(function () use ($id,$data,$api) {
            $projectId = $id ? InvoiceDraft::findOrFail($id)->project_id : $data['project_id'];
            $project = Project::lockForUpdate()->find($projectId);
            if (!$project || in_array($project->status, ['completed','cancelled'], true) ||
                !DB::table('users')->where('id',$project->user_id)->where('is_active',true)->exists()) {
                throw ValidationException::withMessages(['project_id'=>'Choose an active customer and billable project.']);
            }
            $draft = $id ? InvoiceDraft::lockForUpdate()->findOrFail($id)
                : InvoiceDraft::where('request_id',$data['request_id'])->first();
            if ($draft?->cancelled_at) {
                if ($api) abort(409,'Draft cancelled.');
                throw ValidationException::withMessages(['version'=>'This draft was cancelled.']);
            }
            if ($id && ($draft->recorded_at || $draft->payment_id || $draft->version !== (int)$data['version']
                || (int)($data['project_id'] ?? $projectId) !== (int)$projectId)) {
                if ($api) abort(409,'Draft changed or already invoiced.');
                throw ValidationException::withMessages(['version'=>'Reload to review the latest draft.']);
            }
            try {
                $inputs = ServiceLines::inputs($data['lines'] ?? $draft->lines);
            } catch (\InvalidArgumentException $error) {
                throw ValidationException::withMessages(['lines'=>$error->getMessage()]);
            }
            $estimateId = array_key_exists('estimate_id', $data) ? $data['estimate_id'] : ($id ? $draft->estimate_id : null);
            $credit = InvoiceCredit::parse($data, $id ? $draft : null);
            if (!$id && $draft) {
                if ($draft->estimate_id != $estimateId || $draft->credit_cents != $credit['credit_cents'] || $draft->credit_label !== $credit['credit_label'] ||
                    $draft->project_id != $projectId || $data['label'] !== $draft->label ||
                    $inputs !== ServiceLines::inputs($draft->lines)) {
                    throw ValidationException::withMessages(['request_id'=>'This request ID is already in use.']);
                }
                return [$draft,$project->user_id];
            }
            $lines = isset($data['lines']) ? ServiceLines::snapshot($inputs, $project) : $draft->lines;
            $amount = array_sum(array_column($lines,'subtotal_cents')) - $credit['credit_cents'];
            if ($amount < 0) {
                throw ValidationException::withMessages(['credit_amount'=>'Credit cannot exceed the balance after warranty coverage.']);
            }
            $credit += InvoiceCredit::totals($inputs, $amount, $credit['credit_cents']);
            if ($amount > $project->remainingCents()) {
                throw ValidationException::withMessages(['lines'=>'Draft exceeds the remaining pretax balance.']);
            }
            $project->checkInvoiceEstimate($estimateId, $amount, $lines);
            $draft ??= new InvoiceDraft(['project_id'=>$projectId,'request_id'=>$data['request_id']]);
            $draft->fill($credit + ['estimate_id'=>$estimateId,'version'=>($draft->version ?? 0)+1, 'source'=>$api?'api':'admin',
                'label'=>$data['label'] ?? $draft->label, 'amount_cents'=>$amount, 'lines'=>$lines])->save();
            return [$draft,$project->user_id];
        });
        if ($api) return response()->json(['data'=>$draft],$draft->wasRecentlyCreated ? 201 : 200);
        return to_route('work',['customer'=>$user,'project'=>$draft->project_id])
            ->with('work_notice','Draft saved. Nothing was sent to the customer.');
    }
}
