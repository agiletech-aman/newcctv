<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Exports\MonthlyCameraReportExport;
use App\Mail\MonthlyCameraReportMail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class SendMonthlyCameraReport extends Command
{
    protected $signature = 'report:send-monthly-camera';
    protected $description = 'Send monthly camera report from 28 to 27';

    public function handle()
    {
        $dateFrom = Carbon::now()
            ->subMonthNoOverflow()
            ->day(28)
            ->format('d-M-Y');

        $dateTo = Carbon::now()
            ->day(27)
            ->format('d-M-Y');

        $filename = "monthly-camera-report-{$dateFrom}-to-{$dateTo}.xlsx";
        $relativePath = "reports/{$filename}";
        $fullPath = storage_path("app/{$relativePath}");

        Excel::store(
            new MonthlyCameraReportExport(null, null, $dateFrom, $dateTo),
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

        $this->info('Monthly camera report sent successfully.');
    }
}
