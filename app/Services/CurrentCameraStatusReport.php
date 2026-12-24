<?php

namespace App\Services;

use App\Models\LiveStream;
use App\Models\LiveStreamDailySnapshot02;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

class CurrentCameraStatusReport
{
    public function dates(string $dateFrom, string $dateTo): Collection
    {
        return collect(CarbonPeriod::create($dateFrom, $dateTo))
            ->map(fn (Carbon $date) => $date->toDateString())
            ->values();
    }

    /**
     * Return one row per warehouse with three camera columns for every date.
     */
    public function dateWiseRows(string $dateFrom, string $dateTo): Collection
    {
        $streams = LiveStream::query()
            ->orderBy('ro_name')
            ->orderBy('wh_name')
            ->get();
        $dates = $this->dates($dateFrom, $dateTo);
        $snapshots = LiveStreamDailySnapshot02::query()
            ->whereIn('live_stream_id', $streams->pluck('id'))
            ->whereDate('snapshot_date', '>=', $dateFrom)
            ->whereDate('snapshot_date', '<=', $dateTo)
            ->get()
            ->keyBy(fn ($snapshot) => $snapshot->live_stream_id . '|' . Carbon::parse($snapshot->snapshot_date)->toDateString());

        return $streams
            ->groupBy(fn (LiveStream $stream) => $stream->ro_name . '|' . $stream->wh_name)
            ->map(function (Collection $warehouseStreams) use ($dates, $snapshots) {
                $first = $warehouseStreams->first();
                $dailyStatuses = [];
                $lastSyncedAt = $warehouseStreams
                    ->pluck('last_synced_at')
                    ->filter()
                    ->map(fn ($syncedAt) => Carbon::parse($syncedAt))
                    ->sortDesc()
                    ->first();

                foreach ($dates as $date) {
                    $total = 0;
                    $online = 0;
                    $offline = 0;
                    $createdAt = null;
                    $updatedAt = null;

                    foreach ($warehouseStreams as $stream) {
                        $snapshot = $snapshots->get($stream->id . '|' . $date);

                        if ($snapshot && (int) $snapshot->total_cameras > 0) {
                            $streamTotal = (int) $snapshot->total_cameras;
                            $streamOnline = (int) $snapshot->online_cameras;
                            $streamOffline = (int) $snapshot->offline_cameras;
                        } else {
                            $streamTotal = (int) $stream->channel;
                            $streamOnline = 0;
                            $streamOffline = $streamTotal;
                        }

                        $total += $streamTotal;
                        $online += $streamOnline;
                        $offline += $streamOffline;

                        if ($snapshot?->created_at && (!$createdAt || $snapshot->created_at->gt($createdAt))) {
                            $createdAt = $snapshot->created_at;
                        }

                        if ($snapshot?->updated_at && (!$updatedAt || $snapshot->updated_at->gt($updatedAt))) {
                            $updatedAt = $snapshot->updated_at;
                        }
                    }

                    $dailyStatuses[$date] = [
                        'total' => $total,
                        'online' => $online,
                        'offline' => $offline,
                        'created_at' => $createdAt,
                        'updated_at' => $updatedAt,
                    ];
                }

                return (object) [
                    'region' => $first->ro_name,
                    'warehouse' => $first->wh_name,
                    'live_total_cameras' => (int) $warehouseStreams->sum('total_cameras'),
                    'live_online_cameras' => (int) $warehouseStreams->sum('online_cameras'),
                    'live_offline_cameras' => (int) $warehouseStreams->sum('offline_cameras'),
                    'live_last_synced_at' => $lastSyncedAt,
                    'daily_statuses' => $dailyStatuses,
                ];
            })
            ->values();
    }

