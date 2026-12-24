<?php

namespace App\Jobs;

use App\Models\LiveStream;
use App\Services\CameraDetailsSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncCameraDetailsJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;        // nvr sync is idempotent per-run, retry via next schedule tick not laravel retry
    public int $timeout = 40;     // must exceed worst-case rtsp+mtx probe chain, kill before job overlaps next dispatch
    public int $uniqueFor = 110;  // < 2min schedule interval: if still queued/running, next dispatch for same nvr is dropped

    public function __construct(protected int $liveStreamId)
    {
    }

    public function uniqueId(): string
    {
        return (string) $this->liveStreamId;
    }

    public function handle(CameraDetailsSyncService $svc): void
    {
        $nvr = LiveStream::find($this->liveStreamId);
        if (!$nvr) {
            Log::warning("SyncCameraDetailsJob: live_stream_id={$this->liveStreamId} not found, skip");
            return;
        }

        $result = $svc->syncOne($nvr);

        if ($result['status'] === 'error') {
            Log::warning("SyncCameraDetailsJob nvr={$nvr->id} ({$nvr->wh_name}) error: {$result['reason']}");
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error("SyncCameraDetailsJob nvr={$this->liveStreamId} failed: {$e->getMessage()}");
    }
}
