<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\LiveStream;
use App\Models\LiveStreamDailySnapshot;
use App\Models\LiveStreamDailySnapshot02;
use App\Services\NvrServiceFactory;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class SyncNvrStatus extends Command
{
    protected $signature   = 'nvr:sync {--wh=* : Filter by wh_name (repeatable)}';
    protected $description = 'Sync camera online/offline status from all NVRs (Hikvision + CP Plus)';

    public function handle(NvrServiceFactory $factory): void
    {
        $query = LiveStream::whereNotNull('static_ip')
            ->where('static_ip', '!=', '')
            ->whereNotNull('http_port')
            ->where('http_port', '!=', '')
            ->whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '');

        if ($wh = $this->option('wh')) {
            $query->whereIn('wh_name', $wh);
        }

        $nvrs = $query->get();

        if ($nvrs->isEmpty()) {
            $this->warn('No NVRs found. Ensure static_ip, http_port and nvr_dvr are set in live_streams (check --wh filter if used).');
            return;
        }

        $today = Carbon::today()->toDateString();

        $this->info("Found {$nvrs->count()} NVR(s) — starting sync [{$today}]...\n");
        $this->line(str_pad('NVR', 22) . str_pad('Type', 12) . str_pad('Region', 16) . str_pad('Total', 8) . str_pad('Online', 9) . str_pad('Offline', 9) . 'Snapshot');
        $this->line(str_repeat('─', 82));

        $grandTotal    = $grandOnline = $grandOffline = 0;
        $errors        = [];
        $snapshotSaved = 0;
        $snapshotFailed = 0;

        foreach ($nvrs as $nvr) {
            $result = $factory->getStatus($nvr);

            if (isset($result['error'])) {
                $errors[] = "{$nvr->wh_name}: {$result['error']}";
                $this->line(
                    "❌ " .
                        str_pad($nvr->wh_name, 20) .
                        str_pad(strtoupper($nvr->nvr_dvr ?? '?'), 12) .
                        "<fg=red>FAILED — {$result['error']}</>"
                );
                continue;
            }

            // Update live_streams table
            $nvr->update([
                'total_cameras'   => $result['total'],
                'online_cameras'  => $result['online'],
                'offline_cameras' => $result['offline'],
                'last_synced_at'  => now(),
            ]);

            $grandTotal   += $result['total'];
            $grandOnline  += $result['online'];
            $grandOffline += $result['offline'];

            // Save daily snapshot
            $snapStatus = $this->saveSnapshot($nvr, $result, $today);
            $this->saveCurrentSnapshot($nvr, $result, $today);
            $snapStatus ? $snapshotSaved++ : $snapshotFailed++;

            $icon         = $result['offline'] > 0 ? '⚠️  ' : '✅ ';
            $offlineColor = $result['offline'] > 0 ? 'red' : 'green';
            $snapIcon     = $snapStatus ? '<fg=green>✔ saved</>' : '<fg=red>✘ failed</>';

            $this->line(
                $icon .
                    str_pad($nvr->wh_name, 20) .
                    str_pad(strtoupper($nvr->nvr_dvr), 12) .
                    str_pad($nvr->ro_name, 16) .
                    str_pad($result['total'], 8) .
                    "<fg=green>" . str_pad($result['online'], 9) . "</>" .
                    "<fg={$offlineColor}>" . str_pad($result['offline'], 9) . "</>" .
                    $snapIcon
            );
        }

        // Footer
        $this->line(str_repeat('─', 82));
        $this->line(
            "   " . str_pad('TOTAL', 20) .
                str_pad('', 12) .
                str_pad('', 16) .
                str_pad($grandTotal, 8) .
                "<fg=green>" . str_pad($grandOnline, 9) . "</>" .
                "<fg=red>" . str_pad($grandOffline, 9) . "</>"
        );

        // Snapshot summary
        $this->newLine();
        $this->info("Snapshots: <fg=green>{$snapshotSaved} saved</> | <fg=red>{$snapshotFailed} failed</>");

        if (!empty($errors)) {
            $this->newLine();
            $this->warn('Errors encountered:');
            foreach ($errors as $err) {
                $this->line("  ❌ {$err}");
            }
        }

        $this->newLine();
        $this->info('Sync complete: ' . now()->format('Y-m-d H:i:s'));
    }

    /**
     * Save daily snapshot for this NVR
     * Upsert — safe to call multiple times per day (updates last sync values)
     * Auto-cleans snapshots older than 30 days
     */
    private function saveSnapshot(LiveStream $nvr, array $result, string $today): bool
    {
        try {
            $newTotal   = (int) ($result['total']   ?? 0);
            $newOnline  = (int) ($result['online']  ?? 0);
            $newOffline = (int) ($result['offline'] ?? 0);

            $existing = LiveStreamDailySnapshot::where('live_stream_id', $nvr->id)
                ->where('snapshot_date', $today)
                ->first();

            if ($existing) {
                // Retain the highest online count received during the day.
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

            // Cleanup: delete snapshots older than 30 days for this NVR
            LiveStreamDailySnapshot::where('live_stream_id', $nvr->id)
                ->where('snapshot_date', '<', Carbon::today()->subDays(30)->toDateString())
                ->delete();

            return true;
        } catch (\Exception $e) {
            Log::error("Snapshot save failed [{$nvr->wh_name}]: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Store the latest values received during the current sync.
     */
    private function saveCurrentSnapshot(LiveStream $nvr, array $result, string $today): bool
    {
        try {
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

            return true;
        } catch (\Exception $e) {
            Log::error("Current snapshot save failed [{$nvr->wh_name}]: " . $e->getMessage());
            return false;
        }
    }

}