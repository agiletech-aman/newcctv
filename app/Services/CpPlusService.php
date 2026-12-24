<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use App\Models\LiveStream;

class CpPlusService
{
    /**
     * Base HTTP URL using http_port (web port)
     */
    private function baseUrl(LiveStream $nvr): string
    {
        $port = $nvr->http_port ?? $nvr->port;
        return "http://{$nvr->static_ip}:{$port}";
    }

    /**
     * Main entry point — called by NvrServiceFactory
     */
    public function getCameraStatus(LiveStream $nvr): array
    {
        try {
            $totalChannels = (int) ($nvr->channel ?? 0);

            if ($totalChannels === 0) {
                Log::warning("CP Plus [{$nvr->wh_name}]: channel = 0 in DB, skipping.");
                return $this->emptyResult();
            }

            $base  = $this->baseUrl($nvr);

            // Step 1: Get camera names from NVR (optional — won't fail if unreachable)
            $names = $this->fetchChannelNames($nvr, $base);

            // Step 2: Probe each channel via snapshot — matches curl --digest behavior
            return $this->probeAllChannels($nvr, $base, $totalChannels, $names);

        } catch (\Exception $e) {
            Log::error("CP Plus error [{$nvr->wh_name}]: " . $e->getMessage());
            return $this->emptyResult();
        }
    }

    /**
     * Fetch channel names from NVR CGI
     * GET /cgi-bin/configManager.cgi?action=getConfig&name=ChannelTitle
     * Returns: [0 => 'OFFICE', 1 => 'G1CA CAM1 FIRE', ...]  (0-based)
     */
    private function fetchChannelNames(LiveStream $nvr, string $base): array
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => "{$base}/cgi-bin/configManager.cgi?action=getConfig&name=ChannelTitle",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPAUTH       => CURLAUTH_DIGEST,
            CURLOPT_USERPWD        => "{$nvr->username}:{$nvr->password}",
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);

        $body  = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if (!$body || $error) {
            Log::warning("CP Plus [{$nvr->wh_name}]: Could not fetch channel names — {$error}");
            return [];
        }

        $names = [];
        foreach (explode("\n", $body) as $line) {
            // table.ChannelTitle[0].Name=OFFICE
            if (preg_match('/table\.ChannelTitle\[(\d+)\]\.Name=(.*)/', trim($line), $m)) {
                $names[(int) $m[1]] = trim($m[2]);
            }
        }

        return $names;
    }

    /**
     * Probe all channels sequentially using cURL GET + Digest Auth
     *
     * Matches exactly: curl --digest -u "user:pass" \
     *   "http://IP:PORT/cgi-bin/snapshot.cgi?channel=N" -I
     *
     * Result:
     *   200 + image/jpeg + bytes > 100 = ONLINE
     *   400 / other                    = OFFLINE
     *
     * Why sequential not parallel:
     *   curl_multi with CURLOPT_NOBODY (HEAD) gives wrong results on CP Plus NVRs.
     *   Sequential GET with early abort (~8KB) takes ~100-200ms per channel
     *   and matches browser/curl behavior exactly.
     */
    private function probeAllChannels(
        LiveStream $nvr,
        string     $base,
        int        $total,
        array      $names
    ): array {
        $cameras = [];
        $online  = 0;
        $offline = 0;

        for ($ch = 1; $ch <= $total; $ch++) {
            $url    = "{$base}/cgi-bin/snapshot.cgi?channel={$ch}";
            $result = $this->snapshotProbe($url, $nvr->username, $nvr->password);

            $isOnline = $result['http_code'] === 200
                && str_contains(strtolower($result['content_type']), 'image/jpeg')
                && $result['bytes'] > 100;

            $isOnline ? $online++ : $offline++;

            // Names are 0-based, channels are 1-based
            $camName = $names[$ch - 1] ?? "Channel {$ch}";

            $cameras[] = [
                'channel_id'    => $ch,
                'name'          => $camName,
                'status'        => $isOnline ? 'online' : 'offline',
                'detect_result' => $isOnline ? 'connect' : 'netUnreachable',
                'http_code'     => $result['http_code'],
                'content_type'  => $result['content_type'],
                'bytes'         => $result['bytes'],
                'curl_error'    => $result['error'],
            ];

            Log::debug(
                "CP Plus [{$nvr->wh_name}] ch{$ch}: " .
                "HTTP={$result['http_code']} " .
                "type={$result['content_type']} " .
                "bytes={$result['bytes']} " .
                "status=" . ($isOnline ? 'ONLINE' : 'OFFLINE')
            );
        }

        Log::info("CP Plus [{$nvr->wh_name}]: {$online} online / {$offline} offline / {$total} total");

        return [
            'total'   => $total,
            'online'  => $online,
            'offline' => $offline,
            'cameras' => $cameras,
        ];
    }

    /**
     * Single snapshot probe using cURL GET + Digest Auth
     *
     * Uses PROGRESSFUNCTION to abort download after 8KB —
     * enough to confirm Content-Type is image/jpeg without
     * downloading the full image (which can be 50-200KB).
     *
     * @return array ['http_code' => int, 'content_type' => string, 'bytes' => int, 'error' => string|null]
     */
    private function snapshotProbe(string $url, string $username, string $password): array
    {
        $handle = curl_init();

        curl_setopt_array($handle, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => false,       // Don't store body in memory
            CURLOPT_NOBODY         => false,       // Must be GET — HEAD gives wrong results on CP Plus
            CURLOPT_HTTPAUTH       => CURLAUTH_DIGEST,
            CURLOPT_USERPWD        => "{$username}:{$password}",
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,

            // Abort download after 8KB — enough to confirm image/jpeg started
            // without fetching the entire 50-200KB image
            CURLOPT_NOPROGRESS       => false,
            CURLOPT_PROGRESSFUNCTION => function (
                $resource,
                float $downloadSize,
                float $downloaded,
                float $uploadSize,
                float $uploaded
            ) {
                // Return non-zero to abort transfer once we have enough bytes
                return $downloaded > 8192 ? 1 : 0;
            },
        ]);

        curl_exec($handle);

        $httpCode    = (int)    curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $contentType = (string) curl_getinfo($handle, CURLINFO_CONTENT_TYPE);
        $dlBytes     = (int)    curl_getinfo($handle, CURLINFO_SIZE_DOWNLOAD);
        $curlError   = curl_error($handle) ?: null;

        curl_close($handle);

        // cURL returns error code 42 (CURLE_ABORTED_BY_CALLBACK) when
        // we intentionally abort via PROGRESSFUNCTION — that's expected and fine
        // It still reports correct http_code and content_type
        if ($curlError && str_contains(strtolower($curlError), 'aborted')) {
            $curlError = null;
        }

        return [
            'http_code'    => $httpCode,
            'content_type' => $contentType ?? '',
            'bytes'        => $dlBytes,
            'error'        => $curlError,
        ];
    }

    private function emptyResult(): array
    {
        return ['total' => 0, 'online' => 0, 'offline' => 0, 'cameras' => []];
    }
}