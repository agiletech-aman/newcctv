<?php

namespace App\Exports;

use App\Services\CurrentCameraStatusReport;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CurrentCameraStatusExport implements FromCollection, WithHeadings, WithMapping, WithStyles, ShouldAutoSize, WithStrictNullComparison
{
    private int $serialNumber = 0;

    public function __construct(
        private readonly ?string $region = null,
        private readonly ?string $warehouse = null,
        private readonly ?string $dateFrom = null,
        private readonly ?string $dateTo = null
    ) {}

    public function collection()
    {
        if ($this->hasDateFilter()) {
            return app(CurrentCameraStatusReport::class)->dateWiseRows($this->dateFrom, $this->dateTo);
        }

        return app(CurrentCameraStatusReport::class)->rows(
            $this->region,
            $this->warehouse,
            $this->dateFrom,
            $this->dateTo
        );
    }

    public function headings(): array
    {
        if ($this->hasDateFilter()) {
            $dateHeadings = ['S.No.', 'Region', 'Warehouse', 'Live Stream', '', '', ''];
            $columnHeadings = ['', '', '', 'Total Cameras', 'Online Cameras', 'Offline Cameras', 'Last Synced At'];

            foreach ($this->dates() as $date) {
                $dateHeadings = array_merge($dateHeadings, [Carbon::parse($date)->format('d-M-Y'), '', '', '', '']);
                $columnHeadings = array_merge($columnHeadings, [
                    'Total Camera',
                    'Online Camera',
                    'Offline Camera',
                    'Created At',
                    'Updated At',
                ]);
            }

            return [
                $dateHeadings,
                $columnHeadings,
            ];
        }

        return [
            'S.No.',
            'Region',
            'Warehouse',
            'Total Camera',
            'Online',
            'Offline',
            'Created At',
            'Updated At',
        ];
    }

    public function map($row): array
    {
        if ($this->hasDateFilter()) {
            $mapped = [
                ++$this->serialNumber,
                $row->region,
                $row->warehouse,
                $row->live_total_cameras,
                $row->live_online_cameras,
                $row->live_offline_cameras,
                $row->live_last_synced_at?->format('d-m-Y H:i:s'),
            ];

            foreach ($this->dates() as $date) {
                $status = $row->daily_statuses[$date];
                $mapped[] = $status['total'];
                $mapped[] = $status['online'];
                $mapped[] = $status['offline'];
                $mapped[] = $status['created_at']?->format('H:i:s');
                $mapped[] = $status['updated_at']?->format('H:i:s');
            }

            return $mapped;
        }

        return [
            ++$this->serialNumber,
            $row->region,
            $row->warehouse,
            $row->total_cameras,
            $row->online_cameras,
            $row->offline_cameras,
            $row->created_at?->format('d-m-Y H:i:s'),
            $row->updated_at?->format('d-m-Y H:i:s'),
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = $sheet->getHighestRow();
        $lastColumn = Coordinate::stringFromColumnIndex($this->columnCount());
        $headingRows = $this->hasDateFilter() ? 2 : 1;
        $sheet->freezePane($this->hasDateFilter() ? 'H3' : 'A2');
        $sheet->setAutoFilter("A{$headingRows}:{$lastColumn}{$lastRow}");
        $sheet->getStyle("A1:{$lastColumn}{$headingRows}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FF375623'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        if ($this->hasDateFilter()) {
            foreach (['A', 'B', 'C'] as $column) {
                $sheet->mergeCells("{$column}1:{$column}2");
            }

            $sheet->mergeCells('D1:G1');

            $columnIndex = 8;
            foreach ($this->dates() as $date) {
                $start = Coordinate::stringFromColumnIndex($columnIndex);
                $end = Coordinate::stringFromColumnIndex($columnIndex + 4);
                $sheet->mergeCells("{$start}1:{$end}1");
                $columnIndex += 5;
            }
        }

        return [];
    }

    private function hasDateFilter(): bool
    {
        return filled($this->dateFrom) && filled($this->dateTo);
    }

    private function dates()
    {
        return app(CurrentCameraStatusReport::class)->dates($this->dateFrom, $this->dateTo);
    }

    private function columnCount(): int
    {
        return $this->hasDateFilter() ? 7 + ($this->dates()->count() * 5) : 8;
    }
}
