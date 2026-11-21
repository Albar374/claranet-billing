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

class PppoeProfileTemplateExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            new PppoeProfileTemplateSheet(),
            new PppoeProfileInstructionSheet(),
        ];
    }
}

class PppoeProfileTemplateSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths, WithEvents
{
    public function title(): string { return 'Template Profile PPPoE'; }

    public function headings(): array
    {
        return [
            'name*', 'rate_limit_up*', 'rate_limit_down*',
            'burst_limit_up', 'burst_limit_down',
            'burst_threshold_up', 'burst_threshold_down',
            'burst_time',
            'priority',
            'limit_at_up', 'limit_at_down',
            'local_address', 'remote_address',
            'session_timeout', 'idle_timeout',
            'description',
        ];
    }

    public function array(): array
    {
        return [
            // Contoh 1: hanya max limit
            ['paket-10mbps', '10M', '10M', '', '', '', '', '', '8', '', '', '', 'pool-pelanggan', '', '', 'Paket 10 Mbps'],
            // Contoh 2: dengan burst
            ['paket-20mbps', '20M', '20M', '40M', '40M', '15M', '15M', '10s', '8', '', '', '', 'pool-pelanggan', '', '', 'Paket 20 Mbps + Burst'],
            // Contoh 3: dengan burst dan limit-at
            ['paket-50mbps', '50M', '50M', '100M', '100M', '40M', '40M', '10s', '4', '10M', '10M', '', 'pool-pelanggan', '', '', 'Paket 50 Mbps Premium'],
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 20, // name
            'B' => 16, // rate_limit_up
            'C' => 16, // rate_limit_down
            'D' => 16, // burst_limit_up
            'E' => 16, // burst_limit_down
            'F' => 20, // burst_threshold_up
            'G' => 20, // burst_threshold_down
            'H' => 13, // burst_time
            'I' => 11, // priority
            'J' => 13, // limit_at_up
            'K' => 14, // limit_at_down
            'L' => 18, // local_address
            'M' => 18, // remote_address
            'N' => 17, // session_timeout
            'O' => 15, // idle_timeout
            'P' => 35, // description
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->getRowDimension(1)->setRowHeight(32);

                $lastRow = count($this->array()) + 1;

                // Border seluruh tabel
                $sheet->getStyle("A1:P{$lastRow}")->applyFromArray([
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                    ],
                ]);

                // Zebra stripe baris data
                for ($r = 2; $r <= $lastRow; $r++) {
                    $color = $r % 2 === 0 ? 'EFF6FF' : 'FFFFFF';
                    $sheet->getStyle("A{$r}:P{$r}")->applyFromArray([
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color]],
                    ]);
                }

                // Kolom wajib (A, B, C) — beri warna header lebih gelap
                $sheet->getStyle('A1:C1')->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1D4ED8']],
                ]);

                // Freeze header
                $sheet->freezePane('A2');

                // Alignment angka di tengah
                $sheet->getStyle('B2:O' . $lastRow)->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle('I2:I' . $lastRow)->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);

                // Auto-filter
                $sheet->setAutoFilter("A1:P1");

                // Komentar/tooltip di header
                $notes = [
                    'A1' => 'Nama profile di MikroTik. Wajib unik. (wajib)',
                    'B1' => 'Kecepatan upload maksimal, misal: 10M, 512k. (wajib)',
                    'C1' => 'Kecepatan download maksimal, misal: 10M, 512k. (wajib)',
                    'D1' => 'Burst upload (kecepatan ledakan sementara), misal: 20M. Opsional.',
                    'E1' => 'Burst download, misal: 20M. Opsional.',
                    'F1' => 'Threshold upload saat burst aktif, misal: 8M. Opsional.',
                    'G1' => 'Threshold download saat burst aktif, misal: 8M. Opsional.',
                    'H1' => 'Durasi burst, misal: 10s. Opsional.',
                    'I1' => 'Prioritas antrian 1-8 (1=tertinggi, 8=terendah/default). Opsional.',
                    'J1' => 'Minimum upload terjamin (limit-at), misal: 5M. Opsional.',
                    'K1' => 'Minimum download terjamin (limit-at), misal: 5M. Opsional.',
                    'L1' => 'IP lokal PPPoE server. Opsional.',
                    'M1' => 'Nama IP Pool untuk remote address. Opsional.',
                    'N1' => 'Timeout sesi, misal: 1d (1 hari). Opsional.',
                    'O1' => 'Timeout idle, misal: 5m (5 menit). Opsional.',
                    'P1' => 'Keterangan/deskripsi profile. Opsional.',
                ];
                foreach ($notes as $cell => $note) {
                    $sheet->getComment($cell)->getText()->createTextRun($note);
                    $sheet->getComment($cell)->setWidth('250pt');
                    $sheet->getComment($cell)->setHeight('60pt');
                }
            },
        ];
    }
}

class PppoeProfileInstructionSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Petunjuk'; }

    public function array(): array
    {
        return [
            ['PETUNJUK IMPORT PROFILE PPPOE'],
            [''],
            ['1. Isi data profile pada sheet "Template Profile PPPoE" mulai baris ke-2.'],
            ['2. Hapus baris contoh sebelum melakukan import.'],
            ['3. Kolom bertanda * (bintang) WAJIB diisi, kolom lain opsional.'],
            [''],
            ['KETERANGAN KOLOM:'],
            ['   name*              : Nama profile di MikroTik — harus sama persis dengan profile MikroTik.'],
            ['   rate_limit_up*     : Kecepatan upload max, misal: 10M, 5M, 512k.'],
            ['   rate_limit_down*   : Kecepatan download max, misal: 10M, 5M, 512k.'],
            ['   burst_limit_up     : Kecepatan upload burst (ledakan), misal: 20M. Kosongkan jika tidak pakai.'],
            ['   burst_limit_down   : Kecepatan download burst. Kosongkan jika tidak pakai.'],
            ['   burst_threshold_up : Threshold upload saat burst aktif, misal: 8M.'],
            ['   burst_threshold_down: Threshold download saat burst aktif.'],
            ['   burst_time         : Durasi burst, misal: 10s, 30s.'],
            ['   priority           : Prioritas 1-8 (1=tertinggi, 8=terendah). Default: 8.'],
            ['   limit_at_up        : Kecepatan upload minimum terjamin, misal: 2M.'],
            ['   limit_at_down      : Kecepatan download minimum terjamin.'],
            ['   local_address      : IP lokal PPPoE server (opsional).'],
            ['   remote_address     : Nama IP Pool untuk remote address pelanggan.'],
            ['   session_timeout    : Timeout sesi, misal: 1d, 8h (kosong = tidak batas).'],
            ['   idle_timeout       : Timeout idle koneksi, misal: 5m, 1h.'],
            ['   description        : Keterangan bebas.'],
            [''],
            ['CATATAN:'],
            ['• File harus berformat .xlsx, .xls, atau .csv (maks 10 MB).'],
            ['• Jika nama profile sudah ada di sistem, data akan DIPERBARUI.'],
            ['• Profile ISOLIR tidak bisa diubah via import dan akan otomatis dilewati.'],
            ['• Setelah import berhasil, data otomatis disinkronkan ke MikroTik aktif.'],
        ];
    }

    public function columnWidths(): array { return ['A' => 90]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1  => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '1D4ED8']]],
            7  => ['font' => ['bold' => true, 'color' => ['rgb' => '374151']]],
            25 => ['font' => ['bold' => true, 'color' => ['rgb' => '374151']]],
        ];
    }
}
