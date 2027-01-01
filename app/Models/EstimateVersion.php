<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EstimateVersion extends Model
{
    public $timestamps = false;
    protected $casts = ['declines'=>'array','version'=>'integer'];
    protected $hidden = ['request_id','legacy_id'];
    protected $guarded = ['id'];
    protected $appends = ['snapshot'];
    protected $visible = ['version','status','declines','decided_at','change_request','sent_at','restored_from','snapshot'];

    public function items(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EstimateVersionItem::class)->orderBy('position');
    }

    public function getSnapshotAttribute(): array
    {
        return $this->only(['title','scope','terms','due_date','amount_cents']) + ['lines'=>$this->items->toArray()];
    }
}
