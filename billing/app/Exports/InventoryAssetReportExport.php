<?php

namespace App\Exports;

use App\Http\Controllers\InventoryController;
use App\Models\InventoryItem;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export Laporan Aset Barang (nilai stok modal & jual) sesuai filter aktif.
 * Menyertakan baris TOTAL di akhir.
 */
class InventoryAssetReportExport implements FromCollection, WithHeadings, WithTitle, WithStyles, WithColumnWidths
{
    private int $rowCount = 0;

    public function __construct(public array $filters = []) {}

    public function title(): string { return 'Laporan Aset Barang'; }

    public function headings(): array
    {
        return ['Kode', 'Nama Barang', 'Kategori', 'Stok', 'Satuan',
                'Harga Modal', 'Harga Jual', 'Nilai Modal', 'Nilai Jual'];
    }

    public function collection()
    {
        $items = InventoryController::assetReportQuery($this->filters)->orderBy('name')->get();

        $rows = $items->map(fn(InventoryItem $it) => [
            $it->code ?? '',
            $it->name . ($it->is_active ? '' : ' (nonaktif)'),
            $it->category?->name ?? 'Tanpa Kategori',
            (int) $it->stock_current,
            $it->unit ?? '',
            (float) $it->cost_price,
            (float) $it->sell_price,
            (float) ($it->stock_current * $it->cost_price),
            (float) ($it->stock_current * $it->sell_price),
        ]);

        // Baris TOTAL
        $rows->push([
            'TOTAL', '', '',
            (int) $items->sum('stock_current'),
            '', '', '',
            (float) $items->sum(fn($it) => $it->stock_current * $it->cost_price),
            (float) $items->sum(fn($it) => $it->stock_current * $it->sell_price),
        ]);

        $this->rowCount = $rows->count();
        return $rows;
    }

    public function columnWidths(): array
    {
        return ['A' => 14, 'B' => 32, 'C' => 20, 'D' => 8, 'E' => 10,
                'F' => 15, 'G' => 15, 'H' => 17, 'I' => 17];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow  = max(2, $sheet->getHighestRow());
        $totalRow = $lastRow; // baris terakhir = TOTAL

        $sheet->getStyle("A1:I{$lastRow}")->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
        // Format rupiah (kolom F–I)
        $sheet->getStyle("F2:I{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->freezePane('A2');

        // Baris TOTAL tebal + arsir
        $sheet->getStyle("A{$totalRow}:I{$totalRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
        ]);

        return [
            1 => [
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'wrapText' => true],
            ],
        ];
    }
}
