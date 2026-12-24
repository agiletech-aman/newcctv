<?php

namespace App\Services;

use App\Models\LiveStreamDailySnapshot02;
use App\Models\CameraDetail;
use App\Models\LiveStream;
use App\Services\RtspProbeStatusService;
use App\Services\MediaMtxStatusService;
use App\Services\SnmpProbeStatusService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CameraDetailsSyncService
{
    protected int $timeoutSec = 10;
    protected int $retryTimes = 1;
    protected int $retrySleepMs = 500; // base, doubles each retry (Laravel Http::retry backoff callback)

    public function __construct(
        protected RtspProbeStatusService $rtsp,
        protected MediaMtxStatusService $mtx,
        protected SnmpProbeStatusService $snmp,
    ) {}

    /**
     * Batch reachability, 3 sources, cheapest first, each only probes what previous missed:
     *   1. SNMP  (ONE walk of the NVR's RemoteDeviceInfo table: "Connected" = online)
     *   2. RTSP  (ffprobe, parallel)
     *   3. MTX   (one poll cycle for leftovers)
     * Returns [ch => 'snmp'|'rtsp'|'mtx'|null]. null = offline. First source to confirm wins
     * (saved into camera_details.online_by).
     */
    protected function resolveOnlineMap(LiveStream $nvr, array $channels): array
    {
        if (empty($channels)) return [];

        $by = array_fill_keys($channels, null);

        // 1. SNMP -- failure must never break sync
        try {
            $snmpMap = $this->snmp->getChannelStatusMap($nvr);
            foreach ($channels as $ch) {
                if (!empty($snmpMap[$ch]['online'])) $by[$ch] = 'snmp';
            }
        } catch (\Throwable $e) {
            Log::warning("snmp stage failed nvr={$nvr->id}: {$e->getMessage()}");
        }

        // 2. RTSP on leftovers
        $remaining = array_values(array_filter($channels, fn($ch) => $by[$ch] === null));
        if ($remaining) {
            foreach ($this->rtsp->probeChannelsMap($nvr, $remaining) as $ch => $ok) {
                if ($ok) $by[$ch] = 'rtsp';
            }
        }

        // 3. MediaMTX on leftovers
        $remaining = array_values(array_filter($channels, fn($ch) => $by[$ch] === null));
        if ($remaining) {
            foreach ($this->mtx->probeChannelsReadyMap($nvr, $remaining) as $ch => $ok) {
                if ($ok) $by[$ch] = 'mtx';
            }
        }

        return $by;
    }

    public function syncAll(): void
    {
        LiveStream::chunk(50, function ($streams) {
            foreach ($streams as $nvr) {
                $this->syncOne($nvr);
            }
        });
    }

    /**
     * Returns ['status' => 'ok'|'skipped'|'error', 'reason' => string|null, 'channels' => int]
     * so callers (command) can show WHY a specific nvr got nulls, instead of only
     * a log line nobody checks when running with --id/--wh on one record.
     */
    public function syncOne(LiveStream $nvr): array
    {
        $type = strtolower($nvr->nvr_dvr ?? $nvr->nvr_type ?? "");

        if (!str_contains($type, "nvr") && !str_contains($type, "dvr")) {
            $reason = "unknown nvr_dvr type: '" . ($nvr->nvr_dvr ?? $nvr->nvr_type ?? "null") . "'";
            Log::warning("camera-details skip nvr={$nvr->id}: {$reason}");
            return ["status" => "skipped", "reason" => $reason, "channels" => 0];
        }

        if (blank($nvr->static_ip) || blank($nvr->username) || blank($nvr->password)) {
            $reason = "missing static_ip/username/password on live_streams row";
            Log::warning("camera-details skip nvr={$nvr->id}: {$reason}");
            return ["status" => "skipped", "reason" => $reason, "channels" => 0];
        }

        try {
            $count = str_contains($type, "nvr")
                ? $this->syncNvr($nvr)
                : $this->syncDvr($nvr);

            if ($count === 0) {
                $reason = "connected but 0 channels parsed from device response, check API path/credentials/firmware";
                Log::warning("camera-details nvr={$nvr->id}: {$reason}");
                return ["status" => "skipped", "reason" => $reason, "channels" => 0];
            }

            $this->updateLiveStreamCounts($nvr);

            return ["status" => "ok", "reason" => null, "channels" => $count];
        } catch (\Throwable $e) {
            Log::warning("camera-details nvr={$nvr->id}: device config failed, using live-stream fallback: {$e->getMessage()}");

            try {
                $count = $this->syncFromLiveStreamChannels($nvr);

                if ($count === 0) {
                    return ["status" => "error", "reason" => $e->getMessage(), "channels" => 0];
                }

                $this->updateLiveStreamCounts($nvr);

                return ["status" => "ok", "reason" => "device config unavailable; live-stream fallback used", "channels" => $count];
            } catch (\Throwable $fallbackError) {
                Log::warning("camera-details live-stream fallback failed nvr={$nvr->id}: {$fallbackError->getMessage()}");
                return ["status" => "error", "reason" => $fallbackError->getMessage(), "channels" => 0];
            }
        }
    }
    protected function syncFromLiveStreamChannels(LiveStream $nvr): int
    {
        $channelCount = (int) ($nvr->channel ?? 0);

        if ($channelCount <= 0) {
            throw new \RuntimeException(
                "live_stream channel count is missing/invalid for id={$nvr->id}"
            );
        }

        $channels = range(1, $channelCount);

        Log::warning(
            "camera-details nvr={$nvr->id}: using {$channelCount} channels from live_streams.channel"
        );

        $onlineMap = $this->resolveOnlineMap($nvr, $channels);

        foreach ($channels as $ch) {
            $by     = $onlineMap[$ch] ?? null;
            $online = $by !== null;

            $this->upsert($nvr, $ch, [
                'camera_name'  => "Channel {$ch}",
                'device_ip'    => null,
                'model'        => null,
                'serial_no'    => null,
                'enabled'      => true,
                'online'       => $online,
                'online_by'    => $by,
                'source'       => 'live_stream_fallback',
                'raw_response' => [
                    'source'  => 'live_streams.channel',
                    'channel' => $ch,
                    'online'  => $online,
                    'online_by' => $by,
                ],
            ]);
        }

        return count($channels);
    }

    // ---------------- NVR (Hikvision ISAPI) ----------------

    protected function syncNvr(LiveStream $nvr): int
    {
        $base = $this->baseUrl($nvr);

        $chanRes = $this->httpGet($nvr, "{$base}/ISAPI/ContentMgmt/InputProxy/channels");
        if (!$chanRes || !$chanRes->successful()) {
            Log::warning("nvr={$nvr->id} isapi fail status=" . ($chanRes?->status() ?? 'null') . " body=" . substr($chanRes?->body() ?? '', 0, 300));
            throw new \RuntimeException("nvr isapi channels request failed, status=" . ($chanRes?->status() ?? 'no-response (connection/timeout)'));
        }

        $xml = @simplexml_load_string($chanRes->body());
        if ($xml === false) {
            throw new \RuntimeException('nvr isapi response was not valid XML, got: ' . substr($chanRes->body(), 0, 200));
        }

        $channels = [];
        foreach ($xml->InputProxyChannel as $chan) {
            $raw = json_decode(json_encode($chan), true);

            $id = (int) ($this->ciGet($raw, 'id') ?? 0);
            if ($id <= 0) continue;

            $name = $this->ciGet($raw, 'name');

            $ip = null;
            $portKey = $this->ciFindKey($raw, 'sourceInputPortDescriptor');
            if ($portKey !== null && is_array($raw[$portKey])) {
                $ip = $this->ciGet($raw[$portKey], 'ipAddress');
            }

            $channels[$id] = ['name' => $name, 'ip' => $ip, 'raw' => $raw];
        }

        // batch probe all channels at once instead of one-at-a-time
        $onlineMap = $this->resolveOnlineMap($nvr, array_keys($channels));

        foreach ($channels as $id => $c) {
            $this->upsert($nvr, $id, [
                'camera_name' => $c['name'] ?: null,
                'device_ip'   => $c['ip'] ?: null,
                'model'       => null,
                'serial_no'   => null,
                'enabled'     => true, // present in InputProxyChannelList == bound
                'online'      => ($onlineMap[$id] ?? null) !== null,
                'online_by'   => $onlineMap[$id] ?? null,
                'source'      => 'nvr_isapi',
                'raw_response' => $c['raw'],
            ]);
        }

        return count($channels);
    }

    // ---------------- DVR / CP Plus NVR (Dahua-protocol config API) ----------------

    protected function syncDvr(LiveStream $nvr): int
    {
        $base = $this->baseUrl($nvr);

        $responses = Http::pool(fn($pool) => [
            $pool->as('title')->withDigestAuth($nvr->username, $nvr->password)
                ->timeout($this->timeoutSec)
                ->get("{$base}/cgi-bin/configManager.cgi", ['action' => 'getConfig', 'name' => 'ChannelTitle']),
            $pool->as('device')->withDigestAuth($nvr->username, $nvr->password)
                ->timeout($this->timeoutSec)
                ->get("{$base}/cgi-bin/configManager.cgi", ['action' => 'getConfig', 'name' => 'RemoteDevice']),
        ]);

        $titleRes  = $responses['title']  instanceof \Throwable ? null : $responses['title'];
        $deviceRes = $responses['device'] instanceof \Throwable ? null : $responses['device'];

        if (!$titleRes || !$deviceRes || !$titleRes->successful() || !$deviceRes->successful()) {
            throw new \RuntimeException('dvr config request failed, title_status=' . ($titleRes?->status() ?? 'no-response') . ' device_status=' . ($deviceRes?->status() ?? 'no-response'));
        }

        $titles  = $this->parseDahuaLines($titleRes->body());  // ['0' => ['ChannelTitle' => 'Cam1'], ...]
        $devices = $this->parseDahuaLines($deviceRes->body()); // ['0' => ['Enable'=>'true','Address'=>'..', ...], ...]

        if (empty($titles) && empty($devices)) {
            throw new \RuntimeException('dvr config responses parsed to 0 entries, raw title body: ' . substr($titleRes->body(), 0, 200));
        }

        $indices = array_unique(array_merge(array_keys($titles), array_keys($devices)));

        $entries = [];
        foreach ($indices as $idx) {
            $ch = (int) $idx + 1; // Dahua/CP Plus index 0-based -> channel_no 1-based (matches ffprobe/ch numbering)

            $t = $titles[$idx] ?? [];
            $d = $devices[$idx] ?? [];
            $enabled = isset($d['Enable']) ? filter_var($d['Enable'], FILTER_VALIDATE_BOOLEAN) : false;

            $entries[$ch] = ['t' => $t, 'd' => $d, 'enabled' => $enabled];
        }

        // batch probe only enabled channels, all at once
        /*  $enabledChannels = array_keys(array_filter($entries, fn($e) => $e['enabled']));
        $onlineMap = $this->resolveOnlineMap($nvr, $enabledChannels);

        foreach ($entries as $ch => $e) {
            $this->upsert($nvr, $ch, [
                'camera_name' => $e['t']['Name'] ?? $e['t']['ChannelTitle'] ?? null,
                'device_ip'   => $e['d']['Address'] ?? null,
                'model'       => $e['d']['DeviceInfo.Model'] ?? $e['d']['DeviceType'] ?? null,
                'serial_no'   => $e['d']['DeviceInfo.SerialNo'] ?? $e['d']['SerialNo'] ?? null,
                'enabled'     => $e['enabled'],
                'online'      => $onlineMap[$ch] ?? false,
                'source'      => 'dvr_config',
                'raw_response' => array_merge($e['t'], $e['d']),
            ]);
        } 
            
        return count($entries);*/

        // batch probe only enabled channels, all at once
        $enabledChannels = array_keys(array_filter($entries, fn($e) => $e['enabled']));
        $onlineMap = $this->resolveOnlineMap($nvr, $enabledChannels);

        foreach ($entries as $ch => $e) {
            // skip unconfigured/disabled slots entirely -- don't create ghost "Channel49" offline rows
            if (!$e['enabled']) continue;

            $this->upsert($nvr, $ch, [
                'camera_name' => $e['t']['Name'] ?? $e['t']['ChannelTitle'] ?? null,
                'device_ip'   => $e['d']['Address'] ?? null,
                'model'       => $e['d']['DeviceInfo.Model'] ?? $e['d']['DeviceType'] ?? null,
                'serial_no'   => $e['d']['DeviceInfo.SerialNo'] ?? $e['d']['SerialNo'] ?? null,
                'enabled'     => $e['enabled'],
                'online'      => ($onlineMap[$ch] ?? null) !== null,
                'online_by'   => $onlineMap[$ch] ?? null,
                'source'      => 'dvr_config',
                'raw_response' => array_merge($e['t'], $e['d']),
            ]);
        }

        // remove stale rows for channels that are no longer configured/enabled on the device
        // (covers both: never-configured slots that leaked in before this fix, and channels
        // that got de-provisioned later)
        CameraDetail::where('live_stream_id', $nvr->id)
            ->whereNotIn('channel_no', $enabledChannels)
            ->delete();

        return count($enabledChannels);
    }

    /**
     * Parse Dahua-protocol config lines into ['idx' => ['Key' => 'Value', ...]].
     * Two firmware key formats seen in the field, both handled:
     *
     * Classic Dahua:
     *   table.ChannelTitle[0]=Cam1                  -> ['0' => ['ChannelTitle' => 'Cam1']]
     *   table.RemoteDevice[0].DeviceInfo.Model=IPC-X -> ['0' => ['DeviceInfo.Model' => 'IPC-X']]
     *
     * CP Plus (same cgi-bin API, different key naming):
     *   table.RemoteDevice.uuid:System_CONFIG_NETCAMERA_INFO_0.Address=1.2.3.4
     *       -> ['0' => ['Address' => '1.2.3.4']]
     *   table.ChannelTitle.uuid:System_CONFIG_NETCAMERA_INFO_0.Name=Cam1   (if CP Plus ChannelTitle uses same shape)
     *       -> ['0' => ['Name' => 'Cam1']]
     */
    protected function parseDahuaLines(string $body): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', trim($body)) as $line) {
            if ($line === '' || !str_contains($line, '=')) continue;
            [$path, $value] = explode('=', $line, 2);

            // classic Dahua: table.ChannelTitle[0]=.. / table.RemoteDevice[0].DeviceInfo.Model=..
            if (preg_match('/^table\.([A-Za-z]+)\[(\d+)\](?:\.(.+))?$/', $path, $m)) {
                [$full, $configName, $idx, $subKey] = $m + [3 => null];
            }
            // CP Plus: table.RemoteDevice.uuid:System_CONFIG_NETCAMERA_INFO_0.Address=..
            // [^.]+_(\d+) backtracks past every underscore in the label to grab the trailing _<idx>,
            // since the label itself (System_CONFIG_NETCAMERA_INFO) is underscore-heavy.
            elseif (preg_match('/^table\.([A-Za-z]+)\.uuid:[^.]+_(\d+)(?:\.(.+))?$/', $path, $m)) {
                [$full, $configName, $idx, $subKey] = $m + [3 => null];
            } else {
                continue;
            }

            // no subkey (ChannelTitle[0]=..) -> the config name itself IS the field key
            $key = $subKey !== null && $subKey !== '' ? $subKey : $configName;

            $out[$idx][$key] = $value;
        }
        return $out;
    }

    /**
     * Case-insensitive key lookup on a decoded XML array. Firmware varies:
     * some send <name>, some <Name>, some <NAME> for the same field.
     */
    protected function ciGet(array $arr, string $key): ?string
    {
        $found = $this->ciFindKey($arr, $key);
        if ($found === null) return null;

        $val = $arr[$found];
        return is_array($val) ? null : (string) $val;
    }

    protected function ciFindKey(array $arr, string $key): ?string
    {
        foreach (array_keys($arr) as $k) {
            if (strcasecmp($k, $key) === 0) return $k;
        }
        return null;
    }

    // ---------------- shared ----------------

    /**
     * GET w/ digest auth + retry/backoff. Returns null on total failure (never throws)
     * so callers can null-check instead of catching.
     */
    protected function httpGet(LiveStream $nvr, string $url, array $query = [])
    {
        try {
            $resp = Http::withDigestAuth($nvr->username, $nvr->password)
                ->timeout($this->timeoutSec)
                ->connectTimeout(5)
                ->retry($this->retryTimes, function (int $attempt) {
                    return $this->retrySleepMs * (2 ** ($attempt - 1));
                }, function (\Throwable $e, $request) use ($nvr, $url) {
                    Log::warning("http retry nvr={$nvr->id} url={$url}: " . get_class($e) . " - {$e->getMessage()}");
                    return true;
                })
                ->get($url, $query);

            if ($resp->status() === 401) {
                Log::warning("nvr={$nvr->id}: digest auth got 401, retrying with basic auth");
                $resp = Http::withBasicAuth($nvr->username, $nvr->password)
                    ->timeout($this->timeoutSec)
                    ->get($url, $query);
            }

            return $resp;
        } catch (\Throwable $e) {
            Log::warning("http failed after retries nvr={$nvr->id} url={$url}: " . get_class($e) . " - {$e->getMessage()}");
            return null;
        }
    }
    protected function updateLiveStreamCounts(LiveStream $nvr): void
    {
        $total  = CameraDetail::where('live_stream_id', $nvr->id)->where('enabled', true)->count();
        $online = CameraDetail::where('live_stream_id', $nvr->id)->where('enabled', true)->where('online', true)->count();

        $nvr->update([
            'total_cameras'   => $total,
            'online_cameras'  => $online,
            'offline_cameras' => max(0, $total - $online),
            'last_synced_at'  => now(),
        ]);

        // Today's snapshot for Current Camera Status report (same counts as live_streams)
        try {
            LiveStreamDailySnapshot02::updateOrCreate(
                [
                    'live_stream_id' => $nvr->id,
                    'snapshot_date'  => now()->toDateString(),
                ],
                [
                    'total_cameras'   => $total,
                    'online_cameras'  => $online,
                    'offline_cameras' => max(0, $total - $online),
                ]
            );
        } catch (\Throwable $e) {
            \Log::warning('Snapshot02 write failed for NVR ' . $nvr->id . ': ' . $e->getMessage());
        }
    }

       /**
     * Upsert one channel row.
     *  - fallback rows never overwrite a real record (device_ip set), only refresh online status
     *  - camera_type (bullet|dome|unknown) is classified from model/name on every sync,
     *    except rows ticked manually (camera_type_by = manual)
     */
    protected function upsert(LiveStream $nvr, int $channelNo, array $data): void
    {
        $keys = [
            'live_stream_id' => $nvr->id,
            'channel_no'     => $channelNo,
        ];

        $existing = CameraDetail::where($keys)->first();

        // Fallback sync has no real device_ip/camera_name (just "Channel N").
        // If a real (non-fallback) record with a device_ip already exists,
        // don't overwrite it with fallback nulls -- just refresh online status.
        if (
            ($data['source'] ?? null) === 'live_stream_fallback'
            && $existing
            && $existing->source !== 'live_stream_fallback'
            && $existing->device_ip
        ) {
            $existing->update([
                'online'         => $data['online'] ?? $existing->online,
                'online_by'      => $data['online_by'] ?? null,
                'last_synced_at' => now(),
            ]);
            return;
        }

        // classify from model (CP Plus DeviceType); never overwrite a manual tick
        if (($existing?->camera_type_by) !== 'manual') {
            [$type, $by] = CpPlusCameraClassifier::type($data['model'] ?? null, $data['camera_name'] ?? null);
            $data['camera_type']    = $type;   // bullet|dome|unknown
            $data['camera_type_by'] = $by;     // model|name|null
        }

        CameraDetail::updateOrCreate($keys, $data + ['last_synced_at' => now()]);
    }

    protected function baseUrl(LiveStream $nvr): string
    {
        $port = $nvr->http_port ?: '80';
        return "http://{$nvr->static_ip}:{$port}";
    }
}
