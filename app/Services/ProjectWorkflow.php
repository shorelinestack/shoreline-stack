<?php

namespace App\Services;

use App\Events\WorkChanged;
use App\Models\Estimate;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectUpdate;
use App\Models\User;
use App\Support\Usd;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class ProjectWorkflow
{
    public function createProject(array $data): Project
    {
        return DB::transaction(function () use ($data) {
            if (!User::where('is_admin', false)->where('is_active', true)->lockForUpdate()->find($data['user_id'])) {
                throw ValidationException::withMessages(['user_id' => 'Choose an active customer.']);
            }
            return $this->replay(Project::class, $data) ?? Project::create($data);
        });
    }

    public function createInquiryCustomer(int $id): User
    {
        return DB::transaction(function () use ($id) {
            $inquiry = DB::table('inquiries')->lockForUpdate()->find($id);
            abort_unless($inquiry, 404);
            if ($inquiry->user_id) {
                throw ValidationException::withMessages(['user_id' => 'This inquiry already has a customer.']);
            }
            $duplicate = ['user_id' => 'This email is already in use. Select an existing customer to link manually.'];
            if (User::whereRaw('LOWER(email) = LOWER(?)', [$inquiry->email])->exists()) {
                throw ValidationException::withMessages($duplicate);
            }

            try {
                $customer = User::create([
                    'name' => $inquiry->name, 'email' => $inquiry->email, 'password' => Str::random(48),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages($duplicate);
            }
            DB::table('inquiries')->where('id', $id)->update(['user_id' => $customer->id, 'updated_at' => now()]);
            \App\Services\InquiryHistory::append($id, ['type' => 'activity', 'body' => "Created and linked customer #{$customer->id}."]);
            return $customer;
        });
    }

    public function beginGuestEstimate(int $id): array
    {
        return DB::transaction(function () use ($id) {
            $customer = $this->createInquiryCustomer($id);
            return [$customer, $this->beginEstimate($id, $customer->id)];
        });
    }

    public function beginEstimate(int $id, int $customerId): ?Project
    {
        return DB::transaction(function () use ($id, $customerId) {
            $customer = User::where('is_admin', false)->where('is_active', true)->lockForUpdate()->findOrFail($customerId);
            $row = DB::table('inquiries')->where('user_id', $customerId)->lockForUpdate()->find($id);
            abort_unless($row, 404);
            if (in_array($row->status, ['closed', 'archived', 'spam', 'converted'], true)) {
                throw ValidationException::withMessages(['inquiry' => 'Reopen this inquiry before estimating.']);
            }
            if (Estimate::where('inquiry_id', $id)->whereIn('status', ['pending', 'needs_revision', 'accepted', 'converted'])->exists()) {
                throw ValidationException::withMessages(['inquiry' => 'This inquiry already has a pending or accepted estimate.']);
            }

            if ($row->project_id) {
                $project = $customer->projects()->lockForUpdate()->findOrFail($row->project_id);
                if (in_array($project->status,['completed','cancelled'],true) || $project->estimates()->whereIn('status', ['pending', 'needs_revision'])->exists()) {
                    throw ValidationException::withMessages(['project' => 'The project is closed or already has an estimate awaiting a decision.']);
                }
            } else {
                $project = null;
            }
            if ($row->status !== 'estimating') {
                InquiryHistory::recordChanges($id, $row, ['status' => 'estimating']);
                DB::table('inquiries')->where('id', $id)->update(['status' => 'estimating', 'updated_at' => now()]);
            }

            return $project;
        });
    }

    public function attachProject(int $id, array $data): Project
    {
        return DB::transaction(function () use ($id, $data) {
            $customer = User::where('is_active', true)->where('is_admin', false)->lockForUpdate()->findOrFail($data['user_id']);
            $row = DB::table('inquiries')->where('user_id', $customer->id)->lockForUpdate()->find($id);
            abort_unless($row, 404);
            if ($row->project_id || Estimate::where('inquiry_id',$id)->whereIn('status',['pending','needs_revision','accepted','converted'])->exists()) {
                throw ValidationException::withMessages(['project_id' => 'This inquiry already has a project. Reopen the inquiry to continue.']);
            }
            if (isset($data['project_id'])) {
                $project = $customer->projects()->where('status', '!=', 'cancelled')->lockForUpdate()->find($data['project_id']);
                if (!$project) {
                    throw ValidationException::withMessages(['project_id' => 'Choose an available project for this customer.']);
                }
            } else {
                $project = $this->createProject($data);
            }
            DB::table('inquiries')->where('id', $id)->update(['project_id'=>$project->id, 'updated_at'=>now()]);
            InquiryHistory::append($id, ['type'=>'activity', 'body'=>"Linked project #{$project->id}."]);
            return $project;
        });
    }

    private function lockDraft(array $data): ?object
    {
        $draft = empty($data['request_id']) ? null : DB::table('estimate_drafts')
            ->where('request_id',$data['request_id'])->lockForUpdate()->first();
        $id = $data['revision_of'] ?? null;
        if (($draft->version ?? 0) != ($data['version'] ?? 0) ||
            ($draft && ($draft->archived_at || $draft->user_id != $data['user_id'] || $draft->estimate_id != $id))) {
            throw ValidationException::withMessages(['version'=>'This draft changed or was sent. Reopen it from Estimates.']);
        }
        if ($id) {
            $source = Estimate::where('user_id',$data['user_id'])->lockForUpdate()->find($id);
            if (!$source || !$source->canRevise() || $source->project_id != ($data['project_id'] ?? null)
                || $source->inquiry_id != ($data['inquiry_id'] ?? null)) {
                throw ValidationException::withMessages(['decision'=>'Reopen the current estimate to check whether it can still be revised.']);
            }
            $source->assertVersion((int)($data['base_version'] ?? 1));
            if (!$draft && DB::table('estimate_drafts')->where('estimate_id',$id)->exists()) {
                throw ValidationException::withMessages(['version'=>'A pending revision already exists. Resume it from Estimates.']);
            }
            if ($draft && $draft->pending_version != $source->current_version + 1) {
                throw ValidationException::withMessages(['version'=>'This revision is no longer current.']);
            }
        }
        return $draft;
    }

    public function saveDraft(array $data): int
    {
        return DB::transaction(function () use ($data) {
            $customer = User::where('is_active',true)->where('is_admin',false)->lockForUpdate()->findOrFail($data['user_id']);
            if (\App\Models\EstimateVersion::where('request_id',$data['request_id'])->exists() || Estimate::where('request_id',$data['request_id'])->exists()) {
                throw ValidationException::withMessages(['request_id'=>'This estimate has already been sent.']);
            }
            foreach (['project_id'=>'projects','inquiry_id'=>'inquiries','revision_of'=>'estimates'] as $key=>$table) {
                if (isset($data[$key]) && !DB::table($table)->where('user_id',$customer->id)->where('id',$data[$key])->exists()) {
                    throw ValidationException::withMessages([$key=>'Choose a record for this customer.']);
                }
            }
            $draft = $this->lockDraft($data);
            $values = ['title'=>$data['title'], 'payload'=>encrypt($data), 'version'=>$data['version']+1, 'updated_at'=>now()];
            if ($draft) {
                DB::table('estimate_drafts')->where('id',$draft->id)->update($values);
                return $draft->id;
            }
            return DB::table('estimate_drafts')->insertGetId($values + [
                'estimate_id'=>$data['revision_of'] ?? null,
                'pending_version'=>isset($data['revision_of']) ? (int)($data['base_version'] ?? 1)+1 : null,
                'user_id'=>$customer->id, 'request_id'=>$data['request_id'], 'created_at'=>now(),
            ]);
        });
    }

    public function sendEstimate(array $data): Estimate
    {
        $data = $this->withCents($data);

        return DB::transaction(function () use ($data) {
            $customer = User::where('is_admin', false)->where('is_active', true)
                ->lockForUpdate()->find($data['user_id']);
            if (! $customer) {
                throw ValidationException::withMessages(['user_id' => 'Choose an active customer.']);
            }

            if (!isset($data['project_id'])) {
                unset($data['project_id']);
            }
            $version = $data['version'] ?? 0;
            unset($data['version']);
            $restore = $data['restored_from'] ?? null;
            unset($data['restored_from']);
            $retry = array_diff_key($data,array_flip(['base_version','revision_of']));
            if (!empty($data['request_id']) && ($sent = \App\Models\EstimateVersion::where('request_id',$data['request_id'])->first())) {
                if ($sent->estimate_id != ($data['revision_of'] ?? $sent->estimate_id) || $sent->restored_from != $restore ||
                    $sent->version !== (isset($data['revision_of']) ? (int)($data['base_version'] ?? 1)+1 : 1) ||
                    !Estimate::whereKey($sent->estimate_id)->where('current_version',$sent->version)->exists()) {
                    throw ValidationException::withMessages(['request_id'=>'This submission is no longer current.']);
                }
            }
            if ($previous = $this->replay(Estimate::class, $retry)) {
                return $previous;
            }
            $draft = $this->lockDraft($data + ['version'=>$version]);
            if (isset($data['inquiry_id'])) {
                $inquiry = DB::table('inquiries')->where('id', $data['inquiry_id'])
                    ->where('user_id', $customer->id)->lockForUpdate()->first();
                if (! $inquiry || Estimate::where('inquiry_id', $inquiry->id)->whereIn('status', ['pending', 'needs_revision', 'accepted', 'converted'])->where('id', '!=', $data['revision_of'] ?? 0)->exists()) {
                    throw ValidationException::withMessages(['inquiry_id' => 'Select an inquiry for this customer without a pending or accepted estimate.']);
                }
            }

            $prior = $inquiry->project_id ?? null;
            if ($prior && isset($data['project_id']) && $prior != $data['project_id']) {
                throw ValidationException::withMessages(['project_id' => 'This inquiry already belongs to another project.']);
            }
            $id = $data['project_id'] ?? $prior;
            if ($id) {
                $project = Project::where('user_id', $customer->id)->lockForUpdate()->find($id);
                if (!$project || in_array($project->status,['completed','cancelled'],true) || $project->estimates()->whereIn('status', ['pending', 'needs_revision'])->where('id', '!=', $data['revision_of'] ?? 0)->exists()) {
                    throw ValidationException::withMessages(['project_id' => 'Choose an open project without a pending estimate for this customer.']);
                }
            } else {
                $project = null;
            }
            if (isset($data['revision_of'])) {
                $source = $this->latestRevisable($project, $data['revision_of'], $customer->id);
                if ($source->inquiry_id != ($data['inquiry_id'] ?? null)) {
                    throw ValidationException::withMessages(['revision_of'=>'Keep the original inquiry for this revision.']);
                }
            }
            $data['project_id'] = $project?->id;
            if ($restore && (!isset($source) || $restore >= $source->current_version || !$source->versions()->where('version',$restore)->exists())) {
                throw ValidationException::withMessages(['decision'=>'Select a previous version of this estimate.']);
            }
            if (isset($source)) $source->assertVersion((int)($data['base_version'] ?? 1));
            unset($data['revision_of'],$data['base_version']);
            $data['lines'] = ServiceLines::snapshot($data['lines']);
            if (isset($source)) {
                $source->activeVersion();
                $estimate = $source;
                $estimate->fill($data);
                $estimate->current_version++;
                $estimate->status = 'pending';
                $estimate->request_id = $data['request_id'] ?? null;
                $estimate->decided_at = $estimate->declines = $estimate->change_request = null;
                $estimate->save();
            } else {
                $estimate = Estimate::create($data)->refresh();
            }
            $estimate->captureVersion($restore);
            if ($draft) DB::table('estimate_drafts')->where('id',$draft->id)->delete();
            if (isset($inquiry) && !$prior && $project) {
                DB::table('inquiries')->where('id', $inquiry->id)->update(['project_id'=>$project->id]);
            }
            $this->advanceInquiry($estimate, 'estimate_sent');
            event(new WorkChanged('estimate_sent', $customer->id, $estimate->id, $estimate->current_version > 1));

            return $estimate;
        });
    }

    private function latestRevisable(?Project $project, int $id, int $customer): Estimate
    {
        if (!$project) {
            $source = Estimate::where('user_id', $customer)->whereNull('project_id')->lockForUpdate()->find($id);
            if (!$source || !$source->canRevise()) {
                throw ValidationException::withMessages(['decision'=>'Only the latest eligible estimate can be reopened or revised.']);
            }
            return $source;
        }
        $latest = $project->estimates()->latest('id')->lockForUpdate()->first();
        if (in_array($project->status,['completed','cancelled'],true) || $latest?->id !== $id ||
            $latest->user_id !== $project->user_id || !$latest->canRevise()) {
            throw ValidationException::withMessages(['decision'=>'Only the latest eligible estimate on a non-cancelled project can be reopened or revised.']);
        }
        return $latest;
    }

    public function reconsider(int $customer, int $id, int $expected = 1): ?int
    {
        return DB::transaction(function () use ($customer, $id, $expected) {
            User::whereKey($customer)->lockForUpdate()->firstOrFail();
            $original = Estimate::where('user_id', $customer)->findOrFail($id);
            $project = $original->project_id ? Project::where('user_id', $customer)->lockForUpdate()->findOrFail($original->project_id) : null;
            $estimate = $this->latestRevisable($project, $id, $customer);
            $estimate->assertVersion($expected);
            if ($estimate->status !== 'declined') {
                throw ValidationException::withMessages(['decision'=>'Only declined estimates can be reopened.']);
            }
            $history = $estimate->declines ?: [['at'=>$estimate->decided_at, 'reason'=>null]];
            $history[array_key_last($history)]['reopened_at'] = now()->toDateTimeString();
            $estimate->declines = $history;
            $estimate->status = 'pending';
            $estimate->decided_at = null;
            $estimate->save();
            $estimate->recordDecision();
            $this->advanceInquiry($estimate, 'estimate_sent');
            event(new WorkChanged('estimate_reopened', $customer, $id));

            return $project?->id;
        });
    }

    public function decide(int $customer, int $id, string $decision, ?string $reason = null, int $expected = 1): void
    {
        DB::transaction(function () use ($customer, $id, $decision, $reason, $expected) {
            $estimate = Estimate::where('user_id', $customer)->lockForUpdate()->findOrFail($id);
            $estimate->assertVersion($expected);
            if (($estimate->status === $decision && ($decision !== 'needs_revision' || $estimate->change_request === $reason)) || ($decision === 'accepted' && $estimate->status === 'converted')) {
                return;
            }
            if ($estimate->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'This estimate already has a decision.']);
            }
            if (in_array($decision, ['accepted','needs_revision'], true) && $estimate->project_id && in_array($estimate->project()->lockForUpdate()->firstOrFail()->status,['completed','cancelled'],true)) {
                throw ValidationException::withMessages(['decision' => 'This project is closed.']);
            }
            if ($decision === 'accepted') {
                DB::table('estimate_drafts')->where('estimate_id',$estimate->id)->update([
                    'archived_at'=>now(),'estimate_id'=>null,'pending_version'=>null,
                ]);
            }
            if ($decision === 'declined') {
                $estimate->declines = [...($estimate->declines ?? []), ['at'=>now()->toDateTimeString(), 'reason'=>$reason]];
            }
            if ($decision === 'needs_revision') $estimate->change_request = $reason;
            $estimate->status = $decision;
            $estimate->decided_at = now();
            $estimate->save();
            $estimate->recordDecision();
            if (in_array($decision, ['declined','needs_revision'], true)) {
                $this->advanceInquiry($estimate, 'estimating');
            }

            event(new WorkChanged('estimate_'.$decision, $customer, $id));
        });
    }

    public function convert(Estimate $estimate, array $data): Project
    {
        return DB::transaction(function () use ($estimate, $data) {
            $customer = User::where('is_active', true)->where('is_admin', false)->lockForUpdate()->findOrFail($estimate->user_id);
            $offer = Estimate::where('user_id', $customer->id)->lockForUpdate()->findOrFail($estimate->id);
            if ($offer->status !== 'accepted' || ($offer->project_id && $offer->project_id != ($data['project_id'] ?? null))) {
                throw ValidationException::withMessages(['estimate'=>'Check the estimate status and linked project before converting.']);
            }
            $inquiry = $offer->inquiry_id ? DB::table('inquiries')->where('id', $offer->inquiry_id)
                ->where('user_id', $customer->id)->lockForUpdate()->first() : null;
            if ($offer->inquiry_id && (!$inquiry || ($inquiry->project_id && $inquiry->project_id != ($data['project_id'] ?? null)))) {
                throw ValidationException::withMessages(['project_id'=>'Resolve the conflicting inquiry link before converting.']);
            }
            if (isset($data['project_id'])) {
                $project = $customer->projects()->whereNotIn('status', ['completed','cancelled'])
                    ->lockForUpdate()->find($data['project_id']);
                if (!$project) {
                    throw ValidationException::withMessages(['project_id'=>'Select an open project for this customer.']);
                }
            } else {
                $project = $customer->projects()->make(['title'=>$data['title']]);
                $project->description = $data['description'] ?? null;
                $project->save();
            }
            $offer->status = 'converted';
            $offer->project_id = $project->id;
            $offer->save();
            $accepted = $offer->activeVersion();
            DB::table('project_estimate_baselines')->insert([
                'project_id'=>$project->id, 'estimate_id'=>$offer->id, 'estimate_version_id'=>$accepted->id,
                'snapshot'=>json_encode($accepted->snapshot, JSON_THROW_ON_ERROR), 'created_at'=>now(),
            ]);
            $offer->forceFill($accepted->snapshot);
            EstimateTasks::copyMissing($offer);
            foreach ($offer->milestones ?? [] as $milestone) {
                DB::table('project_milestones')->insert($milestone + [
                    'project_id'=>$project->id,
                    'due_date'=>$project->start_date
                        ? \Carbon\CarbonImmutable::parse($project->start_date)->addDays($milestone['days_from_start'])->toDateString()
                        : null,
                    'created_at'=>now(), 'updated_at'=>now(),
                ]);
            }
            if ($inquiry) {
                DB::table('inquiries')->where('id', $inquiry->id)->update(['project_id'=>$project->id,'updated_at'=>now()]);
                InquiryHistory::append($inquiry->id, ['type'=>'activity','body'=>"Converted estimate #{$offer->id} into tasks on project #{$project->id}."]);
                $this->advanceInquiry($offer, 'converted');
            }
            return $project;
        }, 3);
    }

    private function advanceInquiry(Estimate $estimate, string $status): void
    {
        if (!$estimate->inquiry_id) return;
        $query = DB::table('inquiries')->where('id', $estimate->inquiry_id)->where('user_id', $estimate->user_id);
        $row = $query->lockForUpdate()->first();
        if (!$row || in_array($row->status, ['archived', 'spam', $status], true)) return;
        InquiryHistory::recordChanges($row->id, $row, ['status' => $status]);
        $query->update(['status' => $status, 'updated_at' => now()]);
    }

    public function updateProject(int $id, array $data): Project
    {
        return DB::transaction(function () use ($id, $data) {
            $project = Project::lockForUpdate()->findOrFail($id);
            $final = (bool) ($data['billing_final'] ?? false);
            unset($data['billing_final']);
            if ($this->replay(ProjectUpdate::class, $data + ['project_id' => $id])) {
                return $project;
            }
            if (in_array($data['status'], ['completed','cancelled'],true) &&
                $project->estimates()->where('status','accepted')->exists()) {
                throw ValidationException::withMessages(['status'=>'Convert the accepted estimate before closing the project.']);
            }
            if ($data['status'] === 'completed' && $project->status !== 'completed') {
                if ($project->payments()->whereNull('paid_at')->exists()) {
                    throw ValidationException::withMessages(['status'=>'Wait for all outstanding invoices to be paid.']);
                }
                if ($project->invoiceDrafts()->whereNull('payment_id')->whereNull('recorded_at')->whereNull('cancelled_at')->exists()) {
                    throw ValidationException::withMessages(['status'=>'Finish or cancel the remaining invoice drafts.']);
                }
                if (!$project->payments()->exists() && !$project->invoiceDrafts()->whereNotNull('recorded_at')->exists()) {
                    throw ValidationException::withMessages(['status'=>'First settle an invoice or record a no-charge invoice.']);
                }
                if (!$final && $project->remainingCents() > 0) {
                    throw ValidationException::withMessages(['billing_final'=>'Confirm that no further billing is planned for the remaining estimate.']);
                }
            }
            $project->updates()->create($data);
            $project->status = $data['status'];
            $project->save();
            event(new WorkChanged('project_updated', $project->user_id, $id));

            return $project;
        });
    }

    public function requestPayment(int $id, array $data): Project
    {
        $credit = InvoiceCredit::parse($data);
        unset($data['credit_amount'], $data['credit_label']);
        if ($credit['credit_cents'] && empty($data['lines'])) {
            throw ValidationException::withMessages(['credit_amount'=>'Add a service before applying a credit.']);
        }
        $data = $this->withCents($data + $credit);
        $data += InvoiceCredit::totals($data['lines'] ?? [], $data['amount_cents'], $data['credit_cents']);
        $tax = preg_match('/^0+([.]0{1,2})?$/D', $data['tax_amount']) ? 0 : Usd::cents($data['tax_amount']);
        if (($tax > 0) !== in_array($data['tax_treatment'], ['taxable', 'mixed'], true) || $tax > $data['amount_cents']) {
            throw ValidationException::withMessages(['tax_amount' => 'Check the tax amount against the subtotal and treatment.']);
        }
        unset($data['tax_amount']);
        $data['tax_cents'] = $tax;
        $data['amount_cents'] += $tax;
        if (empty($data['invoice_url'])) {
            $stripe = app(StripeSandbox::class);
            abort_unless($stripe->enabled(), 422);
            unset($data['invoice_url']);
            // Validate before Stripe, then recheck under lock after the network calls.
            $snapshot = $this->commitPayment($id, $data);
            if ($snapshot instanceof Project) return $snapshot;
            try {
                $hosted = $stripe->hosted($snapshot, $data['request_id'], $tax);
                $data['invoice_url'] = $hosted['url'];
                $data['stripe_invoice_id'] = $hosted['id'];
            } catch (\RuntimeException|\Illuminate\Http\Client\ConnectionException $error) {
                throw ValidationException::withMessages(['invoice_url'=>'Stripe could not verify the test invoice. No payment request was published.']);
            }
        }
        $data['invoice_key'] = hash('sha256', parse_url($data['invoice_url'], PHP_URL_PATH));
        return $this->commitPayment($id, $data);
    }

    private function commitPayment(int $id, array $data): Project|\App\Models\InvoiceDraft
    {
        return DB::transaction(function () use ($id, $data) {
            $project = Project::lockForUpdate()->findOrFail($id);
            $data['estimate_id'] = $data['estimate_id'] ?? null;
            $draftId = $data['draft_id'] ?? null;
            $version = $data['draft_version'] ?? null;
            unset($data['draft_id'], $data['draft_version']);
            $draft = $draftId ? \App\Models\InvoiceDraft::where('project_id',$id)->lockForUpdate()->find($draftId) : null;
            if ($draftId && (!$draft || $draft->cancelled_at || $draft->estimate_id != $data['estimate_id'] || $draft->recorded_at || $draft->credit_cents != $data['credit_cents']
                || $draft->credit_label !== $data['credit_label'] || $draft->version !== (int)$version || $draft->label !== $data['label']
                || ServiceLines::inputs($draft->lines) !== $data['lines'])) {
                throw ValidationException::withMessages(['draft_id'=>'Reopen the current draft and review its items before sending.']);
            }
            if ($previous = $this->replay(Payment::class, $data + ['project_id' => $id])) {
                if ($draft && $draft->payment_id != $previous->id) {
                    throw ValidationException::withMessages(['request_id'=>'This request belongs to another invoice.']);
                }
                return $project;
            }
            if (isset($data['invoice_key']) && Payment::where('invoice_key', $data['invoice_key'])->exists()) {
                throw ValidationException::withMessages(['invoice_url' => 'That invoice is already recorded.']);
            }
            if (in_array($project->status, ['completed','cancelled'], true)) {
                throw ValidationException::withMessages(['amount' => 'Reopen the project before invoicing.']);
            }
            if (!User::whereKey($project->user_id)->where('is_active',true)->exists()) {
                throw ValidationException::withMessages(['amount'=>'This customer is inactive.']);
            }
            // Reserve the full amount of all invoices, including those still unpaid.
            $remaining = $project->remainingCents();
            if ($data['amount_cents'] - $data['tax_cents'] > $remaining) {
                throw ValidationException::withMessages(['amount' => 'This invoice exceeds the unbilled project balance.']);
            }
            $data['lines'] = ServiceLines::snapshot($data['lines'], $project);
            $project->checkInvoiceEstimate($data['estimate_id'], $data['amount_cents'] - $data['tax_cents'], $data['lines'] ?? []);
            if ($draft && ($draft->payment_id || $draft->lines != $data['lines'])) {
                throw ValidationException::withMessages(['draft_id'=>'This draft was invoiced or its services changed. Review again.']);
            }
            if (!isset($data['invoice_url'])) {
                return new \App\Models\InvoiceDraft([
                    'amount_cents'=>$data['amount_cents'] - $data['tax_cents'],
                    'lines'=>$data['lines'] ?: [['subtotal_cents'=>$data['amount_cents'] - $data['tax_cents']]],
                    'credit_cents'=>$data['credit_cents'], 'warranty_cents'=>$data['warranty_cents'],
                ]);
            }
            $payment = $project->payments()->create($data);
            $draft?->forceFill(['payment_id'=>$payment->id])->save();
            event(new WorkChanged('payment_requested', $project->user_id, $payment->id));

            return $project;
        });
    }

    public function markPaid(int $id): Project
    {
        return DB::transaction(function () use ($id) {
            $payment = Payment::lockForUpdate()->findOrFail($id);
            if ($payment->paid_at === null) {
                $payment->paid_at = now();
                $payment->save();
                event(new WorkChanged('payment_paid', $payment->project->user_id, $id));
            }

            return $payment->project;
        });
    }

    private function withCents(array $data): array
    {
        try {
            $data['amount_cents'] = Usd::cents($data['amount']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }
        $data['lines'] = ServiceLines::validateSubtotal($data['lines'] ?? [], $data['amount_cents'] + ($data['credit_cents'] ?? 0));
        unset($data['amount']);

        return $data;
    }

    /** Repeat requests may only reuse a key for the same resource and payload. */
    private function replay(string $model, array $attributes): ?Model
    {
        if (! isset($attributes['request_id'])) {
            return null;
        }
        $record = $model::where('request_id', $attributes['request_id'])->first();
        if ($record) {
            foreach ($attributes as $field => $value) {
                $changed = match ($field) {
                    'milestones'=>($record->milestones ?? []) != ($value ?? []),
                    'lines'=>ServiceLines::inputs($record->lines ?? []) !== ($value ?? []),
                    default=>(string) $record->$field !== (string) $value,
                };
                if ($changed) {
                    throw ValidationException::withMessages(['request_id' => 'This submission has changed. Reload and try again.']);
                }
            }
        }

        return $record;
    }
}
