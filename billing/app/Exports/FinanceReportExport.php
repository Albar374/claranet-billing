<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export Excel generik untuk laporan Finance: judul sheet + baris header +
 * baris data. Dipakai semua laporan (laba rugi, arus kas, pemasukan, pengeluaran).
 */
class FinanceReportExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function __construct(
        public string $sheetTitle,
        public array $headingRow,
        public array $dataRows,
    ) {}

    public function array(): array
    {
        return $this->dataRows;
    }

    public function headings(): array
    {
        return $this->headingRow;
    }

    public function title(): string
    {
        return mb_substr($this->sheetTitle, 0, 31);
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
