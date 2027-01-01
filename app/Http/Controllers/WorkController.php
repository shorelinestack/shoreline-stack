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

        $draft = null;
        if ($admin && $request->routeIs('estimates.create') && !$request->filled('draft')
            && $request->filled('revision') && !$request->filled('restore')) {
            $pending = DB::table('estimate_drafts')->where('estimate_id',$request->integer('revision'))
                ->where('user_id',$request->integer('customer'))->value('id');
            if ($pending) $request->merge(['draft'=>$pending]);
        }
        if ($admin && $request->routeIs('estimates.create') && $request->filled('draft')) {
            $record = DB::table('estimate_drafts')->find($request->integer('draft'));
            abort_unless($record, 404);
            if ($record->archived_at) {
                $original = decrypt($record->payload);
                return to_route('estimates.show',$original['revision_of']);
            }
            $draft = decrypt($record->payload);
            $draft['version'] = $record->version;
            $request->merge(['customer'=>$record->user_id,'revision'=>$draft['revision_of'] ?? null,
                'inquiry'=>$draft['inquiry_id'] ?? null,'project'=>$draft['project_id'] ?? null]);
        }
        if ($admin) {
            $request->validate(['customer' => 'nullable|integer|min:1', 'inquiry' => 'nullable|integer|min:1']);
            if ($request->routeIs('estimates.create')) array_push($fields, 'phone', 'company', 'company_website');
            $customers = User::where('is_admin', false)->orderBy('name')->get($fields);
            $customer = $request->filled('customer') ? $customers->find($request->integer('customer')) : null;
            abort_if($request->filled('customer') && ! $customer, 404);
            if ($customer && $request->routeIs('estimates.create') && ($org = $customer->organization()->first())) {
                $customer->company = $org->name;
                $customer->company_website = $org->website;
            }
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
                $revision = Estimate::where('user_id', $customer->id)->whereIn('status',['declined','needs_revision'])
                    ->findOrFail($request->integer('revision'));
                abort_unless($revision->inquiry_id == ($inquiry->id ?? null), 404);
                if ($request->filled('restore') && !$draft) {
                    $prior = $revision->versions()->where('version','<',$revision->current_version)
                        ->where('version',$request->integer('restore'))->firstOrFail();
                    $revision->forceFill($prior->snapshot);
                    $revision->restored_from = $prior->version;
                    $pending = DB::table('estimate_drafts')->where('estimate_id',$revision->id)->first();
                    if ($pending) {
                        $revision->replace_draft = ['request_id'=>$pending->request_id,'version'=>$pending->version];
                    }
                }
                abort_if(!$revision->canRevise(), 409, 'This estimate is no longer available for revision.');
            }
            return Inertia::render('WorkCreate', [
                'revision' => $revision, 'savedDraft'=>$draft,
                'mode' => $link ? 'link' : ($request->routeIs('projects.create') ? 'project' : 'estimate'),
                'discountCatalog'=>DB::table('discounts')->where('active',true)->orderBy('description')->get(),
                'defaultDiscounts'=>$customer ? DB::table('customer_discounts')->where('user_id',$customer->id)->pluck('discount_id') : [],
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
            ->get(['id', 'project_id', 'title', 'due_date', 'days_from_start', 'status', 'completed_at'])->groupBy('project_id');
        $comments = DB::table('project_comments as c')->join('users as u', 'u.id', '=', 'c.user_id')
            ->whereIn('c.project_id', $ids)->orderByDesc('c.id')
            ->get(['c.id', 'c.project_id', 'c.body', 'c.milestone_id', 'c.created_at', 'u.name as author_name', 'u.is_admin'])->groupBy('project_id');
        $taskFields = ['id','project_id','estimate_id','title','description','amount_cents','status'];
        if ($admin) $taskFields[] = 'source_line';
        $tasks = DB::table('project_tasks')->whereIn('project_id', $ids)
            ->orderBy('estimate_id')->orderBy('position')->get($taskFields);
        if ($admin) {
            foreach ($tasks as $task) {
                $line = json_decode($task->source_line, true, 512, JSON_THROW_ON_ERROR);
                unset($task->source_line);
                $task->billing = [
                    'discounts'=>$line['discounts'] ?? [],
                    'service_id' => $line['service_id'] ?? 0,
                    'quantity' => $line['quantity'] ?? 1,
                    'rate_cents' => $line['rate_cents'] ?? $task->amount_cents,
                ];
            }
        }
        $tasks = $tasks->groupBy('project_id');
        foreach ($projects as $project) {
            $project->tasks = $tasks->get($project->id, []);
            $project->milestones = $milestones->get($project->id, []);
            $project->comments = $comments->get($project->id, []);
        }

        $page = Inertia::render('Work', [
            'isAdmin' => $admin,
            'projectInquiries' => $admin && $customer ? DB::table('inquiries')->where('user_id',$customer->id)
                ->whereIn('project_id',$ids)->latest('id')->get(['id','project_id','type','message','status'])
                ->groupBy('project_id') : [],
            'stripeSandbox' => $admin && app(\App\Services\StripeSandbox::class)->enabled(),
            'discountCatalog'=>$admin ? DB::table('discounts')->where('active',true)->orderBy('description')->get() : [],
            'catalog' => $admin ? DB::table('service_catalog')->where('active', true)->orderBy('name')
                ->get(['id', 'code', 'name', 'unit', 'rate_cents', 'tax_note']) : [],
            'customers' => $customers,
            'customer' => $customer?->only($fields),
            'inquiry' => $inquiry,
            'estimates' => $customer ? Estimate::with('versions.items')->when($admin,fn($q)=>$q->withPendingVersion())->where('user_id', $customer->id)->when($focus, fn ($q)=>$q->whereIn('project_id',$ids))->latest('id')->get() : [],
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

    public function taskStatus(Request $request, int $project, int $task): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['pending','in_progress','in_review','completed'])],
            'previous' => 'required|string|max:16',
        ]);
        $record = DB::transaction(function () use ($project, $task, $data) {
            $record = Project::lockForUpdate()->findOrFail($project);
            $row = DB::table('project_tasks')->where('project_id', $project)->where('id', $task)->lockForUpdate()->first();
            abort_unless($row, 404);
            if (in_array($record->status, ['completed','cancelled'], true) || !$record->customer()->where('is_active', true)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['status'=>'Only active customers with open projects can receive task updates.']);
            }
            if ($row->status !== $data['previous'] && $row->status !== $data['status']) {
                throw \Illuminate\Validation\ValidationException::withMessages(['status'=>'This task changed. Refresh the page before updating it.']);
            }
            if ($row->status !== $data['status']) {
                DB::table('project_tasks')->where('id', $task)->update(['status'=>$data['status'], 'updated_at'=>now()]);
            }
            return $record;
        });
        return $this->customerPage($record, 'Task progress saved.');
    }

    public function details(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'start_date' => 'present|nullable|date_format:Y-m-d',
        ]);
        DB::transaction(function () use ($project,$data) {
            $locked = Project::lockForUpdate()->findOrFail($project->id);
            $locked->forceFill($data)->save();
            $start = $locked->start_date ? \Carbon\CarbonImmutable::parse($locked->start_date) : null;
            $pending = DB::table('project_milestones')->where('project_id',$project->id)
                ->whereNotNull('days_from_start')->whereNull('completed_at')->lockForUpdate()->get();
            foreach ($pending as $item) {
                DB::table('project_milestones')->where('id',$item->id)->update([
                    'due_date'=>$start?->addDays($item->days_from_start)->toDateString(),'updated_at'=>now(),
                ]);
            }
        });

        return $this->customerPage($project, 'Project details saved.');
    }

    public function beginEstimate(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'create_customer' => 'sometimes|boolean',
            'user_id' => 'required_unless:create_customer,true|prohibited_if:create_customer,true|integer|min:1',
        ]);
        $customerId = $request->integer('user_id');
        if ($request->boolean('create_customer')) {
            [$customer, $project] = $this->workflow->beginGuestEstimate($id);
            $customerId = $customer->id;
            $request->session()->flash('work_notice', 'Customer created.'.app(\App\Services\StudioMail::class)->setup($customer));
        } else {
            $project = $this->workflow->beginEstimate($id, $customerId);
        }

        return to_route('estimates.create', [
            'customer' => $customerId, 'project' => $project?->id, 'inquiry' => $id,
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

    private const SCHEDULE = [
        'requirements'=>'nullable|string|max:4000',
        'blockers'=>'nullable|string|max:4000',
        'estimated_start'=>'nullable|date_format:Y-m-d',
        'milestones'=>'sometimes|array|list|max:50',
        'milestones.*'=>'array:title,days_from_start',
        'milestones.*.title'=>'required|string|max:160',
        'milestones.*.days_from_start'=>'required|integer|between:0,3650',
    ];

    public function saveEstimateDraft(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...self::SCHEDULE,
            'base_version'=>'nullable|integer|min:1','restored_from'=>'nullable|integer|min:1',
            'request_id'=>'required|uuid','version'=>'required|integer|min:0',
            'user_id'=>'required|integer|min:1','project_id'=>'nullable|integer|min:1',
            'inquiry_id'=>'nullable|integer|min:1','revision_of'=>'nullable|integer|min:1',
            'title'=>'required|string|max:160','scope'=>'nullable|string|max:4000',
            'terms'=>'nullable|string|max:4000','due_date'=>'nullable|date_format:Y-m-d',
            'amount'=>'nullable|string|max:20', ...\App\Services\ServiceLines::RULES,
            'lines.*.warranty'=>'sometimes|boolean|declined',
        ]);
        $id = $this->workflow->saveDraft($data);
        $params = ['draft'=>$id];
        $tab = $request->query('tab');
        if (in_array($tab,['milestones','services','discounts','payment','requirements','completion'],true)) {
            $params['tab'] = $tab;
        }
        return to_route('estimates.create',$params)->with('work_notice','Draft saved. Only administrators can see it.');
    }

    public function sendEstimate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'version'=>'sometimes|integer|min:0',
            'request_id' => 'nullable|uuid',
            'user_id' => 'required|integer|min:1',
            ...self::SCHEDULE,
            'base_version'=>'nullable|integer|min:1','restored_from'=>'nullable|integer|min:1',
            'revision_of' => 'nullable|integer|min:1',
            'inquiry_id' => 'nullable|integer|min:1',
            'project_id' => 'nullable|integer|min:1',
            'title' => 'required|string|max:160',
            'scope' => 'required|string|max:4000',
            'terms' => 'required|string|max:4000',
            'amount' => 'required|string',
            ...\App\Services\ServiceLines::RULES,
            'lines.*.warranty' => 'sometimes|boolean|declined',
            'due_date' => 'required|date_format:Y-m-d|after_or_equal:today',
        ]);

        $data += ['estimated_start'=>null,'requirements'=>null,'blockers'=>null];
        $data['milestones'] ??= [];
        if ($data['estimated_start']) {
            $last = max([0,...array_column($data['milestones'],'days_from_start')]);
            $earliest = \Carbon\CarbonImmutable::parse($data['estimated_start'])->addDays((int)$last);
            if ($earliest->gt($data['due_date'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['due_date'=>'Completion must be on or after the start and the last milestone.']);
            }
        }
        $estimate = $this->workflow->sendEstimate($data);
        if (!$estimate->project_id) return to_route('estimates.show', $estimate)->with('work_notice','Estimate available to the customer.');

        return to_route('work', ['customer' => $estimate->user_id, 'project' => $estimate->project_id, 'tab'=>'estimates'])
            ->with('work_notice', 'Estimate available to the customer.');
    }

    public function estimateDetail(Request $request, Estimate $estimate): Response
    {
        $admin = $request->user()->is_admin;
        abort_unless($admin || $request->user()->id === $estimate->user_id, 404);
        if ((int)$request->route()->originalParameter('estimate') !== $estimate->id) return to_route('estimates.show',$estimate->id);
        $estimate->load('versions.items');
        if ($estimate->project_id && !($admin && $estimate->status === 'accepted')) {
            return to_route('work', ['customer'=>$admin ? $estimate->user_id : null, 'project'=>$estimate->project_id,
                'view'=>'estimates', 'tab'=>'estimates', 'detail'=>'estimate-'.$estimate->id]);
        }
        if ($admin) $estimate->pending_version = DB::table('estimate_drafts')->where('estimate_id',$estimate->id)->value('pending_version');
        $customer = User::findOrFail($estimate->user_id);
        return Inertia::render('EstimateDetail', [
            'offer'=>$estimate, 'isAdmin'=>$admin, 'customer'=>$customer->only(['id','name','is_active']),
            'notice'=>$request->session()->get('work_notice'), 'canRevise'=>$estimate->canRevise(),
            'projects'=>$admin && $estimate->status === 'accepted' ? $customer->projects()
                ->whereNotIn('status',['completed','cancelled'])->when($estimate->project_id, fn ($q)=>$q->whereKey($estimate->project_id))->orderBy('title')->get(['id','title','status']) : [],
        ])->toResponse($request);
    }

    public function convert(Request $request, Estimate $estimate): RedirectResponse
    {
        $project = $this->workflow->convert($estimate, $request->validate([
            'project_id'=>'nullable|integer|min:1',
            'title'=>'required_without:project_id|string|max:160',
            'description'=>'nullable|string|max:4000',
        ]));
        return to_route('work', ['customer'=>$project->user_id, 'project'=>$project->id])
            ->with('work_notice','Estimate converted. Project tasks added.');
    }

    public function decide(Request $request, int $estimate): Response
    {
        abort_if($request->user()->is_admin, 403);
        $data = $request->validate([
            'estimate_version'=>'sometimes|integer|min:1',
            'decision' => 'required|in:accepted,declined,reconsider,needs_revision',
            'reason' => 'required_if:decision,needs_revision|nullable|string|max:1000',
        ]);
        if ($data['decision'] === 'reconsider') {
            $project = $this->workflow->reconsider($request->user()->id, $estimate, $data['estimate_version'] ?? 1);
            $request->session()->flash('work_notice', 'Estimate reopened for review.');

            if (!$project) return Inertia::location(route('estimates.show', $estimate));
            return Inertia::location(route('work', ['view'=>'estimates', 'project'=>$project, 'detail'=>$request->boolean('detail')?'estimate-'.$estimate:null]));
        }
        $this->workflow->decide($request->user()->id, $estimate, $data['decision'], $data['reason'] ?? null, $data['estimate_version'] ?? 1);

        $projectId = Estimate::findOrFail($estimate)->project_id;
        if ($data['decision'] === 'needs_revision') {
            return to_route('estimates.show', $estimate)->with('work_notice','Your change request was sent.');
        }
        if (!$projectId) return to_route('estimates.show', $estimate)->with('work_notice','Estimate '.$data['decision'].'.');
        return to_route('work', ['view'=>'estimates','project'=>$projectId, 'detail'=>$request->boolean('detail')?'estimate-'.$estimate:null])
            ->with('work_notice', 'Estimate '.$data['decision'].'.');
    }

    public function updateProject(Request $request, int $project): RedirectResponse
    {
        $data = $request->validate([
            'request_id' => 'nullable|uuid',
            'status' => ['required', Rule::in(Project::STATUSES)],
            'billing_final' => 'sometimes|boolean',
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
