<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LiveStream extends Model
{
    use HasFactory;
    protected $guarded = [];

    public function latestSnapshot()
    {
        return $this->hasOne(LiveStreamDailySnapshot::class, 'live_stream_id')->latestOfMany('snapshot_date');
    }
}
