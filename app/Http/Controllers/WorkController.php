<?php

namespace App\Http\Controllers;

use App\Models\Estimate;
use App\Models\Project;
use App\Models\User;
use App\Services\ProjectWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class WorkController extends Controller
{
    public function __construct(private readonly ProjectWorkflow $workflow) {}

    public function index(Request $request): Response
    {
        $admin = $request->user()->is_admin;
        $fields = ['id', 'name', 'email', 'is_active'];
        $customer = $request->user();
        $customers = [];
        $inquiry = null;

        if ($admin) {
            $request->validate(['customer' => 'nullable|integer|min:1', 'inquiry' => 'nullable|integer|min:1']);
            if ($request->routeIs('estimates.create')) $fields[] = 'phone';
            $customers = User::where('is_admin', false)->orderBy('name')->get($fields);
            $customer = $request->filled('customer') ? $customers->find($request->integer('customer')) : null;
            abort_if($request->filled('customer') && ! $customer, 404);
            if ($request->filled('inquiry')) {
                abort_unless($customer, 404);
                $inquiry = DB::table('inquiries')->where('user_id', $customer->id)
                    ->where('id', $request->integer('inquiry'))->first(['id', 'type', 'message', 'project_id']);
                abort_unless($inquiry, 404);
            }
        }

        if ($request->routeIs('projects.create', 'projects.link', 'estimates.create')) {
            $link = $request->routeIs('projects.link');
            abort_if($link && !$inquiry, 404);
            if ($inquiry && $inquiry->project_id && !$request->routeIs('estimates.create')) {
                return redirect('/admin/inquiries/'.$inquiry->id);
            }
            $revision = null;
            if ($request->filled('revision')) {
                abort_unless($customer && $request->routeIs('estimates.create'), 404);
                $revision = Estimate::where('user_id', $customer->id)->where('status','declined')
                    ->findOrFail($request->integer('revision'));
                abort_unless($revision->inquiry_id == ($inquiry->id ?? null), 404);
                abort_if(Estimate::where('project_id',$revision->project_id)->where('id','>',$revision->id)->exists()
                    || $revision->project->status === 'cancelled', 409, 'This estimate is no longer available for revision.');
            }
            return Inertia::render('WorkCreate', [
                'revision' => $revision,
                'mode' => $link ? 'link' : ($request->routeIs('projects.create') ? 'project' : 'estimate'),
                'customer' => $customer,
                'customers' => $inquiry || ($customer && $request->routeIs('estimates.create')) ? [] : $customers->where('is_active', true)->values(),
                'inquiry' => $inquiry,
                'projects' => $customer?->projects()->where('status','!=','cancelled')->orderBy('title')->get(['id','title','status','start_date']) ?? [],
                'catalog' => $request->routeIs('estimates.create') ? DB::table('service_catalog')->where('active',true)
                    ->orderBy('name')->get(['id','code','name','unit','rate_cents','tax_note']) : [],
                'notice' => session('work_notice'),
            ])->toResponse($request);
        }
        $focus = $request->filled('project');
        if ($focus) {
            $request->validate(['project'=>'required|integer|min:1']);
            abort_unless($customer && (!$inquiry || $inquiry->project_id == $request->integer('project')), 404);
            $customers = [];
        }
        $projects = $customer ? $customer->projects()
                ->when($focus, fn ($q)=>$q->whereKey($request->integer('project')))
                ->with(['updates', 'payments'])->latest('id')->get() : collect();
        abort_if($focus && $projects->isEmpty(), 404);
        $ids = $projects->pluck('id');
        $milestones = DB::table('project_milestones')->whereIn('project_id', $ids)
            ->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderBy('id')
            ->get(['id', 'project_id', 'title', 'due_date', 'status', 'completed_at'])->groupBy('project_id');
        $comments = DB::table('project_comments as c')->join('users as u', 'u.id', '=', 'c.user_id')
            ->whereIn('c.project_id', $ids)->orderByDesc('c.id')
            ->get(['c.id', 'c.project_id', 'c.body', 'c.milestone_id', 'c.created_at', 'u.name as author_name', 'u.is_admin'])->groupBy('project_id');
        foreach ($projects as $project) {
            $project->milestones = $milestones->get($project->id, []);
            $project->comments = $comments->get($project->id, []);
        }

        $page = Inertia::render('Work', [
            'isAdmin' => $admin,
            'projectInquiries' => $admin && $customer ? DB::table('inquiries')->where('user_id',$customer->id)
                ->whereIn('project_id',$ids)->latest('id')->get(['id','project_id','type','message','status'])
                ->groupBy('project_id') : [],
            'stripeSandbox' => $admin && app(\App\Services\StripeSandbox::class)->enabled(),
            'catalog' => $admin ? DB::table('service_catalog')->where('active', true)->orderBy('name')
                ->get(['id', 'code', 'name', 'unit', 'rate_cents', 'tax_note']) : [],
            'customers' => $customers,
            'customer' => $customer?->only($fields),
            'inquiry' => $inquiry,
            'estimates' => $customer ? Estimate::where('user_id', $customer->id)->whereIn('project_id',$ids)->latest('id')->get() : [],
            'projects' => $projects,
            'drafts' => $admin && $customer ? \App\Models\InvoiceDraft::whereNull('payment_id')->whereNull('cancelled_at')->whereNull('recorded_at')
                ->whereIn('project_id', $ids)
                ->latest('updated_at')->get() : [],
            'warrantyInvoices' => $customer ? \App\Models\InvoiceDraft::whereNotNull('recorded_at')
                ->whereIn('project_id', $ids)
                ->latest('recorded_at')->get(['id','project_id','estimate_id','label','lines','amount_cents','gross_cents',
                    'credit_cents','credit_label','warranty_cents','recorded_at']) : [],
            'statuses' => Project::STATUSES,
            'notice' => session('work_notice'),
        ])->toResponse($request);
        $page->headers->set('Cache-Control', 'private, no-store');

        return $page;
    }

    public function printInvoice(Request $request, string $kind, int $id): Response
    {
        $covered = $kind === 'covered';
        $query = $covered ? \App\Models\InvoiceDraft::whereNotNull('recorded_at') : \App\Models\Payment::query();
        $invoice = $query->with('project.customer')->findOrFail($id);
        $project = $invoice->project;
        abort_unless($request->user()->is_admin || $project->user_id === $request->user()->id, 404);
        $reference = sprintf('SS-%s-%06d', $covered ? 'NC' : 'INV', $invoice->id);
        return response()->view('invoice', compact('invoice','project','covered','reference'))
            ->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex');
    }

    public function sensitiveData(Request $request, Project $project): \Illuminate\Http\JsonResponse
    {
        if ($request->isMethod('GET')) {
            return response()->json(['note' => $project->admin_notes]);
        }

        abort_unless($request->isJson(), 415);
        $validator = validator($request->json()->all(), ['note' => 'present|nullable|string|max:4000']);
        if ($validator->fails()) {
            return response()->json(['message' => 'Invalid note.'], 422);
        }
        $project->admin_notes = $validator->validated()['note'];
        $project->save();

        return response()->json(['saved' => true]);
    }

    public function details(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'start_date' => 'present|nullable|date_format:Y-m-d',
        ]);
        $project->forceFill($data)->save();

        return $this->customerPage($project, 'Project details saved.');
    }

    public function beginEstimate(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'create_customer' => 'sometimes|boolean',
            'user_id' => 'required_unless:create_customer,true|prohibited_if:create_customer,true|integer|min:1',
        ]);
        $project = $request->boolean('create_customer')
            ? $this->workflow->beginGuestEstimate($id)
            : $this->workflow->beginEstimate($id, $request->integer('user_id'));

        return to_route('estimates.create', [
            'customer' => $project->user_id, 'project' => $project->id, 'inquiry' => $id,
        ]);
    }

    public function linkProject(Request $request): RedirectResponse
    {
        $data = $request->validate(['user_id'=>'required|integer|min:1','project_id'=>'required|integer|min:1','inquiry'=>'required|integer|min:1']);
        $project = $this->workflow->attachProject($data['inquiry'], $data);
        return $this->afterProject($request, $project, 'Project linked.');
    }

    private function afterProject(Request $request, Project $project, string $notice): RedirectResponse
    {
        return to_route($request->boolean('add_estimate') ? 'estimates.create' : 'work', [
            'customer'=>$project->user_id, 'project'=>$project->id, 'inquiry'=>$request->input('inquiry'),
        ])->with('work_notice', $notice);
    }

    public function createProject(Request $request): RedirectResponse
    {
        $request->validate(['inquiry'=>'nullable|integer|min:1']);
        $data = $request->validate([
            'user_id' => 'required|integer|min:1',
            'title' => 'required|string|max:160',
            'request_id' => 'required|uuid',
        ]);
        $project = $request->filled('inquiry')
            ? $this->workflow->attachProject($request->integer('inquiry'), $data)
            : $this->workflow->createProject($data);

        return $this->afterProject($request, $project, 'Project created.');
    }

    public function sendEstimate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'request_id' => 'nullable|uuid',
            'user_id' => 'required|integer|min:1',
            'revision_of' => 'nullable|integer|min:1',
            'inquiry_id' => 'nullable|integer|min:1',
            'project_id' => 'required_with:revision_of|nullable|integer|min:1',
            'title' => 'required|string|max:160',
            'scope' => 'required|string|max:4000',
            'terms' => 'required|string|max:4000',
            'amount' => 'required|string',
            ...\App\Services\ServiceLines::RULES,
            'lines.*.warranty' => 'sometimes|boolean|declined',
            'due_date' => 'required|date_format:Y-m-d|after_or_equal:today',
        ]);

        $estimate = $this->workflow->sendEstimate($data);

        return to_route('work', ['customer' => $estimate->user_id, 'project' => $estimate->project_id, 'tab'=>'estimates'])
            ->with('work_notice', 'Estimate available to the customer.');
    }

    public function decide(Request $request, int $estimate): Response
    {
        abort_if($request->user()->is_admin, 403);
        $data = $request->validate([
            'decision' => 'required|in:accepted,declined,reconsider',
            'reason' => 'nullable|string|max:1000',
        ]);
        if ($data['decision'] === 'reconsider') {
            $project = $this->workflow->reconsider($request->user()->id, $estimate);
            $request->session()->flash('work_notice', 'Estimate reopened for review.');

            return Inertia::location(route('work', ['view'=>'estimates', 'project'=>$project, 'detail'=>$request->boolean('detail')?'estimate-'.$estimate:null]));
        }
        $this->workflow->decide($request->user()->id, $estimate, $data['decision'], $data['reason'] ?? null);

        return to_route('work', ['view'=>'estimates','project'=>Estimate::findOrFail($estimate)->project_id, 'detail'=>$request->boolean('detail')?'estimate-'.$estimate:null])
            ->with('work_notice', 'Estimate '.$data['decision'].'.');
    }

    public function updateProject(Request $request, int $project): RedirectResponse
    {
        $data = $request->validate([
            'request_id' => 'nullable|uuid',
            'status' => ['required', Rule::in(Project::STATUSES)],
            'body' => 'required|string|max:4000',
        ]);
        $project = $this->workflow->updateProject($project, $data);

        return $this->customerPage($project, 'Project update posted.');
    }

    public function requestPayment(Request $request, int $project): RedirectResponse
    {
        $data = $request->validate([
            'request_id' => 'nullable|uuid',
            'label' => 'required|string|max:100',
            'amount' => 'required|string',
            ...\App\Services\ServiceLines::INVOICE_RULES,
            ...\App\Services\InvoiceCredit::RULES,
            'estimate_id' => 'nullable|integer|min:1',
            'draft_id' => 'nullable|required_with:draft_version|integer|min:1',
            'draft_version' => 'nullable|required_with:draft_id|integer|min:1',
            'tax_jurisdiction' => 'required_unless:tax_treatment,nontaxable|nullable|string|max:100',
            'tax_treatment' => 'required|in:taxable,nontaxable,exempt,no_collection,mixed',
            'tax_basis' => 'required_unless:tax_treatment,nontaxable|nullable|string|min:5|max:500',
            'tax_amount' => 'required_unless:tax_treatment,nontaxable|nullable|string|regex:/^[0-9]{1,8}([.][0-9]{1,2})?$/D',
            'tax_confirmed' => 'exclude_if:tax_treatment,nontaxable|required|accepted',
            'invoice_url' => [app(\App\Services\StripeSandbox::class)->enabled() ? 'nullable' : 'required', 'string', 'max:2048', 'url:https', 'regex:~^https://invoice\.stripe\.com/i/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+(?:[?#][^\s]*)?$~D'],
        ], ['invoice_url.regex' => 'Use a hosted Stripe invoice URL beginning with https://invoice.stripe.com/i/.']);
        if ($data['tax_treatment'] === 'nontaxable') {
            $data['tax_amount'] ??= '0';
        }
        if (empty($data['invoice_url'])) {
            $request->validate(['request_id'=>'required|uuid']);
        }
        unset($data['tax_confirmed']);
        $data['tax_reviewer_id'] = $request->user()->id;
        $project = $this->workflow->requestPayment($project, $data);

        return $this->customerPage($project, 'Payment request added.');
    }

    public function markPaid(int $payment): RedirectResponse
    {
        $project = $this->workflow->markPaid($payment);

        return $this->customerPage($project, 'Payment recorded.');
    }

    private function customerPage(Project $project, string $notice): RedirectResponse
    {
        return to_route('work', ['customer'=>$project->user_id,'project'=>$project->id, 'tab'=>str_starts_with($notice,'Payment') ? 'invoices' : 'overview'])->with('work_notice', $notice);
    }
}
