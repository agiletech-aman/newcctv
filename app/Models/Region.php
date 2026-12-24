<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Region extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'name',
        'ro_slug',
    ];

    protected $casts = [
        'uuid' => 'integer',
    ];

    public function warehouses()
    {
        return $this->hasMany(Warehouse::class, 'region_uuid', 'uuid');
    }
}
