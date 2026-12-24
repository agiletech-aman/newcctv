<?php

namespace App\Services;

use App\Models\LiveStream;
use Illuminate\Support\Facades\Log;

/**
 * Per-channel camera status straight from the NVR/DVR's own SNMP table.
 * Same OIDs + php-snmp extension approach as SnmpPollerService (already working in prod).
 *
 *   live_streams.nvr_dvr = 'NVR' -> Prama  (generic, enterprise 50001)    status 0 = online
 *   live_streams.nvr_dvr = 'DVR' -> CP Plus (enterprise 1004849)           status "Connected" = online
 *
 * Needs: php-snmp extension (apt install php-snmp + restart php-fpm / queue workers).
 * Target = live_streams.static_ip : (http_port - port_offset)   e.g. 8081 -> 1071
 * No DB write. Any failure returns [] so caller falls through to RTSP / MediaMTX.
 */
class SnmpProbeStatusService
{
    // Prama / generic NVR table. Row OID = <col>.<channel>.0
    public const PRAMA_STATUS = '.1.3.6.1.4.1.50001.1.261.1.2';
    public const PRAMA_NAME   = '.1.3.6.1.4.1.50001.1.261.1.3';
    public const PRAMA_IP     = '.1.3.6.1.4.1.50001.1.261.1.10';

    // CP Plus table (RemoteDeviceInfo). Row OID = <col>.<channel>
    public const CPPLUS_STATUS = '.1.3.6.1.4.1.1004849.2.10.2.2.1.3';
    public const CPPLUS_NAME   = '.1.3.6.1.4.1.1004849.2.10.2.2.1.4';
    public const CPPLUS_IP     = '.1.3.6.1.4.1.1004849.2.10.2.2.1.2';

    /** 'prama' (nvr_dvr = NVR) | 'cpplus' (nvr_dvr = DVR) */
    public function brand(LiveStream $nvr): string
    {
        $type = strtolower($nvr->nvr_dvr ?? $nvr->nvr_type ?? '');
        return str_contains($type, 'nvr') ? 'prama' : 'cpplus';
    }

    public function oidsFor(LiveStream $nvr): array
    {
        return $this->brand($nvr) === 'prama'
            ? ['status' => self::PRAMA_STATUS,  'name' => self::PRAMA_NAME,  'ip' => self::PRAMA_IP]
            : ['status' => self::CPPLUS_STATUS, 'name' => self::CPPLUS_NAME, 'ip' => self::CPPLUS_IP];
    }

    /**
     * snmp port derived from http_port: 8080 -> 1070, 8081 -> 1071, 8082 -> 1072
     * (http_port - port_offset, default 7010). Falls back to services.snmp.port (161).
     */
    public function resolvePort(LiveStream $nvr): int
    {
        $fallback = (int) config('services.snmp.port', 161);
        $http     = (int) $nvr->http_port;
        $offset   = (int) config('services.snmp.port_offset', 7010);

        if ($http <= 0 || $http === 80 || $offset <= 0) return $fallback;

        $port = $http - $offset;
        return ($port >= 1 && $port <= 65535) ? $port : $fallback;
    }

