<?php

namespace App\Services;

use App\Models\LiveStream;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HddInfoService
{
    protected int $timeoutSec = 6;

    /**
     * Fetch + normalize HDD info for one NVR/DVR, route by nvr_dvr/nvr_type.
     * Returns array ready for json cast, or null on total failure.
     */
    public function fetch(LiveStream $nvr): ?array
    {
        $type = strtolower($nvr->nvr_dvr ?? $nvr->nvr_type ?? '');

        try {
            if (str_contains($type, 'nvr') || str_contains($type, 'hik')) {
                return $this->fetchHikvisionHdd($nvr);
            }
            return $this->fetchDahuaHdd($nvr); // dvr / cp plus
        } catch (\Throwable $e) {
            Log::error("hdd fetch exception nvr={$nvr->id}: {$e->getMessage()} @ {$e->getFile()}:{$e->getLine()}");
            return null;
        }
    }

    /**
     * Hikvision ISAPI: GET /ISAPI/ContentMgmt/Storage
     * Digest auth. XML PascalCase tags -- same ciGet/ciFindKey pattern as camera_details sync.
     */
    protected function fetchHikvisionHdd(LiveStream $nvr): ?array
    {
        $port = $nvr->http_port ?: 80;
        $url  = "http://{$nvr->static_ip}:{$port}/ISAPI/ContentMgmt/Storage";

        $res = Http::withDigestAuth($nvr->username, $nvr->password)
            ->timeout($this->timeoutSec)
            ->get($url);

        if (!$res->successful()) {
            Log::warning("hikvision hdd http {$res->status()} nvr={$nvr->id}");
            return null;
        }

        $xml = simplexml_load_string($res->body());
        if ($xml === false) return null;

        $json = json_decode(json_encode($xml), true); // flatten SimpleXML -> array
        $hddList = $this->ciFindKey($json, 'hddList');
        $hddNode = $hddList ? $this->ciFindKey($hddList, 'hdd') : null;
        if ($hddNode === null) return ['source' => 'hikvision', 'raw' => $json, 'fetched_at' => now()->toISOString()];

        // hdd may be single assoc array or list of them
        $hdds = array_is_list($hddNode) ? $hddNode : [$hddNode];

        $disks = [];
        foreach ($hdds as $hdd) {
            $disks[] = [
                'id'          => $this->ciGet($hdd, 'id'),
                'status'      => $this->ciGet($hdd, 'hddStatus') ?? $this->ciGet($hdd, 'status'),
                'capacity_mb' => (int) ($this->ciGet($hdd, 'capacity') ?? 0),
                'free_mb'     => (int) ($this->ciGet($hdd, 'freeSpace') ?? 0),
                'type'        => $this->ciGet($hdd, 'property'),
            ];
        }

        return [
            'source'     => 'hikvision',
            'disks'      => $disks,
            'fetched_at' => now()->toISOString(),
        ];
    }

    /**
     * Dahua / CP Plus config API: GET /cgi-bin/storageDevice.cgi?action=getDeviceAllInfo
     * Basic auth, real line format (confirmed from device):
     *   list.info[0].Name=/dev/sda
     *   list.info[0].State=Success
     *   list.info[0].HealthDataFlag=0
     *   list.info[0].Detail[0].Path=/dev/sda0
     *   list.info[0].Detail[0].TotalBytes=995715186688.000000
     *   list.info[0].Detail[0].UsedBytes=995715186688.000000
     *   list.info[0].Detail[0].Type=ReadWrite
     *   list.info[0].Detail[0].IsError=false
     */
    protected function fetchDahuaHdd(LiveStream $nvr): ?array
    {
        $port = $nvr->http_port ?: 80;
        $url  = "http://{$nvr->static_ip}:{$port}/cgi-bin/storageDevice.cgi?action=getDeviceAllInfo";

        $res = Http::withBasicAuth($nvr->username, $nvr->password)
            ->timeout($this->timeoutSec)
            ->get($url);

        // CP Plus / Dahua often reject basic auth (401) -> retry digest before giving up
        if (in_array($res->status(), [401, 403])) {
            Log::info("dahua hdd basic auth rejected ({$res->status()}), retry digest nvr={$nvr->id}");
            $res = Http::withDigestAuth($nvr->username, $nvr->password)
                ->timeout($this->timeoutSec)
                ->get($url);
        }

        if (!$res->successful()) {
            Log::warning("dahua hdd fetch failed nvr={$nvr->id} status={$res->status()} body=" . substr($res->body(), 0, 300));
            return null;
        }

        $body = trim($res->body());
        if ($body === '') {
            Log::warning("dahua hdd empty body nvr={$nvr->id}");
            return null;
        }

        $lines = preg_split('/\r\n|\r|\n/', $body);
        $disks = []; // idx => top-level fields
        $partitions = []; // idx => [pidx => fields]

        foreach ($lines as $line) {
            if (!str_contains($line, '=')) continue;
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            // list.info[0].Detail[0].Field  (partition-level)
            if (preg_match('/^list\.info\[(\d+)\]\.Detail\[(\d+)\]\.(\w+)$/i', $key, $m)) {
                $partitions[(int)$m[1]][(int)$m[2]][$m[3]] = $value;
                continue;
            }

            // list.info[0].Field  (disk-level)
            if (preg_match('/^list\.info\[(\d+)\]\.(\w+)$/i', $key, $m)) {
                $disks[(int)$m[1]][$m[2]] = $value;
                continue;
            }
        }

        $normalized = [];
        foreach ($disks as $idx => $fields) {
            $parts = [];
            foreach (($partitions[$idx] ?? []) as $p) {
                $total = isset($p['TotalBytes']) ? (float) $p['TotalBytes'] : null;
                $used  = isset($p['UsedBytes']) ? (float) $p['UsedBytes'] : null;
                $parts[] = [
                    'path'        => $p['Path'] ?? null,
                    'type'        => $p['Type'] ?? null,
                    'is_error'    => filter_var($p['IsError'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'capacity_mb' => $total !== null ? (int) round($total / 1048576) : null,
                    'used_mb'     => $used !== null ? (int) round($used / 1048576) : null,
                ];
            }

            // disk capacity = sum of partition totals (device gives per-partition, no single top total)
            $capacityMb = array_sum(array_column($parts, 'capacity_mb'));
            $usedMb     = array_sum(array_column($parts, 'used_mb'));

            $normalized[] = [
                'id'          => $idx,
                'name'        => $fields['Name'] ?? null,
                'status'      => $fields['State'] ?? null,
                'health_flag' => $fields['HealthDataFlag'] ?? null,
                'capacity_mb' => $capacityMb,
                'used_mb'     => $usedMb,
                'free_mb'     => $capacityMb - $usedMb,
                'partitions'  => $parts,
            ];
        }

        if (empty($normalized)) {
            Log::warning("dahua hdd parsed 0 disks nvr={$nvr->id}, raw body=" . substr($body, 0, 500));
        }

        return [
            'source'     => 'dahua',
            'disks'      => $normalized,
            'fetched_at' => now()->toISOString(),
        ];
    }

    // ---- case-insensitive helpers, same pattern as CameraDetailsSyncService ----

    protected function ciGet($arr, string $key)
    {
        if (!is_array($arr)) return null;
        foreach ($arr as $k => $v) {
            if (strcasecmp((string)$k, $key) === 0) return $v;
        }
        return null;
    }

    protected function ciFindKey($arr, string $key)
    {
        return $this->ciGet($arr, $key);
    }
}