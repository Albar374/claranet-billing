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

class ComplaintTypeTemplateExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            new ComplaintTypeTemplateSheet(),
            new ComplaintTypeInstructionSheet(),
        ];
    }
}

class ComplaintTypeTemplateSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths, WithEvents
{
    public function title(): string { return 'Template Jenis Gangguan'; }

    public function headings(): array
    {
        return ['nama*', 'deskripsi', 'warna', 'aktif', 'tampil_di_app'];
    }

    public function array(): array
    {
        return [
            ['Jaringan Down',    'Koneksi internet terputus total',        '#ef4444', 'ya', 'ya'],
            ['Lambat',           'Kecepatan internet di bawah normal',     '#f59e0b', 'ya', 'ya'],
            ['Intermiten',       'Koneksi putus-sambung tidak stabil',     '#8b5cf6', 'ya', 'ya'],
            ['Tidak Bisa Login', 'PPPoE gagal login ke router',            '#3b82f6', 'ya', 'ya'],
            ['ONU Offline',      'Perangkat ONU tidak terdeteksi di OLT', '#ec4899', 'ya', 'ya'],
            ['Gangguan Lain',    'Masalah lain yang tidak terkategori',    '#6b7280', 'ya', 'tidak'],
        ];
    }

    public function columnWidths(): array
    {
        return ['A' => 25, 'B' => 45, 'C' => 12, 'D' => 10, 'E' => 16];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DC2626']],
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
                $sheet->getStyle("A1:E{$rows}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
                ]);
                // Render kolom warna dengan background sesuai hex
                for ($r = 2; $r <= $rows; $r++) {
                    $color = ltrim((string) ($data[$r - 2][2] ?? ''), '#');
                    if (preg_match('/^[0-9a-fA-F]{6}$/', $color)) {
                        $sheet->getStyle("C{$r}")->applyFromArray([
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => strtoupper($color)]],
                            'font' => ['color' => ['rgb' => 'FFFFFF'], 'bold' => true],
                            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                        ]);
                    }
                    if ($r % 2 === 0) {
                        $sheet->getStyle("A{$r}:B{$r}")->applyFromArray([
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF2F2']],
                        ]);
                        $sheet->getStyle("D{$r}:E{$r}")->applyFromArray([
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF2F2']],
                        ]);
                    }
                }
                $sheet->freezePane('A2');
            },
        ];
    }
}

class ComplaintTypeInstructionSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Petunjuk'; }

    public function array(): array
    {
        return [
            ['PETUNJUK IMPORT JENIS GANGGUAN'],
            [''],
            ['1. Isi data jenis gangguan pada sheet "Template Jenis Gangguan" mulai baris ke-2.'],
            ['2. Hapus baris contoh sebelum import.'],
            ['3. Kolom bertanda * (bintang) wajib diisi.'],
            ['4. Format kolom:'],
            ['   • nama*          : nama kategori gangguan, wajib unik.'],
            ['   • deskripsi      : keterangan, opsional.'],
            ['   • warna          : kode hex (contoh: #ef4444). Default #6b7280 jika kosong/invalid.'],
            ['   • aktif          : ya / tidak (default: ya).'],
            ['   • tampil_di_app  : ya / tidak. Jika ya, jenis ini muncul di app pelanggan saat lapor gangguan.'],
            [''],
            ['CATATAN:'],
            ['• File harus berformat .csv, .xlsx, atau .xls (maks 10 MB).'],
            ['• Jenis gangguan dengan nama yang sudah ada akan dilewati (skip).'],
        ];
    }

    public function columnWidths(): array { return ['A' => 90]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1  => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'B91C1C']]],
            13 => ['font' => ['bold' => true, 'color' => ['rgb' => '374151']]],
        ];
    }
}
