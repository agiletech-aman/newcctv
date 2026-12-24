<?php

namespace App\Exports;

use App\Models\LiveStreamDailySnapshot02;

class TwoDayCameraReportExport extends MonthlyCameraReportExport
{
    protected string $snapshotModel = LiveStreamDailySnapshot02::class;
}
