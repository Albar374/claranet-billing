<?php

namespace App\Exports;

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
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AddonTemplateExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            new AddonTemplateSheet(),
            new AddonInstructionSheet(),
        ];
    }
}

class AddonTemplateSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths, WithEvents
{
    public function title(): string { return 'Template Addon'; }

    public function headings(): array
    {
        return ['nama*', 'deskripsi', 'harga', 'urutan', 'aktif'];
    }

    public function array(): array
    {
        return [
            ['Extra IP Publik',  'Penambahan 1 IP publik statis',       50000,  1, 'ya'],
            ['Static IP',        'IP statis dedicated untuk pelanggan', 100000, 2, 'ya'],
            ['Extra Kecepatan',  'Upgrade kecepatan +10 Mbps sementara', 30000,  3, 'ya'],
            ['TV Kabel',         'Bundling layanan TV kabel',           75000,  4, 'tidak'],
            ['WiFi Mesh Tambahan','Sewa access point WiFi tambahan',    45000,  5, 'ya'],
        ];
    }

    public function columnWidths(): array
    {
        return ['A' => 28, 'B' => 45, 'C' => 16, 'D' => 10, 'E' => 10];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '7C3AED']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->getRowDimension(1)->setRowHeight(28);

                $data = (new self())->array();
                $rows = count($data) + 1;

                // Border seluruh tabel
                $sheet->getStyle("A1:E{$rows}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
                ]);

                // Kolom Harga: format rupiah (tanpa simbol, dengan separator ribuan)
                $sheet->getStyle("C2:C{$rows}")->getNumberFormat()
                    ->setFormatCode('#,##0');
                $sheet->getStyle("C2:C{$rows}")->applyFromArray([
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                    'font'      => ['bold' => true, 'color' => ['rgb' => '7C2D12']],
                ]);

                // Kolom Urutan & Aktif center
                $sheet->getStyle("D2:E{$rows}")->applyFromArray([
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);

                // Zebra stripe baris genap
                for ($r = 2; $r <= $rows; $r++) {
                    if ($r % 2 === 0) {
                        $sheet->getStyle("A{$r}:E{$r}")->applyFromArray([
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FAF5FF']],
                        ]);
                        // Override Harga supaya bold-nya tetap kelihatan setelah zebra
                        $sheet->getStyle("C{$r}")->applyFromArray([
                            'font' => ['bold' => true, 'color' => ['rgb' => '7C2D12']],
                        ]);
                    }
                }

                // Freeze header
                $sheet->freezePane('A2');
            },
        ];
    }
}

class AddonInstructionSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Petunjuk'; }

    public function array(): array
    {
        return [
            ['PETUNJUK IMPORT ADDON'],
            [''],
            ['1. Isi data addon pada sheet "Template Addon" mulai baris ke-2.'],
            ['2. Hapus baris contoh sebelum import jika tidak diperlukan.'],
            ['3. Kolom bertanda * (bintang) wajib diisi.'],
            ['4. Format kolom:'],
            ['   • nama*      : nama addon, wajib unik (mis. "Static IP", "TV Kabel").'],
            ['   • deskripsi  : keterangan singkat addon (opsional).'],
            ['   • harga      : harga per bulan dalam Rupiah, isi angka saja tanpa "Rp" atau titik/koma.'],
            ['                  Contoh: 50000 (untuk Rp 50.000).'],
            ['   • urutan     : urutan tampil di dropdown pelanggan (integer, default 0). Angka kecil dulu.'],
            ['   • aktif      : ya / tidak (default: ya). Tidak = addon tidak muncul di pilihan pelanggan.'],
            [''],
            ['CATATAN:'],
            ['• File harus berformat .xlsx, .xls, atau .csv (maks 10 MB).'],
            ['• Addon dengan nama yang sudah ada akan dilewati (skip), bukan di-overwrite.'],
            ['• Untuk update addon yang sudah ada, edit langsung di menu Pengaturan → Addon.'],
            ['• Addon yang aktif akan muncul sebagai opsi tambahan saat membuat / edit pelanggan.'],
        ];
    }

    public function columnWidths(): array { return ['A' => 95]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1  => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '6D28D9']]],
            15 => ['font' => ['bold' => true, 'color' => ['rgb' => '374151']]],
        ];
    }
}
