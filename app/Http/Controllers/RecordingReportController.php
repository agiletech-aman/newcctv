<?php

namespace App\Http\Controllers;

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
        $filters = $request->validate([
            'region'    => 'nullable|string|max:255',
            'warehouse' => 'nullable|string|max:255',
            'type'      => 'nullable|in:NVR,DVR',
            'status'    => 'nullable|in:ok,gaps,no_recording,error,pending',
            'min_days'  => 'nullable|integer|min:0',
            'max_days'  => 'nullable|integer|min:0',
            'per_page'  => 'nullable|in:25,50,100,200',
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
}
