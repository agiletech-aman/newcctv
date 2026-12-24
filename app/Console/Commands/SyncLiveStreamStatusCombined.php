<?php

namespace App\Console\Commands;

use App\Services\CombinedLiveStreamStatusService;
use App\Models\LiveStream;
use Illuminate\Console\Command;

class SyncLiveStreamStatusCombined extends Command
{
    protected $signature = 'app:sync-live-stream-status-combined {--wh= : filter by wh_name (partial match)}';
    protected $description = 'Sync online cameras via RTSP probe + MediaMTX in parallel, keep higher count';

    public function handle(CombinedLiveStreamStatusService $svc)
    {
        $whFilter = $this->option('wh');

        $query = LiveStream::query();
        if ($whFilter) {
            $query->where('wh_name', 'like', "%{$whFilter}%");
        }

        $streams = $query->get();

        if ($streams->isEmpty()) {
            $this->error($whFilter ? "no wh_name matching '{$whFilter}'" : 'no live_streams rows');
            return 1;
        }

        foreach ($streams as $nvr) {
            $svc->syncOnePublic($nvr);
            $this->line("{$nvr->wh_name} ({$nvr->ro_name}) -> synced (HDD + last_synced_at only)");
        }

        $this->info('done');
        return 0;
    }
}
