<?php

namespace App\Services;

use App\Models\LiveStream;
use App\Models\LiveStreamDailySnapshot02;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class CombinedLiveStreamStatusService
{
    public function __construct(protected HddInfoService $hddInfoService)
    {
    }

    /**
     * Spawn 2 separate `php artisan` OS processes (rtsp probe + mediamtx probe),
     * run truly parallel, take higher online count, single DB write.
     * Also fetches HDD info (Hikvision ISAPI / Dahua-CP Plus config API) same cycle.
     */
    public function syncOnePublic(LiveStream $nvr): void
    {
        $total = (int) trim($nvr->channel);
        if ($total <= 0) return;

        $phpBinary = PHP_BINARY;
        $artisan   = base_path('artisan');

        $rtspProc = new Process([$phpBinary, $artisan, 'probe:rtsp-count', $nvr->id]);
        $mtxProc  = new Process([$phpBinary, $artisan, 'probe:mtx-count', $nvr->id]);

        $rtspProc->setTimeout(120);
        $mtxProc->setTimeout(120);

        $rtspProc->start();
        $mtxProc->start();

        $rtspProc->wait();
        $mtxProc->wait();

        $rtspOnline = $rtspProc->isSuccessful() ? (int) trim($rtspProc->getOutput()) : 0;
        $mtxOnline  = $mtxProc->isSuccessful() ? (int) trim($mtxProc->getOutput()) : 0;

        $online  = max($rtspOnline, $mtxOnline); // higher count wins
        $offline = max(0, $total - $online);

        // HDD fetch -- independent of probe outcome, best-effort, never blocks status write
        $hddInfo = $this->hddInfoService->fetch($nvr);

//        $updateData = [
//            'total_cameras'   => $total,
//            'online_cameras'  => $online,
//            'offline_cameras' => $offline,
//            'last_synced_at'  => now(),
//        ];
//        if ($hddInfo !== null) {
//            $updateData['hdd_info'] = $hddInfo;
//        }
//
//        $nvr->update($updateData);

        // total/online/offline_cameras ab CameraDetailsSyncService::updateLiveStreamCounts()
        // se derive hote hain (camera_details table se), yahan se nahi likhte.
        $updateData = [
            'last_synced_at'  => now(),
        ];
        if ($hddInfo !== null) {
            $updateData['hdd_info'] = $hddInfo;
        }
        $nvr->update($updateData);

        // Save today's actual/current status for Current Camera Status report.
        LiveStreamDailySnapshot02::updateOrCreate(
            [
                'live_stream_id' => $nvr->id,
                'snapshot_date'  => now()->toDateString(),
            ],
            [
                'total_cameras'   => $total,
                'online_cameras'  => $online,
                'offline_cameras' => $offline,
            ]
        );
    }
}
