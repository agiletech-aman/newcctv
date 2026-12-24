<?php

namespace App\Services;

use App\Models\LiveStream;
use Illuminate\Support\Facades\Log;

class NvrServiceFactory
{
    public function __construct(
        protected HikvisionService $hikvision,
        protected CpPlusService    $cpplus,
    ) {}

    public function getStatus(LiveStream $nvr): array
    {
        $type = strtolower(trim($nvr->nvr_dvr ?? ''));

        Log::info("NVR sync [{$nvr->wh_name}] type={$type} ip={$nvr->static_ip}:{$nvr->http_port}");

        return match($type) {
            'NVR', 'nvr'             => $this->hikvision->getCameraStatus($nvr),
            'DVR', 'dvr' => $this->cpplus->getCameraStatus($nvr),
            default => $this->handleUnknown($nvr),
        };
    }

    private function handleUnknown(LiveStream $nvr): array
    {
        Log::warning("Unknown NVR type '{$nvr->nvr_dvr}' for {$nvr->wh_name} — skipping");
        return [
            'total'   => 0,
            'online'  => 0,
            'offline' => 0,
            'cameras' => [],
            'error'   => "unknown_nvr_type: '{$nvr->nvr_dvr}'",
        ];
    }
}