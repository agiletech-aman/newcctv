<?php

namespace App\Console\Commands;

use App\Services\SyncProgress;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncProgressStatus extends Command
{
    protected $signature   = 'app:sync-progress {--nvrs=10 : how many recently checked NVRs to list}';
    protected $description = 'Show recording sync progress: overall data collected and the current run';

    public function handle(): int
    {
        // 1. Overall: how much recording data has been collected (all runs together)
        $n = DB::table('camera_details')->selectRaw("
            COUNT(DISTINCT live_stream_id) nvr_total,
            COUNT(DISTINCT CASE WHEN rec_checked_at IS NOT NULL THEN live_stream_id END) nvr_done,
            COUNT(*) cam_total,
            SUM(rec_checked_at IS NOT NULL) cam_done,
            SUM(rec_status = 'ok') ok,
            SUM(rec_status = 'no_recording') no_rec,
            SUM(rec_status = 'error') err
        ")->first();

        $pct = fn($a, $b) => $b ? round($a / $b * 100, 1) : 0;

        // Same numbers as "Overall data collected" in the page's corner loader
        $this->info(sprintf('Overall data collected: %s%%', $pct($n->cam_done, $n->cam_total)));
        $this->line(sprintf('  NVRs %d / %d  ·  cameras %d / %d   (ok=%d  no_recording=%d  error=%d)',
            $n->nvr_done, $n->nvr_total, $n->cam_done, $n->cam_total, $n->ok, $n->no_rec, $n->err));

        // 2. Current run (same as the corner loader on the Recording Report page)
        $p = SyncProgress::all()->get();
        $this->newLine();
        // Same numbers as "This run" in the page's corner loader
        $this->info(sprintf('This run: %s%%', $p['percent'] ?? 0));
        if (empty($p['status'])) {
            $this->line('  no run recorded yet');
        } else {
            $this->line(sprintf('  Status  : %s%s', $p['status'], ($p['source'] ?? '') === 'manual' ? ' (manual)' : ' (cron)'));
            $this->line(sprintf('  Progress: NVR %d of %d  ·  camera %d/%d',
                min(($p['done'] ?? 0) + 1, $p['total'] ?? 0), $p['total'] ?? 0,
                $p['cam_done'] ?? 0, $p['cam_total'] ?? 0));
            $this->line('  Now     : ' . ($p['current'] ?? '-'));
            $this->line('  Started : ' . ($p['started_at'] ?? '-') . (isset($p['finished_at']) ? '   Finished: ' . $p['finished_at'] : ''));
        }

        // 3. Recently checked NVRs
        $limit = (int) $this->option('nvrs');
        if ($limit > 0) {
            $rows = DB::table('camera_details as c')
                ->join('live_streams as l', 'l.id', '=', 'c.live_stream_id')
                ->whereNotNull('c.rec_checked_at')
                ->groupBy('l.id', 'l.wh_name', 'l.ro_name')
                ->selectRaw("l.id, l.wh_name, l.ro_name, COUNT(*) cams,
                    SUM(c.rec_status = 'ok') ok, SUM(c.rec_status = 'no_recording') no_rec,
                    SUM(c.rec_status = 'error') err, MAX(c.rec_checked_at) t")
                ->orderByDesc('t')->limit($limit)->get();

            $this->newLine();
            $this->info("Last {$limit} NVRs checked");
            $this->table(['Checked', 'ID', 'Warehouse', 'Region', 'Cameras', 'OK', 'No rec', 'Error'],
                $rows->map(fn($r) => [$r->t, $r->id, $r->wh_name, $r->ro_name, $r->cams, $r->ok, $r->no_rec, $r->err])->all());
        }

        return self::SUCCESS;
    }
}
