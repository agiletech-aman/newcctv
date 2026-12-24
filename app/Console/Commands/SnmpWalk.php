<?php

namespace App\Console\Commands;

use App\Models\CameraDetail;
use App\Models\LiveStream;
use App\Services\SnmpProbeStatusService;
use Illuminate\Console\Command;

class SnmpWalk extends Command
{
    protected $signature = 'snmp:walk {id : live_stream id}
        {--ch= : channel_no, uses camera_details.device_ip}
        {--ip= : walk this ip directly}
        {--nvr : walk the NVR/DVR itself (static_ip)}
        {--oid=1.3.6.1.2.1.1 : start OID (system group default)}
        {--community= : override community}
        {--port= : override snmp port (default derived from http_port)}
        {--snmpv= : snmp version 1|2c (try 1 if 2c times out)}
        {--timeout= : sec per request (default 2)}
        {--retries= : retries (default 1)}';

    protected $description = 'Debug: snmpwalk a camera (by channel/ip) or the NVR itself';

    public function handle(SnmpProbeStatusService $svc)
    {
        $nvr = LiveStream::find($this->argument('id'));
        if (!$nvr) {
            $this->error('no live_stream id=' . $this->argument('id'));
            return 1;
        }

        if ($this->option('ip')) {
            $ip = $this->option('ip');
        } elseif ($this->option('nvr')) {
            $ip = $nvr->static_ip;
        } elseif ($this->option('ch')) {
            $ip = CameraDetail::where('live_stream_id', $nvr->id)
                ->where('channel_no', (int) $this->option('ch'))
                ->value('device_ip');
        } else {
            $this->error('give --ch= or --ip= or --nvr');
            return 1;
        }

        if (!$ip) {
            $this->error('no ip resolved (camera_details.device_ip empty?)');
            return 1;
        }

        $oid = $this->option('oid');
        $this->line("snmpwalk {$ip} oid={$oid}");

        $port = $this->option('port') ? (int) $this->option('port') : $svc->resolvePort($nvr);
        $this->line("port={$port}");

        $r = $svc->walk($nvr, $ip, $oid, $this->option('community'), $port, [
            'version' => $this->option('snmpv'),
            'timeout' => $this->option('timeout'),
            'retries' => $this->option('retries'),
        ]);

        if (!$r['ok']) {
            $this->error('no response: ' . ($r['error'] ?: 'timeout / snmp off / wrong community'));
            return 1;
        }

        foreach ($r['lines'] as $l) $this->line($l);
        $this->info(count($r['lines']) . ' lines');
        return 0;
    }
}
