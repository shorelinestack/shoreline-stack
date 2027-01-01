<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EstimateVersionItem extends Model
{
    public $timestamps = false;
    protected $guarded = ['id','estimate_version_id'];
    protected $hidden = ['id','estimate_version_id','position'];
    protected $casts = ['quantity'=>'float','warranty'=>'boolean'];
}
