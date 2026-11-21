<?php

namespace App\Exports;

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
 * Export data barang gudang (admin global — reseller_id null) sesuai filter aktif.
 */
class InventoryItemExport implements FromCollection, WithHeadings, WithTitle, WithStyles, WithColumnWidths
{
    public function __construct(
        public ?string $search = null,
        public ?string $location = null,
    ) {}

    public function title(): string { return 'Data Barang'; }

    public function headings(): array
    {
        return ['Kode', 'Nama Barang', 'Kategori', 'Satuan', 'Harga Modal', 'Harga Jual',
                'Stok', 'Stok Minimum', 'Lokasi', 'SN', 'Status', 'Deskripsi'];
    }

    public function collection()
    {
        $q = InventoryItem::with('category:id,name')->whereNull('reseller_id');

        if ($this->search) {
            $q->where(function ($w) {
                $w->where('name', 'like', "%{$this->search}%")
                  ->orWhere('code', 'like', "%{$this->search}%")
                  ->orWhere('location', 'like', "%{$this->search}%");
            });
        }
        if ($this->location) {
            $q->where('location', $this->location);
        }

        return $q->orderBy('name')->get()->map(fn(InventoryItem $it) => [
            $it->code,
            $it->name,
            $it->category?->name ?? '',
            $it->unit,
            (float) $it->cost_price,
            (float) $it->sell_price,
            (int) $it->stock_current,
            (int) $it->stock_minimum,
            $it->location ?? '',
            $it->sn ?? '',
            $it->is_active ? 'Aktif' : 'Nonaktif',
            $it->description ?? '',
        ]);
    }

    public function columnWidths(): array
    {
        return ['A' => 14, 'B' => 30, 'C' => 18, 'D' => 10, 'E' => 14, 'F' => 14,
                'G' => 8, 'H' => 12, 'I' => 16, 'J' => 24, 'K' => 10, 'L' => 35];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = max(2, $sheet->getHighestRow());
        $sheet->getStyle("A1:L{$lastRow}")->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:L1');

        return [
            1 => [
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'wrapText' => true],
            ],
        ];
    }
}
