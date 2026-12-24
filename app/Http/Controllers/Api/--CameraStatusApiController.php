<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LiveStream;
use Illuminate\Http\JsonResponse;

class CameraStatusApiController extends Controller
{
    public function summary(): JsonResponse
    {
        $totals = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
            ->selectRaw("
                COUNT(id)                         as nvr_count,
                COALESCE(SUM(total_cameras),  0)  as total,
                COALESCE(SUM(online_cameras),  0) as online,
                COALESCE(SUM(offline_cameras), 0) as offline
            ")->first();

        $total  = (int) $totals->total;
        $online = (int) $totals->online;

        return response()->json([
            'success'      => true,
            'message'      => 'Camera summary',
            'generated_at' => now()->toISOString(),
            'data'         => [
                'nvr_count'       => (int) $totals->nvr_count,
                'total_cameras'   => $total,
                'online_cameras'  => $online,
                'offline_cameras' => (int) $totals->offline,
                'online_percent'  => $total > 0
                    ? round(($online / $total) * 100, 2)
                    : 0,
            ],
        ]);
    }

    
    public function dysfunctional(): JsonResponse
    {
        $totals = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
            ->selectRaw("
                COALESCE(SUM(offline_cameras), 0) as offline
            ")->first();

        $total  = (int) $totals->total;
        $online = (int) $totals->online;

        return response()->json([
            'success'      => true,
            'message'      => 'Camera Dysfunctional Summary',
            'generated_at' => now()->toISOString(),
            'data'         => [
                'offline_cameras' => (int) $totals->offline,
                
            ],
        ]);
    }

    public function byRegion(): JsonResponse
    {
        $rows = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
            ->selectRaw("
                ro_name                                           as region,
                COUNT(id)                                         as nvr_count,
                COALESCE(SUM(total_cameras),  0)                  as total_cameras,
                COALESCE(SUM(online_cameras),  0)                 as online_cameras,
                COALESCE(SUM(offline_cameras), 0)                 as offline_cameras,
                CASE
                    WHEN COALESCE(SUM(total_cameras), 0) > 0
                    THEN ROUND((SUM(online_cameras) / SUM(total_cameras)) * 100, 2)
                    ELSE 0
                END                                               as online_percent,
                MAX(last_synced_at)                               as last_synced_at
            ")
            ->groupBy('ro_name')
            ->orderBy('ro_name')
            ->get()
            ->map(fn($row) => [
                'region'          => $row->region,
                'nvr_count'       => (int) $row->nvr_count,
                'total_cameras'   => (int) $row->total_cameras,
                'online_cameras'  => (int) $row->online_cameras,
                'offline_cameras' => (int) $row->offline_cameras,
                'online_percent'  => (float) $row->online_percent,
                'status'          => (int) $row->offline_cameras > 0 ? 'alert' : 'ok',
                'last_synced_at'  => $row->last_synced_at,
            ]);

        return response()->json([
            'success'      => true,
            'message'      => 'Camera stats by region',
            'generated_at' => now()->toISOString(),
            'data'         => $rows,
        ]);
    }

    public function byWarehouse(): JsonResponse
    {
        $rows = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
            ->selectRaw("
                ro_name                                           as region,
                wh_name                                           as warehouse,
                nvr_dvr                                           as nvr_type,
                static_ip,
                COALESCE(total_cameras,  0)                       as total_cameras,
                COALESCE(online_cameras,  0)                      as online_cameras,
                COALESCE(offline_cameras, 0)                      as offline_cameras,
                CASE
                    WHEN COALESCE(total_cameras, 0) > 0
                    THEN ROUND((online_cameras / total_cameras) * 100, 2)
                    ELSE 0
                END                                               as online_percent,
                last_synced_at
            ")
            ->orderBy('ro_name')
            ->orderBy('wh_name')
            ->get()
            ->map(fn($row) => [
                'region'          => $row->region,
                'warehouse'       => $row->warehouse,
                'nvr_type'        => strtoupper($row->nvr_type ?? ''),
                'nvr_ip'          => $row->static_ip,
                'total_cameras'   => (int) $row->total_cameras,
                'online_cameras'  => (int) $row->online_cameras,
                'offline_cameras' => (int) $row->offline_cameras,
                'online_percent'  => (float) $row->online_percent,
                'status'          => (int) $row->offline_cameras > 0 ? 'alert' : 'ok',
                'last_synced_at'  => $row->last_synced_at,
            ]);

        return response()->json([
            'success'      => true,
            'message'      => 'Camera stats by warehouse',
            'generated_at' => now()->toISOString(),
            'data'         => $rows,
        ]);
    }

    public function byNvrType(): JsonResponse
    {
        $rows = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
            ->selectRaw("
                nvr_dvr                                           as nvr_type,
                COUNT(id)                                         as nvr_count,
                COALESCE(SUM(total_cameras),  0)                  as total_cameras,
                COALESCE(SUM(online_cameras),  0)                 as online_cameras,
                COALESCE(SUM(offline_cameras), 0)                 as offline_cameras,
                CASE
                    WHEN COALESCE(SUM(total_cameras), 0) > 0
                    THEN ROUND((SUM(online_cameras) / SUM(total_cameras)) * 100, 2)
                    ELSE 0
                END                                               as online_percent
            ")
            ->groupBy('nvr_dvr')
            ->get()
            ->map(fn($row) => [
                'nvr_type'        => strtoupper($row->nvr_type ?? ''),
                'nvr_count'       => (int) $row->nvr_count,
                'total_cameras'   => (int) $row->total_cameras,
                'online_cameras'  => (int) $row->online_cameras,
                'offline_cameras' => (int) $row->offline_cameras,
                'online_percent'  => (float) $row->online_percent,
            ]);

        return response()->json([
            'success'      => true,
            'message'      => 'Camera stats by NVR type',
            'generated_at' => now()->toISOString(),
            'data'         => $rows,
        ]);
    }

    public function alerts(): JsonResponse
    {
        $rows = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
            ->where('offline_cameras', '>', 0)
            ->selectRaw("
                ro_name                                           as region,
                wh_name                                           as warehouse,
                nvr_dvr                                           as nvr_type,
                static_ip,
                COALESCE(total_cameras,  0)                       as total_cameras,
                COALESCE(online_cameras,  0)                      as online_cameras,
                COALESCE(offline_cameras, 0)                      as offline_cameras,
                CASE
                    WHEN COALESCE(total_cameras, 0) > 0
                    THEN ROUND((online_cameras / total_cameras) * 100, 2)
                    ELSE 0
                END                                               as online_percent,
                last_synced_at
            ")
            ->orderByDesc('offline_cameras')
            ->get()
            ->map(fn($row) => [
                'region'          => $row->region,
                'warehouse'       => $row->warehouse,
                'nvr_type'        => strtoupper($row->nvr_type ?? ''),
                'nvr_ip'          => $row->static_ip,
                'total_cameras'   => (int) $row->total_cameras,
                'online_cameras'  => (int) $row->online_cameras,
                'offline_cameras' => (int) $row->offline_cameras,
                'online_percent'  => (float) $row->online_percent,
                'last_synced_at'  => $row->last_synced_at,
            ]);

        return response()->json([
            'success'      => true,
            'message'      => 'Offline camera alerts',
            'alert_count'  => $rows->count(),
            'generated_at' => now()->toISOString(),
            'data'         => $rows,
        ]);
    }

    public function all(): JsonResponse
    {
        // Summary
        $totals = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
            ->selectRaw("
                COUNT(id)                         as nvr_count,
                COALESCE(SUM(total_cameras),  0)  as total,
                COALESCE(SUM(online_cameras),  0) as online,
                COALESCE(SUM(offline_cameras), 0) as offline
            ")->first();

        $total  = (int) $totals->total;
        $online = (int) $totals->online;

        // By Region
        $byRegion = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
            ->selectRaw("
                ro_name as region, COUNT(id) as nvr_count,
                COALESCE(SUM(total_cameras),0) as total_cameras,
                COALESCE(SUM(online_cameras),0) as online_cameras,
                COALESCE(SUM(offline_cameras),0) as offline_cameras,
                CASE WHEN COALESCE(SUM(total_cameras),0) > 0
                     THEN ROUND((SUM(online_cameras)/SUM(total_cameras))*100,2) ELSE 0
                END as online_percent,
                MAX(last_synced_at) as last_synced_at
            ")
            ->groupBy('ro_name')->orderBy('ro_name')->get()
            ->map(fn($r) => [
                'region'          => $r->region,
                'nvr_count'       => (int) $r->nvr_count,
                'total_cameras'   => (int) $r->total_cameras,
                'online_cameras'  => (int) $r->online_cameras,
                'offline_cameras' => (int) $r->offline_cameras,
                'online_percent'  => (float) $r->online_percent,
                'status'          => (int) $r->offline_cameras > 0 ? 'alert' : 'ok',
                'last_synced_at'  => $r->last_synced_at,
            ]);

        // By Warehouse
        $byWarehouse = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
            ->selectRaw("
                ro_name as region, wh_name as warehouse,
                nvr_dvr as nvr_type, static_ip,
                COALESCE(total_cameras,0) as total_cameras,
                COALESCE(online_cameras,0) as online_cameras,
                COALESCE(offline_cameras,0) as offline_cameras,
                CASE WHEN COALESCE(total_cameras,0) > 0
                     THEN ROUND((online_cameras/total_cameras)*100,2) ELSE 0
                END as online_percent,
                last_synced_at
            ")
            ->orderBy('ro_name')->orderBy('wh_name')->get()
            ->map(fn($r) => [
                'region'          => $r->region,
                'warehouse'       => $r->warehouse,
                'nvr_type'        => strtoupper($r->nvr_type ?? ''),
                'nvr_ip'          => $r->static_ip,
                'total_cameras'   => (int) $r->total_cameras,
                'online_cameras'  => (int) $r->online_cameras,
                'offline_cameras' => (int) $r->offline_cameras,
                'online_percent'  => (float) $r->online_percent,
                'status'          => (int) $r->offline_cameras > 0 ? 'alert' : 'ok',
                'last_synced_at'  => $r->last_synced_at,
            ]);

        // Alerts
        $alerts = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
            ->where('offline_cameras', '>', 0)
            ->selectRaw("
                ro_name as region, wh_name as warehouse,
                nvr_dvr as nvr_type, static_ip,
                COALESCE(total_cameras,0) as total_cameras,
                COALESCE(online_cameras,0) as online_cameras,
                COALESCE(offline_cameras,0) as offline_cameras,
                last_synced_at
            ")
            ->orderByDesc('offline_cameras')->get()
            ->map(fn($r) => [
                'region'          => $r->region,
                'warehouse'       => $r->warehouse,
                'nvr_type'        => strtoupper($r->nvr_type ?? ''),
                'nvr_ip'          => $r->static_ip,
                'total_cameras'   => (int) $r->total_cameras,
                'online_cameras'  => (int) $r->online_cameras,
                'offline_cameras' => (int) $r->offline_cameras,
                'last_synced_at'  => $r->last_synced_at,
            ]);

        return response()->json([
            'success'      => true,
            'message'      => 'Complete camera status',
            'generated_at' => now()->toISOString(),
            'data'         => [
                'summary' => [
                    'nvr_count'       => (int) $totals->nvr_count,
                    'total_cameras'   => $total,
                    'online_cameras'  => $online,
                    'offline_cameras' => (int) $totals->offline,
                    'online_percent'  => $total > 0
                        ? round(($online / $total) * 100, 2)
                        : 0,
                ],
                'by_region'    => $byRegion,
                'by_warehouse' => $byWarehouse,
                'alerts'       => $alerts,
                'alert_count'  => $alerts->count(),
            ],
        ]);
    }
}
