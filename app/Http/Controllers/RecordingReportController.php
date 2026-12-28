<?php

namespace App\Http\Controllers;

use App\Models\LiveStream;
use App\Services\SyncProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * NVR-wise recording report: one row per NVR/DVR with the recording data
 * (from/to, days, gaps) that app:sync-camera-details stores in camera_details.
 */
class RecordingReportController extends Controller
{
    public function show(Request $request)
    {
        [$query, $filters] = $this->filteredQuery($request);

        // Totals for the summary cards (same filters, before pagination)
        $totals = (clone $query)->select(DB::raw('
            COUNT(*) nvrs,
            COALESCE(SUM(s.cams), 0) cams,
            COALESCE(SUM(s.checked), 0) checked,
            COALESCE(SUM(s.ok), 0) ok,
            COALESCE(SUM(s.no_rec), 0) no_rec,
            COALESCE(SUM(s.err), 0) err,
            COALESCE(SUM(s.gaps), 0) gaps
        '))->first();

        $nvrs = $query
            ->orderBy('l.ro_name')->orderBy('l.wh_name')->orderBy('l.id')
            ->paginate((int) ($filters['per_page'] ?? 50))
            ->withQueryString();

        $regions = DB::table('live_streams')->whereNotNull('ro_name')
            ->distinct()->orderBy('ro_name')->pluck('ro_name');

        return view('admin.reports.recording', compact('nvrs', 'regions', 'filters', 'totals'));
    }

    /** Excel export of the filtered report: NVR summary, camera details and gaps sheets. */
    public function export(Request $request)
    {
        // Large exports: PhpSpreadsheet builds the whole file in memory
        set_time_limit(600);
        ini_set('memory_limit', '1024M');

        [$query] = $this->filteredQuery($request);
        $nvrs = $query->orderBy('l.ro_name')->orderBy('l.wh_name')->orderBy('l.id')->get();

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\RecordingReportExport($nvrs),
            'recording-report-' . now()->format('d-m-Y-His') . '.xlsx'
        );
    }

    /**
     * NVR-wise query with the page filters applied (used by the page and the export).
     *
     * @return array{0: \Illuminate\Database\Query\Builder, 1: array}
     */
    private function filteredQuery(Request $request): array
    {
        $filters = $request->validate([
            'region'    => 'nullable|string|max:255',
            'warehouse' => 'nullable|string|max:255',
            'type'      => 'nullable|in:NVR,DVR',
            'status'    => 'nullable|in:ok,gaps,no_recording,error,pending',
            'min_days'  => 'nullable|integer|min:0',
            'max_days'  => 'nullable|integer|min:0',
            'per_page'  => 'nullable|in:10,25,50,100,200',
        ]);

        // Per-NVR summary of camera_details
        $summary = DB::table('camera_details')
            ->groupBy('live_stream_id')
            ->selectRaw("
                live_stream_id,
                COUNT(*)                                        AS cams,
                SUM(rec_checked_at IS NOT NULL)                 AS checked,
                SUM(rec_status = 'ok')                          AS ok,
                SUM(rec_status = 'no_recording')                AS no_rec,
                SUM(rec_status = 'error')                       AS err,
                MIN(CASE WHEN rec_status = 'ok' THEN rec_days END) AS min_days,
                MAX(CASE WHEN rec_status = 'ok' THEN rec_days END) AS max_days,
                MIN(rec_from)                                   AS oldest,
                MAX(rec_to)                                     AS latest,
                COALESCE(SUM(rec_gap_count), 0)                 AS gaps,
                COALESCE(SUM(rec_gap_minutes), 0)               AS gap_minutes,
                MAX(rec_checked_at)                             AS last_checked
            ");

        $query = DB::table('live_streams as l')
            ->leftJoinSub($summary, 's', 's.live_stream_id', '=', 'l.id')
            ->whereIn(DB::raw('UPPER(l.nvr_dvr)'), ['NVR', 'DVR'])
            ->select('l.id', 'l.ro_name', 'l.wh_name', 'l.nvr_dvr', 'l.static_ip', 'l.http_port', 'l.port', 's.*');

        $query
            ->when($filters['region'] ?? null, fn($q, $v) => $q->where('l.ro_name', $v))
            ->when($filters['warehouse'] ?? null, fn($q, $v) => $q->where('l.wh_name', 'like', "%{$v}%"))
            ->when($filters['type'] ?? null, fn($q, $v) => $q->where(DB::raw('UPPER(l.nvr_dvr)'), $v))
            ->when(isset($filters['min_days']), fn($q) => $q->where('s.min_days', '>=', (int) $filters['min_days']))
            ->when(isset($filters['max_days']), fn($q) => $q->where('s.min_days', '<=', (int) $filters['max_days']));

        match ($filters['status'] ?? null) {
            'ok'           => $query->where('s.ok', '>', 0)->where('s.err', 0)->where('s.gaps', 0),
            'gaps'         => $query->where('s.gaps', '>', 0),
            'no_recording' => $query->where('s.no_rec', '>', 0),
            'error'        => $query->where('s.err', '>', 0),
            'pending'      => $query->where(fn($q) => $q->whereNull('s.checked')->orWhere('s.checked', 0)),
            default        => null,
        };

        return [$query, $filters];
    }

    /**
     * Live sync status, polled by the page every few seconds.
     * ?ids[]=1&ids[]=2 also returns the per-NVR resync status of those rows.
     */
    public function syncStatus(Request $request)
    {
        $ids = array_slice(array_map('intval', (array) $request->input('ids', [])), 0, 200);

        $nvrs = [];
        foreach ($ids as $id) {
            $p = SyncProgress::nvr($id)->get();
            if (!empty($p['status'])) {
                $nvrs[$id] = [
                    'running'     => $p['busy'],
                    'status'      => $p['status'],
                    'percent'     => $p['percent'],
                    'stopping'    => !empty($p['stop_requested']),
                    'finished_at' => $p['finished_at'] ?? null,
                ];
            }
        }

        // Overall recording data collected (same numbers as: php artisan app:sync-progress)
        $overall = DB::table('camera_details')->selectRaw('
            COUNT(DISTINCT live_stream_id) nvr_total,
            COUNT(DISTINCT CASE WHEN rec_checked_at IS NOT NULL THEN live_stream_id END) nvr_done,
            COUNT(*) cam_total,
            SUM(rec_checked_at IS NOT NULL) cam_done
        ')->first();

        return response()->json(['all' => SyncProgress::all()->get(), 'nvrs' => $nvrs, 'overall' => $overall]);
    }

    /** Start app:sync-camera-details in the background: all NVRs, or one with live_stream_id. */
    public function resync(Request $request)
    {
        $request->validate(['live_stream_id' => 'nullable|integer|exists:live_streams,id']);
        $id = $request->input('live_stream_id');

        $progress = $id ? SyncProgress::nvr((int) $id) : SyncProgress::all();
        if ($progress->isBusy()) {
            return response()->json(['success' => false, 'message' => 'A sync is already running.'], 409);
        }

        $args = ['app:sync-camera-details', '--only-recording', '--recording-every=0', '--source=manual'];
        if ($id) $args[] = '--id=' . (int) $id;

        // Mark as queued first, so the page shows the loader before the process reports in
        $progress->queue($id ? 1 : LiveStream::count());
        $this->runInBackground($args);

        return response()->json([
            'success' => true,
            'message' => $id
                ? 'Resync started for ' . LiveStream::find($id)->wh_name . '.'
                : 'Resync started for all NVRs.',
        ]);
    }

    /** Stop a running sync (all NVRs, or one with live_stream_id). It stops after the current camera. */
    public function stop(Request $request)
    {
        $request->validate(['live_stream_id' => 'nullable|integer', 'force' => 'nullable|boolean']);
        $id       = $request->input('live_stream_id');
        $progress = $id ? SyncProgress::nvr((int) $id) : SyncProgress::all();
        $p        = $progress->get();

        if (!$p['busy']) {
            return response()->json(['success' => false, 'message' => 'No sync is running.'], 409);
        }

        // Force Stop: the run did not react to the stop flag (e.g. started with older code) -> kill it
        if ($request->boolean('force')) {
            $killed = $this->killSync($p['pid'] ?? null, $id ? (int) $id : null);
            $progress->requestStop();
            $progress->finish('stopped');
            return response()->json([
                'success' => true,
                'message' => $killed ? "Sync force-stopped ({$killed} process killed)." : 'Sync marked as stopped (process not found).',
            ]);
        }

        if ($p['status'] === 'queued') {
            $progress->requestStop();      // process may still start: it will see the flag and stop
            $progress->finish('stopped');
        } else {
            $progress->requestStop();
        }

        return response()->json(['success' => true, 'message' => 'Stopping… the sync stops after the current camera.']);
    }

    /**
     * Kill a sync process: by its saved PID, else (runs started before PIDs were saved)
     * by matching its command line. Returns how many processes were killed.
     */
    private function killSync(?int $pid, ?int $nvrId): int
    {
        $pids = [];
        if ($pid) {
            $pids[] = $pid;
        } elseif (PHP_OS_FAMILY !== 'Windows') {
            exec('pgrep -f ' . escapeshellarg('artisan app:sync-camera-details'), $out);
            foreach ($out as $line) {
                $p = (int) trim($line);
                if (!$p) continue;
                $cmd = @file_get_contents("/proc/{$p}/cmdline");
                if ($cmd === false) continue;
                $cmd = str_replace("\0", ' ', $cmd);
                $isNvrRun = str_contains($cmd, '--id=');
                if ($nvrId ? str_contains($cmd, "--id={$nvrId}") : !$isNvrRun) {
                    $pids[] = $p;
                }
            }
        }

        $killed = 0;
        foreach (array_unique($pids) as $p) {
            if ($p === getmypid()) continue;
            if (PHP_OS_FAMILY === 'Windows') {
                exec('taskkill /F /PID ' . (int) $p, $o, $code);
            } elseif (function_exists('posix_kill')) {
                $code = posix_kill($p, 15) ? 0 : 1; // SIGTERM
            } else {
                exec('kill ' . (int) $p, $o, $code);
            }
            if ($code === 0) $killed++;
        }
        return $killed;
    }

    /** Run an artisan command detached from the web request. */
    private function runInBackground(array $args): void
    {
        $php     = $this->phpCli();
        $artisan = base_path('artisan');
        $log     = storage_path('logs/recording-sync.log');
        $argStr  = implode(' ', array_map('escapeshellarg', $args));

        if (PHP_OS_FAMILY === 'Windows') {
            pclose(popen('start /B "" ' . escapeshellarg($php) . ' ' . escapeshellarg($artisan) . " {$argStr} >> " . escapeshellarg($log) . ' 2>&1', 'r'));
        } else {
            exec('cd ' . escapeshellarg(base_path()) . ' && nohup ' . escapeshellarg($php) . ' ' . escapeshellarg($artisan)
                . " {$argStr} >> " . escapeshellarg($log) . ' 2>&1 &');
        }
    }

    /** PHP CLI binary (PHP_BINARY is php-fpm / httpd under a web server). Override with PHP_CLI_PATH in .env. */
    private function phpCli(): string
    {
        if ($path = env('PHP_CLI_PATH')) return $path;

        if (PHP_OS_FAMILY === 'Windows') {
            $guess = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'php.exe';
            return is_file($guess) ? $guess : 'php';
        }

        $versioned = '/usr/bin/php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        return is_file($versioned) ? $versioned : '/usr/bin/php';
    }
}
