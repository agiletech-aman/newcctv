<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Carbon\Carbon;

class LiveStreamDailySnapshot extends Model
{
    use Prunable;

    protected $table = 'live_stream_daily_snapshots';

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

    /**
     * Auto-delete records older than 30 days.
     */
    public function prunable()
    {
        return static::where('snapshot_date', '<', Carbon::today()->subDays(30));
    }

    public function liveStream()
    {
        return $this->belongsTo(LiveStream::class);
    }
}
