<?php

namespace App\Console\Commands;

use App\Services\CameraDetailsSyncService;
use App\Services\RecordingService;
use App\Services\SyncProgress;
use Illuminate\Support\Facades\DB;
use App\Models\LiveStream;
use Illuminate\Console\Command;

class SyncCameraDetails extends Command
{
    protected $signature = 'app:sync-camera-details
        {--id= : sync single live_stream id}
        {--wh= : filter by wh_name partial match}
        {--no-recording : skip the recording (from/to + gaps) sync}
        {--recording-full : re-read the complete recording history instead of only new recording}
        {--recording-every=60 : minutes between recording syncs of the same NVR (0 = every run)}
        {--source=schedule : who started the run (schedule | manual), shown on the report page}';
    protected $description = 'Pull camera title/model/ip via NVR ISAPI or DVR config API, upsert into camera_details';

    /** Progress tracker of the current run (shown on the Recording Report page). */
    protected ?SyncProgress $progress = null;

    public function handle(CameraDetailsSyncService $svc, RecordingService $rec)
    {
        if ($id = $this->option('id')) {
            $nvr = LiveStream::find($id);
            if (!$nvr) {
                $this->error("no live_stream id={$id}");
                return 1;
            }
            $this->progress = SyncProgress::nvr($nvr->id);
            if ($this->option('source') === 'manual' && $this->progress->stopRequested()) {
                return 0; // stopped from the page before it started
            }
            if ($this->progress->isRunning()) {
                $this->warn("sync for id={$id} is already running");
                return 0;
            }
            $this->progress->start(1, $this->option('source'));
            $this->progress->nvrStarted(0, "{$nvr->wh_name} ({$nvr->ro_name})");
            try {
                $result = $svc->syncOne($nvr);
                $this->reportResult($nvr, $result);
                $this->syncRecording($rec, $nvr, $result);
                $this->progress->finish($this->progress->stopRequested() ? 'stopped' : 'finished');
            } catch (\Throwable $e) {
                $this->progress->finish('failed');
                throw $e;
            }
            return 0;
        }

        // Only one full run at a time: the scheduler and the "Resync" button share this guard.
        $this->progress = SyncProgress::all();
        if ($this->option('source') === 'manual' && $this->progress->stopRequested()) {
            return 0; // stopped from the page before it started
        }
        if ($this->progress->isRunning()) {
            $this->line('another app:sync-camera-details run is in progress — skipping');
            return 0;
        }

        $query = LiveStream::query();
        if ($wh = $this->option('wh')) {
            $query->where('wh_name', 'like', "%{$wh}%");
        }

        $streams = $query->get();
        if ($streams->isEmpty()) {
            $this->error('no live_streams rows matched');
            return 1;
        }

        $ok = 0; $skipped = 0; $errored = 0;
        $this->progress->start($streams->count(), $this->option('source'));

        try {
        foreach ($streams->values() as $index => $nvr) {
            $this->progress->nvrStarted($index, "{$nvr->wh_name} ({$nvr->ro_name})");
            $result = $svc->syncOne($nvr);
            $this->reportResult($nvr, $result);
            $this->syncRecording($rec, $nvr, $result);
            match ($result['status']) {
                'ok'      => $ok++,
                'skipped' => $skipped++,
                'error'   => $errored++,
            };

            if ($this->progress->stopRequested()) {
                $this->progress->finish('stopped');
                $this->warn("stopped by user after {$nvr->wh_name}");
                return 0;
            }
        }
        } catch (\Throwable $e) {
            $this->progress->finish('failed');
            throw $e;
        }
        $this->progress->finish();

        $this->info("done: {$ok} ok, {$skipped} skipped, {$errored} errored");
        return 0;
    }

    /** Recording from/to dates + gaps for every camera, stored in camera_details (rec_* columns). */
    protected function syncRecording(RecordingService $rec, LiveStream $nvr, array $result): void
    {
        if ($this->option('no-recording') || $result['status'] !== 'ok') {
            return;
        }
        if (!in_array(strtolower(trim($nvr->nvr_dvr ?? '')), ['nvr', 'dvr'], true)) {
            return;
        }

        $every = (int) $this->option('recording-every');
        if ($every > 0 && !$this->option('recording-full')) {
            $last = DB::table('camera_details')->where('live_stream_id', $nvr->id)->max('rec_checked_at');
            if ($last && now()->diffInMinutes($last, true) < $every) {
                return; // checked recently
            }
        }

        try {
            $started = microtime(true);
            $count   = $rec->syncNvr($nvr, (bool) $this->option('recording-full'),
                function (int $done, int $total) {
                    $this->progress?->camera($done, $total);
                    return !$this->progress?->stopRequested();
                });
            $this->line(sprintf('          recording -> %d cameras (%.0fs)', $count, microtime(true) - $started));
        } catch (\Throwable $e) {
            $this->line("<error>          recording failed</error> -> " . $e->getMessage());
        }
    }

    protected function reportResult(LiveStream $nvr, array $result): void
    {
        $label = "{$nvr->wh_name} ({$nvr->ro_name}) id={$nvr->id}";

        match ($result['status']) {
            'ok'      => $this->line("<info>[ok]</info>      {$label} -> {$result['channels']} channels"),
            'skipped' => $this->line("<comment>[skipped]</comment> {$label} -> {$result['reason']}"),
            'error'   => $this->line("<error>[error]</error>   {$label} -> {$result['reason']}"),
        };
    }
}
