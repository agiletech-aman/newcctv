<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LiveStream;
use Illuminate\Http\JsonResponse;

class CameraStatusApiController extends Controller
{
    /**
     * GET /api/v1/cameras/summary
     * - total_cameras    = SUM(channel)         — total installed cameras across all NVRs
     * - online_cameras   = SUM(online_cameras)  — cameras confirmed online
     * - offline_cameras  = SUM(offline_cameras) — cameras confirmed offline
     * - unreachable_nvrs = NVRs we couldn't connect to (last_synced_at IS NULL or old)
     */
    public function summary(): JsonResponse
    {
        $totals = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
    ->whereNotNull('static_ip')
    ->where('static_ip', '!=', '')
            ->selectRaw("
                COUNT(id)                             as nvr_count,
                COALESCE(SUM(channel), 0)             as total_cameras,
                COALESCE(SUM(online_cameras),  0)     as online_cameras,
                COALESCE(SUM(offline_cameras), 0)     as offline_cameras,
                SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs
            ")->first();

        $total   = (int) $totals->total_cameras;
        $online  = (int) $totals->online_cameras;
        $offline = (int) $totals->offline_cameras;

        return response()->json([
            'success'      => true,
            'message'      => 'Camera summary',
            'generated_at' => now()->toISOString(),
            'data'         => [
                'nvr_count'       => (int) $totals->nvr_count,
                'unreachable_nvrs'=> (int) $totals->unreachable_nvrs,
                'total_cameras'   => $total,
                'online_cameras'  => $online,
                'offline_cameras' => $offline,
                'unknown_cameras' => $total - $online - $offline,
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
    ->whereNotNull('static_ip')
    ->where('static_ip', '!=', '')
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
    
    /**
     * GET /api/v1/cameras/by-region
     */
    public function byRegion(): JsonResponse
    {
        $rows = LiveStream::whereNotNull('nvr_dvr')
                ->where('nvr_dvr', '!=', '')
    ->whereNotNull('static_ip')
    ->where('static_ip', '!=', '')
            ->selectRaw("
                ro_name                                           as region,
                COUNT(id)                                         as nvr_count,
                COALESCE(SUM(channel), 0)                         as total_cameras,
                COALESCE(SUM(online_cameras),  0)                 as online_cameras,
                COALESCE(SUM(offline_cameras), 0)                 as offline_cameras,
                CASE
                    WHEN COALESCE(SUM(channel), 0) > 0
                    THEN ROUND((SUM(online_cameras) / SUM(channel)) * 100, 2)
                    ELSE 0
                END                                               as online_percent,
                SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs,
                MAX(last_synced_at)                               as last_synced_at
            ")
            ->groupBy('ro_name')
            ->orderBy('ro_name')
            ->get()
            ->map(fn($row) => [
                'region'          => $row->region,
                'nvr_count'       => (int) $row->nvr_count,
                'unreachable_nvrs'=> (int) $row->unreachable_nvrs,
                'total_cameras'   => (int) $row->total_cameras,
                'online_cameras'  => (int) $row->online_cameras,
                'offline_cameras' => (int) $row->offline_cameras,
                'unknown_cameras' => (int) $row->total_cameras - (int) $row->online_cameras - (int) $row->offline_cameras,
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

    /**
     * GET /api/v1/cameras/by-warehouse
     */
    public function byWarehouse(): JsonResponse
    {
        $rows = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
    ->whereNotNull('static_ip')
    ->where('static_ip', '!=', '')
            ->selectRaw("
                ro_name                                           as region,
                wh_name                                           as warehouse,
                nvr_dvr                                           as nvr_type,
                static_ip,
                COALESCE(channel, 0)                              as total_cameras,
                COALESCE(online_cameras,  0)                      as online_cameras,
                COALESCE(offline_cameras, 0)                      as offline_cameras,
                CASE
                    WHEN COALESCE(channel, 0) > 0
                    THEN ROUND((online_cameras / channel) * 100, 2)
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
                'unknown_cameras' => (int) $row->total_cameras - (int) $row->online_cameras - (int) $row->offline_cameras,
                'online_percent'  => (float) $row->online_percent,
                'nvr_reachable'   => !is_null($row->last_synced_at),
                'status'          => is_null($row->last_synced_at)
                    ? 'unreachable'
                    : ((int) $row->offline_cameras > 0 ? 'alert' : 'ok'),
                'last_synced_at'  => $row->last_synced_at,
            ]);

        return response()->json([
            'success'      => true,
            'message'      => 'Camera stats by warehouse',
            'generated_at' => now()->toISOString(),
            'data'         => $rows,
        ]);
    }

    /**
     * GET /api/v1/cameras/by-nvr-type
     */
    public function byNvrType(): JsonResponse
    {
        $rows = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
    ->whereNotNull('static_ip')
    ->where('static_ip', '!=', '')
            ->selectRaw("
                nvr_dvr                                           as nvr_type,
                COUNT(id)                                         as nvr_count,
                COALESCE(SUM(channel), 0)                         as total_cameras,
                COALESCE(SUM(online_cameras),  0)                 as online_cameras,
                COALESCE(SUM(offline_cameras), 0)                 as offline_cameras,
                CASE
                    WHEN COALESCE(SUM(channel), 0) > 0
                    THEN ROUND((SUM(online_cameras) / SUM(channel)) * 100, 2)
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
                'unknown_cameras' => (int) $row->total_cameras - (int) $row->online_cameras - (int) $row->offline_cameras,
                'online_percent'  => (float) $row->online_percent,
            ]);

        return response()->json([
            'success'      => true,
            'message'      => 'Camera stats by NVR type',
            'generated_at' => now()->toISOString(),
            'data'         => $rows,
        ]);
    }

    /**
     * GET /api/v1/cameras/alerts
     * NVRs with offline cameras OR unreachable NVRs
     */
    public function alerts(): JsonResponse
    {
        $rows = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
    ->whereNotNull('static_ip')
    ->where('static_ip', '!=', '')
            ->where(function ($q) {
                $q->where('offline_cameras', '>', 0)
                  ->orWhereNull('last_synced_at');
            })
            ->selectRaw("
                ro_name                                           as region,
                wh_name                                           as warehouse,
                nvr_dvr                                           as nvr_type,
                static_ip,
                COALESCE(channel, 0)                              as total_cameras,
                COALESCE(online_cameras,  0)                      as online_cameras,
                COALESCE(offline_cameras, 0)                      as offline_cameras,
                CASE
                    WHEN COALESCE(channel, 0) > 0
                    THEN ROUND((online_cameras / channel) * 100, 2)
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
                'unknown_cameras' => (int) $row->total_cameras - (int) $row->online_cameras - (int) $row->offline_cameras,
                'online_percent'  => (float) $row->online_percent,
                'alert_type'      => is_null($row->last_synced_at) ? 'unreachable' : 'offline_cameras',
                'last_synced_at'  => $row->last_synced_at,
            ]);

        return response()->json([
            'success'      => true,
            'message'      => 'Camera alerts',
            'alert_count'  => $rows->count(),
            'generated_at' => now()->toISOString(),
            'data'         => $rows,
        ]);
    }

    /**
     * GET /api/v1/cameras/all
     * Everything in one call
     */
    public function all(): JsonResponse
    {
        $totals = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
    ->whereNotNull('static_ip')
    ->where('static_ip', '!=', '')
            ->selectRaw("
                COUNT(id)                             as nvr_count,
                COALESCE(SUM(channel), 0)             as total_cameras,
                COALESCE(SUM(online_cameras),  0)     as online_cameras,
                COALESCE(SUM(offline_cameras), 0)     as offline_cameras,
                SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs
            ")->first();

        $total   = (int) $totals->total_cameras;
        $online  = (int) $totals->online_cameras;
        $offline = (int) $totals->offline_cameras;

        $byRegion = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
    ->whereNotNull('static_ip')
    ->where('static_ip', '!=', '')
            ->selectRaw("
                ro_name as region, COUNT(id) as nvr_count,
                COALESCE(SUM(channel),0) as total_cameras,
                COALESCE(SUM(online_cameras),0) as online_cameras,
                COALESCE(SUM(offline_cameras),0) as offline_cameras,
                CASE WHEN COALESCE(SUM(channel),0) > 0
                     THEN ROUND((SUM(online_cameras)/SUM(channel))*100,2) ELSE 0
                END as online_percent,
                SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs,
                MAX(last_synced_at) as last_synced_at
            ")
            ->groupBy('ro_name')->orderBy('ro_name')->get()
            ->map(fn($r) => [
                'region'          => $r->region,
                'nvr_count'       => (int) $r->nvr_count,
                'unreachable_nvrs'=> (int) $r->unreachable_nvrs,
                'total_cameras'   => (int) $r->total_cameras,
                'online_cameras'  => (int) $r->online_cameras,
                'offline_cameras' => (int) $r->offline_cameras,
                'unknown_cameras' => (int) $r->total_cameras - (int) $r->online_cameras - (int) $r->offline_cameras,
                'online_percent'  => (float) $r->online_percent,
                'status'          => (int) $r->offline_cameras > 0 ? 'alert' : 'ok',
                'last_synced_at'  => $r->last_synced_at,
            ]);

        $byWarehouse = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
    ->whereNotNull('static_ip')
    ->where('static_ip', '!=', '')
            ->selectRaw("
                ro_name as region, wh_name as warehouse,
                nvr_dvr as nvr_type, static_ip,
                COALESCE(channel,0) as total_cameras,
                COALESCE(online_cameras,0) as online_cameras,
                COALESCE(offline_cameras,0) as offline_cameras,
                CASE WHEN COALESCE(channel,0) > 0
                     THEN ROUND((online_cameras/channel)*100,2) ELSE 0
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
                'unknown_cameras' => (int) $r->total_cameras - (int) $r->online_cameras - (int) $r->offline_cameras,
                'online_percent'  => (float) $r->online_percent,
                'nvr_reachable'   => !is_null($r->last_synced_at),
                'status'          => is_null($r->last_synced_at)
                    ? 'unreachable'
                    : ((int) $r->offline_cameras > 0 ? 'alert' : 'ok'),
                'last_synced_at'  => $r->last_synced_at,
            ]);

        $alerts = LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
    ->whereNotNull('static_ip')
    ->where('static_ip', '!=', '')
            ->where(function ($q) {
                $q->where('offline_cameras', '>', 0)
                  ->orWhereNull('last_synced_at');
            })
            ->selectRaw("
                ro_name as region, wh_name as warehouse,
                nvr_dvr as nvr_type, static_ip,
                COALESCE(channel,0) as total_cameras,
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
                'unknown_cameras' => (int) $r->total_cameras - (int) $r->online_cameras - (int) $r->offline_cameras,
                'alert_type'      => is_null($r->last_synced_at) ? 'unreachable' : 'offline_cameras',
                'last_synced_at'  => $r->last_synced_at,
            ]);

        return response()->json([
            'success'      => true,
            'message'      => 'Complete camera status',
            'generated_at' => now()->toISOString(),
            'data'         => [
                'summary' => [
                    'nvr_count'       => (int) $totals->nvr_count,
                    'unreachable_nvrs'=> (int) $totals->unreachable_nvrs,
                    'total_cameras'   => $total,
                    'online_cameras'  => $online,
                    'offline_cameras' => $offline,
                    'unknown_cameras' => $total - $online - $offline,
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