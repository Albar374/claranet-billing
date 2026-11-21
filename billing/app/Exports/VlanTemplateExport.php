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

class VlanTemplateExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            new VlanTemplateSheet(),
            new VlanInstructionSheet(),
        ];
    }
}

class VlanTemplateSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths, WithEvents
{
    public function title(): string { return 'Template VLAN'; }

    public function headings(): array
    {
        return ['vlan_id*', 'nama*', 'deskripsi', 'aktif'];
    }

    public function array(): array
    {
        return [
            [10,  'VLAN Manajemen', 'VLAN untuk manajemen perangkat',     'ya'],
            [100, 'VLAN Pelanggan', 'VLAN utama untuk koneksi pelanggan', 'ya'],
            [200, 'VLAN Hotspot',   'VLAN khusus layanan hotspot',        'ya'],
            [300, 'VLAN Cadangan',  'VLAN cadangan (belum digunakan)',    'tidak'],
        ];
    }

    public function columnWidths(): array
    {
        return ['A' => 12, 'B' => 25, 'C' => 40, 'D' => 12];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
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

                // Border seluruh data + zebra striping
                $rows = count((new self())->array()) + 1;
                $sheet->getStyle("A1:D{$rows}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
                ]);
                for ($r = 2; $r <= $rows; $r++) {
                    if ($r % 2 === 0) {
                        $sheet->getStyle("A{$r}:D{$r}")->applyFromArray([
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                        ]);
                    }
                }
                $sheet->freezePane('A2');
                $sheet->getStyle('A2:A' . $rows)->getNumberFormat()->setFormatCode('0');
            },
        ];
    }
}

class VlanInstructionSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Petunjuk'; }

    public function array(): array
    {
        return [
            ['PETUNJUK IMPORT VLAN'],
            [''],
            ['1. Isi data VLAN pada sheet "Template VLAN" mulai baris ke-2.'],
            ['2. Hapus baris contoh sebelum import.'],
            ['3. Kolom bertanda * (bintang) wajib diisi.'],
            ['4. Format kolom:'],
            ['   • vlan_id*  : angka VLAN ID (1-4094), wajib unik per reseller.'],
            ['   • nama*     : nama VLAN, wajib.'],
            ['   • deskripsi : keterangan VLAN, opsional.'],
            ['   • aktif     : ya / tidak (default: ya).'],
            [''],
            ['CATATAN:'],
            ['• File harus berformat .csv, .xlsx, atau .xls (maks 10 MB).'],
            ['• VLAN dengan vlan_id yang sudah ada akan dilewati (skip).'],
        ];
    }

    public function columnWidths(): array { return ['A' => 80]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1  => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '1E40AF']]],
            12 => ['font' => ['bold' => true, 'color' => ['rgb' => '374151']]],
        ];
    }
}
