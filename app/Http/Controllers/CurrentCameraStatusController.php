<?php

namespace App\Http\Controllers;

use App\Exports\CurrentCameraStatusExport;
use App\Services\CurrentCameraStatusReport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class CurrentCameraStatusController extends Controller
{
    public function show(Request $request, CurrentCameraStatusReport $report)
    {
        $validated = $request->validate([
            'date_from' => ['nullable', 'required_with:date_to', 'date'],
            'date_to' => ['nullable', 'required_with:date_from', 'date', 'after_or_equal:date_from'],
        ]);

        $dateFrom = $validated['date_from'] ?? now()->toDateString();
        $dateTo = $validated['date_to'] ?? now()->toDateString();
        $isDateFiltered = true;
        $dates = $report->dates($dateFrom, $dateTo);
        $statuses = $report->dateWiseRows($dateFrom, $dateTo);

        return view('admin.current_status.index', compact(
            'statuses',
            'dates',
            'dateFrom',
            'dateTo',
            'isDateFiltered'
        ));
    }

    public function export(Request $request)
    {
        $validated = $request->validate([
            'date_from' => ['nullable', 'required_with:date_to', 'date'],
            'date_to' => ['nullable', 'required_with:date_from', 'date', 'after_or_equal:date_from'],
        ]);

        $dateFrom = $validated['date_from'] ?? now()->toDateString();
        $dateTo = $validated['date_to'] ?? now()->toDateString();

        return Excel::download(
            new CurrentCameraStatusExport(
                dateFrom: $dateFrom,
                dateTo: $dateTo
            ),
            'current-camera-status-' . now()->format('d-m-Y-His') . '.xlsx'
        );
    }
}
