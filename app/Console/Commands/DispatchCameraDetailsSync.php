<?php

namespace App\Console\Commands;

use App\Jobs\SyncCameraDetailsJob;
use App\Models\LiveStream;
use Illuminate\Console\Command;

class DispatchCameraDetailsSync extends Command
{
    protected $signature = 'app:dispatch-camera-details-sync {--wh= : filter by wh_name (partial match)}';
    protected $description = 'Dispatch SyncCameraDetailsJob for every live_stream onto the camera-sync queue';

    public function handle()
    {
        $query = LiveStream::query();
        if ($wh = $this->option('wh')) {
            $query->where('wh_name', 'like', "%{$wh}%");
        }

        $ids = $query->pluck('id');

        if ($ids->isEmpty()) {
            $this->error($this->option('wh') ? "no wh_name matching '{$this->option('wh')}'" : 'no live_streams rows');
            return 1;
        }

        foreach ($ids as $id) {
            SyncCameraDetailsJob::dispatch($id)->onQueue('camera-sync');
        }

        $this->info("dispatched {$ids->count()} jobs to camera-sync queue");
        return 0;
    }
}
