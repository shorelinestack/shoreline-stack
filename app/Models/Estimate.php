<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Estimate extends Model
{
    protected $casts = ['lines' => 'array', 'declines' => 'array'];

    protected $fillable = ['revision_of', 'project_id', 'lines', 'request_id', 'user_id', 'inquiry_id', 'title', 'scope', 'terms', 'due_date', 'amount_cents'];

    protected $hidden = ['request_id'];

    public function canRevise(): bool
    {
        if (!in_array($this->status, ['declined', 'needs_revision'], true)) return false;
        $later = self::where('user_id', $this->user_id)->where('id','>', $this->id);
        if ($this->project_id) {
            return !in_array($this->project->status,['completed','cancelled'],true) && !$later->where('project_id', $this->project_id)->exists();
        }
        return !$later->where($this->inquiry_id ? ['inquiry_id'=>$this->inquiry_id] : ['revision_of'=>$this->id])->exists();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
