<?php

namespace App\Console\Commands;

use App\Services\RtspProbeStatusService;
use App\Models\LiveStream;
use Illuminate\Console\Command;

class ProbeRtspCount extends Command
{
    protected $signature = 'probe:rtsp-count {id}';
    protected $description = 'Print online camera count via RTSP probe for one LiveStream id (used internally for parallel spawn)';

    public function handle(RtspProbeStatusService $svc)
    {
        $nvr = LiveStream::find($this->argument('id'));
        if (!$nvr) {
            $this->line('0');
            return 1;
        }

        $this->line((string) $svc->getOnlineCount($nvr));
        return 0;
    }
}
