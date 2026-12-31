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
        'max_online_cameras'  => 'integer',
        'max_offline_cameras' => 'integer',
        'max_total_cameras'   => 'integer',
        'max_online_at'       => 'datetime',
    ];

    /**
     * online/offline/total hold the latest sync; the max_* columns hold the reading
     * from the moment the most cameras were online that day. Done here so every
     * sync that writes this table keeps the peak.
     */
    protected static function booted(): void
    {
        static::saving(function (self $snapshot) {
            $online = (int) $snapshot->online_cameras;

            // On a tie the first time the peak was reached is kept.
            if ($snapshot->max_online_cameras !== null && $online <= $snapshot->max_online_cameras) {
                return;
            }

            $snapshot->max_online_cameras  = $online;
            $snapshot->max_offline_cameras = (int) $snapshot->offline_cameras;
            $snapshot->max_total_cameras   = (int) $snapshot->total_cameras;
            $snapshot->max_online_at       = $online > 0 ? now() : null;
        });
    }

    public function liveStream()
    {
        return $this->belongsTo(LiveStream::class);
    }
}
