<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class MonthlyCameraReportMail extends Mailable
{
    public function __construct(
        public string $filePath,
        public string $dateFrom,
        public string $dateTo
    ) {}

    public function build()
    {
        return $this->subject("Monthly Camera Report {$this->dateFrom} to {$this->dateTo}")
            ->view('emails.monthly_camera_report')
            ->attach($this->filePath);
    }
}