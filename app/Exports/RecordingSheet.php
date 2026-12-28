<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** One sheet of the recording export, rows streamed from a generator. */
class RecordingSheet implements FromGenerator, WithHeadings, WithTitle, WithStyles, ShouldAutoSize, WithStrictNullComparison
{
    public function __construct(
        private string $title,
        private array $headings,
        private \Closure $rows,
    ) {}

    public function generator(): \Generator
    {
        yield from ($this->rows)();
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '071A38']],
            ],
        ];
    }
}
