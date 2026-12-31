<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $casts = ['lines' => 'array'];

    protected $fillable = ['stripe_invoice_id', 'estimate_id','gross_cents','warranty_cents','credit_cents','credit_label','lines', 'request_id', 'label', 'tax_cents', 'tax_jurisdiction', 'tax_treatment', 'tax_basis', 'tax_reviewer_id', 'amount_cents', 'invoice_url', 'invoice_key'];

    protected $hidden = ['stripe_invoice_id', 'invoice_key', 'request_id', 'tax_basis', 'tax_reviewer_id'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
