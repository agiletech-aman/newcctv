<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CameraDetail extends Model
{
    use HasFactory;

    protected $fillable = [
        'live_stream_id',
        'channel_no',
        'camera_name',
        'device_ip',
        'model',
        'serial_no',
        'enabled',
        'online',
        'source',
        'raw_response',
        'last_synced_at',
        'camera_type',
         'camera_type_by',
         'online_by',
    ];

    protected $casts = [
        'enabled'        => 'boolean',
        'online'         => 'boolean',
        'raw_response'   => 'array',
        'last_synced_at' => 'datetime',
    ];

    public function liveStream(): BelongsTo
    {
        return $this->belongsTo(LiveStream::class);
    }
}
