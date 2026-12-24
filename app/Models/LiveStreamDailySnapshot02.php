<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LiveStreamDailySnapshot02 extends Model
{
    protected $table = 'live_stream_daily_snapshots_02';

    protected $fillable = [
        'live_stream_id',
        'snapshot_date',
        'total_cameras',
        'online_cameras',
        'offline_cameras',
    ];

    protected $casts = [
        'snapshot_date'   => 'date',
        'total_cameras'   => 'integer',
        'online_cameras'  => 'integer',
        'offline_cameras' => 'integer',
    ];

    public function liveStream()
    {
        return $this->belongsTo(LiveStream::class);
    }
}
