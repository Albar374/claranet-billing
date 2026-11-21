<?php

namespace App\Exports;

use App\Services\CompanyMerge;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export Laporan Pelanggan Baru (gabungan perusahaan A & B).
 * Baris = array dari ReportController::newActivationData().
 */
class NewActivationsExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithColumnWidths, WithColumnFormatting
{
    private int $no = 0;

    public function __construct(
        private Collection $rows,
        private string $periodLabel,
        private array $stats,
    ) {}

    public function collection(): Collection
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return ['No', 'Perusahaan', 'Nama', 'ID Pelanggan', 'Alamat', 'Teknisi',
                'Redaman Awal (dBm)', 'Redaman Teknisi (dBm)', 'Redaman Terakhir (dBm)',
                'Paket', 'Nominal Bulanan', 'Tanggal Aktif', 'Sales', 'Status'];
    }

    public function map($r): array
    {
        return [
            ++$this->no,
            CompanyMerge::companyLabel($r['company']),
            $r['name'],
            // ID ditulis ulang sbg teks di styles() — cegah Excel ubah jadi notasi ilmiah.
            (string) $r['customer_id'],
            $r['address'] ?: '-',
            $r['technicians'] ? implode(', ', $r['technicians']) : '-',
            $r['rx_initial'],
            $r['rx_tech'],
            $r['rx_last'],
            $r['package'] ?: '-',
            (float) $r['monthly'],
            $r['join_date']?->format('d/m/Y') ?? '-',
            $r['sales'] ?: '-',
            $r['status'],
        ];
    }

    public function columnFormats(): array
    {
        return [
            'D' => NumberFormat::FORMAT_TEXT,
            'G' => '0.00',
            'H' => '0.00',
            'I' => '0.00',
            'K' => '#,##0',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->insertNewRowBefore(1, 2);
        $sheet->setCellValue('A1', 'Laporan Pelanggan Baru — ' . $this->periodLabel);
        $sheet->setCellValue('A2', sprintf(
            'Total %d pelanggan (A: %d, B: %d) · free %d · berlangganan %d · masih aktif %d · nominal bulanan Rp %s · diexport %s',
            $this->stats['total'], $this->stats['a'], $this->stats['b'], $this->stats['free'], $this->stats['paid'], $this->stats['active'],
            number_format($this->stats['nominal'], 0, ',', '.'), now()->format('d M Y H:i')
        ));
        $sheet->mergeCells('A1:N1');
        $sheet->mergeCells('A2:N2');
        // ID pelanggan sebagai teks eksplisit (FORMAT_TEXT saja tak cukup utk nilai yg sudah ditulis).
        foreach ($this->rows->values() as $i => $r) {
            $sheet->setCellValueExplicit('D' . ($i + 4), (string) $r['customer_id'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }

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
        return ['A' => 6, 'B' => 18, 'C' => 28, 'D' => 15, 'E' => 40, 'F' => 24, 'G' => 12, 'H' => 13,
                'I' => 13, 'J' => 22, 'K' => 16, 'L' => 13, 'M' => 20, 'N' => 12];
    }
}
