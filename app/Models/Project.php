<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    public const STATUSES = ['pending', 'in_progress', 'on_hold', 'in_review', 'completed', 'cancelled'];

    protected $fillable = ['user_id', 'title', 'request_id'];

    protected $casts = ['admin_notes' => 'encrypted'];

    protected $hidden = ['admin_notes', 'request_id'];

    public static function ledger(): \Illuminate\Database\Query\Builder
    {
        $approved = \Illuminate\Support\Facades\DB::table('estimates')->where('status', 'accepted')
            ->selectRaw('project_id, SUM(amount_cents) AS budget, MAX(due_date) AS due_date')->groupBy('project_id');

        return \Illuminate\Support\Facades\DB::table('projects as p')
            ->leftJoinSub($approved, 'approved', 'approved.project_id', '=', 'p.id');
    }

    public function customer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function invoiceDrafts(): HasMany
    {
        return $this->hasMany(InvoiceDraft::class);
    }

    public function estimates(): HasMany
    {
        return $this->hasMany(Estimate::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ProjectUpdate::class)->orderByDesc('id');
    }

    public function checkInvoiceEstimate(?int $estimateId, int $subtotal): void
    {
        if ($estimateId === null) return;
        $estimate = $this->estimates()->where('status', 'accepted')->find($estimateId);
        $issued = $this->payments()->where('estimate_id', $estimateId)
            ->sum(\Illuminate\Support\Facades\DB::raw('amount_cents - COALESCE(tax_cents, 0)'));
        if (!$estimate || $subtotal > $estimate->amount_cents - $issued) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'estimate_id' => 'Choose an approved estimate on this project with enough unbilled value.',
            ]);
        }
    }

    public function remainingCents(): int
    {
        return $this->estimates()->where('status', 'accepted')->sum('amount_cents') - $this->payments()
            ->sum(\Illuminate\Support\Facades\DB::raw('amount_cents - COALESCE(tax_cents, 0)'));
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
