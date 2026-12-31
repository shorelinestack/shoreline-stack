<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceDraft extends Model
{
    public function project(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    protected $fillable = ['estimate_id','gross_cents','warranty_cents','credit_cents','credit_label','project_id','request_id','label','lines','amount_cents','version','source'];
    protected $casts = ['lines'=>'array','amount_cents'=>'integer','version'=>'integer'];
    protected $hidden = ['request_id'];
}
