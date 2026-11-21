<?php

namespace App\Exports;

use App\Models\Package;
use App\Models\PppoeProfile;
use App\Models\Reseller;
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
 * Template import + data export untuk Paket Internet.
 *
 * Mode:
 *  - 'admin'     : paket global (reseller_id = null) — admin portal.
 *  - 'reseller'  : paket milik 1 reseller — dipakai reseller portal & admin kemitraan
 *                  saat reseller terpilih. Kolom reseller di-hide karena fixed.
 *  - 'kemitraan' : admin manage paket berbagai reseller — kolom reseller wajib diisi
 *                  dengan nama reseller dari sheet referensi.
 */
class PackageTemplateExport implements WithMultipleSheets
{
    public function __construct(
        public string $mode = 'admin',
        public ?int $resellerId = null,
    ) {}

    public function sheets(): array
    {
        $sheets = [
            new PackageTemplateSheet($this->mode, $this->resellerId),
            new PackageProfileReferenceSheet($this->mode, $this->resellerId),
        ];
        // Regional khusus paket ISP (admin global).
        if ($this->mode === 'admin') {
            $sheets[] = new PackageRegionalReferenceSheet();
        }
        if ($this->mode === 'kemitraan') {
            $sheets[] = new PackageResellerReferenceSheet();
        }
        $sheets[] = new PackageInstructionSheet($this->mode);
        return $sheets;
    }
}

class PackageTemplateSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths, WithEvents
{
    public function __construct(public string $mode, public ?int $resellerId) {}

    public function title(): string { return 'Template Paket'; }

    public function headings(): array
    {
        // 'kemitraan' butuh kolom reseller; mode lain tidak (auto-assigned).
        $base = ['name*', 'type*', 'price*', 'billing_cycle', 'speed_limit', 'mikrotik_profile', 'description', 'is_active'];
        if ($this->mode === 'kemitraan') {
            return array_merge(['reseller*'], $base);
        }
        // Regional khusus paket ISP (admin global) — ditambahkan di akhir.
        if ($this->mode === 'admin') {
            return array_merge($base, ['regional']);
        }
        return $base;
    }

    public function array(): array
    {
        // Mode 'admin' atau 'reseller': export data existing jika ada.
        // Mode 'kemitraan': baris contoh karena admin pilih reseller saat import.
        $packages = $this->loadExistingPackages();
        if ($packages->isNotEmpty()) {
            return $packages->map(fn($p) => $this->packageToRow($p))->toArray();
        }
        return $this->sampleRows();
    }

    private function loadExistingPackages()
    {
        $q = Package::query()->with('regional')->orderBy('price');
        if ($this->mode === 'admin')    return $q->whereNull('reseller_id')->get();
        if ($this->mode === 'reseller' && $this->resellerId) {
            return $q->where('reseller_id', $this->resellerId)->get();
        }
        return collect();
    }

    private function packageToRow(Package $p): array
    {
        $base = [
            $p->name,
            $p->type ?? 'pppoe',
            (float) $p->price,
            (int) ($p->billing_cycle ?: 1),
            $p->speed_limit ?? '',
            $p->mikrotik_profile ?? '',
            $p->description ?? '',
            $p->is_active ? 1 : 0,
        ];
        if ($this->mode === 'kemitraan') {
            return array_merge([$p->reseller?->name ?? ''], $base);
        }
        if ($this->mode === 'admin') {
            return array_merge($base, [$p->regional?->name ?? '']);
        }
        return $base;
    }

    private function sampleRows(): array
    {
        $samples = [
            ['Paket 10 Mbps', 'pppoe', 150000, 1, '10M/10M',  'paket-10mbps', 'Internet rumah unlimited 10 Mbps', 1],
            ['Paket 20 Mbps', 'pppoe', 250000, 1, '20M/20M',  'paket-20mbps', 'Internet rumah unlimited 20 Mbps', 1],
            ['Paket 50 Mbps', 'pppoe', 400000, 1, '50M/50M',  'paket-50mbps', 'Internet premium 50 Mbps',         1],
        ];
        if ($this->mode === 'kemitraan') {
            $sampleReseller = Reseller::value('name') ?? 'Nama Reseller';
            return array_map(fn($r) => array_merge([$sampleReseller], $r), $samples);
        }
        if ($this->mode === 'admin') {
            // Kolom regional contoh: kosong = berlaku semua regional (free/official).
            $sampleRegional = \App\Models\Regional::value('name') ?? '';
            return array_map(fn($r, $i) => array_merge($r, [$i === 0 ? $sampleRegional : '']), $samples, array_keys($samples));
        }
        return $samples;
    }

