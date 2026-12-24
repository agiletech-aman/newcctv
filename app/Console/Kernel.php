<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
       $schedule->command('queue:work --stop-when-empty')
             ->everyMinute()
             ->withoutOverlapping();
//$schedule->command('app:sync-live-stream-status')->everyFiveMinutes()->withoutOverlapping();

//$schedule->command('app:sync-live-stream-status-combined')->everyFiveMinutes()->withoutOverlapping();
// Camera status (online/offline, names, IPs) — fast, every 2 minutes
$schedule->command('app:sync-camera-details --no-recording')->everyTwoMinutes()->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/camera-sync.log'));

// Recording from/to + gaps — separate cron so a long recording read never delays the status sync.
// Starts every 5 minutes if not already running; each NVR is re-read at most once an hour.
$schedule->command('app:sync-camera-details --only-recording')->everyFiveMinutes()->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/recording-sync.log'));
        $schedule->command('report:send-monthly-camera')
            ->monthlyOn(28, '09:00');

        $schedule->command('report:send-two-day-camera')
            ->dailyAt('11:00');
//$schedule->command('app:dispatch-camera-details-sync')->everyTwoMinutes()->withoutOverlapping();
      
    }


    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
