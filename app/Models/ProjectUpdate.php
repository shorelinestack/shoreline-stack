<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectUpdate extends Model
{
    protected $fillable = ['request_id', 'status', 'body'];

    protected $hidden = ['request_id'];
}
