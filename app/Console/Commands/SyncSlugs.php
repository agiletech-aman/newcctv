<?php

namespace App\Console\Commands;

use App\Models\LiveStream;
use App\Models\Region;
use App\Models\Warehouse;
use Illuminate\Console\Command;

class SyncSlugs extends Command
{
    protected $signature   = 'sync:slugs';
    protected $description = 'Sync ro_slug and wh_slug from live_streams to regions and warehouses';

    public function handle(): void
    {
        // Sync Region slugs
        $roSlugs = LiveStream::select('ro_name', 'ro_slug')
            ->whereNotNull('ro_slug')
            ->distinct()
            ->get();

        foreach ($roSlugs as $row) {
            $updated = Region::where('name', $row->ro_name)
                ->update(['ro_slug' => $row->ro_slug]);
            $this->info("Region [{$row->ro_name}] → slug [{$row->ro_slug}] — {$updated} row(s) updated");
        }

        // Sync Warehouse slugs
        $whSlugs = LiveStream::select('wh_name', 'wh_slug')
            ->whereNotNull('wh_slug')
            ->distinct()
            ->get();

        foreach ($whSlugs as $row) {
            $updated = Warehouse::where('name', $row->wh_name)
                ->update(['wh_slug' => $row->wh_slug]);
            $this->info("Warehouse [{$row->wh_name}] → slug [{$row->wh_slug}] — {$updated} row(s) updated");
        }

        $this->info('Done!');
    }
}