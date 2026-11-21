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
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ZoneTemplateExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            new ZoneTemplateSheet(),
            new ZoneInstructionSheet(),
        ];
    }
}

class ZoneTemplateSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths, WithEvents
{
    public function title(): string { return 'Template Zona'; }

    public function headings(): array
    {
        return ['nama*', 'deskripsi', 'aktif'];
    }

    public function array(): array
    {
        return [
            ['Zona Utara',    'Wilayah bagian utara kota',   'ya'],
            ['Zona Selatan',  'Wilayah bagian selatan kota', 'ya'],
            ['Zona Timur',    'Wilayah bagian timur kota',   'ya'],
            ['Zona Barat',    'Wilayah bagian barat kota',   'ya'],
            ['Zona Pinggiran','Area perluasan luar kota',    'tidak'],
        ];
    }

    public function columnWidths(): array
    {
        return ['A' => 25, 'B' => 50, 'C' => 12];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '059669']],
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

                $rows = count((new self())->array()) + 1;
                $sheet->getStyle("A1:C{$rows}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
                ]);
                for ($r = 2; $r <= $rows; $r++) {
                    if ($r % 2 === 0) {
                        $sheet->getStyle("A{$r}:C{$r}")->applyFromArray([
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F0FDF4']],
                        ]);
                    }
                }
                $sheet->freezePane('A2');
            },
        ];
    }
}

class ZoneInstructionSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Petunjuk'; }

    public function array(): array
    {
        return [
            ['PETUNJUK IMPORT ZONA'],
            [''],
            ['1. Isi data zona pada sheet "Template Zona" mulai baris ke-2.'],
            ['2. Hapus baris contoh sebelum import.'],
            ['3. Kolom bertanda * (bintang) wajib diisi.'],
            ['4. Format kolom:'],
            ['   • nama*     : nama zona/area coverage, wajib unik.'],
            ['   • deskripsi : keterangan zona (cakupan wilayah, dll), opsional.'],
            ['   • aktif     : ya / tidak (default: ya).'],
            [''],
            ['CATATAN:'],
            ['• File harus berformat .csv, .xlsx, atau .xls (maks 10 MB).'],
            ['• Zona dengan nama yang sudah ada akan dilewati (skip).'],
        ];
    }

    public function columnWidths(): array { return ['A' => 80]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1  => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '047857']]],
            11 => ['font' => ['bold' => true, 'color' => ['rgb' => '374151']]],
        ];
    }
}