    public function columnWidths(): array
    {
        $w = ['A' => 22, 'B' => 12, 'C' => 14, 'D' => 14, 'E' => 16, 'F' => 22, 'G' => 35, 'H' => 11];
        if ($this->mode === 'kemitraan') {
            // Geser semua kolom satu langkah ke kanan, kolom A jadi reseller
            return ['A' => 22, 'B' => 22, 'C' => 12, 'D' => 14, 'E' => 14, 'F' => 16, 'G' => 22, 'H' => 35, 'I' => 11];
        }
        if ($this->mode === 'admin') {
            return $w + ['I' => 18]; // kolom regional
        }
        return $w;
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
                $lastCol = ($this->mode === 'kemitraan' || $this->mode === 'admin') ? 'I' : 'H';
                $sheet->getRowDimension(1)->setRowHeight(28);

                $lastRow = max(2, count($this->array()) + 1);
                $sheet->getStyle("A1:{$lastCol}{$lastRow}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
                ]);

                // Zebra row
                for ($r = 2; $r <= $lastRow; $r++) {
                    $color = $r % 2 === 0 ? 'EFF6FF' : 'FFFFFF';
                    $sheet->getStyle("A{$r}:{$lastCol}{$r}")->applyFromArray([
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color]],
                    ]);
                }

                // Kolom wajib lebih gelap
                $requiredRange = $this->mode === 'kemitraan' ? 'A1:D1' : 'A1:C1';
                $sheet->getStyle($requiredRange)->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1D4ED8']],
                ]);

                $sheet->freezePane('A2');
                $sheet->setAutoFilter("A1:{$lastCol}1");

                // Tooltip header
                $notes = $this->headerNotes();
                foreach ($notes as $cell => $note) {
                    $sheet->getComment($cell)->getText()->createTextRun($note);
                    $sheet->getComment($cell)->setWidth('260pt');
                    $sheet->getComment($cell)->setHeight('70pt');
                }
            },
        ];
    }

    private function headerNotes(): array
    {
        if ($this->mode === 'kemitraan') {
            return [
                'A1' => 'Nama reseller pemilik paket (wajib). Harus sama persis dengan nama di sheet "Referensi Reseller".',
                'B1' => 'Nama paket internet (wajib). Contoh: "Paket 10 Mbps Reseller".',
                'C1' => 'Tipe koneksi (wajib): pppoe / static / hotspot.',
                'D1' => 'Harga per siklus tagihan dalam Rupiah (wajib). Angka tanpa titik, contoh: 150000.',
                'E1' => 'Siklus tagihan dalam bulan (default 1 = bulanan).',
                'F1' => 'Limit kecepatan, format up/down. Contoh: 10M/10M.',
                'G1' => 'Nama profile MikroTik (sama dengan nama di /ppp profile).',
                'H1' => 'Deskripsi/keterangan paket.',
                'I1' => 'Status aktif: 1 = aktif, 0 = nonaktif. Default 1.',
            ];
        }
        $notes = [
            'A1' => 'Nama paket internet (wajib). Contoh: "Paket 10 Mbps".',
            'B1' => 'Tipe koneksi (wajib): pppoe / static / hotspot.',
            'C1' => 'Harga per siklus tagihan dalam Rupiah (wajib). Angka tanpa titik, contoh: 150000.',
            'D1' => 'Siklus tagihan dalam bulan (default 1 = bulanan).',
            'E1' => 'Limit kecepatan, format up/down. Contoh: 10M/10M.',
            'F1' => 'Nama profile MikroTik (sama dengan nama di /ppp profile).',
            'G1' => 'Deskripsi/keterangan paket.',
            'H1' => 'Status aktif: 1 = aktif, 0 = nonaktif. Default 1.',
        ];
        if ($this->mode === 'admin') {
            $notes['I1'] = 'Regional paket (opsional). Harus sama dengan nama di sheet "Referensi Regional". Kosongkan jika paket berlaku di semua regional (mis. free/official).';
        }
        return $notes;
    }
}

class PackageProfileReferenceSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths
{
    public function __construct(public string $mode, public ?int $resellerId) {}

    public function title(): string { return 'Referensi Profile MikroTik'; }
    public function headings(): array { return ['Nama Profile', 'Rate Up', 'Rate Down', 'Pemilik']; }

