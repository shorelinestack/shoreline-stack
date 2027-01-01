<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EstimateVersion extends Model
{
    public $timestamps = false;
    protected $casts = ['milestones'=>'array','declines'=>'array','version'=>'integer'];
    protected $hidden = ['request_id','legacy_id'];
    protected $guarded = ['id'];
    protected $appends = ['snapshot'];
    protected $visible = ['version','status','declines','decided_at','change_request','sent_at','restored_from','snapshot'];

    protected $with = ['discounts'];

    public function discounts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EstimateVersionDiscount::class)->orderBy('id');
    }

    public function items(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EstimateVersionItem::class)->orderBy('position');
    }

    public function getSnapshotAttribute(): array
    {
        $lines = $this->items->toArray();
        $positions = $this->items->pluck('position','id');
        foreach ($this->discounts as $discount) {
            $item = $discount->estimate_version_item_id;
            $lines[$item ? $positions[$item] : 0]['discounts'][] = [
                'scope'=>$item ? 'item' : 'document',
            ] + $discount->toArray();
        }
        return $this->only(['title','scope','terms','requirements','blockers','estimated_start','milestones','due_date','amount_cents']) + ['lines'=>$lines];
    }
}
