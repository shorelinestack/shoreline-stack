<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InquiryController extends Controller
{
    public function show(int $id): Response
    {
        $inquiry = DB::table('inquiries')->find($id);
        abort_unless($inquiry, 404);

        return Inertia::render('Inquiry', [
            'inquiry' => $inquiry,
            'employees' => User::where('is_admin', true)->where('is_active', true)->orderBy('name')->get(['id','name']),
            'estimateId' => DB::table('estimates')->where('inquiry_id', $id)->where('project_id', $inquiry->project_id)
                ->where('user_id', $inquiry->user_id)->where('status','pending')->latest('id')->value('id'),
            'linkedProject' => $inquiry->project_id ? DB::table('projects')->where('id',$inquiry->project_id)->where('user_id',$inquiry->user_id)->first(['id', 'title', 'status', 'start_date']) : null,
            'hasEstimate' => DB::table('estimates')->where('inquiry_id', $id)->whereIn('status', ['pending','accepted'])->exists(),
            'accounts' => User::where('is_admin', false)->with('organization:id,owner_id,name')
                ->orderBy('name')->get(['id', 'name', 'email', 'is_active']),
            'history' => DB::table('inquiry_history as h')->leftJoin('users as u', 'u.id', '=', 'h.author_id')
                ->where('h.inquiry_id', $id)
                ->whereNot(fn ($q) => $q->where('h.type', 'activity')->where('h.body', 'Internal note deleted.'))
                ->orderByDesc('h.id')
                ->get(['h.id', 'h.type', 'h.subject', 'h.body', 'h.delivery', 'h.recipient', 'u.name as author', 'h.created_at']),
            'statuses' => AdminController::STATUSES,
            'simulatedMail' => $this->simulate(),
            'mailpit' => config('mail.default') === 'mailpit',
            'notice' => session('admin_notice'),
        ]);
    }

    private function lockedInquiry(int $id): object
    {
        $inquiry = DB::table('inquiries')->lockForUpdate()->find($id);
        abort_unless($inquiry, 404);

        return $inquiry;
    }

    public function customer(int $id): RedirectResponse
    {
        DB::transaction(function () use ($id) {
            $inquiry = $this->lockedInquiry($id);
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
        });

        return redirect("/admin/inquiries/$id")->with('admin_notice',
            'Customer created and linked. No email sent. They can use Forgot password to set a password.');
    }

    public function note(Request $request, int $id): RedirectResponse
    {
        $this->reserve($request, $id, 'note');

        return redirect("/admin/inquiries/$id")->with('admin_notice', 'Private note saved.');
    }

    public function deleteNote(int $id, string $note): RedirectResponse
    {
        DB::transaction(function () use ($id, $note) {
            $inquiry = $this->lockedInquiry($id);
            $changes = ['updated_at' => now()];
            $audit = ['type' => 'activity', 'body' => 'Internal note deleted.'];
            if ($note === 'original') {
                abort_if($inquiry->admin_notes === null, 404);
                $changes['admin_notes'] = null;
            } else {
                $query = DB::table('inquiry_history')->where('inquiry_id', $id)
                    ->where('type', 'note')->where('id', $note);
                $entry = (clone $query)->lockForUpdate()->first();
                abort_unless($entry, 404);
                $query->delete();
                // Keep the request ID reserved so a retried submission cannot restore deleted text.
                $audit['request_id'] = $entry->request_id;
            }
            DB::table('inquiries')->where('id', $id)->update($changes);
            \App\Services\InquiryHistory::append($id, $audit);
        });

        return redirect("/admin/inquiries/$id")->with('admin_notice', 'Internal note deleted.');
    }

    // Reserve a single entry before contacting the mail transport. A retry must never resend it.
    private function reserve(Request $request, int $id, string $type): array
    {
        $rules = ['request_id' => 'required|uuid', 'body' => 'required|string|max:10000'];
        if ($type === 'reply') {
            $rules['subject'] = ['required', 'string', 'max:200', 'not_regex:/[\r\n]/'];
        }
        $fields = $request->validate($rules);
        $fields['request_id'] = strtolower($fields['request_id']);

        return DB::transaction(function () use ($id, $type, $fields) {
            $inquiry = $this->lockedInquiry($id);
            $existing = DB::table('inquiry_history')->where('inquiry_id', $id)
                ->where('request_id', $fields['request_id'])->first();
            if ($existing) {
                if ($existing->type !== $type || $existing->author_id !== auth()->id()
                    || $existing->body !== $fields['body'] || $existing->subject !== ($fields['subject'] ?? null)) {
                    throw ValidationException::withMessages(['body' => 'This submission changed. Reload before saving.']);
                }

                return [null, $existing];
            }
            $entry = $fields + ['type' => $type];
            if ($type === 'reply') {
                $entry += ['recipient' => $inquiry->email, 'delivery' => 'pending'];
            }
            DB::table('inquiries')->where('id', $id)->update(['updated_at' => now()]);

            return [\App\Services\InquiryHistory::append($id, $entry), (object) $entry];
        });
    }

    private function simulate(): bool
    {
        // The default failover includes a log fallback, which cannot prove submission.
        return !app()->environment('production')
            || in_array(config('mail.mailers.'.config('mail.default').'.transport'), ['log', 'array', 'failover', null], true);
    }

    public function reply(Request $request, int $id): RedirectResponse
    {
        [$historyId, $entry] = $this->reserve($request, $id, 'reply');
        if (!$historyId) {
            return redirect("/admin/inquiries/$id")->with('admin_notice', 'Reply already recorded. Check its status in the history.');
        }

        $simulate = $this->simulate();
        try {
            $sent = Mail::mailer($simulate && config('mail.default') !== 'mailpit' ? 'array' : config('mail.default'))->raw($entry->body,
                fn (Message $mail) => $mail->to($entry->recipient)->subject($entry->subject));
            $delivery = $sent ? ($simulate ? 'simulated' : 'submitted') : 'failed';
        } catch (\Throwable $error) {
            Log::error('Inquiry reply failed', ['history_id' => $historyId, 'exception_type' => $error::class]);
            $delivery = 'failed';
        }
        DB::table('inquiry_history')->where('id', $historyId)->update(['delivery' => $delivery]);

        return redirect("/admin/inquiries/$id")->with('admin_notice', match ($delivery) {
            'simulated' => config('mail.default') === 'mailpit' ? 'Reply captured in Mailpit. No external email sent.' : 'Reply simulated. No email was sent.',
            'submitted' => 'Reply submitted to the mail provider.',
            'failed' => 'Email submission failed. The reply is saved in the history.',
        });
    }
}
