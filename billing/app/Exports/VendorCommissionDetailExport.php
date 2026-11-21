<?php

namespace App\Exports;

use App\Models\Vendor;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Export Excel rincian bagi hasil vendor per pelanggan (pelanggan terbayar pada
 * periode + nilai bagi hasilnya). $rows = koleksi [customer, paid_count,
 * paid_total, profit_share] dari VendorController::commissionDetailData().
 */
class VendorCommissionDetailExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithColumnWidths
{
    public function __construct(
        private Collection $rows,
        private array $summary,
        private Vendor $vendor,
        private string $periodLabel
    ) {}

    public function collection()
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return ['No', 'ID Pelanggan', 'Nama', 'Zona', 'Paket', 'Inv. Terbayar', 'Total Terbayar (Rp)', 'Nilai Bagi Hasil (Rp)'];
    }

    public function map($row): array
    {
        static $no = 0;
        $no++;
        $c = $row['customer'];
        return [
            $no,
            (string) ($c->customer_id ?? '-'),
            $c->name ?? '-',
            $c->zone?->name ?? '-',
            $c->package?->name ?? '-',
            $row['paid_count'],
            (float) $row['paid_total'],
            (float) $row['profit_share'],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->insertNewRowBefore(1, 2);
        $percent = rtrim(rtrim(number_format($this->summary['percent'] ?? 0, 2), '0'), '.');
        $sheet->setCellValue('A1', 'Detail Bagi Hasil Vendor — ' . $this->vendor->name);
        $sheet->setCellValue('A2', 'Periode: ' . $this->periodLabel . ' · Bagi hasil: ' . $percent . '%'
            . ' · Pelanggan bayar: ' . ($this->summary['customer_count'] ?? 0)
            . ' · Total bagi hasil: Rp ' . number_format($this->summary['profit_share'] ?? 0, 0, ',', '.'));
        $sheet->mergeCells('A1:H1');
        $sheet->mergeCells('A2:H2');

        // Baris total di bawah data.
        $lastRow = $this->rows->count() + 3; // 2 header + 1 heading row
        $totalRow = $lastRow + 1;
        $sheet->setCellValue("A{$totalRow}", 'TOTAL');
        $sheet->mergeCells("A{$totalRow}:E{$totalRow}");
        $sheet->setCellValue("F{$totalRow}", $this->summary['paid_count'] ?? 0);
        $sheet->setCellValue("G{$totalRow}", (float) ($this->summary['paid_total'] ?? 0));
        $sheet->setCellValue("H{$totalRow}", (float) ($this->summary['profit_share'] ?? 0));

        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            2 => ['font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '666666']]],
            3 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
            ],
            $totalRow => [
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EFF6FF']],
            ],
        ];
    }

    public function columnWidths(): array
    {
        return ['A' => 5, 'B' => 16, 'C' => 26, 'D' => 18, 'E' => 22, 'F' => 12, 'G' => 18, 'H' => 20];
    }
}
