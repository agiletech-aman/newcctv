<?php

namespace App\Console\Commands;

use App\Models\CameraDetail;
use App\Models\LiveStream;
use App\Services\SnmpProbeStatusService;
use Illuminate\Console\Command;

class SnmpCheck extends Command
{
    protected $signature = 'snmp:check {id : live_stream id} {--all : print every channel, not only mismatches}';
    protected $description = 'Debug: read NVR RemoteDeviceInfo via SNMP and compare with camera_details.online';

    public function handle(SnmpProbeStatusService $svc)
    {
        $nvr = LiveStream::find($this->argument('id'));
        if (!$nvr) { $this->error('no live_stream'); return 1; }

        $port = $svc->resolvePort($nvr);
        $brand = $svc->brand($nvr);
        $this->line("nvr {$nvr->wh_name} nvr_dvr=" . ($nvr->nvr_dvr ?? $nvr->nvr_type ?? 'null') . " -> {$brand}");
        $this->line("static_ip={$nvr->static_ip} http_port={$nvr->http_port} -> snmp port {$port}");
        $this->line('php-snmp ext : ' . (extension_loaded('snmp') ? 'loaded' : '<error>NOT LOADED -> apt install php-snmp</error>'));
        $this->line('status oid   : ' . $svc->oidsFor($nvr)['status']);

        $map = $svc->getChannelStatusMap($nvr, true);
        if (!$map) {
            $this->error('NO table returned. ext missing / snmp off / wrong port or community / wrong brand (nvr_dvr) / timeout. See storage/logs/laravel.log');
            return 1;
        }

        $connected = count(array_filter($map, fn($r) => $r['online']));
        $this->info("snmp rows=" . count($map) . " connected={$connected} unconnect=" . (count($map) - $connected));
        $this->newLine();

        $db = CameraDetail::where('live_stream_id', $nvr->id)->get()->keyBy('channel_no');

        $rows = [];
        foreach ($map as $ch => $r) {
            $d = $db[$ch] ?? null;
            $dbOnline = $d ? (int) $d->online : null;
            $mismatch = $d && ((bool) $d->online) !== $r['online'];
            if (!$this->option('all') && !$mismatch) continue;
            $rows[] = [
                $ch, $r['ip'], $r['name'], $r['status'],
                $d ? ($d->device_ip ?: '-') : 'no row',
                $dbOnline === null ? '-' : $dbOnline,
                $d?->online_by ?: '-',
                $mismatch ? 'MISMATCH' : '',
            ];
        }

        $this->table(['ch', 'snmp_ip', 'snmp_name', 'snmp_status', 'db_ip', 'db_online', 'online_by', ''], $rows);
        if (!$rows) $this->info('snmp status == db status on every channel');
        return 0;
    }
}
