<?php

namespace App\Services;

use App\Models\LiveStream;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class RtspProbeStatusService
{
    protected int $timeoutSec = 5;
    protected int $concurrency = 10; // parallel ffprobe procs per NVR batch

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
        $total = (int) $nvr->channel;
        if ($total <= 0) return 0;

        return $this->probeChannels($nvr, $total);
    }

    protected function syncOne(LiveStream $nvr): void
    {
        $total = (int) $nvr->channel; // confirm: count or CSV list
        if ($total <= 0) return;

        $online = $this->probeChannels($nvr, $total);

        $nvr->update([
            'total_cameras'   => $total,
            'online_cameras'  => $online,
            'offline_cameras' => $total - $online,
            'last_synced_at'  => now(),
        ]);
    }

    /**
     * Probe one channel, true/false online. Delegates to probeChannelsMap.
     */
    public function probeChannel(LiveStream $nvr, int $ch): bool
    {
        return $this->probeChannelsMap($nvr, [$ch])[$ch] ?? false;
    }

    /**
     * Probe many channels in parallel batches, return [ch => bool]. Reused by
     * CameraDetailsSyncService so it doesn't re-probe one channel at a time.
     */
    public function probeChannelsMap(LiveStream $nvr, array $channels): array
    {
        $result = [];
        $batches = array_chunk($channels, $this->concurrency);

        foreach ($batches as $batch) {
            $processes = [];

            foreach ($batch as $ch) {
                $rtsp = $this->buildRtspUrl($nvr, $ch);
                $process = new Process([
                    'ffprobe', '-v', 'quiet',
                    '-rtsp_transport', 'tcp',
                    '-timeout', (string)($this->timeoutSec * 1000000),
                    '-i', $rtsp,
                    '-show_entries', 'stream=codec_type',
                    '-of', 'csv=p=0',
                ]);
                $process->setTimeout($this->timeoutSec + 2);
                $process->start();
                $processes[$ch] = $process;
            }

            foreach ($processes as $ch => $process) {
                try {
                    $process->wait();
                    $result[$ch] = $process->isSuccessful() && trim($process->getOutput()) !== '';
                } catch (\Throwable $e) {
                    Log::warning("probe failed nvr={$nvr->id} ch={$ch}: {$e->getMessage()}");
                    $result[$ch] = false;
                }
            }
        }

        return $result;
    }

    protected function probeChannels(LiveStream $nvr, int $total): int
    {
        return count(array_filter($this->probeChannelsMap($nvr, range(1, $total))));
    }

    protected function buildRtspUrl(LiveStream $nvr, int $ch): string
    {
        $user = $nvr->username;
        $pass = rawurlencode($nvr->password);
        $ip   = $nvr->static_ip;
        $port = $nvr->port;

        $type = strtolower($nvr->nvr_dvr ?? $nvr->nvr_type ?? '');

        if (str_contains($type, 'nvr')) {
            $chCode = ($ch * 100) + 1; // main stream; use +2 for substream
            return "rtsp://{$user}:{$pass}@{$ip}:{$port}/Streaming/Channels/{$chCode}";
        }

        // default: CP Plus / Dahua-style
        return "rtsp://{$user}:{$pass}@{$ip}:{$port}/cam/realmonitor?channel={$ch}&subtype=1";
    }
}
