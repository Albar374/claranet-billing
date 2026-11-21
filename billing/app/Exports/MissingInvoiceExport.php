<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Export Excel pelanggan tanpa invoice periode tertentu.
 * Data sudah di-collect & di-filter di MonitoringController, tinggal stream.
 */
class MissingInvoiceExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithColumnWidths
{
    public function __construct(
        private Collection $customers,
        private string $periodLabel
    ) {}

    public function collection(): Collection
    {
        return $this->customers;
    }

    public function headings(): array
    {
        return [
            'No',
            'ID Pelanggan',
            'Nama',
            'WhatsApp',
            'Paket',
            'Harga Paket (Rp)',
            'Reseller',
            'Perusahaan',
        ];
    }

    public function map($c): array
    {
        static $no = 0;
        $no++;
        return [
            $no,
            $c->customer_id,
            $c->name,
            $c->whatsapp,
            $c->package?->name ?? '-',
            (float) ($c->package?->price ?? 0),
            $c->reseller?->name ?? 'Admin / ISP',
            $c->_db === 'mysql_b' ? 'Co. B' : 'Co. A',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        // Title row
        $sheet->insertNewRowBefore(1, 2);
        $sheet->setCellValue('A1', 'Pelanggan Tanpa Invoice — ' . $this->periodLabel);
        $sheet->setCellValue('A2', 'Total: ' . $this->customers->count() . ' pelanggan');
        $sheet->mergeCells('A1:H1');
        $sheet->mergeCells('A2:H2');

        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            2 => ['font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '666666']]],
            3 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E40AF']],
            ],
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,   // No
            'B' => 16,  // ID
            'C' => 30,  // Nama
            'D' => 16,  // WhatsApp
            'E' => 25,  // Paket
            'F' => 18,  // Harga
            'G' => 25,  // Reseller
            'H' => 12,  // Co
        ];
    }
}
