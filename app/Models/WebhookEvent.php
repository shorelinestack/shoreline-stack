<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookEvent extends Model
{
    protected $fillable = ['provider','environment','event_id','event_type','payload'];
    protected $hidden = ['payload'];
    protected $casts = ['payload'=>'encrypted','processed_at'=>'datetime'];

    public static function retention(): int
    {
        return max(1, (int) config('services.webhook_retention_days', 30));
    }

    public static function pruneProcessed(): int
    {
        return static::whereNotNull('processed_at')->where('processed_at','<',now()->subDays(static::retention()))->delete();
    }
}