    public function array(): array
    {
        $q = PppoeProfile::where('is_active', true)->orderBy('name');
        if ($this->mode === 'admin')    $q->whereNull('reseller_id');
        if ($this->mode === 'reseller' && $this->resellerId) $q->where('reseller_id', $this->resellerId);
        // 'kemitraan' tampilkan semua

        return $q->with('reseller:id,name')->get()->map(fn($p) => [
            $p->name,
            $p->rate_limit_up ?? '-',
            $p->rate_limit_down ?? '-',
            $p->reseller?->name ?? 'Admin (global)',
        ])->toArray();
    }

    public function columnWidths(): array { return ['A' => 24, 'B' => 14, 'C' => 14, 'D' => 22]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '059669']]],
        ];
    }
}

class PackageRegionalReferenceSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Referensi Regional'; }
    public function headings(): array { return ['Nama Regional', 'Kode', 'Keterangan']; }

    public function array(): array
    {
        return \App\Models\Regional::orderBy('name')->get(['name', 'code', 'description'])->map(fn($r) => [
            $r->name, $r->code ?? '-', $r->description ?? '-',
        ])->toArray();
    }

    public function columnWidths(): array { return ['A' => 30, 'B' => 16, 'C' => 40]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']]],
        ];
    }
}

class PackageResellerReferenceSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Referensi Reseller'; }
    public function headings(): array { return ['ID', 'Nama Reseller', 'Status']; }

    public function array(): array
    {
        return Reseller::orderBy('name')->get(['id', 'name', 'is_active'])->map(fn($r) => [
            $r->id, $r->name, $r->is_active ? 'Aktif' : 'Nonaktif',
        ])->toArray();
    }

    public function columnWidths(): array { return ['A' => 8, 'B' => 30, 'C' => 12]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BE185D']]],
        ];
    }
}

class PackageInstructionSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function __construct(public string $mode) {}

    public function title(): string { return 'Petunjuk'; }

    public function array(): array
    {
        $rules = [
            ['PETUNJUK IMPORT PAKET INTERNET'],
            [''],
            ['ATURAN UMUM:'],
            ['1. Isi data paket pada sheet "Template Paket" mulai baris ke-2.'],
            ['2. Hapus semua baris contoh sebelum melakukan import.'],
            ['3. Kolom dengan tanda * (bintang) WAJIB diisi, kolom lain opsional.'],
            ['4. Jika nama paket sudah ada, baris akan di-skip (tidak overwrite) untuk mencegah penghapusan data tidak disengaja.'],
            ['5. Format file: .xlsx, .xls, atau .csv (maks 10 MB).'],
            [''],
            ['KETERANGAN KOLOM:'],
            ['   name*             : Nama paket. Harus unik per pemilik (admin global atau per reseller).'],
            ['   type*             : Tipe koneksi: pppoe / static / hotspot.'],
            ['   price*            : Harga per siklus (Rupiah). Angka tanpa titik, contoh: 150000.'],
            ['   billing_cycle     : Siklus tagihan dalam bulan. Default 1.'],
            ['   speed_limit       : Format up/down, contoh: 10M/10M, 50M/50M.'],
            ['   mikrotik_profile  : Nama profile MikroTik. Lihat sheet "Referensi Profile MikroTik".'],
            ['   description       : Deskripsi bebas.'],
            ['   is_active         : 1 = aktif, 0 = nonaktif. Default 1.'],
        ];
        if ($this->mode === 'kemitraan') {
            // Insert kolom reseller di urutan pertama
            array_splice($rules, 10, 0, [
                ['   reseller*         : Nama reseller pemilik paket. Lihat sheet "Referensi Reseller".'],
            ]);
        }
        if ($this->mode === 'admin') {
            // Tambahkan deskripsi kolom regional setelah is_active
            $rules[] = ['   regional          : (opsional) Nama regional paket. Lihat sheet "Referensi Regional". Kosongkan jika berlaku di semua regional (mis. free/official).'];
        }
        $rules = array_merge($rules, [
            [''],
            ['CATATAN:'],
            ['• Setelah import, paket langsung tampil di daftar dan bisa di-assign ke pelanggan.'],
            ['• Untuk update paket existing, gunakan halaman Edit Paket (import hanya untuk paket baru).'],
        ]);
        return $rules;
    }

    public function columnWidths(): array { return ['A' => 90]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1  => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '1D4ED8']]],
            3  => ['font' => ['bold' => true, 'color' => ['rgb' => '374151']]],
        ];
    }
}
