<?php
// app/Http/Controllers/CameraStatsController.php
namespace App\Http\Controllers;

use App\Models\LiveStream;
use App\Models\LiveStreamDailySnapshot;
use App\Models\LiveStreamDailySnapshot02;
use App\Services\NvrServiceFactory;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class CameraStatsController extends Controller
{
    public function __construct(protected NvrServiceFactory $factory) {}

    // Aggregated stats from DB — fast, no NVR API call
    public function stats()
    {
        return response()->json([

            'totals' => LiveStream::whereNotNull('nvr_dvr')
                ->selectRaw("
                    COUNT(id)            as nvr_count,
                    SUM(total_cameras)   as total,
                    SUM(online_cameras)  as online,
                    SUM(offline_cameras) as offline
                ")->first(),

            'by_nvr_dvr' => LiveStream::whereNotNull('nvr_dvr')
                ->selectRaw("
                    nvr_dvr,
                    COUNT(id)            as nvr_count,
                    SUM(total_cameras)   as total,
                    SUM(online_cameras)  as online,
                    SUM(offline_cameras) as offline
                ")->groupBy('nvr_dvr')->get(),

            'by_region' => LiveStream::whereNotNull('nvr_dvr')
                ->selectRaw("
                    ro_name,
                    COUNT(id)            as nvr_count,
                    SUM(total_cameras)   as total,
                    SUM(online_cameras)  as online,
                    SUM(offline_cameras) as offline
                ")->groupBy('ro_name')->orderBy('ro_name')->get(),

            'by_warehouse' => LiveStream::whereNotNull('nvr_dvr')
                ->selectRaw("
                    ro_name, wh_name, nvr_dvr, static_ip,
                    total_cameras, online_cameras, offline_cameras, last_synced_at
                ")->orderBy('ro_name')->orderBy('wh_name')->get(),

            'alerts' => LiveStream::where('offline_cameras', '>', 0)
                ->select('ro_name', 'wh_name', 'nvr_dvr', 'static_ip', 'online_cameras', 'offline_cameras', 'last_synced_at')
                ->orderByDesc('offline_cameras')
                ->get(),
        ]);
    }

    // Live per-camera detail — calls NVR API directly + updates DB
    public function nvrCameras(LiveStream $nvr)
    {
        $result = $this->factory->getStatus($nvr);

        // Update DB with fresh data
        if (!isset($result['error'])) {
            $nvr->update([
                'total_cameras'   => $result['total'],
                'online_cameras'  => $result['online'],
                'offline_cameras' => $result['offline'],
                'last_synced_at'  => now(),
            ]);

            // Save daily snapshot
            $this->saveSnapshot($nvr, $result);
            $this->saveCurrentSnapshot($nvr, $result);
        }

        return response()->json([
            'nvr'        => $nvr->wh_name,
            'region'     => $nvr->ro_name,
            'nvr_dvr'    => $nvr->nvr_dvr,
            'ip'         => $nvr->static_ip,
            'summary'    => [
                'total'   => $result['total'],
                'online'  => $result['online'],
                'offline' => $result['offline'],
            ],
            'cameras'    => $result['cameras'],
            'fetched_at' => now(),
            'error'      => $result['error'] ?? null,
        ]);
    }

    // Save snapshot — upsert so safe to call multiple times per day
    /* private function saveSnapshot(LiveStream $nvr, array $result): void
    {
        try {
            LiveStreamDailySnapshot::upsert(
                [
                    [
                        'live_stream_id'  => $nvr->id,
                        'snapshot_date'   => Carbon::today()->toDateString(),
                        'total_cameras'   => (int) ($result['total']   ?? 0),
                        'online_cameras'  => (int) ($result['online']  ?? 0),
                        'offline_cameras' => (int) ($result['offline'] ?? 0),
                        'created_at'      => now(),
                        'updated_at'      => now(),
                    ]
                ],
                // Unique keys — match on these
                ['live_stream_id', 'snapshot_date'],
                // Update these columns on duplicate
                ['total_cameras', 'online_cameras', 'offline_cameras', 'updated_at']
            );

            // Delete snapshots older than 30 days
            LiveStreamDailySnapshot::where('live_stream_id', $nvr->id)
                ->where('snapshot_date', '<', Carbon::today()->subDays(30)->toDateString())
                ->delete();

            Log::info("Snapshot saved [{$nvr->wh_name}] date=" . Carbon::today()->toDateString());

        } catch (\Exception $e) {
            Log::error("Snapshot save failed [{$nvr->wh_name}]: " . $e->getMessage());
        }
    } */
    private function saveSnapshot(LiveStream $nvr, array $result): void
    {
        try {
            $today          = Carbon::today()->toDateString();
            $newTotal       = (int) ($result['total']   ?? 0);
            $newOnline      = (int) ($result['online']  ?? 0);
            $newOffline     = (int) ($result['offline'] ?? 0);

            // Check if a snapshot already exists for today
            $existing = LiveStreamDailySnapshot::where('live_stream_id', $nvr->id)
                ->where('snapshot_date', $today)
                ->first();

            if ($existing) {
                // Only update if new online count is GREATER than what's already saved
                if ($newOnline > $existing->online_cameras) {
                    $existing->update([
                        'total_cameras'   => $newTotal,
                        'online_cameras'  => $newOnline,
                        'offline_cameras' => $newOffline,
                        'updated_at'      => now(),
                    ]);

                    Log::info(
                        "Snapshot UPDATED [{$nvr->wh_name}] date={$today} " .
                            "online: {$existing->getOriginal('online_cameras')} → {$newOnline}"
                    );
                } else {
                    Log::info(
                        "Snapshot SKIPPED [{$nvr->wh_name}] date={$today} " .
                            "existing online={$existing->online_cameras} >= new online={$newOnline}"
                    );
                }
            } else {
                // No record for today — insert fresh
                LiveStreamDailySnapshot::create([
                    'live_stream_id'  => $nvr->id,
                    'snapshot_date'   => $today,
                    'total_cameras'   => $newTotal,
                    'online_cameras'  => $newOnline,
                    'offline_cameras' => $newOffline,
                ]);

                Log::info(
                    "Snapshot CREATED [{$nvr->wh_name}] date={$today} " .
                        "online={$newOnline} offline={$newOffline}"
                );
            }

            // Cleanup: delete snapshots older than 30 days
            // LiveStreamDailySnapshot::where('live_stream_id', $nvr->id)
            //     ->where('snapshot_date', '<', Carbon::today()->subDays(30)->toDateString())
            //     ->delete();
        } catch (\Exception $e) {
            Log::error("Snapshot save failed [{$nvr->wh_name}]: " . $e->getMessage());
        }
    }

    /**
     * Store the latest values received from the NVR without peak comparison.
     */
    private function saveCurrentSnapshot(LiveStream $nvr, array $result): void
    {
        try {
            $today = Carbon::today()->toDateString();

            LiveStreamDailySnapshot02::updateOrCreate(
                [
                    'live_stream_id' => $nvr->id,
                    'snapshot_date'  => $today,
                ],
                [
                    'total_cameras'   => (int) ($result['total'] ?? 0),
                    'online_cameras'  => (int) ($result['online'] ?? 0),
                    'offline_cameras' => (int) ($result['offline'] ?? 0),
                ]
            );

            Log::info(
                "Current snapshot saved [{$nvr->wh_name}] date={$today} " .
                    "online={$result['online']} offline={$result['offline']}"
            );
        } catch (\Exception $e) {
            Log::error("Current snapshot save failed [{$nvr->wh_name}]: " . $e->getMessage());
        }
    }
}
