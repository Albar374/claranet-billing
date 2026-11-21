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
 * Export Excel daftar Monitoring ONU/ONT sesuai filter aktif.
 * Pakai FromCollection karena koleksi sudah di-resolve pelanggannya
 * (loadCustomers) di controller — jumlah baris moderat (per-filter).
 */
class OnuExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithColumnWidths
{
    public function __construct(
        private Collection $onus,
        private string $label = ''
    ) {}

    public function collection()
    {
        return $this->onus;
    }

    public function headings(): array
    {
        return [
            'No', 'OLT', 'Port', 'ONU ID', 'Serial Number', 'Nama ONU', 'MAC',
            'Tipe', 'Jenis', 'TX PON (dBm)', 'Status', 'Phase', 'RX (dBm)',
            'LOSS (dB)', 'Kualitas Sinyal', 'Pelanggan', 'Zona', 'Last Sync',
        ];
    }

    public function map($onu): array
    {
        static $no = 0;
        $no++;

        $isGpon = strcasecmp($onu->olt_brand ?? '', 'hsgq') !== 0;
        $quality = [
            'good' => 'Baik', 'fair' => 'Cukup', 'poor' => 'Kurang',
            'critical' => 'Kritis', 'unknown' => '-',
        ][$onu->rx_quality] ?? '-';

        // LOSS dB = redaman optik TX SFP OLT (tx_pon) → RX ONU (rx_power).
        $lossDb = ($onu->tx_pon !== null && $onu->rx_power !== null)
            ? ($onu->tx_pon - $onu->rx_power) : null;

        return [
            $no,
            $onu->olt_name ?: 'OLT tidak ada',
            $onu->port . ':' . $onu->onu_id,
            $onu->onu_id,
            $onu->serial_number ?: '-',
            $onu->onu_name ?: ($onu->clean_description ?: '-'),
            $onu->mac_address ?: '-',
            $onu->onu_type ?: '-',
            $isGpon ? 'GPON' : 'HSGQ',
            $onu->tx_pon !== null ? number_format($onu->tx_pon, 3) : '-',
            ucfirst($onu->status ?: '-'),
            $onu->phase ?: '-',
            $onu->rx_power !== null ? number_format($onu->rx_power, 2) : '-',
            $lossDb !== null ? number_format($lossDb, 2) : '-',
            $quality,
            // Relasi customer di-preset controller via loadCustomers(); guard relationLoaded
            // agar tak memicu lazy-load (strict mode) bila dipakai tanpa preload.
            ($onu->relationLoaded('customer') ? $onu->customer?->name : null) ?? '-',
            ($onu->relationLoaded('customer') ? $onu->customer?->zone?->name : null) ?? '-',
            $onu->last_synced_at ? \Carbon\Carbon::parse($onu->last_synced_at)->format('d/m/Y H:i') : '-',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->insertNewRowBefore(1, 2);
        $sheet->setCellValue('A1', 'Monitoring ONU / ONT');
        $sheet->setCellValue('A2', 'Filter: ' . ($this->label ?: 'Semua ONU')
            . ' · Total: ' . $this->onus->count() . ' ONU · Diekspor: ' . now()->format('d/m/Y H:i'));
        $sheet->mergeCells('A1:R1');
        $sheet->mergeCells('A2:R2');

        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            2 => ['font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '666666']]],
            3 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4338CA']],
            ],
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 5, 'B' => 18, 'C' => 12, 'D' => 8, 'E' => 22, 'F' => 24, 'G' => 18,
            'H' => 12, 'I' => 8, 'J' => 12, 'K' => 10, 'L' => 12, 'M' => 10, 'N' => 10,
            'O' => 14, 'P' => 24, 'Q' => 18, 'R' => 16,
        ];
    }
}
