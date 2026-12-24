<?php

namespace App\Console\Commands;

use App\Services\MediaMtxStatusService;
use App\Models\LiveStream;
use Illuminate\Console\Command;

class SyncLiveStreamStatus extends Command
{
    protected $signature = 'app:sync-live-stream-status {--wh= : filter by wh_name (partial match)}';
    protected $description = 'Sync live camera online/offline status via MediaMTX';

    public function handle(MediaMtxStatusService $svc)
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
            $this->line("{$nvr->wh_name} ({$nvr->ro_name}) -> {$nvr->online_cameras}/{$nvr->total_cameras} online");
        }

        $this->info('done');
        return 0;
    }
}