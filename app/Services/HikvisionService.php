<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\LiveStream;

class HikvisionService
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

            $channelRes = $this->client($nvr)
                ->get("{$base}/ISAPI/ContentMgmt/InputProxy/channels");

            $statusRes = $this->client($nvr)
                ->get("{$base}/ISAPI/ContentMgmt/InputProxy/channels/status");

            if ($channelRes->failed() || $statusRes->failed()) {
                Log::warning("Hikvision NVR unreachable: {$nvr->wh_name} ({$nvr->static_ip}:{$nvr->http_port})");
                return $this->emptyResult();
            }

            $nameMap = $this->parseChannelNames($channelRes->body());
            return $this->parseStatusXml($statusRes->body(), $nameMap);

        } catch (\Exception $e) {
            Log::error("Hikvision error [{$nvr->wh_name}]: " . $e->getMessage());
            return $this->emptyResult();
        }
    }

    private function parseChannelNames(string $xml): array
    {
        $xml  = preg_replace('/\sxmlns[^=]*="[^"]*"/', '', $xml);
        $data = simplexml_load_string($xml);
        if (!$data) return [];

        $names = [];
        foreach ($data->InputProxyChannel as $ch) {
            $names[(int)(string)$ch->id] = trim((string)$ch->name);
        }
        return $names;
    }

    private function parseStatusXml(string $xml, array $nameMap = []): array
    {
        $xml  = preg_replace('/\sxmlns[^=]*="[^"]*"/', '', $xml);
        $data = simplexml_load_string($xml);
        if (!$data) return $this->emptyResult();

        $cameras = [];
        $online  = 0;
        $offline = 0;

        foreach ($data->InputProxyChannelStatus as $cam) {
            $id       = (int)(string)$cam->id;
            $isOnline = strtolower(trim((string)$cam->online)) === 'true';
            $isOnline ? $online++ : $offline++;

            $cameras[] = [
                'channel_id'    => $id,
                'name'          => $nameMap[$id] ?? "Channel {$id}",
                'ip'            => (string)$cam->sourceInputPortDescriptor->ipAddress,
                'protocol'      => (string)$cam->sourceInputPortDescriptor->proxyProtocol,
                'status'        => $isOnline ? 'online' : 'offline',
                'detect_result' => (string)$cam->chanDetectResult,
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