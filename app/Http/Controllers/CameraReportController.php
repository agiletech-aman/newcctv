<?php

namespace App\Http\Controllers;

use App\Models\LiveStream;
use App\Models\LiveStreamDailySnapshot;
use App\Exports\CameraSnapshotExport;
use App\Exports\MonthlyCameraReportExport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Carbon\Carbon;

class CameraReportController extends Controller
{
    public function show(Request $request)
    {
        // Filter inputs
        $region    = $request->input('region');
        $warehouse = $request->input('warehouse');
        $dateFrom  = $request->input('date_from', Carbon::today()->subDays(29)->toDateString());
        $dateTo    = $request->input('date_to',   Carbon::today()->toDateString());

        // Base query with join
        $query = LiveStreamDailySnapshot::join('live_streams', 'live_streams.id', '=', 'live_stream_daily_snapshots.live_stream_id')
            ->select(
                'live_stream_daily_snapshots.snapshot_date',
                'live_streams.ro_name',
                'live_streams.wh_name',
                'live_streams.nvr_dvr',
                'live_stream_daily_snapshots.total_cameras',
                'live_stream_daily_snapshots.online_cameras',
                'live_stream_daily_snapshots.offline_cameras'
            )
            ->when($region,    fn($q) => $q->where('live_streams.ro_name', $region))
            ->when($warehouse, fn($q) => $q->where('live_streams.wh_name', $warehouse))
            ->whereBetween('snapshot_date', [$dateFrom, $dateTo])
            ->orderBy('snapshot_date', 'desc')
            ->orderBy('live_streams.ro_name');

        // Per warehouse stats (paginated table)
        $snapshots = $query->paginate(25)->withQueryString();

        // Region wise summary
        $regionSummary = LiveStreamDailySnapshot::join('live_streams', 'live_streams.id', '=', 'live_stream_daily_snapshots.live_stream_id')
            ->selectRaw("
                live_streams.ro_name,
                SUM(live_stream_daily_snapshots.total_cameras)   as total,
                SUM(live_stream_daily_snapshots.online_cameras)  as online,
                SUM(live_stream_daily_snapshots.offline_cameras) as offline
            ")
            ->when($region,    fn($q) => $q->where('live_streams.ro_name', $region))
            ->when($warehouse, fn($q) => $q->where('live_streams.wh_name', $warehouse))
            ->whereBetween('snapshot_date', [$dateFrom, $dateTo])
            ->groupBy('live_streams.ro_name')
            ->orderBy('live_streams.ro_name')
            ->get();

        // Trend data for chart (daily totals)
        $trendData = LiveStreamDailySnapshot::join('live_streams', 'live_streams.id', '=', 'live_stream_daily_snapshots.live_stream_id')
            ->selectRaw("
                snapshot_date,
                SUM(live_stream_daily_snapshots.online_cameras)  as online,
                SUM(live_stream_daily_snapshots.offline_cameras) as offline
            ")
            ->when($region,    fn($q) => $q->where('live_streams.ro_name', $region))
            ->when($warehouse, fn($q) => $q->where('live_streams.wh_name', $warehouse))
            ->whereBetween('snapshot_date', [$dateFrom, $dateTo])
            ->groupBy('snapshot_date')
            ->orderBy('snapshot_date')
            ->get();

        // Filter dropdowns
        $regions    = LiveStream::distinct()->orderBy('ro_name')->pluck('ro_name');
        $warehouses = LiveStream::when($region, fn($q) => $q->where('ro_name', $region))
            ->distinct()->orderBy('wh_name')->pluck('wh_name');

        $data = compact(
            'snapshots',
            'regionSummary',
            'trendData',
            'regions',
            'warehouses',
            'region',
            'warehouse',
            'dateFrom',
            'dateTo'
        );

        if ($request->routeIs('reports.monthly')) {
            return view('admin.reports.monthly', $data);
        }

        return view('admin.reports.camera', $data);
    }

    public function export(Request $request)
    {
        $filename = 'camera-report-' . now()->format('d-m-Y') . '.xlsx';

        return Excel::download(
            new CameraSnapshotExport(
                $request->input('region'),
                $request->input('warehouse'),
                $request->input('date_from'),
                $request->input('date_to')
            ),
            $filename
        );
    }

    public function exportMonthly(Request $request)
    {
        $filename = 'monthly-camera-report-' . now()->format('d-m-Y') . '.xlsx';

        return Excel::download(
            new MonthlyCameraReportExport(
                $request->input('region'),
                $request->input('warehouse'),
                $request->input('date_from'),
                $request->input('date_to')
            ),
            $filename
        );
    }
}
