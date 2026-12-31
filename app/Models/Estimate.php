<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Estimate extends Model
{
    protected $casts = ['lines' => 'array', 'declines' => 'array'];

    protected $fillable = ['revision_of', 'project_id', 'lines', 'request_id', 'user_id', 'inquiry_id', 'title', 'scope', 'terms', 'due_date', 'amount_cents'];

    protected $hidden = ['request_id'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
