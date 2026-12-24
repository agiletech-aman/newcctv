<?php

namespace App\Console\Commands;

use App\Services\MediaMtxStatusService;
use App\Models\LiveStream;
use Illuminate\Console\Command;

class ProbeMtxCount extends Command
{
    protected $signature = 'probe:mtx-count {id}';
    protected $description = 'Print online camera count via MediaMTX for one LiveStream id (used internally for parallel spawn)';

    public function handle(MediaMtxStatusService $svc)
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
