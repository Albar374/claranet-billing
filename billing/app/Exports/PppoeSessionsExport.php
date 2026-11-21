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
 * Export Excel sesi PPPoE (halaman Monitoring PPPoE).
 * Data (array sesi) sudah di-collect & di-filter di MonitoringController — tinggal stream.
 */
class PppoeSessionsExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithColumnWidths
{
    public function __construct(private Collection $sessions) {}

    public function collection(): Collection
    {
        return $this->sessions;
    }

    public function headings(): array
    {
        return [
            'No',
            'Status',
            'Username',
            'ID Pelanggan',
            'Nama Pelanggan',
            'Perusahaan',
            'IP Sesi',
            'MAC (Caller-ID)',
            'Uptime',
            'Service',
            'Comment',
            'MikroTik',
            'Reseller',
        ];
    }

    public function map($s): array
    {
        static $no = 0;
        $no++;
        return [
            $no,
            !empty($s['online']) ? 'Online' : 'Offline',
            $s['username']      ?? '',
            $s['customer_id']   ?? '',
            $s['customer_name'] ?? '',
            $s['company_label'] ?? '',
            $s['ip']            ?? '',
            $s['mac']           ?? '',
            $s['uptime']        ?? '',
            strtoupper($s['service'] ?? '' ?: 'pppoe'),
            $s['comment']       ?? '',
            $s['mikrotik_name'] ?? '',
            $s['reseller_name'] ?? '',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        // Baris judul + total di atas header.
        $sheet->insertNewRowBefore(1, 2);
        $sheet->setCellValue('A1', 'Monitoring PPPoE — Sesi Aktif');
        $sheet->setCellValue('A2', 'Total: ' . $this->sessions->count() . ' sesi · diexport ' . now()->format('d M Y H:i'));
        $sheet->mergeCells('A1:M1');
        $sheet->mergeCells('A2:M2');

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
            'B' => 10,  // Status
            'C' => 22,  // Username
            'D' => 16,  // ID Pelanggan
            'E' => 28,  // Nama Pelanggan
            'F' => 14,  // Perusahaan
            'G' => 16,  // IP
            'H' => 20,  // MAC
            'I' => 14,  // Uptime
            'J' => 10,  // Service
            'K' => 30,  // Comment
            'L' => 20,  // MikroTik
            'M' => 20,  // Reseller
        ];
    }
}
