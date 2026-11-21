<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Export Excel daftar Invoice Manual (pemasangan/aktivasi/lainnya) sesuai filter
 * aktif di halaman. FromQuery + WithChunkReading → hemat memori.
 */
class ManualInvoiceExport implements FromQuery, WithHeadings, WithMapping, WithStyles, WithColumnWidths, WithChunkReading
{
    public function __construct(
        private Builder $query,
        private string $periodLabel,
        private int $total = 0
    ) {}

    public function query()
    {
        return $this->query;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function headings(): array
    {
        return [
            'No', 'No. Invoice', 'ID Pelanggan', 'Nama Pelanggan', 'WhatsApp', 'Jenis',
            'Tgl Invoice', 'Jatuh Tempo',
            'Subtotal (Rp)', 'Biaya Admin (Rp)', 'Total (Rp)', 'Terbayar (Rp)', 'Sisa (Rp)',
            'Status', 'Metode Bayar', 'Tgl Lunas', 'Catatan',
        ];
    }

    public function map($inv): array
    {
        static $no = 0;
        $no++;

        $typeLabel = [
            'pemasangan_baru' => 'Pemasangan Baru',
            'aktivasi_ulang'  => 'Aktivasi Ulang',
            'lainnya'         => 'Lainnya',
        ][$inv->manual_type] ?? ($inv->manual_type ?: '-');

        $statusLabel = [
            'paid' => 'Lunas', 'unpaid' => 'Belum Bayar', 'overdue' => 'Jatuh Tempo',
            'partial' => 'Sebagian', 'cancelled' => 'Batal',
        ][$inv->status] ?? $inv->status;

        return [
            $no,
            $inv->invoice_number,
            $inv->customer?->customer_id ?? '-',
            $inv->customer?->name ?? '-',
            $inv->customer?->whatsapp ?? $inv->customer?->phone ?? '-',
            $typeLabel,
            $inv->invoice_date ? $inv->invoice_date->format('d/m/Y') : '-',
            $inv->due_date ? $inv->due_date->format('d/m/Y') : '-',
            (float) $inv->subtotal,
            (float) ($inv->admin_fee ?? 0),
            (float) $inv->total_amount,
            (float) $inv->paid_amount,
            (float) max(0, $inv->total_amount - $inv->paid_amount),
            $statusLabel,
            $inv->payment_method ?: '-',
            $inv->paid_at ? $inv->paid_at->format('d/m/Y H:i') : '-',
            $inv->notes ?: '-',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->insertNewRowBefore(1, 2);
        $sheet->setCellValue('A1', 'Invoice Manual');
        $sheet->setCellValue('A2', 'Periode: ' . $this->periodLabel . ' · Total: ' . $this->total . ' invoice');
        $sheet->mergeCells('A1:Q1');
        $sheet->mergeCells('A2:Q2');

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
            'A' => 5, 'B' => 20, 'C' => 14, 'D' => 26, 'E' => 16, 'F' => 16,
            'G' => 12, 'H' => 12, 'I' => 14, 'J' => 14, 'K' => 14, 'L' => 14, 'M' => 14,
            'N' => 14, 'O' => 14, 'P' => 16, 'Q' => 28,
        ];
    }
}
