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
        $approved = \Illuminate\Support\Facades\DB::table('estimates')->where('status', 'converted')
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

    // Apply any invoice-wide credit to the last lines first. Tax never consumes estimate value.
    private static function allocations(?int $id, int $net, array $lines): array
    {
        if (!array_column($lines, 'estimate_id')) return $id ? [$id=>$net] : [];
        $amounts = [];
        foreach ($lines as $line) {
            $key = $line['estimate_id'] ?? null;
            if (!$key || ($id && $key !== $id)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['estimate_id'=>'Assign every service to its selected estimate.']);
            }
            $part = min($net, $line['subtotal_cents']);
            $amounts[$key] = ($amounts[$key] ?? 0) + $part;
            $net -= $part;
        }
        return $amounts;
    }

    public function checkInvoiceEstimate(?int $estimateId, int $subtotal, array $lines = []): void
    {
        $requested = self::allocations($estimateId, $subtotal, $lines);
        if (!$requested) return;
        $balances = $this->estimates()->where('status','converted')->whereIn('id',array_keys($requested))
            ->pluck('amount_cents','id')->all();
        foreach ($this->payments()->get(['estimate_id','amount_cents','tax_cents','lines']) as $payment) {
            foreach (self::allocations($payment->estimate_id, $payment->amount_cents - ($payment->tax_cents ?? 0), $payment->lines ?? []) as $key=>$amount) {
                if (isset($balances[$key])) $balances[$key] -= $amount;
            }
        }
        foreach ($requested as $key=>$amount) {
            if ($amount > ($balances[$key] ?? -1)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'estimate_id' => 'Choose an approved estimate on this project with enough unbilled value.',
                ]);
            }
        }
    }

    public function remainingCents(): int
    {
        return $this->estimates()->where('status', 'converted')->sum('amount_cents') - $this->payments()
            ->sum(\Illuminate\Support\Facades\DB::raw('amount_cents - COALESCE(tax_cents, 0)'));
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
