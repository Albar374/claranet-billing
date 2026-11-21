<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Export Excel daftar tagihan (bulanan / reseller) sesuai filter aktif.
 * Pakai FromQuery + WithChunkReading supaya hemat memori untuk ribuan baris
 * (tidak memuat semua sekaligus). $reseller=true → tampilkan kolom Reseller.
 */
class InvoiceExport implements FromQuery, WithHeadings, WithMapping, WithStyles, WithColumnWidths, WithColumnFormatting, WithChunkReading
{
    public function __construct(
        private Builder $query,
        private string $title,
        private string $periodLabel,
        private bool $reseller = false,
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
        $h = ['No', 'No. Invoice', 'ID Pelanggan', 'Nama Pelanggan', 'NIK', 'WhatsApp', 'Alamat'];
        if ($this->reseller) $h[] = 'Reseller';
        return array_merge($h, [
            'Zona', 'Paket', 'Periode', 'Tgl Invoice', 'Jatuh Tempo',
            'Subtotal (Rp)', 'Biaya Admin (Rp)', 'Total (Rp)', 'Terbayar (Rp)', 'Sisa (Rp)',
            'Status', 'Metode Bayar', 'Tgl Lunas',
        ]);
    }

    public function map($inv): array
    {
        static $no = 0;
        $no++;

        $statusLabel = [
            'paid' => 'Lunas', 'unpaid' => 'Belum Bayar', 'overdue' => 'Jatuh Tempo',
            'partial' => 'Sebagian', 'temporarily_off' => 'Off Sementara', 'cancelled' => 'Batal',
        ][$inv->status] ?? $inv->status;

        $row = [
            $no,
            $inv->invoice_number,
            $inv->customer?->customer_id ?? '-',
            $inv->customer?->name ?? '-',
            // NIK/No. KTP disimpan di kolom customers.id_card.
            (string) ($inv->customer?->id_card ?: '-'),
            $inv->customer?->whatsapp ?? $inv->customer?->phone ?? '-',
            $inv->customer?->address ?: '-',
        ];
        if ($this->reseller) {
            $row[] = $inv->customer?->reseller?->name ?? '-';
        }
        return array_merge($row, [
            optional($inv->customer?->zone)->name ?? '-',
            $inv->package?->name ?? '-',
            $inv->period_start ? $inv->period_start->isoFormat('MMM YYYY') : '-',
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
        ]);
    }

    public function styles(Worksheet $sheet): array
    {
        $lastCol = $this->reseller ? 'U' : 'T';
        $sheet->insertNewRowBefore(1, 2);
        $sheet->setCellValue('A1', $this->title);
        $sheet->setCellValue('A2', 'Periode: ' . $this->periodLabel . ' · Total: ' . $this->total . ' tagihan');
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->mergeCells("A2:{$lastCol}2");

        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            2 => ['font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '666666']]],
            3 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E40AF']],
            ],
        ];
    }

    /**
     * NIK (kolom E di layout bulanan & reseller) dipaksa format TEKS supaya Excel
     * menampilkan 16 digit apa adanya — bukan notasi ilmiah (mis. 9.41E+15).
     */
    public function columnFormats(): array
    {
        return ['E' => NumberFormat::FORMAT_TEXT];
    }

    public function columnWidths(): array
    {
        if ($this->reseller) {
            // A..U (21 kolom): NIK (E) + WhatsApp (F) + Alamat (G) + Reseller (H) + Biaya Admin (O)
            return [
                'A' => 5, 'B' => 20, 'C' => 14, 'D' => 28, 'E' => 20, 'F' => 16, 'G' => 30, 'H' => 22,
                'I' => 16, 'J' => 22, 'K' => 14, 'L' => 12, 'M' => 12,
                'N' => 14, 'O' => 16, 'P' => 14, 'Q' => 14, 'R' => 14, 'S' => 16, 'T' => 16, 'U' => 16,
            ];
        }
        // A..T (20 kolom): NIK (E) + WhatsApp (F) + Alamat (G) + Biaya Admin (N)
        return [
            'A' => 5, 'B' => 20, 'C' => 14, 'D' => 28, 'E' => 20, 'F' => 16, 'G' => 30,
            'H' => 16, 'I' => 22, 'J' => 14, 'K' => 12, 'L' => 12,
            'M' => 14, 'N' => 16, 'O' => 14, 'P' => 14, 'Q' => 14, 'R' => 16, 'S' => 16, 'T' => 16,
        ];
    }
}
