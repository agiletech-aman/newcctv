<?php 

// app/Services/HikvisionService.php
namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\LiveStream;

class HikvisionService
{
    // app/Services/HikvisionService.php

private function client(LiveStream $nvr)
{
    return Http::withDigestAuth($nvr->username, $nvr->password)
        ->timeout(10)
        ->withoutVerifying(); // Skip SSL cert check for self-signed NVR certs
}

/**
 * Try HTTPS first, fallback to HTTP if it fails
 */
private function getBaseUrl(LiveStream $nvr): ?string
{
    $httpPort  = $nvr->http_port ?? $nvr->port;
    $httpsPort = $nvr->https_port ?? 443;

    // Try HTTPS first
    try {
        $response = Http::withDigestAuth($nvr->username, $nvr->password)
            ->withoutVerifying()
            ->timeout(5)
            ->get("https://{$nvr->static_ip}:{$httpsPort}/ISAPI/System/deviceInfo");

        if ($response->successful()) {
            Log::info("NVR {$nvr->wh_name} using HTTPS on port {$httpsPort}");
            return "https://{$nvr->static_ip}:{$httpsPort}";
        }
    } catch (\Exception $e) {
        // HTTPS failed, try HTTP
    }

    // Fallback to HTTP
    try {
        $response = Http::withDigestAuth($nvr->username, $nvr->password)
            ->timeout(5)
            ->get("http://{$nvr->static_ip}:{$httpPort}/ISAPI/System/deviceInfo");

        if ($response->successful()) {
            Log::info("NVR {$nvr->wh_name} using HTTP on port {$httpPort}");
            return "http://{$nvr->static_ip}:{$httpPort}";
        }
    } catch (\Exception $e) {
        // HTTP also failed
    }

    Log::warning("NVR {$nvr->wh_name} unreachable on both HTTP and HTTPS");
    return null;
}

public function getCameraStatus(LiveStream $nvr): array
{
    try {
        $baseUrl = $this->getBaseUrl($nvr);

        if (!$baseUrl) {
            return $this->emptyResult();
        }

        $channelRes = $this->client($nvr)->get("{$baseUrl}/ISAPI/ContentMgmt/InputProxy/channels");
        $statusRes  = $this->client($nvr)->get("{$baseUrl}/ISAPI/ContentMgmt/InputProxy/channels/status");

        if ($channelRes->failed() || $statusRes->failed()) {
            Log::warning("NVR API failed: {$nvr->wh_name} ({$baseUrl})");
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