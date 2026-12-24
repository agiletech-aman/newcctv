<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Live progress of app:sync-camera-details, shared through the cache so the
 * web page can show it while the command runs in another process.
 *
 *   all NVRs  -> key "camera_sync:all"
 *   one NVR   -> key "camera_sync:nvr:{id}"   (php artisan app:sync-camera-details --id=X)
 */
class SyncProgress
{
    /** A run that has not reported anything for this long is treated as dead (killed / crashed). */
    public const STALE_MINUTES = 30;

    private const TTL = 86400 * 3;

    public function __construct(private string $key = 'camera_sync:all') {}

    public static function all(): self
    {
        return new self('camera_sync:all');
    }

    public static function nvr(int $id): self
    {
        return new self("camera_sync:nvr:{$id}");
    }

    public function get(): array
    {
        $p = Cache::get($this->key, []);
        $p['running'] = $this->isRunning($p);
        $p['busy']    = $p['running']
            || (($p['status'] ?? null) === 'queued' && now()->timestamp - ($p['heartbeat'] ?? 0) < 120);
        if (($p['status'] ?? null) === 'running' && !$p['running']) {
            $p['status'] = 'stopped'; // no heartbeat: process was killed
        }
        $p['percent'] = $this->percent($p);
        return $p;
    }

    public function isRunning(?array $p = null): bool
    {
        $p ??= Cache::get($this->key, []);
        return ($p['status'] ?? null) === 'running'
            && isset($p['heartbeat'])
            && now()->timestamp - $p['heartbeat'] < self::STALE_MINUTES * 60;
    }

    /** Set by the Resync button; the command turns it into "running" when it starts. */
    public function queue(int $totalNvrs): void
    {
        $this->put([
            'status' => 'queued', 'source' => 'manual', 'started_at' => now()->toDateTimeString(),
            'total' => $totalNvrs, 'done' => 0, 'current' => null, 'cam_done' => 0, 'cam_total' => 0,
        ]);
    }

    /** Running, or queued less than 2 minutes ago (the process should have started by then). */
    public function isBusy(): bool
    {
        $p = Cache::get($this->key, []);
        return $this->isRunning($p)
            || (($p['status'] ?? null) === 'queued' && now()->timestamp - ($p['heartbeat'] ?? 0) < 120);
    }

    public function start(int $totalNvrs, string $source = 'schedule'): void
    {
        $this->put([
            'status'     => 'running',
            'source'     => $source,
            'started_at' => now()->toDateTimeString(),
            'total'      => $totalNvrs,
            'done'       => 0,
            'current'    => null,
            'cam_done'   => 0,
            'cam_total'  => 0,
            'stop_requested' => false,
            'pid'        => getmypid(),
        ]);
    }

    public function nvrStarted(int $index, string $label): void
    {
        $this->merge(['done' => $index, 'current' => $label, 'cam_done' => 0, 'cam_total' => 0]);
    }

    public function camera(int $done, int $total): void
    {
        $this->merge(['cam_done' => $done, 'cam_total' => $total]);
    }

    /** Ask the running command to stop; it checks this after every camera. */
    public function requestStop(): void
    {
        $this->merge(['stop_requested' => true]);
    }

    public function stopRequested(): bool
    {
        return (bool) (Cache::get($this->key, [])['stop_requested'] ?? false);
    }

    public function finish(string $status = 'finished'): void
    {
        $p = Cache::get($this->key, []);
        $this->merge([
            'status'      => $status,
            'done'        => $status === 'finished' ? ($p['total'] ?? 0) : ($p['done'] ?? 0),
            'current'     => null,
            'finished_at' => now()->toDateTimeString(),
        ]);
    }

    private function percent(array $p): float
    {
        $total = (int) ($p['total'] ?? 0);
        if ($total === 0) return 0;
        if (($p['status'] ?? null) === 'finished') return 100;

        $camFraction = ($p['cam_total'] ?? 0) > 0 ? $p['cam_done'] / $p['cam_total'] : 0;
        return round(min(100, (($p['done'] ?? 0) + $camFraction) / $total * 100), 1);
    }

    private function merge(array $data): void
    {
        $this->put(array_merge(Cache::get($this->key, []), $data));
    }

    private function put(array $data): void
    {
        $data['heartbeat'] = now()->timestamp;
        Cache::put($this->key, $data, self::TTL);
    }
}