    /**
     * Return one current-status row per warehouse.
     */
    public function rows(
        ?string $region = null,
        ?string $warehouse = null,
        ?string $dateFrom = null,
        ?string $dateTo = null
    ): Collection
    {
        $streams = LiveStream::query()
            ->when($region, fn ($query) => $query->where('ro_name', $region))
            ->when($warehouse, fn ($query) => $query->where('wh_name', $warehouse))
            ->orderBy('ro_name')
            ->orderBy('wh_name')
            ->get();

        $isDateFiltered = filled($dateFrom) || filled($dateTo);
        $filteredSnapshots = null;

        if ($isDateFiltered) {
            $filteredSnapshots = LiveStreamDailySnapshot02::query()
                ->whereIn('live_stream_id', $streams->pluck('id'))
                ->when($dateFrom, fn ($query) => $query->whereDate('snapshot_date', '>=', $dateFrom))
                ->when($dateTo, fn ($query) => $query->whereDate('snapshot_date', '<=', $dateTo))
                ->orderByDesc('snapshot_date')
                ->orderByDesc('updated_at')
                ->get()
                ->groupBy('live_stream_id')
                ->map(fn (Collection $snapshots) => $snapshots->first());
        } else {
            $streams->load('latestSnapshot');
        }

        return $streams
            ->groupBy(fn (LiveStream $stream) => $stream->ro_name . '|' . $stream->wh_name)
            ->map(function (Collection $warehouseStreams) use ($filteredSnapshots, $isDateFiltered) {
                $first = $warehouseStreams->first();
                $total = 0;
                $online = 0;
                $offline = 0;
                $createdAt = null;
                $updatedAt = null;

                foreach ($warehouseStreams as $stream) {
                    $snapshot = $isDateFiltered
                        ? $filteredSnapshots->get($stream->id)
                        : $stream->latestSnapshot;

                    if ($snapshot && (int) $snapshot->total_cameras > 0) {
                        $streamTotal = (int) $snapshot->total_cameras;
                        $streamOnline = (int) $snapshot->online_cameras;
                        $streamOffline = (int) $snapshot->offline_cameras;
                    } elseif (!$isDateFiltered) {
                        $streamTotal = (int) ($stream->total_cameras ?: $stream->channel);
                        $streamOnline = (int) $stream->online_cameras;
                        $streamOffline = (int) $stream->offline_cameras;
                    } else {
                        // Match the monthly report fallback when no snapshot was
                        // captured for this warehouse in the selected date range.
                        $streamTotal = (int) $stream->channel;
                        $streamOnline = 0;
                        $streamOffline = $streamTotal;
                    }

                    $rowCreatedAt = $snapshot?->created_at ?: ($isDateFiltered ? null : $stream->created_at);
                    $rowUpdatedAt = $snapshot?->updated_at ?: ($isDateFiltered ? null : ($stream->last_synced_at ?: $stream->updated_at));
                    $rowCreatedAt = $rowCreatedAt ? Carbon::parse($rowCreatedAt) : null;
                    $rowUpdatedAt = $rowUpdatedAt ? Carbon::parse($rowUpdatedAt) : null;

                    // Keep the three camera figures internally consistent when an
                    // older/imported record does not contain an offline count.
                    if ($streamOffline === 0 && $streamTotal > $streamOnline) {
                        $streamOffline = $streamTotal - $streamOnline;
                    }

                    $total += $streamTotal;
                    $online += $streamOnline;
                    $offline += $streamOffline;

                    if ($rowCreatedAt && (!$createdAt || $rowCreatedAt->gt($createdAt))) {
                        $createdAt = $rowCreatedAt;
                    }

                    if ($rowUpdatedAt && (!$updatedAt || $rowUpdatedAt->gt($updatedAt))) {
                        $updatedAt = $rowUpdatedAt;
                    }
                }

                return (object) [
                    'region' => $first->ro_name,
                    'warehouse' => $first->wh_name,
                    'total_cameras' => $total,
                    'online_cameras' => $online,
                    'offline_cameras' => $offline,
                    'created_at' => $createdAt,
                    'updated_at' => $updatedAt,
                ];
            })
            ->values();
    }
}
