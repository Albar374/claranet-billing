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
 * Export Excel tabel Titip Bayar (halaman Transaksi › Titip Bayar).
 * Menerima koleksi Invoice yang sudah difilter di InvoiceController.
 */
class TitipBayarExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithColumnWidths
{
    public function __construct(private Collection $invoices) {}

    public function collection(): Collection
    {
        return $this->invoices;
    }

    public function headings(): array
    {
        return [
            'No',
            'Invoice',
            'Pelanggan',
            'ID Pelanggan',
            'Tipe',
            'Reseller',
            'Dititipkan Oleh',
            'Nominal (Rp)',
            'Tgl Bayar',
            'Status Setoran',
            'Tgl Setor',
        ];
    }

    public function map($inv): array
    {
        static $no = 0;
        $no++;

        $unsettled = $inv->unsettled_titip_payment;
        $settled   = $inv->settled_titip_payment;
        $titip     = $unsettled ?? $settled;

        return [
            $no,
            $inv->invoice_number,
            $inv->customer?->name ?? '-',
            $inv->customer?->customer_id ?? '-',
            $inv->customer?->reseller_id ? 'Reseller' : 'ISP',
            $inv->customer?->reseller?->name ?? '-',
            $titip?->titip_by ?: '-',
            (float) ($titip?->amount ?? 0),
            $titip?->paid_at?->format('d/m/Y H:i') ?? '-',
            $unsettled ? 'Belum Disetor' : 'Sudah Disetor',
            $settled?->titip_settled_at?->format('d/m/Y H:i') ?? '-',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->insertNewRowBefore(1, 2);
        $sheet->setCellValue('A1', 'Titip Bayar');
        $sheet->setCellValue('A2', 'Total: ' . $this->invoices->count() . ' invoice · diexport ' . now()->format('d M Y H:i'));
        $sheet->mergeCells('A1:K1');
        $sheet->mergeCells('A2:K2');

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
            'B' => 22,  // Invoice
            'C' => 28,  // Pelanggan
            'D' => 16,  // ID Pelanggan
            'E' => 10,  // Tipe
            'F' => 22,  // Reseller
            'G' => 22,  // Dititipkan Oleh
            'H' => 16,  // Nominal
            'I' => 18,  // Tgl Bayar
            'J' => 16,  // Status Setoran
            'K' => 18,  // Tgl Setor
        ];
    }
}
