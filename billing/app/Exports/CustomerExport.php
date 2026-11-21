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
 * Export Excel daftar pelanggan (ISP / reseller) sesuai filter aktif di halaman.
 * FromQuery + WithChunkReading → hemat memori untuk ribuan baris.
 * $reseller=true → tampilkan kolom Reseller.
 */
class CustomerExport implements FromQuery, WithHeadings, WithMapping, WithStyles, WithColumnWidths, WithColumnFormatting, WithChunkReading
{
    public function __construct(
        private Builder $query,
        private string $title,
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
        $h = ['No', 'ID Pelanggan', 'Nama', 'WhatsApp', 'NIK', 'Alamat'];
        if ($this->reseller) $h[] = 'Reseller';
        return array_merge($h, [
            'Zona', 'Paket', 'Harga (Rp)', 'PPPoE User', 'IP Address',
            'Status', 'Layanan', 'Tgl Gabung', 'Sales',
        ]);
    }

    public function map($c): array
    {
        static $no = 0;
        $no++;

        $statusLabel = [
            'active' => 'Aktif', 'off_sementara' => 'Off Sementara', 'inactive' => 'Nonaktif',
            'pending' => 'Pending', 'on_hold' => 'Ditahan', 'prospect' => 'Calon',
        ][$c->status] ?? ($c->status ?: '-');

        $row = [
            $no,
            $c->customer_id ?? '-',
            $c->name ?? '-',
            $c->whatsapp ?? $c->phone ?? '-',
            (string) ($c->id_card ?: '-'),   // NIK — dipaksa teks (kolom E)
            $c->address ?: '-',
        ];
        if ($this->reseller) {
            $row[] = $c->reseller?->name ?? '-';
        }
        return array_merge($row, [
            $c->zone?->name ?? '-',
            $c->package?->name ?? '-',
            (float) ($c->package?->price ?? 0),
            $c->pppoe_username ?: '-',
            $c->ip_address ?: '-',
            $statusLabel,
            $c->service_status === 'isolir' ? 'Isolir' : 'Normal',
            $c->join_date ? \Carbon\Carbon::parse($c->join_date)->format('d/m/Y') : '-',
            $c->sales_name ?: '-',
        ]);
    }

    public function styles(Worksheet $sheet): array
    {
        $lastCol = $this->reseller ? 'P' : 'O';
        $sheet->insertNewRowBefore(1, 2);
        $sheet->setCellValue('A1', $this->title);
        $sheet->setCellValue('A2', 'Total: ' . $this->total . ' pelanggan · Diekspor: ' . now()->format('d/m/Y H:i'));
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

    /** NIK (kolom E di kedua layout) dipaksa TEKS agar 16 digit tak jadi notasi ilmiah. */
    public function columnFormats(): array
    {
        return ['E' => NumberFormat::FORMAT_TEXT];
    }

    public function columnWidths(): array
    {
        if ($this->reseller) {
            // A..P (16 kolom): NIK (E) + Alamat (F) + Reseller (G)
            return [
                'A' => 5, 'B' => 14, 'C' => 26, 'D' => 16, 'E' => 20, 'F' => 30, 'G' => 22,
                'H' => 16, 'I' => 22, 'J' => 14, 'K' => 18, 'L' => 16,
                'M' => 14, 'N' => 12, 'O' => 14, 'P' => 18,
            ];
        }
        // A..O (15 kolom): NIK (E) + Alamat (F)
        return [
            'A' => 5, 'B' => 14, 'C' => 26, 'D' => 16, 'E' => 20, 'F' => 30,
            'G' => 16, 'H' => 22, 'I' => 14, 'J' => 18, 'K' => 16,
            'L' => 14, 'M' => 12, 'N' => 14, 'O' => 18,
        ];
    }
}
