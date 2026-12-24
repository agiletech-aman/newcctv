<?php

namespace App\Services;

use App\Models\LiveStream;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MediaMtxStatusService
{
    protected string $apiBase;
    protected string $hlsBase;
    protected string $pathPrefix;
    protected int $batchSize = 4;      // match realistic NVR concurrent session cap
    protected int $settleMs = 5000;    // give more time per batch

    protected int $pollIntervalMs = 3000;
    protected int $pollAttempts   = 6;

    public function __construct()
    {
        $this->apiBase    = config('services.mediamtx.api_url', 'http://127.0.0.1:9997');
        $this->hlsBase    = config('services.mediamtx.hls_url', 'http://127.0.0.1:8888');
        $this->pathPrefix = config('services.mediamtx.path_prefix', 'new'); // matches generator hardcode
    }

    public function syncAll(): void
    {
        LiveStream::chunk(50, function ($streams) {
            foreach ($streams as $nvr) {
                $this->syncOne($nvr);
            }
        });
    }

    public function syncOnePublic(LiveStream $nvr): void
    {
        $this->syncOne($nvr);
    }

    /**
     * Return online count only, no DB write. Used by combined service.
     */
    public function getOnlineCount(LiveStream $nvr): int
    {
        $total = (int) trim($nvr->channel);
        if ($total <= 0) return 0;

        $pathNames = collect(range(1, $total))
            ->map(fn($ch) => $this->buildPathName($nvr, $ch))
            ->all();

        $this->triggerPulls($pathNames);

        $onlinePaths = [];

        for ($i = 0; $i < $this->pollAttempts; $i++) {
            usleep($this->pollIntervalMs * 1000);

            $statuses = $this->fetchPathStatuses($pathNames);
            foreach ($statuses as $path => $ready) {
                if ($ready) {
                    $onlinePaths[$path] = true;
                }
            }

            if (count($onlinePaths) === $total) break;
        }

        return count($onlinePaths);
    }

    /**
     * Probe one channel's MediaMTX path ready state. Delegates to probeChannelsReadyMap.
     */
    public function probeChannelReady(LiveStream $nvr, int $ch): bool
    {
        return $this->probeChannelsReadyMap($nvr, [$ch])[$ch] ?? false;
    }

    /**
     * Batch version: trigger pulls + poll for many channels in one cycle instead
     * of one full poll cycle per channel. Reused by CameraDetailsSyncService.
     */
    public function probeChannelsReadyMap(LiveStream $nvr, array $channels): array
    {
        if (empty($channels)) return [];

        $pathToCh  = [];
        $pathNames = [];
        foreach ($channels as $ch) {
            $path = $this->buildPathName($nvr, $ch);
            $pathNames[]        = $path;
            $pathToCh[$path]    = $ch;
        }

        $this->triggerPulls($pathNames);

        $onlinePaths = [];
        for ($i = 0; $i < $this->pollAttempts; $i++) {
            usleep($this->pollIntervalMs * 1000);

            $statuses = $this->fetchPathStatuses($pathNames);
            foreach ($statuses as $path => $ready) {
                if ($ready) $onlinePaths[$path] = true;
            }

            if (count($onlinePaths) === count($pathNames)) break;
        }

        $result = [];
        foreach ($pathNames as $path) {
            $result[$pathToCh[$path]] = $onlinePaths[$path] ?? false;
        }
        return $result;
    }

//    protected function syncOne(LiveStream $nvr): void
//    {
//        $total = (int) trim($nvr->channel);
//        if ($total <= 0) return;
//
//        $online = $this->getOnlineCount($nvr);
//
//        $nvr->update([
//            'total_cameras'   => $total,
//            'online_cameras'  => $online,
//            'offline_cameras' => $total - $online,
//            'last_synced_at'  => now(),
//        ]);
//    }

protected function syncOne(LiveStream $nvr): void
{
    $total = (int) trim($nvr->channel);
    if ($total <= 0) return;

    // total/online/offline_cameras ab CameraDetailsSyncService::updateLiveStreamCounts()
    // se derive hote hain (camera_details table se), yahan se nahi likhte.
    $this->getOnlineCount($nvr);

    $nvr->update([
        'last_synced_at'  => now(),
    ]);
}

    protected function triggerPulls(array $pathNames): void
    {
        $responses = Http::pool(function ($pool) use ($pathNames) {
            foreach ($pathNames as $path) {
                $pool->as($path)->timeout(8)->get("{$this->hlsBase}/{$path}/index.m3u8");
            }
        });

        foreach ($responses as $key => $response) {
            if ($response instanceof \Throwable) {
                Log::warning("pull failed for {$key}: " . $response->getMessage());
            }
        }
    }

    protected function fetchPathStatus(string $pathName): bool
    {
        try {
            $res = Http::timeout(3)->get("{$this->apiBase}/v3/paths/get/{$pathName}");
            if ($res->successful()) {
                return $res->json('ready') ?? false;
            }
        } catch (\Throwable $e) {
            // path not found or unreachable, treat as offline
        }
        return false;
    }

    protected function fetchPathStatuses(array $pathNames): array
    {
        $responses = Http::pool(function ($pool) use ($pathNames) {
            foreach ($pathNames as $path) {
                $pool->as($path)->timeout(5)->get("{$this->apiBase}/v3/paths/get/{$path}");
            }
        });

        $result = [];
        foreach ($pathNames as $path) {
            $res = $responses[$path] ?? null;
            $result[$path] = ($res && !($res instanceof \Throwable) && $res->successful())
                ? ($res->json('ready') ?? false)
                : false;
        }
        return $result;
    }

    protected function buildPathName(LiveStream $nvr, int $ch): string
    {
        $ro = $nvr->ro_slug ?: $this->slug($nvr->ro_name ?? 'ro');
        $wh = $nvr->wh_slug ?: $this->slug($nvr->wh_name ?? 'wh');

        return "{$this->pathPrefix}/{$ro}/{$wh}/{$nvr->id}/ch{$ch}";
    }

    private function slug(string $value): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/', '-', trim($value)));
    }
}
