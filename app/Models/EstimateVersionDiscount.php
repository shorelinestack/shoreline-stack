<?php

namespace App\Models;

class EstimateVersionDiscount extends \Illuminate\Database\Eloquent\Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $hidden = ['id','estimate_version_id','estimate_version_item_id'];
}
