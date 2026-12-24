<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/
use Illuminate\Support\Facades\Mail;

Artisan::command('mail:test', function () {

    Mail::raw('Warehouse Monitoring System Test Mail', function ($message) {
        $message->to('aman.proffiial@gmail.com')
                ->subject('Test Mail From Laravel');
    });

    $this->info('Mail Sent Successfully');
});

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
