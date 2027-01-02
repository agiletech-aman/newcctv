<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LiveStream;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\LiveStreamDailySnapshot;
use App\Models\LiveStreamDailySnapshot02;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class CameraStatusApiController extends Controller
{
    private const LOCAL_ONLY_HEADER = 'X-Camera-Local-Only';

    // Used when config/services.php is not deployed or the config cache is stale
    private const EXTERNAL_GROUPED_URL = 'https://cwcnewiot.in/newcctv/api/v1/cameras/by-warehouse-grouped';

    /**
     * Base query — only NVRs with valid nvr_dvr and static_ip
     */
    private function baseQuery()
    {
        return LiveStream::whereNotNull('nvr_dvr')
            ->where('nvr_dvr', '!=', '')
            ->whereNotNull('static_ip')
            ->where('static_ip', '!=', '');
    }

    // =========================================================
    // GET /api/v1/cameras/summary
    // =========================================================
    public function summary(): JsonResponse
    {
        $counts = $this->nvrCounts();

        $totals = $this->baseQuery()
            ->selectRaw("
                COUNT(id)                                           as nvr_count,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras
                        ELSE COALESCE(channel, 0)
                    END
                ), 0)                                               as total_cameras,
                COALESCE(SUM(online_cameras),  0)                   as online_cameras,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0)
                        ELSE COALESCE(channel, 0)
                    END
                ), 0)                                               as offline_cameras,
                SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs
            ")->first();

        $total   = $counts->sum('total_cameras');
        $online  = $counts->sum('online_cameras');
        $offline = $counts->sum('offline_cameras');

        return response()->json([
            'success'      => true,
            'message'      => 'Camera summary',
            'generated_at' => now()->toISOString(),
            'data'         => [
                'nvr_count'        => (int) $totals->nvr_count,
                'unreachable_nvrs' => (int) $totals->unreachable_nvrs,
                'total_cameras'    => $total,
                'online_cameras'   => $online,
                'offline_cameras'  => $offline,
                'unknown_cameras'  => $total - $online - $offline,
                'online_percent'   => $total > 0
                    ? round(($online / $total) * 100, 2)
                    : 0,
                'warehouses'       => $this->warehouseCodes(),
            ],
        ]);
    }

    // =========================================================
    // GET /api/v1/cameras/summary-max?date=YYYY-MM-DD   (default: today)
    // =========================================================
    // Totals of by-warehouse-max. max_sources = number of NVRs per max_source (see byWarehouseMax).
    public function summaryMax(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'date' => 'nullable|date_format:Y-m-d|before_or_equal:today',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $date    = $request->query('date') ?: now()->toDateString();
        $max     = $this->nvrMaxCounts($date);
        $total   = $max->sum('total_cameras');
        $online  = $max->sum('online_cameras');
        $offline = $max->sum('offline_cameras');

        return response()->json([
            'success'      => true,
            'message'      => 'Maximum online camera summary',
            'date'         => $date,
            'generated_at' => now()->toISOString(),
            'data'         => [
                'nvr_count'        => $max->count(),
                'unreachable_nvrs' => $this->baseQuery()->whereNull('last_synced_at')->count(),
                'total_cameras'    => $total,
                'online_cameras'   => $online,
                'offline_cameras'  => $offline,
                'unknown_cameras'  => $total - $online - $offline,
                'online_percent'   => $total > 0
                    ? round(($online / $total) * 100, 2)
                    : 0,
                'max_sources'      => $max->countBy('max_source'),
                'warehouses'       => $this->warehouseCodes(),
            ],
        ]);
    }

    /**
     * cwc_code and lynk_id of every warehouse that has a valid NVR
     */
    private function warehouseCodes()
    {
        return $this->baseQuery()
            ->join('regions', 'regions.name', '=', 'live_streams.ro_name')
            ->join('warehouses', function ($join) {
                $join->on('warehouses.name', '=', 'live_streams.wh_name')
                    ->on('warehouses.region_uuid', '=', 'regions.uuid');
            })
            ->select(
                'warehouses.uuid',
                'live_streams.ro_name as region',
                'live_streams.wh_name as warehouse',
                'warehouses.cwc_code',
                'warehouses.lynk_id'
            )
            ->distinct()
            ->orderBy('region')
            ->orderBy('warehouse')
            ->toBase()
            ->get();
    }

    // =========================================================
    // GET /api/v1/cameras/dysfunctional
    // =========================================================
    public function dysfunctional(): JsonResponse
    {
        return response()->json([
            'success'      => true,
            'message'      => 'Camera Dysfunctional Summary',
            'generated_at' => now()->toISOString(),
            'data'         => [
                'offline_cameras' => $this->nvrCounts()->sum('offline_cameras'),
            ],
        ]);
    }

    // =========================================================
    // GET /api/v1/cameras/by-region
    // =========================================================
    public function byRegion(): JsonResponse
    {
        $warehouseCodes = $this->warehouseCodes()->groupBy('region');

        $counts = $this->nvrCounts();

        $rows = $this->baseQuery()
            ->selectRaw("
                MAX((
                    SELECT regions.uuid
                    FROM regions
                    WHERE regions.name = live_streams.ro_name
                    LIMIT 1
                ))                                                  as uuid,
                ro_name                                             as region,
                COUNT(id)                                           as nvr_count,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras
                        ELSE COALESCE(channel, 0)
                    END
                ), 0)                                               as total_cameras,
                COALESCE(SUM(online_cameras),  0)                   as online_cameras,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0)
                        ELSE COALESCE(channel, 0)
                    END
                ), 0)                                               as offline_cameras,
                CASE
                    WHEN COALESCE(SUM(
                        CASE
                            WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras
                            ELSE COALESCE(channel, 0)
                        END
                    ), 0) > 0
                    THEN ROUND((SUM(online_cameras) / SUM(
                        CASE
                            WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras
                            ELSE COALESCE(channel, 0)
                        END
                    )) * 100, 2)
                    ELSE 0
                END                                                 as online_percent,
                SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs,
                MAX(last_synced_at)                                 as last_synced_at
            ")
            ->groupBy('ro_name')
            ->orderBy('ro_name')
            ->get()
            ->map(fn($row) => [
                'uuid' => is_null($row->uuid) ? null : (int) $row->uuid,
                ...$this->withCounts($this->mapRegionRow($row), $counts->where('region_key', $this->textKey($row->region))),
                'warehouses' => $warehouseCodes->get($row->region, collect())->values(),
            ]);

        return response()->json([
            'success'      => true,
            'message'      => 'Camera stats by region',
            'generated_at' => now()->toISOString(),
            'data'         => $rows,
        ]);
    }

    public function searchByRegion(Request $request): JsonResponse
    {
        $query   = trim($request->input('q', ''));
        $exact   = $request->boolean('exact', false);
        $perPage = (int) $request->input('per_page', 0); // 0 = no pagination

        if (empty($query)) {
            return response()->json([
                'success' => false,
                'message' => 'Query parameter "q" is required.',
                'data'    => [],
            ], 422);
        }

        $counts  = $this->nvrCounts();
        $dbQuery = $this->baseQuery();

        if ($exact) {
            $dbQuery->where('ro_name', $query);
        } else {
            $dbQuery->where('ro_name', 'LIKE', "%{$query}%");
        }

        $rows = $dbQuery->selectRaw("
                ro_name                                             as region,
                COUNT(id)                                           as nvr_count,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras
                        ELSE COALESCE(channel, 0)
                    END
                ), 0)                                               as total_cameras,
                COALESCE(SUM(online_cameras),  0)                   as online_cameras,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0)
                        ELSE COALESCE(channel, 0)
                    END
                ), 0)                                               as offline_cameras,
                CASE
                    WHEN COALESCE(SUM(
                        CASE
                            WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras
                            ELSE COALESCE(channel, 0)
                        END
                    ), 0) > 0
                    THEN ROUND((SUM(online_cameras) / SUM(
                        CASE
                            WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras
                            ELSE COALESCE(channel, 0)
                        END
                    )) * 100, 2)
                    ELSE 0
                END                                                 as online_percent,
                SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs,
                MAX(last_synced_at)                                 as last_synced_at
            ")
            ->groupBy('ro_name')
            ->orderBy('ro_name')
            ->get()
            ->map(fn($row) => $this->withCounts($this->mapRegionRow($row), $counts->where('region_key', $this->textKey($row->region))));

        // Also get warehouses under matched regions
        $regionNames = $rows->pluck('region')->toArray();

        $warehouses = [];
        if (!empty($regionNames)) {
            $warehouses = $this->baseQuery()
                ->whereIn('ro_name', $regionNames)
                ->selectRaw("
                    id, ro_name as region, wh_name as warehouse,
                    nvr_dvr as nvr_type, static_ip,
                    CASE
                        WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras
                        ELSE COALESCE(channel, 0)
                    END as total_cameras,
                    COALESCE(online_cameras, 0)   as online_cameras,
                    CASE
                        WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0)
                        ELSE COALESCE(channel, 0)
                    END as offline_cameras,
                    CASE WHEN (CASE WHEN COALESCE(total_cameras,0) > 0 THEN total_cameras ELSE COALESCE(channel,0) END) > 0
                         THEN ROUND((online_cameras/(CASE WHEN COALESCE(total_cameras,0) > 0 THEN total_cameras ELSE COALESCE(channel,0) END))*100,2) ELSE 0
                    END as online_percent,
                    last_synced_at
                ")
                ->orderBy('ro_name')
                ->orderBy('wh_name')
                ->get()
                ->map(fn($r) => $this->withCounts($this->mapWarehouseRow($r), $counts->only([$r->id])));
        }

        return response()->json([
            'success'      => true,
            'message'      => "Region search results for \"{$query}\"",
            'query'        => $query,
            'match_type'   => $exact ? 'exact' : 'partial',
            'result_count' => $rows->count(),
            'generated_at' => now()->toISOString(),
            'data'         => [
                'regions'    => $rows,
                'warehouses' => $warehouses,
            ],
        ]);
    }

    // =========================================================
    // GET /api/v1/cameras/by-warehouse
    // =========================================================
    // One row per NVR from the local DB. Where the external grouped API reports
    // more online cameras for a warehouse, only its counts are applied.
    public function byWarehouse(): JsonResponse
    {
        $rows = $this->warehouseRows($this->nvrCounts())->values();

        return response()->json([
            'success'      => true,
            'message'      => 'Camera stats by warehouse',
            'generated_at' => now()->toISOString(),
            'data'         => $rows,
        ]);
    }

    // =========================================================
    // GET /api/v1/cameras/by-warehouse-max?date=YYYY-MM-DD   (default: today)
    // =========================================================
    // Same rows as by-warehouse, but the counts are those from the moment each
    // NVR had the most cameras online that day. max_source tells where they came from:
    //   recorded     = stored daily maximum, reached at max_online_at
    //   live         = the current by-warehouse count is higher (today only; external API counts)
    //   not_recorded = no maximum stored for that day, last reading of the day is used
    //   no_data      = nothing stored for that day, all channels counted as offline
    // For today the total is always the current one (offline = total - maximum online);
    // past days keep the total stored with the maximum.
    public function byWarehouseMax(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'date' => 'nullable|date_format:Y-m-d|before_or_equal:today',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $date  = $request->query('date') ?: now()->toDateString();
        $max   = $this->nvrMaxCounts($date);
        $rows  = $this->warehouseRows($max)
            ->map(fn($row, $id) => array_merge($row, [
                'max_online_at' => $max[$id]['max_online_at'],
                'max_source'    => $max[$id]['max_source'],
            ]))
            ->values();

        return response()->json([
            'success'      => true,
            'message'      => 'Maximum online camera stats by warehouse',
            'date'         => $date,
            'generated_at' => now()->toISOString(),
            'data'         => $rows,
        ]);
    }

    /** Counts at the daily maximum, keyed by NVR id like nvrCounts(). */
    private function nvrMaxCounts(string $date): Collection
    {
        $snapshots = LiveStreamDailySnapshot02::where('snapshot_date', $date)->get()->keyBy('live_stream_id');

        $max = $this->baseQuery()->get(['id', 'ro_name', 'wh_name', 'channel'])->keyBy('id')->toBase()
            ->map(function ($nvr) use ($snapshots) {
                $snapshot = $snapshots->get($nvr->id);
                $recorded = $snapshot?->max_online_cameras !== null;
                $total    = (int) ($recorded ? $snapshot->max_total_cameras : $snapshot?->total_cameras);
                $hasData  = $total > 0;
                $total    = $hasData ? $total : (int) $nvr->channel;

                return [
                    'warehouse_key'   => $this->textKey($nvr->ro_name, $nvr->wh_name),
                    'total_cameras'   => $total,
                    'online_cameras'  => $hasData ? (int) ($recorded ? $snapshot->max_online_cameras : $snapshot->online_cameras) : 0,
                    'offline_cameras' => $hasData ? (int) ($recorded ? $snapshot->max_offline_cameras : $snapshot->offline_cameras) : $total,
                    'max_online_at'   => $recorded ? $snapshot->max_online_at?->toDateTimeString() : null,
                    'max_source'      => $hasData ? ($recorded ? 'recorded' : 'not_recorded') : 'no_data',
                ];
            });

        if ($date !== now()->toDateString()) {
            return $max;
        }

        // External counts are not part of the stored maximum. Without this, today's
        // maximum could be lower than what by-warehouse shows right now.
        $live = $this->nvrCounts();

        foreach ($max->groupBy('warehouse_key', true) as $nvrs) {
            $current = $live->only($nvrs->keys()->all());

            if ($current->sum('online_cameras') <= $nvrs->sum('online_cameras')) {
                // Keep the maximum, but on today's total: channels added or removed after
                // the maximum was reached would otherwise make the total differ from by-warehouse.
                foreach ($current as $id => $counts) {
                    $online   = min($max[$id]['online_cameras'], $counts['total_cameras']);
                    $max[$id] = array_merge($max[$id], [
                        'total_cameras'   => $counts['total_cameras'],
                        'online_cameras'  => $online,
                        'offline_cameras' => $counts['total_cameras'] - $online,
                    ]);
                }

                continue;
            }

            foreach ($current as $id => $counts) {
                $max[$id] = array_merge($max[$id], [
                    'total_cameras'   => $counts['total_cameras'],
                    'online_cameras'  => $counts['online_cameras'],
                    'offline_cameras' => $counts['offline_cameras'],
                    'max_online_at'   => null,
                    'max_source'      => 'live',
                ]);
            }
        }

        return $max;
    }

    /** One output row per NVR, keyed by NVR id, with the given counts applied. */
    private function warehouseRows(Collection $counts): Collection
    {
        return $this->baseQuery()
            ->selectRaw("
                id,
                (
                    SELECT warehouses.uuid
                    FROM warehouses
                    INNER JOIN regions
                        ON regions.uuid = warehouses.region_uuid
                    WHERE regions.name = live_streams.ro_name
                      AND warehouses.name = live_streams.wh_name
                    LIMIT 1
                )                                                   as uuid,
                (
                    SELECT regions.uuid
                    FROM regions
                    WHERE regions.name = live_streams.ro_name
                    LIMIT 1
                )                                                   as region_uuid,
                (
                    SELECT warehouses.cwc_code
                    FROM warehouses
                    INNER JOIN regions
                        ON regions.uuid = warehouses.region_uuid
                    WHERE regions.name = live_streams.ro_name
                      AND warehouses.name = live_streams.wh_name
                    LIMIT 1
                )                                                   as cwc_code,
                (
                    SELECT warehouses.lynk_id
                    FROM warehouses
                    INNER JOIN regions
                        ON regions.uuid = warehouses.region_uuid
                    WHERE regions.name = live_streams.ro_name
                      AND warehouses.name = live_streams.wh_name
                    LIMIT 1
                )                                                   as lynk_id,
                ro_name                                             as region,
                wh_name                                             as warehouse,
                nvr_dvr                                             as nvr_type,
                static_ip,
                CASE
                    WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras
                    ELSE COALESCE(channel, 0)
                END                                                 as total_cameras,
                COALESCE(online_cameras,  0)                        as online_cameras,
                CASE
                    WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0)
                    ELSE COALESCE(channel, 0)
                END                                                 as offline_cameras,
                CASE
                    WHEN (CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END) > 0
                    THEN ROUND((online_cameras / (CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END)) * 100, 2)
                    ELSE 0
                END                                                 as online_percent,
                last_synced_at
            ")
            ->orderBy('ro_name')
            ->orderBy('wh_name')
            ->get()
            ->keyBy('id')
            ->toBase()
            ->map(fn($row) => [
                'uuid'        => is_null($row->uuid) ? null : (int) $row->uuid,
                'region_uuid' => is_null($row->region_uuid) ? null : (int) $row->region_uuid,
                'cwc_code'    => $row->cwc_code,
                'lynk_id'     => $row->lynk_id,
                ...$this->withCounts($this->mapWarehouseRow($row), $counts->only([$row->id])),
            ]);
    }

    /**
     * The single source of camera counts for every endpoint, keyed by NVR id.
     * Uses the local counts, or the external ones for warehouses where the
     * external API has more online cameras.
     */
    private function nvrCounts(): Collection
    {
        $rows = $this->baseQuery()
            ->selectRaw("
                id, ro_name, wh_name, nvr_dvr, static_ip,
                CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END as total_count,
                COALESCE(online_cameras, 0) as online_count,
                CASE WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0) ELSE COALESCE(channel, 0) END as offline_count,
                (COALESCE(offline_cameras > 0, 0) OR COALESCE(total_cameras <= 0, 0) OR last_synced_at IS NULL) as is_alert,
                last_synced_at
            ")
            ->orderBy('id')
            ->toBase()
            ->get()
            ->keyBy('id')
            ->map(fn($row) => [
                'region'          => $row->ro_name,
                'warehouse'       => $row->wh_name,
                'nvr_ip'          => $row->static_ip,
                'region_key'      => $this->textKey($row->ro_name),
                'warehouse_key'   => $this->textKey($row->ro_name, $row->wh_name),
                'type_key'        => $this->textKey($row->nvr_dvr),
                'total_cameras'   => (int) $row->total_count,
                'online_cameras'  => (int) $row->online_count,
                'offline_cameras' => (int) $row->offline_count,
                'is_alert'        => (bool) $row->is_alert,
                'synced'          => $row->last_synced_at !== null,
            ]);

        $external = $this->externalWarehouseGroupedRows();

        return $external === null ? $rows : $this->applyExternalCounts($rows, $external);
    }

    private function applyExternalCounts(Collection $rows, Collection $external): Collection
    {
        $groups = $rows->groupBy(fn($row) => $this->warehouseNameKey($row), true);

        [$matches] = $this->matchWarehouses($groups->map(fn($nvrs) => [
            'region'    => $nvrs->first()['region'],
            'warehouse' => $nvrs->first()['warehouse'],
            'nvr_ips'   => $nvrs->pluck('nvr_ip')->filter()->unique()->values()->all(),
        ]), $external);

        foreach ($groups as $key => $nvrs) {
            $match = $matches[$key];

            if ($match === null || $match['online_cameras'] <= $nvrs->sum('online_cameras')) {
                continue;
            }

            // The external API only has warehouse totals, so they are split across
            // the NVR rows by size. The rows always add up to the external totals.
            $totals   = $this->splitCount($match['total_cameras'], $nvrs->pluck('total_cameras')->all());
            $onlines  = $this->splitCount($match['online_cameras'], $totals);
            $offlines = $this->splitCount(
                $match['offline_cameras'],
                array_map(fn($total, $online) => max(0, $total - $online), $totals, $onlines)
            );

            foreach ($nvrs->keys() as $n => $id) {
                $rows[$id] = array_merge($rows[$id], [
                    'total_cameras'   => $totals[$n],
                    'online_cameras'  => $onlines[$n],
                    'offline_cameras' => $offlines[$n],
                    'is_alert'        => $offlines[$n] > 0 || !$rows[$id]['synced'],
                ]);
            }
        }

        return $rows;
    }

    /** Overwrite the count fields an output row already has with the totals of the given NVRs. */
    private function withCounts(array $row, Collection $nvrs): array
    {
        $total   = $nvrs->sum('total_cameras');
        $online  = $nvrs->sum('online_cameras');
        $offline = $nvrs->sum('offline_cameras');

        $values = [
            'total_cameras'   => $total,
            'online_cameras'  => $online,
            'offline_cameras' => $offline,
            'unknown_cameras' => $total - $online - $offline,
            'online_percent'  => $total > 0 ? round(($online / $total) * 100, 2) : 0.0,
            'nvr_reachable'   => ($row['nvr_reachable'] ?? false) || $online > 0,
            'status'          => match (true) {
                ($row['status'] ?? null) === 'unreachable' && $online === 0 => 'unreachable',
                $offline > 0                                               => 'alert',
                default                                                    => 'ok',
            },
        ];

        return array_merge($row, array_intersect_key($values, $row));
    }

    /** Compare text the way MySQL groups it: ignoring case and trailing spaces. */
    private function textKey(?string ...$parts): string
    {
        return mb_strtolower(implode('|', array_map(fn($part) => rtrim($part ?? ''), $parts)));
    }

    /** Split a count into whole numbers proportional to $weights, adding up exactly to $count. */
    private function splitCount(int $count, array $weights): array
    {
        $sum = array_sum($weights);

        if ($sum <= 0) {
            $weights = array_fill(0, count($weights), 1);
            $sum     = count($weights);
        }

        $shares = [];
        $seen   = $given = 0;

        // Rounding the running total keeps every share whole and the sum exact
        foreach ($weights as $weight) {
            $seen    += $weight;
            $upTo     = intdiv($count * $seen, $sum);
            $shares[] = $upTo - $given;
            $given    = $upTo;
        }

        return $shares;
    }

    // =========================================================
    // GET /api/v1/cameras/search/warehouse?q=Kashipur
    // GET /api/v1/cameras/search/warehouse?q=Kashipur&region=North
    // GET /api/v1/cameras/search/warehouse?q=Kashipur&exact=1
    // =========================================================
    public function searchByWarehouse(Request $request): JsonResponse
    {
        $query   = trim($request->input('q', ''));
        $region  = trim($request->input('region', ''));
        $exact   = $request->boolean('exact', false);

        if (empty($query)) {
            return response()->json([
                'success' => false,
                'message' => 'Query parameter "q" is required.',
                'data'    => [],
            ], 422);
        }

        $counts  = $this->nvrCounts();
        $dbQuery = $this->baseQuery();

        // Filter by warehouse name
        if ($exact) {
            $dbQuery->where('wh_name', $query);
        } else {
            $dbQuery->where('wh_name', 'LIKE', "%{$query}%");
        }

        // Optional: filter by region too
        if (!empty($region)) {
            $dbQuery->where('ro_name', 'LIKE', "%{$region}%");
        }

        $rows = $dbQuery->selectRaw("
                id,
                ro_name                                             as region,
                wh_name                                             as warehouse,
                nvr_dvr                                             as nvr_type,
                static_ip,
                CASE
                    WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras
                    ELSE COALESCE(channel, 0)
                END                                                 as total_cameras,
                COALESCE(online_cameras,  0)                        as online_cameras,
                CASE
                    WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0)
                    ELSE COALESCE(channel, 0)
                END                                                 as offline_cameras,
                CASE
                    WHEN (CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END) > 0
                    THEN ROUND((online_cameras / (CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END)) * 100, 2)
                    ELSE 0
                END                                                 as online_percent,
                last_synced_at
            ")
            ->orderBy('ro_name')
            ->orderBy('wh_name')
            ->get()
            ->map(fn($row) => $this->withCounts($this->mapWarehouseRow($row), $counts->only([$row->id])));

        // Summary totals for the search result
        $summary = [
            'total_cameras'   => $rows->sum('total_cameras'),
            'online_cameras'  => $rows->sum('online_cameras'),
            'offline_cameras' => $rows->sum('offline_cameras'),
            'unknown_cameras' => $rows->sum('unknown_cameras'),
            'nvr_count'       => $rows->count(),
        ];
        $summary['online_percent'] = $summary['total_cameras'] > 0
            ? round(($summary['online_cameras'] / $summary['total_cameras']) * 100, 2)
            : 0;

        return response()->json([
            'success'      => true,
            'message'      => "Warehouse search results for \"{$query}\"",
            'query'        => $query,
            'region'       => $region ?: null,
            'match_type'   => $exact ? 'exact' : 'partial',
            'result_count' => $rows->count(),
            'generated_at' => now()->toISOString(),
            'data'         => [
                'summary'    => $summary,
                'warehouses' => $rows,
            ],
        ]);
    }

    // =========================================================
    // GET /api/v1/cameras/by-nvr-type
    // =========================================================
    public function byNvrType(): JsonResponse
    {
        $counts = $this->nvrCounts();

        $rows = $this->baseQuery()
            ->selectRaw("
                nvr_dvr                                             as nvr_type,
                COUNT(id)                                           as nvr_count,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras
                        ELSE COALESCE(channel, 0)
                    END
                ), 0)                                               as total_cameras,
                COALESCE(SUM(online_cameras),  0)                   as online_cameras,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0)
                        ELSE COALESCE(channel, 0)
                    END
                ), 0)                                               as offline_cameras,
                CASE
                    WHEN COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END), 0) > 0
                    THEN ROUND((SUM(online_cameras) / SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END)) * 100, 2)
                    ELSE 0
                END                                                 as online_percent
            ")
            ->groupBy('nvr_dvr')
            ->get()
            ->map(fn($row) => $this->withCounts([
                'nvr_type'        => strtoupper($row->nvr_type ?? ''),
                'nvr_count'       => (int) $row->nvr_count,
                'total_cameras'   => (int) $row->total_cameras,
                'online_cameras'  => (int) $row->online_cameras,
                'offline_cameras' => (int) $row->offline_cameras,
                'unknown_cameras' => (int) $row->total_cameras - (int) $row->online_cameras - (int) $row->offline_cameras,
                'online_percent'  => (float) $row->online_percent,
            ], $counts->where('type_key', $this->textKey($row->nvr_type))));

        return response()->json([
            'success'      => true,
            'message'      => 'Camera stats by NVR type',
            'generated_at' => now()->toISOString(),
            'data'         => $rows,
        ]);
    }

    // =========================================================
    // GET /api/v1/cameras/alerts
    // =========================================================
    public function alerts(): JsonResponse
    {
        $counts = $this->nvrCounts();

        $rows = $this->baseQuery()
            ->selectRaw("
                id,
                ro_name                                             as region,
                wh_name                                             as warehouse,
                nvr_dvr                                             as nvr_type,
                static_ip,
                CASE
                    WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras
                    ELSE COALESCE(channel, 0)
                END                                                 as total_cameras,
                COALESCE(online_cameras,  0)                        as online_cameras,
                CASE
                    WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0)
                    ELSE COALESCE(channel, 0)
                END                                                 as offline_cameras,
                CASE
                    WHEN (CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END) > 0
                    THEN ROUND((online_cameras / (CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END)) * 100, 2)
                    ELSE 0
                END                                                 as online_percent,
                last_synced_at
            ")
            ->orderByDesc('offline_cameras')
            ->get()
            ->filter(fn($row) => $counts[$row->id]['is_alert'])
            ->map(fn($row) => $this->withCounts([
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
            ], $counts->only([$row->id])))
            ->sortByDesc('offline_cameras')
            ->values();

        return response()->json([
            'success'      => true,
            'message'      => 'Camera alerts',
            'alert_count'  => $rows->count(),
            'generated_at' => now()->toISOString(),
            'data'         => $rows,
        ]);
    }

    // =========================================================
    // GET /api/v1/cameras/all
    // =========================================================
    public function all(): JsonResponse
    {
        $counts = $this->nvrCounts();

        $totals = $this->baseQuery()
            ->selectRaw("
                COUNT(id)                                           as nvr_count,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras
                        ELSE COALESCE(channel, 0)
                    END
                ), 0)                                               as total_cameras,
                COALESCE(SUM(online_cameras),  0)                   as online_cameras,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0)
                        ELSE COALESCE(channel, 0)
                    END
                ), 0)                                               as offline_cameras,
                SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs
            ")->first();

        $total   = $counts->sum('total_cameras');
        $online  = $counts->sum('online_cameras');
        $offline = $counts->sum('offline_cameras');

        $byRegion = $this->baseQuery()
            ->selectRaw("
                ro_name as region, COUNT(id) as nvr_count,
                COALESCE(SUM(CASE WHEN COALESCE(total_cameras,0) > 0 THEN total_cameras ELSE COALESCE(channel,0) END),0) as total_cameras,
                COALESCE(SUM(online_cameras),0) as online_cameras,
                COALESCE(SUM(CASE WHEN COALESCE(total_cameras,0) > 0 THEN COALESCE(offline_cameras,0) ELSE COALESCE(channel,0) END),0) as offline_cameras,
                CASE WHEN COALESCE(SUM(CASE WHEN COALESCE(total_cameras,0) > 0 THEN total_cameras ELSE COALESCE(channel,0) END),0) > 0
                     THEN ROUND((SUM(online_cameras)/SUM(CASE WHEN COALESCE(total_cameras,0) > 0 THEN total_cameras ELSE COALESCE(channel,0) END))*100,2) ELSE 0
                END as online_percent,
                SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs,
                MAX(last_synced_at) as last_synced_at
            ")
            ->groupBy('ro_name')->orderBy('ro_name')->get()
            ->map(fn($r) => $this->withCounts($this->mapRegionRow($r), $counts->where('region_key', $this->textKey($r->region))));

        $byWarehouse = $this->baseQuery()
            ->selectRaw("
                id, ro_name as region, wh_name as warehouse,
                nvr_dvr as nvr_type, static_ip,
                CASE WHEN COALESCE(total_cameras,0) > 0 THEN total_cameras ELSE COALESCE(channel,0) END as total_cameras,
                COALESCE(online_cameras,0) as online_cameras,
                CASE WHEN COALESCE(total_cameras,0) > 0 THEN COALESCE(offline_cameras,0) ELSE COALESCE(channel,0) END as offline_cameras,
                CASE WHEN (CASE WHEN COALESCE(total_cameras,0) > 0 THEN total_cameras ELSE COALESCE(channel,0) END) > 0
                     THEN ROUND((online_cameras/(CASE WHEN COALESCE(total_cameras,0) > 0 THEN total_cameras ELSE COALESCE(channel,0) END))*100,2) ELSE 0
                END as online_percent,
                last_synced_at
            ")
            ->orderBy('ro_name')->orderBy('wh_name')->get()
            ->map(fn($r) => $this->withCounts($this->mapWarehouseRow($r), $counts->only([$r->id])));

        $alerts = $this->baseQuery()
            ->selectRaw("
                id, ro_name as region, wh_name as warehouse,
                nvr_dvr as nvr_type, static_ip,
                CASE WHEN COALESCE(total_cameras,0) > 0 THEN total_cameras ELSE COALESCE(channel,0) END as total_cameras,
                COALESCE(online_cameras,0) as online_cameras,
                CASE WHEN COALESCE(total_cameras,0) > 0 THEN COALESCE(offline_cameras,0) ELSE COALESCE(channel,0) END as offline_cameras,
                last_synced_at
            ")
            ->orderByDesc('offline_cameras')->get()
            ->filter(fn($r) => $counts[$r->id]['is_alert'])
            ->map(fn($r) => $this->withCounts([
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
            ], $counts->only([$r->id])))
            ->sortByDesc('offline_cameras')
            ->values();

        return response()->json([
            'success'      => true,
            'message'      => 'Complete camera status',
            'generated_at' => now()->toISOString(),
            'data'         => [
                'summary' => [
                    'nvr_count'        => (int) $totals->nvr_count,
                    'unreachable_nvrs' => (int) $totals->unreachable_nvrs,
                    'total_cameras'    => $total,
                    'online_cameras'   => $online,
                    'offline_cameras'  => $offline,
                    'unknown_cameras'  => $total - $online - $offline,
                    'online_percent'   => $total > 0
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

    // =========================================================
    // SHARED ROW MAPPERS
    // =========================================================
    private function mapRegionRow($row): array
    {
        return [
            'region'           => $row->region,
            'nvr_count'        => (int) $row->nvr_count,
            'unreachable_nvrs' => (int) $row->unreachable_nvrs,
            'total_cameras'    => (int) $row->total_cameras,
            'online_cameras'   => (int) $row->online_cameras,
            'offline_cameras'  => (int) $row->offline_cameras,
            'unknown_cameras'  => (int) $row->total_cameras - (int) $row->online_cameras - (int) $row->offline_cameras,
            'online_percent'   => (float) $row->online_percent,
            'status'           => (int) $row->offline_cameras > 0 ? 'alert' : 'ok',
            'last_synced_at'   => $row->last_synced_at,
        ];
    }

    private function mapWarehouseRow($row): array
    {
        return [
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
        ];
    }


    // ADD THESE METHODS to your CameraStatusApiController
    // Also add these routes to routes/api.php:
    //
    // Route::get('/by-warehouse-grouped',        [CameraStatusApiController::class, 'byWarehouseGrouped']);
    // Route::get('/search/warehouse-grouped',    [CameraStatusApiController::class, 'searchByWarehouseGrouped']);

    // =========================================================
    // GET /api/v1/cameras/by-warehouse-grouped
    // Combines multiple NVR entries of same warehouse into one.
    // Each warehouse is served whole from whichever source (local DB or
    // external API) reports more online cameras for that warehouse.
    // =========================================================
    public function byWarehouseGrouped(): JsonResponse
    {
        $local = $localError = null;

        try {
            $local = $this->localWarehouseGroupedRows();
        } catch (\Throwable $e) {
            $localError = $e;
            report($e);
        }

        $external = $this->externalWarehouseGroupedRows();

        if ($local === null && $external === null) {
            throw $localError;
        }

        $rows = $local !== null && $external !== null
            ? $this->pickBestWarehouseRows($local, $external)
            : ($local ?? $external);

        return response()->json([
            'success'      => true,
            'message'      => 'Camera stats by warehouse (grouped)',
            'generated_at' => now()->toISOString(),
            'total_warehouses' => $rows->count(),
            'data'         => $rows,
        ]);
    }

    /**
     * For each warehouse keep the complete row with more online cameras (local wins ties).
     * Warehouses present in only one source are kept as they are.
     */
    private function pickBestWarehouseRows(Collection $local, Collection $external): Collection
    {
        [$matches, $remaining] = $this->matchWarehouses($local, $external);

        return $local
            ->map(fn($row, $i) => $matches[$i] !== null && $matches[$i]['online_cameras'] > $row['online_cameras']
                ? $matches[$i]
                : $row)
            ->toBase()
            ->concat($remaining->values())
            ->sort(fn($a, $b) => strcasecmp($a['region'] ?? '', $b['region'] ?? '')
                ?: strcasecmp($a['warehouse'] ?? '', $b['warehouse'] ?? ''))
            ->values();
    }

    /**
     * Pair each local warehouse with its external row.
     * Returns [external row or null per local key, unmatched external rows].
     */
    private function matchWarehouses(Collection $local, Collection $external): array
    {
        $remaining = $external->keyBy(fn($row) => $this->warehouseNameKey($row));
        $matches   = [];

        // Match by name first
        foreach ($local as $i => $row) {
            $matches[$i] = $remaining->pull($this->warehouseNameKey($row));
        }

        // Then match leftovers spelled differently in each source: same region, same NVR IPs
        foreach ($local as $i => $row) {
            if ($matches[$i] !== null || empty($row['nvr_ips'])) {
                continue;
            }

            $candidates = $remaining->filter(
                fn($other) => $this->warehouseIpKey($other) === $this->warehouseIpKey($row)
            );

            if ($candidates->count() === 1) {
                $matches[$i] = $remaining->pull($candidates->keys()->first());
            }
        }

        return [$matches, $remaining];
    }

    /** Region + warehouse name, ignoring case and whitespace. */
    private function warehouseNameKey(array $row): string
    {
        return mb_strtolower(preg_replace('/\s+/', '', $row['region'] . '|' . $row['warehouse']));
    }

    /** Region + the full set of NVR IPs. */
    private function warehouseIpKey(array $row): string
    {
        $ips = $row['nvr_ips'];
        sort($ips);

        return mb_strtolower(trim($row['region'] ?? '')) . '|' . implode(',', $ips);
    }

    private function localWarehouseGroupedRows(): Collection
    {
        return $this->baseQuery()
            ->selectRaw("
            ro_name                                                 as region,
            wh_name                                                 as warehouse,
            COUNT(id)                                               as nvr_count,
            GROUP_CONCAT(DISTINCT nvr_dvr ORDER BY nvr_dvr)        as nvr_types,
            GROUP_CONCAT(DISTINCT static_ip ORDER BY static_ip)    as nvr_ips,
            COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END), 0) as total_cameras,
            COALESCE(SUM(online_cameras),  0)                       as online_cameras,
            COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0) ELSE COALESCE(channel, 0) END), 0) as offline_cameras,
            CASE
                WHEN COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END), 0) > 0
                THEN ROUND((SUM(online_cameras) / SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END)) * 100, 2)
                ELSE 0
            END                                                     as online_percent,
            SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs,
            MAX(last_synced_at)                                     as last_synced_at
        ")
            ->groupBy('ro_name', 'wh_name')
            ->orderBy('ro_name')
            ->orderBy('wh_name')
            ->get()
            ->map(fn($row) => $this->mapGroupedWarehouseRow($row));
    }

    /**
     * Rows from the external API, or null if it is disabled or unavailable.
     * Cached for a minute, failures included, so all endpoints see the same
     * counts and a slow external API does not delay every request.
     */
    private function externalWarehouseGroupedRows(): ?Collection
    {
        $url = config('services.external_cameras.warehouse_grouped_url', self::EXTERNAL_GROUPED_URL);

        // A request carrying this header came from another instance of this app:
        // answer from local data only, so instances never call each other in a loop.
        if (empty($url) || request()->hasHeader(self::LOCAL_ONLY_HEADER)) {
            return null;
        }

        $cacheKey = 'external_warehouse_grouped:' . md5($url);

        try {
            $cached = Cache::get($cacheKey);
        } catch (\Throwable $e) {
            $cached = null;
        }

        if (!is_array($cached)) {
            $cached = $this->fetchExternalWarehouseGroupedRows($url)?->all() ?? [];

            try {
                Cache::put($cacheKey, $cached, 60);
            } catch (\Throwable $e) {
                Log::warning('Could not cache external camera counts: ' . $e->getMessage());
            }
        }

        return $cached === [] ? null : collect($cached);
    }

    /** Null if the request fails, times out or returns an unexpected structure. */
    private function fetchExternalWarehouseGroupedRows(string $url): ?Collection
    {
        try {
            $payload = Http::acceptJson()
                ->withHeaders([self::LOCAL_ONLY_HEADER => '1'])
                ->connectTimeout(3)
                ->timeout((int) config('services.external_cameras.timeout', 8))
                ->get($url)
                ->throw()
                ->json();

            $data = $payload['data'] ?? null;

            if (($payload['success'] ?? null) !== true || !is_array($data) || empty($data)) {
                throw new \UnexpectedValueException('Unexpected or empty payload');
            }

            return collect($data)
                ->map(fn($row) => $this->normalizeExternalWarehouseRow($row))
                ->unique(fn($row) => $this->warehouseNameKey($row))
                ->values();
        } catch (\Throwable $e) {
            Log::warning('External by-warehouse-grouped API unavailable: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Keep exactly the fields mapGroupedWarehouseRow() returns, in the same order.
     */
    private function normalizeExternalWarehouseRow($row): array
    {
        $fields = [
            'region', 'warehouse', 'nvr_count', 'nvr_types', 'nvr_ips', 'unreachable_nvrs',
            'total_cameras', 'online_cameras', 'offline_cameras', 'unknown_cameras',
            'online_percent', 'nvr_reachable', 'status', 'last_synced_at',
        ];
        $numeric = [
            'nvr_count', 'unreachable_nvrs', 'total_cameras', 'online_cameras',
            'offline_cameras', 'unknown_cameras', 'online_percent',
        ];

        $normalized = [];

        foreach ($fields as $field) {
            if (!is_array($row) || !array_key_exists($field, $row)) {
                throw new \UnexpectedValueException("Row is missing field \"{$field}\"");
            }

            $value = $row[$field];
            $valid = match (true) {
                in_array($field, $numeric, true)                 => is_int($value) || is_float($value),
                in_array($field, ['nvr_types', 'nvr_ips'], true) => is_array($value),
                $field === 'nvr_reachable'                       => is_bool($value),
                $field === 'status'                              => is_string($value),
                default                                          => is_string($value) || $value === null,
            };

            if (!$valid) {
                throw new \UnexpectedValueException("Row has an invalid \"{$field}\" value");
            }

            $normalized[$field] = $value;
        }

        return $normalized;
    }

    // =========================================================
    // GET /api/v1/cameras/search/warehouse-grouped?q=Kashipur
    // GET /api/v1/cameras/search/warehouse-grouped?q=Kashipur&region=North
    // GET /api/v1/cameras/search/warehouse-grouped?q=Kashipur&exact=1
    // =========================================================
    public function searchByWarehouseGrouped(Request $request): JsonResponse
    {
        $query  = trim($request->input('q', ''));
        $region = trim($request->input('region', ''));
        $exact  = $request->boolean('exact', false);

        if (empty($query)) {
            return response()->json([
                'success' => false,
                'message' => 'Query parameter "q" is required.',
                'data'    => [],
            ], 422);
        }

        $counts  = $this->nvrCounts();
        $dbQuery = $this->baseQuery();

        // Filter by warehouse name
        if ($exact) {
            $dbQuery->where('wh_name', $query);
        } else {
            $dbQuery->where('wh_name', 'LIKE', "%{$query}%");
        }

        // Optional region filter
        if (!empty($region)) {
            $dbQuery->where('ro_name', 'LIKE', "%{$region}%");
        }

        $rows = $dbQuery->selectRaw("
            ro_name                                                 as region,
            wh_name                                                 as warehouse,
            COUNT(id)                                               as nvr_count,
            GROUP_CONCAT(DISTINCT nvr_dvr ORDER BY nvr_dvr)        as nvr_types,
            GROUP_CONCAT(DISTINCT static_ip ORDER BY static_ip)    as nvr_ips,
            COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END), 0) as total_cameras,
            COALESCE(SUM(online_cameras),  0)                       as online_cameras,
            COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0) ELSE COALESCE(channel, 0) END), 0) as offline_cameras,
            CASE
                WHEN COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END), 0) > 0
                THEN ROUND((SUM(online_cameras) / SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END)) * 100, 2)
                ELSE 0
            END                                                     as online_percent,
            SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs,
            MAX(last_synced_at)                                     as last_synced_at
        ")
            ->groupBy('ro_name', 'wh_name')
            ->orderBy('ro_name')
            ->orderBy('wh_name')
            ->get()
            ->map(fn($row) => $this->withCounts($this->mapGroupedWarehouseRow($row), $counts->where('warehouse_key', $this->textKey($row->region, $row->warehouse))));

        // Aggregate summary across search results
        $summary = [
            'matched_warehouses' => $rows->count(),
            'total_nvrs'         => $rows->sum('nvr_count'),
            'total_cameras'      => $rows->sum('total_cameras'),
            'online_cameras'     => $rows->sum('online_cameras'),
            'offline_cameras'    => $rows->sum('offline_cameras'),
            'unknown_cameras'    => $rows->sum('unknown_cameras'),
            'unreachable_nvrs'   => $rows->sum('unreachable_nvrs'),
            'online_percent'     => $rows->sum('total_cameras') > 0
                ? round(($rows->sum('online_cameras') / $rows->sum('total_cameras')) * 100, 2)
                : 0,
        ];

        return response()->json([
            'success'      => true,
            'message'      => "Warehouse search results for \"{$query}\"",
            'query'        => $query,
            'region'       => $region ?: null,
            'match_type'   => $exact ? 'exact' : 'partial',
            'result_count' => $rows->count(),
            'generated_at' => now()->toISOString(),
            'data'         => [
                'summary'    => $summary,
                'warehouses' => $rows,
            ],
        ]);
    }

    // =========================================================
    // PRIVATE — Grouped warehouse row mapper
    // =========================================================
    private function mapGroupedWarehouseRow($row): array
    {
        $total   = (int) $row->total_cameras;
        $online  = (int) $row->online_cameras;
        $offline = (int) $row->offline_cameras;

        // nvr_types = "cpplus,hikvision" → ['CPPLUS', 'HIKVISION']
        $nvrTypes = collect(explode(',', $row->nvr_types ?? ''))
            ->map(fn($t) => strtoupper(trim($t)))
            ->filter()
            ->values()
            ->toArray();

        // nvr_ips = "103.x.x.x,117.x.x.x" → ['103.x.x.x', '117.x.x.x']
        $nvrIps = collect(explode(',', $row->nvr_ips ?? ''))
            ->map(fn($ip) => trim($ip))
            ->filter()
            ->values()
            ->toArray();

        $unreachable = (int) $row->unreachable_nvrs;
        $nvrCount    = (int) $row->nvr_count;

        // Status logic:
        // unreachable = all NVRs in this warehouse are unreachable
        // alert       = at least one camera offline
        // ok          = all cameras online
        $status = match (true) {
            $unreachable === $nvrCount => 'unreachable',
            $offline > 0               => 'alert',
            default                    => 'ok',
        };

        return [
            'region'           => $row->region,
            'warehouse'        => $row->warehouse,
            'nvr_count'        => $nvrCount,
            'nvr_types'        => $nvrTypes,
            'nvr_ips'          => $nvrIps,
            'unreachable_nvrs' => $unreachable,
            'total_cameras'    => $total,
            'online_cameras'   => $online,
            'offline_cameras'  => $offline,
            'unknown_cameras'  => $total - $online - $offline,
            'online_percent'   => (float) $row->online_percent,
            'nvr_reachable'    => $unreachable < $nvrCount,
            'status'           => $status,
            'last_synced_at'   => $row->last_synced_at,
        ];
    }

    // =========================================================
    // GET /api/v1/cameras/search/region-grouped?q=North
    // GET /api/v1/cameras/search/region-grouped?q=North&exact=1
    // =========================================================
    public function searchByRegionGrouped(Request $request): JsonResponse
    {
        $query = trim($request->input('q', ''));
        $exact = $request->boolean('exact', false);

        if (empty($query)) {
            return response()->json([
                'success' => false,
                'message' => 'Query parameter "q" is required.',
                'data'    => [],
            ], 422);
        }

        $counts  = $this->nvrCounts();
        $dbQuery = $this->baseQuery();

        if ($exact) {
            $dbQuery->where('ro_name', $query);
        } else {
            $dbQuery->where('ro_name', 'LIKE', "%{$query}%");
        }

        // Region level — grouped
        $regions = (clone $dbQuery)
            ->selectRaw("
            ro_name                                                 as region,
            COUNT(id)                                               as nvr_count,
            COUNT(DISTINCT wh_name)                                 as warehouse_count,
            GROUP_CONCAT(DISTINCT nvr_dvr ORDER BY nvr_dvr)        as nvr_types,
            COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END), 0) as total_cameras,
            COALESCE(SUM(online_cameras),  0)                       as online_cameras,
            COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0) ELSE COALESCE(channel, 0) END), 0) as offline_cameras,
            CASE
                WHEN COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END), 0) > 0
                THEN ROUND((SUM(online_cameras) / SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END)) * 100, 2)
                ELSE 0
            END                                                     as online_percent,
            SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs,
            MAX(last_synced_at)                                     as last_synced_at
        ")
            ->groupBy('ro_name')
            ->orderBy('ro_name')
            ->get()
            ->map(fn($row) => $this->withCounts($this->mapGroupedRegionRow($row), $counts->where('region_key', $this->textKey($row->region))));

        // Warehouse level — grouped by wh_name under matched regions
        $regionNames = $regions->pluck('region')->toArray();

        $warehouses = [];
        if (!empty($regionNames)) {
            $warehouses = $this->baseQuery()
                ->whereIn('ro_name', $regionNames)
                ->selectRaw("
                ro_name                                             as region,
                wh_name                                             as warehouse,
                COUNT(id)                                           as nvr_count,
                GROUP_CONCAT(DISTINCT nvr_dvr ORDER BY nvr_dvr)    as nvr_types,
                GROUP_CONCAT(DISTINCT static_ip ORDER BY static_ip) as nvr_ips,
                COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END), 0) as total_cameras,
                COALESCE(SUM(online_cameras),  0)                   as online_cameras,
                COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0) ELSE COALESCE(channel, 0) END), 0) as offline_cameras,
                CASE
                    WHEN COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END), 0) > 0
                    THEN ROUND((SUM(online_cameras) / SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END)) * 100, 2)
                    ELSE 0
                END                                                 as online_percent,
                SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs,
                MAX(last_synced_at)                                 as last_synced_at
            ")
                ->groupBy('ro_name', 'wh_name')
                ->orderBy('ro_name')
                ->orderBy('wh_name')
                ->get()
                ->map(fn($row) => $this->withCounts($this->mapGroupedWarehouseRow($row), $counts->where('warehouse_key', $this->textKey($row->region, $row->warehouse))));
        }

        // Summary across all matched regions
        $summary = [
            'matched_regions'  => $regions->count(),
            'total_warehouses' => $regions->sum('warehouse_count'),
            'total_nvrs'       => $regions->sum('nvr_count'),
            'unreachable_nvrs' => $regions->sum('unreachable_nvrs'),
            'total_cameras'    => $regions->sum('total_cameras'),
            'online_cameras'   => $regions->sum('online_cameras'),
            'offline_cameras'  => $regions->sum('offline_cameras'),
            'unknown_cameras'  => $regions->sum('unknown_cameras'),
            'online_percent'   => $regions->sum('total_cameras') > 0
                ? round(($regions->sum('online_cameras') / $regions->sum('total_cameras')) * 100, 2)
                : 0,
        ];

        return response()->json([
            'success'      => true,
            'message'      => "Region search results for \"{$query}\"",
            'query'        => $query,
            'match_type'   => $exact ? 'exact' : 'partial',
            'result_count' => $regions->count(),
            'generated_at' => now()->toISOString(),
            'data'         => [
                'summary'    => $summary,
                'regions'    => $regions,
                'warehouses' => $warehouses,
            ],
        ]);
    }

    // =========================================================
    // GET /api/v1/cameras/by-region-grouped
    // Region level grouped with warehouse count + nvr_types
    // =========================================================
    public function byRegionGrouped(): JsonResponse
    {
        $counts = $this->nvrCounts();

        $rows = $this->baseQuery()
            ->selectRaw("
            ro_name                                                 as region,
            COUNT(id)                                               as nvr_count,
            COUNT(DISTINCT wh_name)                                 as warehouse_count,
            GROUP_CONCAT(DISTINCT nvr_dvr ORDER BY nvr_dvr)        as nvr_types,
            COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END), 0) as total_cameras,
            COALESCE(SUM(online_cameras),  0)                       as online_cameras,
            COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN COALESCE(offline_cameras, 0) ELSE COALESCE(channel, 0) END), 0) as offline_cameras,
            CASE
                WHEN COALESCE(SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END), 0) > 0
                THEN ROUND((SUM(online_cameras) / SUM(CASE WHEN COALESCE(total_cameras, 0) > 0 THEN total_cameras ELSE COALESCE(channel, 0) END)) * 100, 2)
                ELSE 0
            END                                                     as online_percent,
            SUM(CASE WHEN last_synced_at IS NULL THEN 1 ELSE 0 END) as unreachable_nvrs,
            MAX(last_synced_at)                                     as last_synced_at
        ")
            ->groupBy('ro_name')
            ->orderBy('ro_name')
            ->get()
            ->map(fn($row) => $this->withCounts($this->mapGroupedRegionRow($row), $counts->where('region_key', $this->textKey($row->region))));

        return response()->json([
            'success'         => true,
            'message'         => 'Camera stats by region (grouped)',
            'generated_at'    => now()->toISOString(),
            'total_regions'   => $rows->count(),
            'data'            => $rows,
        ]);
    }

    // =========================================================
    // PRIVATE — Grouped region row mapper
    // =========================================================
    private function mapGroupedRegionRow($row): array
    {
        $total   = (int) $row->total_cameras;
        $online  = (int) $row->online_cameras;
        $offline = (int) $row->offline_cameras;

        $nvrTypes = collect(explode(',', $row->nvr_types ?? ''))
            ->map(fn($t) => strtoupper(trim($t)))
            ->filter()
            ->unique()
            ->values()
            ->toArray();

        $unreachable = (int) $row->unreachable_nvrs;
        $nvrCount    = (int) $row->nvr_count;

        return [
            'region'           => $row->region,
            'nvr_count'        => $nvrCount,
            'warehouse_count'  => (int) $row->warehouse_count,
            'nvr_types'        => $nvrTypes,
            'unreachable_nvrs' => $unreachable,
            'total_cameras'    => $total,
            'online_cameras'   => $online,
            'offline_cameras'  => $offline,
            'unknown_cameras'  => $total - $online - $offline,
            'online_percent'   => (float) $row->online_percent,
            'nvr_reachable'    => $unreachable < $nvrCount,
            'status'           => match (true) {
                $unreachable === $nvrCount => 'unreachable',
                $offline > 0               => 'alert',
                default                    => 'ok',
            },
            'last_synced_at'   => $row->last_synced_at,
        ];
    }

    public function history(int $nvrId, Request $request): JsonResponse
{
    $days = (int) $request->input('days', 7);

    $snapshots = LiveStreamDailySnapshot::where('live_stream_id', $nvrId)
        ->where('snapshot_date', '>=', Carbon::today()->subDays($days))
        ->orderBy('snapshot_date')
        ->get()
        ->map(fn($s) => [
            'date'            => $s->snapshot_date->toDateString(),
            'total_cameras'   => $s->total_cameras,
            'online_cameras'  => $s->online_cameras,
            'offline_cameras' => $s->offline_cameras,
            'online_percent'  => $s->total_cameras > 0
                ? round(($s->online_cameras / $s->total_cameras) * 100, 2)
                : 0,
        ]);

    return response()->json([
        'success'  => true,
        'nvr_id'   => $nvrId,
        'days'     => $days,
        'data'     => $snapshots,
    ]);
}
}
