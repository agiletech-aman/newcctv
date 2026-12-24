<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\LiveStream;

class CpPlusService
{
    private function baseUrl(LiveStream $nvr): string
    {
        $port = $nvr->http_port ?? $nvr->port;
        return "http://{$nvr->static_ip}:{$port}";
    }

    private function client(LiveStream $nvr)
    {
        return Http::withDigestAuth($nvr->username, $nvr->password)
            ->timeout(10);
    }

    public function getCameraStatus(LiveStream $nvr): array
    {
        try {
            $base = $this->baseUrl($nvr);

            $titleRes = $this->client($nvr)
                ->get("{$base}/cgi-bin/configManager.cgi?action=getConfig&name=ChannelTitle");

            $deviceRes = $this->client($nvr)
                ->get("{$base}/cgi-bin/configManager.cgi?action=getConfig&name=RemoteDevice");

            if ($titleRes->failed() || $deviceRes->failed()) {
                Log::warning("CP Plus NVR unreachable: {$nvr->wh_name} ({$nvr->static_ip})");
                return $this->emptyResult();
            }

            $names   = $this->parseChannelTitles($titleRes->body());
            $devices = $this->parseRemoteDevices($deviceRes->body());

            return $this->buildCameraList($nvr, $names, $devices);

        } catch (\Exception $e) {
            Log::error("CP Plus error [{$nvr->wh_name}]: " . $e->getMessage());
            return $this->emptyResult();
        }
    }

    /**
     * Parse: table.ChannelTitle[0].Name=OFFICE
     * Returns: [0 => 'OFFICE', 1 => 'G1CA CAM1 FIRE', ...]
     */
    private function parseChannelTitles(string $body): array
    {
        $names = [];
        foreach (explode("\n", $body) as $line) {
            if (preg_match('/table\.ChannelTitle\[(\d+)\]\.Name=(.*)/', trim($line), $m)) {
                $names[(int)$m[1]] = trim($m[2]);
            }
        }
        return $names;
    }

    /**
     * Parse RemoteDevice config into structured array
     * Returns: [0 => ['Address' => '192.168.22.26', 'Enable' => 'true', ...], ...]
     */
    private function parseRemoteDevices(string $body): array
    {
        $devices = [];
        foreach (explode("\n", $body) as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            if (!preg_match('/NETCAMERA_INFO_(\d+)\.([^=]+)=(.*)/', $line, $m)) {
                continue;
            }

            $index             = (int)$m[1];
            $key               = trim($m[2]);
            $value             = trim($m[3]);
            $devices[$index][$key] = $value;
        }
        return $devices;
    }

    /**
     * Build camera list using snapshot check for online/offline
     * snapshot.cgi?channel=N (1-based): 200+image/jpeg = online, 400 = offline
     */
    private function buildCameraList(LiveStream $nvr, array $names, array $devices): array
    {
        ksort($devices);

        // Filter only valid enabled devices
        $validDevices = array_filter($devices, function ($device) {
            $enabled = strtolower($device['Enable'] ?? 'false') === 'true';
            $ip      = $device['Address'] ?? '';
            return $enabled
                && !empty($ip)
                && $ip !== '192.168.0.0'
                && $ip !== '0.0.0.0';
        });

        if (empty($validDevices)) {
            return $this->emptyResult();
        }

        // Run all snapshot checks in parallel using Http::pool()
        $base     = $this->baseUrl($nvr);
        $username = $nvr->username;
        $password = $nvr->password;
        $indices  = array_keys($validDevices);

        $responses = Http::pool(function ($pool) use ($indices, $base, $username, $password) {
            $reqs = [];
            foreach ($indices as $index) {
                $channel       = $index + 1; // 1-based
                $reqs[$index]  = $pool->withDigestAuth($username, $password)
                    ->timeout(5)
                    ->head("{$base}/cgi-bin/snapshot.cgi?channel={$channel}");
            }
            return $reqs;
        });

        $cameras = [];
        $online  = 0;
        $offline = 0;

        foreach ($validDevices as $index => $device) {
            $ip      = $device['Address'];
            $camName = trim($device['VideoInputs[0].Name'] ?? '');
            if (empty($camName)) {
                $camName = $names[$index] ?? "Channel " . ($index + 1);
            }

            $channelNo = $index + 1;
            $response  = $responses[$index] ?? null;

            $isOnline = $response
                && !($response instanceof \Throwable)
                && $response->status() === 200
                && str_contains(strtolower($response->header('Content-type', '')), 'image/jpeg');

            $isOnline ? $online++ : $offline++;

            $cameras[] = [
                'channel_id'    => $channelNo,
                'name'          => $camName,
                'ip'            => $ip,
                'protocol'      => $device['ProtocolType'] ?? 'unknown',
                'model'         => $device['DeviceType'] ?? '',
                'mac'           => $device['Mac'] ?? '',
                'status'        => $isOnline ? 'online' : 'offline',
                'detect_result' => $isOnline ? 'connect' : 'netUnreachable',
            ];
        }

        return [
            'total'   => $online + $offline,
            'online'  => $online,
            'offline' => $offline,
            'cameras' => $cameras,
        ];
    }

    private function emptyResult(): array
    {
        return ['total' => 0, 'online' => 0, 'offline' => 0, 'cameras' => []];
    }
}