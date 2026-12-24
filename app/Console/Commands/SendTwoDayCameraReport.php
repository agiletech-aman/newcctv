<?php

namespace App\Console\Commands;

use App\Exports\TwoDayCameraReportExport;
use App\Mail\MonthlyCameraReportMail;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

class SendTwoDayCameraReport extends Command
{
    protected $signature = 'report:send-two-day-camera';
    protected $description = 'Send camera report for yesterday and today';

    public function handle()
    {
        $dateFrom = Carbon::yesterday()->toDateString();
        $dateTo = Carbon::today()->toDateString();

        $displayDateFrom = Carbon::parse($dateFrom)->format('d-M-Y');
        $displayDateTo = Carbon::parse($dateTo)->format('d-M-Y');

        $filename = "camera-report-{$displayDateFrom}-to-{$displayDateTo}.xlsx";
        $relativePath = "reports/{$filename}";
        $fullPath = storage_path("app/{$relativePath}");

        Excel::store(
            new TwoDayCameraReportExport(null, null, $dateFrom, $dateTo),
            $relativePath
        );

        Mail::to('aman.sharma@agiletech.co.in')
            ->cc([
                'chahat.gupta@agiletech.co.in',    
                'vijay.rathore@agiletech.co.in',
                'ritesh.anand@agiletech.co.in',
        ])->send(
            new MonthlyCameraReportMail($fullPath, $dateFrom, $dateTo)
        );  

        $this->info('Two-day camera report sent successfully.');
    }
}
