<?php

namespace App\Exports;

use App\Models\InventoryCategory;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Template import barang gudang: sheet template (kolom + contoh) + referensi kategori
 * dan petunjuk pengisian.
 */
class InventoryItemTemplateExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            new InventoryItemTemplateSheet(),
            new InventoryItemCategoryReferenceSheet(),
            new InventoryItemInstructionSheet(),
        ];
    }
}

class InventoryItemTemplateSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths, WithEvents
{
    public function title(): string { return 'Template Barang'; }

    public function headings(): array
    {
        return ['kode', 'nama*', 'kategori', 'unit', 'harga_modal', 'harga_jual',
                'stok', 'stok_minimum', 'lokasi', 'sn', 'deskripsi', 'aktif'];
    }

    public function array(): array
    {
        return [
            ['', 'ONT ZTE F609', 'ONT', 'pcs', 250000, 350000, 5, 2, 'Gudang Pusat', 'ZTEGD001,ZTEGD002', 'Modem GPON ONT', 1],
            ['', 'Kabel Dropcore 1 Core', 'Kabel', 'meter', 1500, 2500, 1000, 100, 'Gudang Pusat', '', 'Kabel fiber drop', 1],
            ['', 'Konektor SC/UPC', 'Aksesoris', 'pcs', 2000, 3500, 200, 50, 'Gudang Pusat', '', '', 1],
        ];
    }

    public function columnWidths(): array
    {
        return ['A' => 14, 'B' => 30, 'C' => 16, 'D' => 10, 'E' => 14, 'F' => 14,
                'G' => 8, 'H' => 13, 'I' => 16, 'J' => 26, 'K' => 30, 'L' => 8];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'wrapText' => true],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet   = $event->sheet->getDelegate();
                $lastRow = max(2, count($this->array()) + 1);
                $sheet->getRowDimension(1)->setRowHeight(26);

                $sheet->getStyle("A1:L{$lastRow}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
                ]);
                for ($r = 2; $r <= $lastRow; $r++) {
                    $color = $r % 2 === 0 ? 'EFF6FF' : 'FFFFFF';
                    $sheet->getStyle("A{$r}:L{$r}")->applyFromArray([
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color]],
                    ]);
                }
                // Kolom wajib (nama) lebih gelap
                $sheet->getStyle('B1')->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1D4ED8']],
                ]);

                $sheet->freezePane('A2');
                $sheet->setAutoFilter('A1:L1');

                $notes = [
                    'A1' => 'Kode barang (opsional). Kosongkan untuk otomatis (B######). Jika diisi & sudah ada, baris dilewati.',
                    'B1' => 'Nama barang (WAJIB).',
                    'C1' => 'Nama kategori. Jika belum ada, kategori dibuat otomatis. Lihat sheet "Referensi Kategori". Kosong = tanpa kategori.',
                    'D1' => 'Satuan (pcs, meter, roll, dll). Default: pcs.',
                    'E1' => 'Harga modal (Rupiah). Angka tanpa titik. Default 0.',
                    'F1' => 'Harga jual (Rupiah). Angka tanpa titik. Default 0.',
                    'G1' => 'Stok awal. Default 0. Jika > 0 dicatat sebagai transaksi "Stok awal".',
                    'H1' => 'Batas minimum stok untuk peringatan stok menipis. Default 0.',
                    'I1' => 'Lokasi/gudang penyimpanan (teks bebas).',
                    'J1' => 'Serial Number (khusus ONT). Banyak SN dipisah koma. Jumlah SN sebaiknya = stok.',
                    'K1' => 'Deskripsi/keterangan (opsional).',
                    'L1' => 'Status: 1 = aktif, 0 = nonaktif. Default 1.',
                ];
                foreach ($notes as $cell => $note) {
                    $sheet->getComment($cell)->getText()->createTextRun($note);
                    $sheet->getComment($cell)->setWidth('260pt');
                    $sheet->getComment($cell)->setHeight('60pt');
                }
            },
        ];
    }
}

class InventoryItemCategoryReferenceSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Referensi Kategori'; }
    public function headings(): array { return ['Nama Kategori', 'Keterangan', 'Status']; }

    public function array(): array
    {
        return InventoryCategory::whereNull('reseller_id')->orderBy('name')->get()
            ->map(fn($c) => [$c->name, $c->description ?? '-', $c->is_active ? 'Aktif' : 'Nonaktif'])
            ->toArray();
    }

    public function columnWidths(): array { return ['A' => 24, 'B' => 40, 'C' => 12]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '059669']]],
        ];
    }
}

class InventoryItemInstructionSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Petunjuk'; }

    public function array(): array
    {
        return [
            ['PETUNJUK IMPORT DATA BARANG'],
            [''],
            ['ATURAN UMUM:'],
            ['1. Isi data pada sheet "Template Barang" mulai baris ke-2.'],
            ['2. Hapus semua baris contoh sebelum melakukan import.'],
            ['3. Kolom dengan tanda * (bintang) WAJIB diisi; kolom lain opsional.'],
            ['4. Jika "kode" diisi dan sudah ada, baris dilewati (skip) agar data lama tidak tertimpa.'],
            ['5. Kosongkan "kode" agar dibuat otomatis (format B######).'],
            ['6. Format file: .xlsx, .xls, atau .csv (maks 10 MB).'],
            [''],
            ['KETERANGAN KOLOM:'],
            ['   kode          : (opsional) Kode barang unik. Kosong = otomatis.'],
            ['   nama*         : Nama barang. WAJIB.'],
            ['   kategori      : Nama kategori. Jika belum ada akan dibuat otomatis. Lihat sheet "Referensi Kategori".'],
            ['   unit          : Satuan (pcs, meter, roll...). Default pcs.'],
            ['   harga_modal   : Harga beli (Rupiah). Angka tanpa titik.'],
            ['   harga_jual    : Harga jual (Rupiah). Angka tanpa titik.'],
            ['   stok          : Stok awal. Jika > 0 dicatat sebagai transaksi "Stok awal".'],
            ['   stok_minimum  : Batas peringatan stok menipis.'],
            ['   lokasi        : Lokasi/gudang penyimpanan (teks bebas).'],
            ['   sn            : (khusus ONT) Serial Number, banyak SN dipisah koma.'],
            ['   deskripsi     : Keterangan bebas.'],
            ['   aktif         : 1 = aktif, 0 = nonaktif. Default 1.'],
            [''],
            ['CATATAN:'],
            ['• Import hanya menambah barang baru. Untuk mengubah barang lama gunakan halaman Edit.'],
            ['• Untuk export data barang saat ini, gunakan tombol "Export" di halaman Stok Barang.'],
        ];
    }

    public function columnWidths(): array { return ['A' => 95]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '1D4ED8']]],
            3 => ['font' => ['bold' => true, 'color' => ['rgb' => '374151']]],
        ];
    }
}
