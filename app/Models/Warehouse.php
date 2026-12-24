<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'region_id',
        'region_uuid',
        'name',
        'wh_slug',
    ];

    protected $casts = [
        'uuid' => 'integer',
        'region_id' => 'integer',
        'region_uuid' => 'integer',
    ];

    public function region()
    {
        return $this->belongsTo(Region::class, 'region_uuid', 'uuid');
    }

}
