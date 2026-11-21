<?php

namespace App\Exports;

use App\Services\Analytics\ChurnService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export Analitik Bisnis — daftar pelanggan berisiko churn.
 * Baris = hasil ChurnService::hydrate() (sudah berisi data pelanggan, faktor & saran).
 */
class ChurnRiskExport implements FromArray, WithHeadings, WithStyles, WithColumnWidths
{
    public function __construct(private array $rows) {}

    public function headings(): array
    {
        return ['No', 'ID Pelanggan', 'Nama', 'WhatsApp', 'Paket', 'Zona', 'Status Layanan',
                'Skor', 'Level', 'Nilai Bulanan', 'Faktor', 'Saran Tindakan'];
    }

    public function array(): array
    {
        $out = [];
        foreach ($this->rows as $i => $r) {
            $c = $r['customer'] ?? [];
            $out[] = [
                $i + 1,
                // ID ditulis sebagai teks lewat styles() — cegah Excel ubah jadi notasi ilmiah.
                (string) ($c['customer_id'] ?? ''),
                $c['name'] ?? '-',
                $c['whatsapp'] ?? '-',
                $c['package'] ?? '-',
                $c['zone'] ?? '-',
                ($c['service_status'] ?? '') === 'isolir' ? 'Isolir' : 'Aktif',
                $r['score'],
                ChurnService::LEVELS[$r['level']] ?? $r['level'],
                (float) $r['mrr'],
                implode('; ', array_column($r['factors'] ?? [], 'teks')),
                implode(' ', $r['advice'] ?? []),
            ];
        }
        return $out;
    }

    public function styles(Worksheet $sheet)
    {
        $last = count($this->rows) + 1;
        $sheet->getStyle("B2:B{$last}")->getNumberFormat()->setFormatCode('@');
        $sheet->getStyle("J2:J{$last}")->getNumberFormat()->setFormatCode('#,##0');
        return [1 => ['font' => ['bold' => true]]];
    }

    public function columnWidths(): array
    {
        return ['A' => 5, 'B' => 16, 'C' => 28, 'D' => 16, 'E' => 20, 'F' => 16, 'G' => 12,
                'H' => 7, 'I' => 9, 'J' => 14, 'K' => 60, 'L' => 60];
    }
}
