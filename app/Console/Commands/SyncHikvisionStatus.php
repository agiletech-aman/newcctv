<?php

// app/Console/Commands/SyncHikvisionStatus.php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\LiveStream;
use App\Services\HikvisionService;

class SyncHikvisionStatus extends Command
{
    protected $signature   = 'hikvision:sync';
    protected $description = 'Sync camera status from all Hikvision NVRs';

    public function handle(HikvisionService $hik)
    {
        $nvrs = LiveStream::whereNotNull('static_ip')
            ->where('static_ip', '!=', '')
            ->whereNotNull('port')
            ->where('port', '!=', '')
            ->get();

        if ($nvrs->isEmpty()) {
            $this->warn('No Hikvision NVRs found in DB.');
            return;
        }

        $this->info("Syncing {$nvrs->count()} NVR(s)...\n");

        $grandTotal = $grandOnline = $grandOffline = 0;

        foreach ($nvrs as $nvr) {
            $result = $hik->getCameraStatus($nvr);

            $nvr->update([
                'total_cameras'   => $result['total'],
                'online_cameras'  => $result['online'],
                'offline_cameras' => $result['offline'],
                'last_synced_at'  => now(),
            ]);

            $grandTotal   += $result['total'];
            $grandOnline  += $result['online'];
            $grandOffline += $result['offline'];

            $icon = $result['offline'] > 0 ? '⚠' : '✅';
            $this->line(
                "{$icon}  <fg=cyan>{$nvr->wh_name}</> ({$nvr->ro_name})" .
                " | Total: {$result['total']}" .
                " | <fg=green>Online: {$result['online']}</>" .
                " | <fg=red>Offline: {$result['offline']}</>"
            );
        }

        $this->newLine();
        $this->info("Grand Total: {$grandTotal} | Online: {$grandOnline} | Offline: {$grandOffline}");
    }
}