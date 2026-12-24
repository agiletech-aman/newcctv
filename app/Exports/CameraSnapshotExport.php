<?php

namespace App\Exports;

use App\Models\LiveStream;
use App\Models\LiveStreamDailySnapshot;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use Carbon\Carbon;

class CameraSnapshotExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithColumnWidths
{
    public function __construct(
        protected ?string $region,
        protected ?string $warehouse,
        protected ?string $dateFrom,
        protected ?string $dateTo
    ) {}

    public function collection()
    {
        // Only port 8080, latest snapshot per warehouse
        return LiveStream::where('http_port', 8080)
            ->with(['latestSnapshot'])
            ->when($this->region,    fn($q) => $q->where('ro_name', $this->region))
            ->when($this->warehouse, fn($q) => $q->where('wh_name', $this->warehouse))
            ->orderBy('ro_name')
            ->orderBy('wh_name')
            ->get();
    }

    public function headings(): array
    {
        return [
            'Sl',
            'Region',
            'Warehouse',
            'NVR/DVR',
            'Static IP',
            'Website URL',
            Carbon::today()->format('d-M-Y'),
            'YES/NO',
        ];
    }

    public function map($row): array
    {
        static $sl = 0;
        $sl++;

        $snapshot = $row->latestSnapshot;
        $total    = $snapshot?->total_cameras  ?? 0;
        $online   = $snapshot?->online_cameras ?? 0;
        $remarks  = $this->generateRemarks($total, $online, $row->static_ip);

        // YES if NVR is reachable (total_cameras > 0 means NVR responded)
        $yesNo = ($total > 0) ? 'YES' : 'NO';
        $url   = 'https://new.cwcnewcctv.in/links/' . $row->wh_slug;

        return [
            $sl,
            $row->ro_name,
            $row->wh_name,
            'NVR',  // Always show NVR regardless of actual type
            $row->static_ip,
            $url,
            $remarks,
            $yesNo,
        ];
    }

    private function generateRemarks(int $total, int $online, ?string $ip): string
    {
        if (!$ip || trim($ip) === '') {
            return 'NVR IP not configured in portal';
        }

        if ($total == 0) {
            return 'NVR is offline or not reachable';
        }

        if ($online == 0) {
            return "NVR found online but all {$total} cameras showing offline on NVR and Portal";
        }

        if ($online == $total) {
            return "All {$total} cameras are working fine and live feed is available on Portal";
        }

        $offline = $total - $online;
        return "Out of {$total} cameras {$online} are online and {$offline} are offline on NVR and Portal";
    }

    public function styles(Worksheet $sheet)
    {
        $lastRow = $sheet->getHighestRow();

        // Header row - dark green
        $sheet->getStyle('A1:H1')->applyFromArray([
            'font' => [
                'bold'  => true,
                'color' => ['argb' => 'FFFFFFFF'],
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FF375623'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
        ]);

        // Wrap text for remarks column
        $sheet->getStyle("G2:G{$lastRow}")->getAlignment()->setWrapText(true);

        // YES = green, NO = red
        for ($i = 2; $i <= $lastRow; $i++) {
            $val   = $sheet->getCell("H{$i}")->getValue();
            $color = $val === 'YES' ? 'FF00B050' : 'FFFF0000';
            $sheet->getStyle("H{$i}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $color]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
        }

        // All borders
        $sheet->getStyle("A1:H{$lastRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                ],
            ],
        ]);

        // Center align
        $sheet->getStyle("A1:F{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Header row height
        $sheet->getRowDimension(1)->setRowHeight(30);

        return [];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 5,
            'B' => 15,
            'C' => 25,
            'D' => 10,
            'E' => 18,
            'F' => 45,
            'G' => 50,
            'H' => 10,
        ];
    }
}