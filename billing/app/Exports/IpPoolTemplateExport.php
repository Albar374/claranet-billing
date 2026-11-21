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

class IpPoolTemplateExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            new IpPoolTemplateSheet(),
            new IpPoolInstructionSheet(),
        ];
    }
}

class IpPoolTemplateSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths, WithEvents
{
    public function title(): string { return 'Template IP Pool'; }

    public function headings(): array
    {
        return ['name*', 'ranges*', 'comment'];
    }

    public function array(): array
    {
        return [
            ['pool-pelanggan',  '192.168.10.1-192.168.10.254',  'Pool utama pelanggan'],
            ['pool-statik',     '10.10.1.1-10.10.1.100',        'Pool IP statik VIP'],
            ['pool-pppoe-vip',  '172.16.1.1-172.16.1.50',       'Pool khusus paket premium'],
        ];
    }

    public function columnWidths(): array
    {
        return ['A' => 25, 'B' => 45, 'C' => 40];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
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

                $lastRow = count($this->array()) + 1;

                $sheet->getStyle("A1:C{$lastRow}")->applyFromArray([
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                    ],
                ]);

                // Zebra stripe
                for ($r = 2; $r <= $lastRow; $r++) {
                    $color = $r % 2 === 0 ? 'F5F3FF' : 'FFFFFF';
                    $sheet->getStyle("A{$r}:C{$r}")->applyFromArray([
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color]],
                    ]);
                }

                // Kolom wajib (A, B) — header lebih gelap
                $sheet->getStyle('A1:B1')->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '5B21B6']],
                ]);

                $sheet->freezePane('A2');
                $sheet->setAutoFilter('A1:C1');

                // Komentar header
                $notes = [
                    'A1' => 'Nama IP Pool di MikroTik. Wajib unik. (wajib)',
                    'B1' => 'Rentang IP. Contoh: 192.168.1.1-192.168.1.254 atau 192.168.1.0/24. (wajib)',
                    'C1' => 'Keterangan pool. Opsional.',
                ];
                foreach ($notes as $cell => $note) {
                    $sheet->getComment($cell)->getText()->createTextRun($note);
                    $sheet->getComment($cell)->setWidth('220pt');
                    $sheet->getComment($cell)->setHeight('50pt');
                }
            },
        ];
    }
}

class IpPoolInstructionSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Petunjuk'; }

    public function array(): array
    {
        return [
            ['PETUNJUK IMPORT IP POOL'],
            [''],
            ['1. Isi data IP Pool pada sheet "Template IP Pool" mulai baris ke-2.'],
            ['2. Hapus baris contoh sebelum melakukan import.'],
            ['3. Kolom bertanda * (bintang) WAJIB diisi, kolom lain opsional.'],
            [''],
            ['KETERANGAN KOLOM:'],
            ['   name*    : Nama IP Pool di MikroTik. Harus unik.'],
            ['   ranges*  : Rentang IP pool. Format: start-end atau CIDR.'],
            ['              Contoh: 192.168.1.1-192.168.1.254'],
            ['              Contoh: 192.168.1.0/24'],
            ['              Untuk beberapa range, pisahkan dengan koma: 192.168.1.1-192.168.1.100,192.168.2.1-192.168.2.100'],
            ['   comment  : Keterangan/deskripsi IP Pool. Opsional.'],
            [''],
            ['CATATAN:'],
            ['• File harus berformat .xlsx, .xls, atau .csv (maks 10 MB).'],
            ['• Jika nama pool sudah ada di sistem, data akan DIPERBARUI.'],
            ['• IP Pool ISOLIR tidak bisa diubah via import dan akan otomatis dilewati.'],
            ['• Setelah import berhasil, pool otomatis disinkronkan ke MikroTik aktif.'],
        ];
    }

    public function columnWidths(): array { return ['A' => 90]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1  => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '5B21B6']]],
            7  => ['font' => ['bold' => true, 'color' => ['rgb' => '374151']]],
            15 => ['font' => ['bold' => true, 'color' => ['rgb' => '374151']]],
        ];
    }
}
