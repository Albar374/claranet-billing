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

class RepairTypeTemplateExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            new RepairTypeTemplateSheet(),
            new RepairTypeInstructionSheet(),
        ];
    }
}

class RepairTypeTemplateSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths, WithEvents
{
    public function title(): string { return 'Template Jenis Perbaikan'; }

    public function headings(): array
    {
        return ['nama*', 'deskripsi', 'poin', 'ganti_perangkat', 'aktif'];
    }

    public function array(): array
    {
        return [
            ['Reset ONU',          'Reset ulang perangkat ONU/modem pelanggan',  5,  'tidak', 'ya'],
            ['Ganti Kabel Drop',   'Penggantian kabel fiber drop yang rusak',    10, 'tidak', 'ya'],
            ['Ganti ONU',          'Penggantian unit ONU/modem pelanggan',       20, 'ya',    'ya'],
            ['Konfigurasi Router', 'Konfigurasi ulang router pelanggan',         8,  'tidak', 'ya'],
            ['Perbaikan Splice',   'Penyambungan ulang kabel fiber di lapangan', 15, 'tidak', 'ya'],
            ['Ganti Kabel Feeder', 'Penggantian kabel utama jalur distribusi',   30, 'tidak', 'ya'],
        ];
    }

    public function columnWidths(): array
    {
        return ['A' => 25, 'B' => 45, 'C' => 10, 'D' => 18, 'E' => 10];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0EA5E9']],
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

                // Alignment: kolom poin center, ganti_perangkat & aktif center
                $sheet->getStyle("C2:C{$rows}")->applyFromArray([
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    'font'      => ['bold' => true, 'color' => ['rgb' => '0369A1']],
                ]);
                $sheet->getStyle("D2:E{$rows}")->applyFromArray([
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);

                // Zebra stripe baris genap
                for ($r = 2; $r <= $rows; $r++) {
                    if ($r % 2 === 0) {
                        $sheet->getStyle("A{$r}:E{$r}")->applyFromArray([
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F0F9FF']],
                        ]);
                    }
                }

                // Freeze header
                $sheet->freezePane('A2');
            },
        ];
    }
}

class RepairTypeInstructionSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Petunjuk'; }

    public function array(): array
    {
        return [
            ['PETUNJUK IMPORT JENIS PERBAIKAN'],
            [''],
            ['1. Isi data jenis perbaikan pada sheet "Template Jenis Perbaikan" mulai baris ke-2.'],
            ['2. Hapus baris contoh sebelum import jika tidak diperlukan.'],
            ['3. Kolom bertanda * (bintang) wajib diisi.'],
            ['4. Format kolom:'],
            ['   • nama*           : nama jenis perbaikan, wajib unik (mis. "Reset ONU", "Ganti ONU").'],
            ['   • deskripsi       : keterangan singkat aksi perbaikan (opsional).'],
            ['   • poin            : poin reward untuk teknisi saat tiket selesai (integer ≥ 0, default 0).'],
            ['                       Dipakai oleh sistem gamifikasi peringkat teknisi.'],
            ['   • ganti_perangkat : ya / tidak. Ya kalau jenis ini melibatkan penggantian perangkat'],
            ['                       (mis. ganti ONU, ganti modem). Sistem akan trigger flow ganti perangkat.'],
            ['   • aktif           : ya / tidak (default: ya). Tidak = jenis ini tidak muncul di pilihan teknisi.'],
            [''],
            ['CATATAN:'],
            ['• File harus berformat .xlsx, .xls, atau .csv (maks 10 MB).'],
            ['• Jenis perbaikan dengan nama yang sudah ada akan dilewati (skip), bukan di-overwrite.'],
            ['• Untuk update data yang sudah ada, edit langsung di menu Pengaturan → Jenis Perbaikan.'],
        ];
    }

    public function columnWidths(): array { return ['A' => 95]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1  => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '0369A1']]],
            15 => ['font' => ['bold' => true, 'color' => ['rgb' => '374151']]],
        ];
    }
}
