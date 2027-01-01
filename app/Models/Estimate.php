<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Estimate extends Model
{
    protected $casts = ['milestones'=>'array','lines' => 'array', 'declines' => 'array'];

    protected $fillable = ['requirements','blockers','estimated_start','milestones','project_id', 'lines', 'request_id', 'user_id', 'inquiry_id', 'title', 'scope', 'terms', 'due_date', 'amount_cents'];

    protected $hidden = ['request_id'];

    public function scopeWithPendingVersion($query)
    {
        return $query->addSelect(['pending_version'=>\Illuminate\Support\Facades\DB::table('estimate_drafts')
            ->select('pending_version')->whereColumn('estimate_id','estimates.id')]);
    }

    public function versions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EstimateVersion::class)->orderBy('version');
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $id = EstimateVersion::where('legacy_id', $value)->value('estimate_id') ?? $value;
        return parent::resolveRouteBinding($id, $field);
    }

    public function assertVersion(int $expected): void
    {
        if ((int)$this->current_version !== $expected) {
            throw \Illuminate\Validation\ValidationException::withMessages(['decision'=>'This estimate changed. Reload to review the latest version.']);
        }
    }

    public function captureVersion(?int $restored = null): EstimateVersion
    {
        $version = $this->versions()->create([
            'version'=>$this->current_version, 'request_id'=>$this->request_id,
            'sent_at'=>$this->current_version == 1 ? $this->created_at : now(),
            'restored_from'=>$restored, 'status'=>$this->status,
            'change_request'=>$this->change_request, 'declines'=>$this->declines,
            'decided_at'=>$this->decided_at,
            ...$this->only(['title','scope','terms','requirements','blockers','estimated_start','milestones','due_date','amount_cents']),
        ]);
        foreach ($this->lines ?? [] as $position=>$line) {
            $discounts = $line['discounts'] ?? [];
            unset($line['discounts']);
            $item = $version->items()->create(['position'=>$position] + $line);
            foreach ($discounts as $discount) {
                $discount['estimate_version_item_id'] = $discount['scope']==='item' ? $item->id : null;
                unset($discount['scope']);
                $version->discounts()->create($discount);
            }
        }
        return $version;
    }

    public function activeVersion(): EstimateVersion
    {
        return $this->versions()->where('version',$this->current_version)->first() ?? $this->captureVersion();
    }

    public function recordDecision(): void
    {
        $this->activeVersion()->update($this->only(['status','declines','decided_at','change_request']));
    }

    public function canRevise(): bool
    {
        if (!in_array($this->status, ['declined', 'needs_revision'], true)) return false;
        $later = self::where('user_id', $this->user_id)->where('id','>', $this->id);
        if ($this->project_id) {
            return !in_array($this->project->status,['completed','cancelled'],true) && !$later->where('project_id', $this->project_id)->exists();
        }
        return !$this->inquiry_id || !$later->where('inquiry_id',$this->inquiry_id)->exists();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