    /**
     * @return array<int,array{online:bool,status:string,ip:?string,name:?string}>  [channel_no => ...]
     *         [] = no table (snmp off / wrong port / ext missing / timeout)
     */
    public function getChannelStatusMap(LiveStream $nvr, bool $withDetails = false): array
    {
        if (blank($nvr->static_ip)) return [];

        if (!extension_loaded('snmp')) {
            Log::warning("snmp status skipped nvr={$nvr->id}: php-snmp extension not loaded (apt install php-snmp, restart php-fpm)");
            return [];
        }

        $brand = $this->brand($nvr);
        $oids  = $this->oidsFor($nvr);
        $host  = $nvr->static_ip . ':' . $this->resolvePort($nvr);

        $statuses = $this->walkRaw($nvr, $host, $oids['status']);
        if (empty($statuses)) {
            Log::info("snmp status table empty nvr={$nvr->id} brand={$brand} host={$host}");
            return [];
        }

        $names = $withDetails ? $this->walkRaw($nvr, $host, $oids['name']) : null;
        $ips   = $withDetails ? $this->walkRaw($nvr, $host, $oids['ip'])   : null;

        $rows = [];
        foreach ($statuses as $oid => $raw) {
            $ch = $this->channelFromOid((string) $oid, $brand);
            if ($ch <= 0) continue;

            $clean = $this->clean((string) $raw);

            if ($brand === 'prama') {
                // generic/Prama: integer, 0 = online (same rule as SnmpPollerService)
                if (!preg_match('/\d+/', $clean, $m)) continue;
                $online = ((int) $m[0]) === 0;
            } else {
                // CP Plus: "Connected" = online, "Unconnect" = offline
                $online = in_array(strtolower($clean), ['connected', 'online', '1', 'true', 'up', 'normal'], true);
            }

            $rows[$ch] = [
                'online' => $online,
                'status' => $clean,
                'ip'     => $ips   ? ($this->clean($this->byChannel($ips,   $ch, $brand)) ?: null) : null,
                'name'   => $names ? ($this->clean($this->byChannel($names, $ch, $brand)) ?: null) : null,
            ];
        }

        ksort($rows);
        return $rows;
    }

    /**
     * Debug helper for snmp:walk. Returns ['ok'=>bool, 'lines'=>string[], 'error'=>?string]
     */
    public function walk(LiveStream $nvr, string $ip, string $oid, ?string $community = null, ?int $port = null, array $opts = []): array
    {
        if (!extension_loaded('snmp')) {
            return ['ok' => false, 'lines' => [], 'error' => 'php-snmp extension not loaded'];
        }

        $host = $ip . ':' . ($port ?: $this->resolvePort($nvr));
        $res  = $this->walkRaw($nvr, $host, $oid, $community, $opts, $err);

        if (empty($res)) return ['ok' => false, 'lines' => [], 'error' => $err ?: 'no response'];

        $lines = [];
        foreach ($res as $k => $v) $lines[] = "{$k} = {$v}";
        return ['ok' => true, 'lines' => $lines, 'error' => null];
    }

    // ---------------------------------------------------------------

    protected function walkRaw(LiveStream $nvr, string $host, string $oid, ?string $community = null, array $opts = [], ?string &$error = null): ?array
    {
        $version   = (string) ($opts['version'] ?? config('services.snmp.version', '2c'));
        $timeout   = (int) ($opts['timeout'] ?? config('services.snmp.timeout', 3));
        $retries   = (int) ($opts['retries'] ?? config('services.snmp.retries', 1));
        $community = $community ?: ($nvr->snmp_community ?? config('services.snmp.community', 'public'));
        $ver       = $version === '1' ? \SNMP::VERSION_1 : \SNMP::VERSION_2C;

        try {
            $snmp = new \SNMP($ver, $host, $community, max(1, $timeout) * 1000000, $retries);
            $snmp->exceptions_enabled = \SNMP::ERRNO_ANY;
            $result = $snmp->walk($oid, false);
            $snmp->close();
            return $result ?: null;
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            Log::info("snmp walk failed nvr={$nvr->id} host={$host} oid={$oid}: {$e->getMessage()}");
            return null;
        }
    }

    /** Prama rows end ".<channel>.0", CP Plus rows end ".<channel>" */
    protected function channelFromOid(string $oid, string $brand): int
    {
        $parts = explode('.', trim($oid, '.'));
        if ($brand === 'prama') {
            return count($parts) >= 2 ? (int) $parts[count($parts) - 2] : 0;
        }
        return (int) end($parts);
    }

    protected function byChannel(array $table, int $ch, string $brand): string
    {
        foreach ($table as $oid => $value) {
            if ($this->channelFromOid((string) $oid, $brand) === $ch) return (string) $value;
        }
        return '';
    }

    protected function clean(string $value): string
    {
        $value = preg_replace('/^(STRING|IpAddress|INTEGER|OID|Timeticks|Counter64|Gauge32|Hex-STRING):\s*/i', '', $value);
        return trim($value, " \t\"");
    }
}
