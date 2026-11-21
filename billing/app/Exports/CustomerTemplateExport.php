<?php

namespace App\Exports;

use App\Models\MikrotikDevice;
use App\Models\OltDevice;
use App\Models\Package;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Zone;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Maatwebsite\Excel\Events\AfterSheet;

class CustomerTemplateExport implements WithMultipleSheets
{
    /**
     * @param bool $forResellerPortal True saat template di-download dari portal reseller.
     *                                Hilangkan sheet "Referensi Reseller" (tidak relevan)
     *                                + ubah catatan kolom reseller jadi auto-assign.
     */
    public function __construct(public bool $forResellerPortal = false) {}

    public function sheets(): array
    {
        $sheets = [
            new CustomerTemplateSheet($this->forResellerPortal),
            new ZoneReferenceSheet(),
            new RegionalReferenceSheet(),
            new PackageReferenceSheet(),
        ];

        if (!$this->forResellerPortal) {
            $sheets[] = new ResellerReferenceSheet();
        }

        $sheets[] = new SalesReferenceSheet();
        $sheets[] = new MikrotikReferenceSheet();
        $sheets[] = new OltReferenceSheet();
        $sheets[] = new InstructionSheet($this->forResellerPortal);

        return $sheets;
    }
}

// ── Sheet 1: Template ────────────────────────────────────────────────
class CustomerTemplateSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths, WithEvents
{
    public function __construct(public bool $forResellerPortal = false) {}

    public function title(): string { return 'Template Import'; }

    public function headings(): array
    {
        return [
            // ID (opsional — kosongkan untuk generate otomatis)
            'id_pelanggan',
            // Wajib
            'nama*', 'alamat*',
            // Identitas
            'nik',
            // Kontak
            'whatsapp', 'email',
            // Zona, Regional, Paket, Reseller, Sales, MikroTik
            'zona', 'regional', 'paket', 'reseller', 'sales', 'mikrotik',
            // Status & Tanggal
            'status', 'tanggal_bergabung', 'tanggal_tagihan',
            // Koneksi & Jaringan
            'tipe_koneksi', 'pppoe_username', 'pppoe_password', 'ip_address', 'mac_address',
            // OLT / GPON
            'olt_device', 'olt_port', 'olt_ont_id', 'olt_sn',
            // Modem & VLAN
            'modem_sn', 'vlan',
            // Lokasi GPS
            'latitude', 'longitude',
            // Lainnya
            'catatan',
        ];
    }

    public function array(): array
    {
        // Sampel nama sales (User dengan role Sales/Marketing — opsional)
        $sampleSales = User::whereHas('roles', fn($q) => $q->where('name', 'Sales/Marketing'))
            ->value('name') ?? '';

        return [
            // Contoh 1: PPPoE — pppoe_username diisi (atau auto-generate kalau kosong)
            [
                '',  // id_pelanggan kosong → auto-generate
                'Budi Santoso', 'Jl. Melati No. 10 RT 01',
                '3201234567890123',
                '08123456789', 'budi@email.com',
                Zone::value('name') ?? 'Zona A',
                \App\Models\Regional::value('name') ?? '',  // regional (opsional)
                Package::value('name') ?? 'Paket 10MB',
                '',
                $sampleSales,
                MikrotikDevice::value('name') ?? 'MikroTik Utama',
                'active', date('Y-m-d'), '1',
                'pppoe',                                      // tipe_koneksi
                '', '', '', '',                               // pppoe_username/password (auto), ip, mac
                '', '', '', '',                               // olt_device, olt_port, olt_ont_id, olt_sn
                '',                                           // modem_sn
                '',                                           // vlan
                '', '',                                       // latitude, longitude
                'Pelanggan PPPoE — username & password auto-generate',
            ],
            // Contoh 2: PPPoE — credential diisi manual
            [
                'PLG-002',
                'Siti Rahayu', 'Jl. Mawar No. 5 RT 03',
                '3201987654321098',
                '08987654321', 'siti@email.com',
                Zone::value('name') ?? 'Zona A',
                \App\Models\Regional::value('name') ?? '',  // regional (opsional)
                Package::value('name') ?? 'Paket 10MB',
                '',
                $sampleSales,
                MikrotikDevice::value('name') ?? 'MikroTik Utama',
                'active', date('Y-m-d'), '15',
                'pppoe',
                'siti.rahayu', 'pass123', '', '',
                '', '', '', '',
                '',                                           // modem_sn
                '100',                                        // vlan contoh
                '', '',
                '',
            ],
            // Contoh 3: Static IP — pakai ip_address, pppoe dikosongkan
            [
                'PLG-003',
                'Toni Wijaya', 'Jl. Anggrek No. 17',
                '3201111122223333',
                '08555111222', '',
                Zone::value('name') ?? 'Zona A',
                \App\Models\Regional::value('name') ?? '',  // regional (opsional)
                Package::value('name') ?? 'Paket 10MB',
                '',
                $sampleSales,
                MikrotikDevice::value('name') ?? 'MikroTik Utama',
                'active', date('Y-m-d'), '5',
                'static',                                      // tipe_koneksi static
                '', '',                                        // pppoe kosong
                '192.168.10.50',                               // ip_address WAJIB diisi
                '',                                            // mac (opsional)
                '', '', '', '',
                '',                                           // modem_sn
                '',                                           // vlan
                '', '',
                'Pelanggan IP Static — ping otomatis dari Mikrotik ke IP ini',
            ],
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 18,                              // id_pelanggan
            'B' => 25, 'C' => 35,                   // nama, alamat
            'D' => 20,                              // nik
            'E' => 18, 'F' => 25,                   // whatsapp, email
            'G' => 20, 'H' => 18, 'I' => 20, 'J' => 20, 'K' => 20, 'L' => 22, // zona, regional, paket, reseller, sales, mikrotik
            'M' => 18, 'N' => 22, 'O' => 20,       // status, tgl_bergabung, tgl_tagihan
            'P' => 14, 'Q' => 22, 'R' => 20, 'S' => 18, 'T' => 20, // tipe_koneksi, pppoe_username, pppoe_password, ip, mac
            'U' => 22, 'V' => 15, 'W' => 15, 'X' => 18, // olt_device, olt_port, olt_ont_id, olt_sn
            'Y' => 20,                              // modem_sn
            'Z' => 10,                              // vlan
            'AA' => 14, 'AB' => 14,                 // latitude, longitude
            'AC' => 30,                             // catatan
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ],
            2 => [
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EFF6FF']],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $lastCol = 'AC';

                // Warna header grup (29 kolom: A–AC)
                $groups = [
                    'A1:A1'   => '6366F1', // ID Pelanggan — indigo
                    'B1:C1'   => 'EF4444', // Wajib — merah
                    'D1:D1'   => 'BE185D', // NIK — pink
                    'E1:F1'   => '0891B2', // Kontak — biru muda
                    'G1:L1'   => '059669', // Zona/Regional/Paket/Reseller/Sales/MikroTik — hijau
                    'M1:O1'   => '7C3AED', // Status/Tanggal — ungu
                    'P1:T1'   => '2563EB', // Koneksi/Jaringan (tipe_koneksi, pppoe, ip, mac) — biru
                    'U1:X1'   => 'D97706', // OLT/GPON — amber
                    'Y1:Z1'   => '0F766E', // Modem & VLAN — teal
                    'AA1:AB1' => '64748B', // Lokasi GPS — abu
                    'AC1:AC1' => '374151', // Catatan — gelap
                ];
                foreach ($groups as $range => $color) {
                    $sheet->getStyle($range)->applyFromArray([
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $color]],
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    ]);
                }

                // Border header & baris contoh
                $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '93C5FD']]],
                ]);
                $sheet->getStyle("A2:{$lastCol}2")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E5E7EB']]],
                ]);

                // Freeze baris header
                $sheet->freezePane('A2');

                // Catatan di bawah
                $refSheetsText = $this->forResellerPortal
                    ? 'Lihat sheet "Referensi Zona", "Referensi Regional", "Referensi Paket", "Referensi Sales", "Referensi MikroTik", dan "Referensi OLT" untuk nama yang valid.'
                    : 'Lihat sheet "Referensi Zona", "Referensi Regional", "Referensi Paket", "Referensi Reseller", "Referensi Sales", "Referensi MikroTik", dan "Referensi OLT" untuk nama yang valid.';
                $notes = [
                    4 => ['text' => '* Kolom wajib diisi: nama, alamat', 'color' => 'EF4444'],
                    5 => ['text' => $refSheetsText, 'color' => '6B7280'],
                    6 => ['text' => 'status: active / inactive / off_sementara', 'color' => '6B7280'],
                    7 => ['text' => 'olt_port: contoh 1/2/5  |  olt_ont_id: nomor ONU di port, contoh 3  |  olt_sn: serial number ONU', 'color' => 'D97706'],
                    8 => ['text' => 'tanggal_bergabung: format YYYY-MM-DD  |  tanggal_tagihan: angka 1-28', 'color' => '6B7280'],
                ];
                if ($this->forResellerPortal) {
                    $notes[9] = ['text' => 'Kolom "reseller" diabaikan — pelanggan otomatis terkait ke akun reseller Anda.', 'color' => 'BE185D'];
                }
                foreach ($notes as $row => $note) {
                    $sheet->setCellValue("A{$row}", $note['text']);
                    $sheet->getStyle("A{$row}")->applyFromArray([
                        'font' => ['italic' => true, 'color' => ['rgb' => $note['color']], 'size' => 10],
                    ]);
                }
            },
        ];
    }
}

// ── Sheet 2: Referensi Zona ─────────────────────────────────────────
class ZoneReferenceSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Referensi Zona'; }
    public function headings(): array { return ['Nama Zona', 'Keterangan']; }

    public function array(): array
    {
        return Zone::orderBy('name')->get(['name', 'description'])->map(fn($z) => [
            $z->name, $z->description ?? '-',
        ])->toArray();
    }

    public function columnWidths(): array { return ['A' => 30, 'B' => 40]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '059669']]],
        ];
    }
}

// ── Sheet: Referensi Regional ───────────────────────────────────────
class RegionalReferenceSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths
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

// ── Sheet 3: Referensi Paket ────────────────────────────────────────
class PackageReferenceSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Referensi Paket'; }
    public function headings(): array { return ['Nama Paket', 'Harga', 'Download', 'Upload']; }

    public function array(): array
    {
        return Package::orderBy('name')->get(['name', 'price', 'speed_download', 'speed_upload'])->map(fn($p) => [
            $p->name,
            'Rp ' . number_format($p->price, 0, ',', '.'),
            $p->speed_download ? $p->speed_download . ' Mbps' : '-',
            $p->speed_upload   ? $p->speed_upload   . ' Mbps' : '-',
        ])->toArray();
    }

    public function columnWidths(): array { return ['A' => 25, 'B' => 20, 'C' => 20, 'D' => 20]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '7C3AED']]],
        ];
    }
}

// ── Sheet 4: Referensi Reseller ─────────────────────────────────────
class ResellerReferenceSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Referensi Reseller'; }
    public function headings(): array { return ['ID', 'Nama Reseller', 'Email']; }

    public function array(): array
    {
        if (!class_exists(\App\Models\Reseller::class)) return [];
        return \App\Models\Reseller::orderBy('name')->get(['id', 'name', 'email'])->map(fn($r) => [
            $r->id, $r->name, $r->email ?? '-',
        ])->toArray();
    }

    public function columnWidths(): array { return ['A' => 8, 'B' => 30, 'C' => 30]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'BE185D']]],
        ];
    }
}

// ── Sheet: Referensi Sales ──────────────────────────────────────────
class SalesReferenceSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Referensi Sales'; }
    public function headings(): array { return ['ID', 'Nama Sales', 'Email', 'Role']; }

    public function array(): array
    {
        // Ambil user dengan role yang mengandung 'sales' atau 'marketing' (case-insensitive).
        // Pengelolaan role bisa berbeda per instalasi, jadi pakai pattern bukan exact match.
        return User::whereHas('roles', function ($q) {
                $q->where('name', 'like', '%sales%')
                  ->orWhere('name', 'like', '%marketing%');
            })
            ->with('roles:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn($u) => [
                $u->id,
                $u->name,
                $u->email ?? '-',
                $u->roles->pluck('name')->implode(', ') ?: '-',
            ])->toArray();
    }

    public function columnWidths(): array { return ['A' => 8, 'B' => 25, 'C' => 28, 'D' => 25]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '047857']]],
        ];
    }
}

// ── Sheet 5: Referensi MikroTik ─────────────────────────────────────
class MikrotikReferenceSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Referensi MikroTik'; }
    public function headings(): array { return ['Nama MikroTik', 'Host / IP', 'Zona', 'Keterangan']; }

    public function array(): array
    {
        return MikrotikDevice::orderBy('name')
            ->with('zone')
            ->get(['id', 'name', 'host', 'zone_id', 'description'])
            ->map(fn($m) => [
                $m->name,
                $m->host ?? '-',
                $m->zone->name ?? '-',
                $m->description ?? '-',
            ])->toArray();
    }

    public function columnWidths(): array { return ['A' => 30, 'B' => 22, 'C' => 20, 'D' => 40]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '059669']]],
        ];
    }
}

// ── Sheet 6: Referensi OLT ──────────────────────────────────────────
class OltReferenceSheet implements FromArray, WithTitle, WithHeadings, WithStyles, WithColumnWidths
{
    public function title(): string { return 'Referensi OLT'; }
    public function headings(): array { return ['Nama OLT', 'Host / IP', 'Brand / Model', 'Zona', 'Keterangan']; }

    public function array(): array
    {
        return OltDevice::orderBy('name')
            ->with('zone')
            ->get(['id', 'name', 'host', 'brand', 'model', 'zone_id', 'description'])
            ->map(fn($o) => [
                $o->name,
                $o->host ?? '-',
                trim(($o->brand ?? '') . ' ' . ($o->model ?? '')) ?: '-',
                $o->zone->name ?? '-',
                $o->description ?? '-',
            ])->toArray();
    }

    public function columnWidths(): array { return ['A' => 30, 'B' => 22, 'C' => 25, 'D' => 20, 'E' => 40]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D97706']]],
        ];
    }
}

// ── Sheet 7: Petunjuk ───────────────────────────────────────────────
class InstructionSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function __construct(public bool $forResellerPortal = false) {}

    public function title(): string { return 'Petunjuk'; }

    public function array(): array
    {
        $resellerRule = $this->forResellerPortal
            ? '7. Kolom "reseller" DIABAIKAN di portal reseller — pelanggan otomatis terkait ke akun Anda.'
            : '7. Kolom "reseller" harus tepat sama dengan nama di sheet "Referensi Reseller" (opsional).';
        $resellerDesc = $this->forResellerPortal
            ? 'reseller          : (DIABAIKAN) — pelanggan otomatis ter-assign ke akun reseller Anda'
            : 'reseller          : Nama reseller pemilik pelanggan — lihat sheet "Referensi Reseller" (opsional)';

        return [
            ['PETUNJUK PENGGUNAAN TEMPLATE IMPORT PELANGGAN'],
            [''],
            ['ATURAN UMUM:'],
            ['1. Isi data pelanggan pada sheet "Template Import" mulai dari baris ke-2.'],
            ['2. Hapus semua baris contoh sebelum mengimport.'],
            ['3. Kolom bertanda * (bintang) wajib diisi — jika kosong, baris akan dilewati.'],
            ['4. Kolom "id_pelanggan" bersifat opsional: jika kosong, sistem generate otomatis; jika diisi, harus unik.'],
            ['5. Kolom "zona" harus tepat sama dengan nama di sheet "Referensi Zona".'],
            ['5b. Kolom "regional" opsional — jika diisi, harus tepat sama dengan nama di sheet "Referensi Regional"; jika tidak cocok, diabaikan (regional kosong).'],
            ['6. Kolom "paket" harus tepat sama dengan nama di sheet "Referensi Paket".'],
            [$resellerRule],
            ['8. Kolom "sales" opsional. Jika nama cocok dengan user di sheet "Referensi Sales", akan terhubung ke akun user; jika tidak cocok, nama tetap disimpan sebagai teks di kolom sales pelanggan.'],
            ['9. Kolom "mikrotik" harus tepat sama dengan nama di sheet "Referensi MikroTik" (opsional, tapi sangat dianjurkan).'],
            ['10. Kolom "olt_device" harus tepat sama dengan nama di sheet "Referensi OLT" (opsional).'],
            ['11. Pelanggan dengan nama + alamat yang sama sudah ada di sistem akan dilewati (skip).'],
            ['12. Kolom "tipe_koneksi" wajib diisi: pppoe (default) atau static. PPPoE pakai pppoe_username + password; Static pakai ip_address.'],
            ['13. Jika tipe_koneksi=pppoe dan pppoe_username dikosongkan, sistem auto-generate username & password.'],
            ['14. Jika tipe_koneksi=static, ip_address WAJIB diisi (cek ping akan dilakukan langsung dari Mikrotik ke IP ini).'],
            ['15. Format tanggal: YYYY-MM-DD (contoh: 2025-01-15). Jika kosong, diisi hari ini.'],
            [''],
            ['DESKRIPSI KOLOM (29 kolom):'],
            ['id_pelanggan      : ID unik pelanggan (opsional — kosongkan untuk auto-generate, maks 50 karakter)'],
            ['nama*             : Nama lengkap pelanggan (wajib)'],
            ['alamat*           : Alamat lengkap pelanggan (wajib)'],
            ['nik               : Nomor Induk Kependudukan / KTP (opsional, maks 30 karakter)'],
            ['whatsapp          : Nomor WhatsApp (contoh: 08123456789 atau 628123456789)'],
            ['email             : Alamat email pelanggan (opsional)'],
            ['zona              : Nama zona pelanggan — lihat sheet "Referensi Zona"'],
            ['regional          : Nama regional pelanggan (opsional) — lihat sheet "Referensi Regional"'],
            ['paket             : Nama paket internet — lihat sheet "Referensi Paket"'],
            [$resellerDesc],
            ['sales             : Nama sales pemilik pelanggan (opsional). Jika cocok dengan user di sheet "Referensi Sales", akan ter-link ke akun; jika tidak, disimpan sebagai teks bebas.'],
            ['mikrotik          : Nama perangkat MikroTik pelanggan — lihat sheet "Referensi MikroTik" (sangat dianjurkan)'],
            ['status            : Status pelanggan: active / inactive / off_sementara (default: active)'],
            ['tanggal_bergabung : Tanggal mulai berlangganan format YYYY-MM-DD (default: hari ini)'],
            ['tanggal_tagihan   : Tanggal penagihan bulanan, angka 1–28 (default: 1)'],
            ['tipe_koneksi      : pppoe / static. Default pppoe. PPPoE = pakai username+password; Static = pakai IP fix.'],
            ['pppoe_username    : Username PPPoE (auto-generate jika kosong & tipe_koneksi=pppoe)'],
            ['pppoe_password    : Password PPPoE (opsional, auto-generate jika kosong)'],
            ['ip_address        : IP address statis pelanggan. WAJIB jika tipe_koneksi=static (contoh: 192.168.1.100)'],
            ['mac_address       : MAC address perangkat pelanggan (opsional, contoh: AA:BB:CC:DD:EE:FF)'],
            ['olt_device        : Nama perangkat OLT/GPON — lihat sheet "Referensi OLT" (opsional)'],
            ['olt_port          : Port OLT/GPON, contoh: 0/1/1 atau 1/2/5 (opsional)'],
            ['olt_ont_id        : Nomor ID ONU di port OLT, contoh: 3 (opsional)'],
            ['olt_sn            : Serial number ONU/ONT, contoh: ZTEG12345678 (opsional)'],
            ['modem_sn          : Serial number modem/router pelanggan (opsional)'],
            ['vlan              : VLAN ID untuk konfigurasi MikroTik/OLT (opsional, angka 1-4094 — contoh: 100)'],
            ['latitude          : Koordinat GPS latitude (opsional, contoh: -6.200000)'],
            ['longitude         : Koordinat GPS longitude (opsional, contoh: 106.816666)'],
            ['catatan           : Catatan internal (opsional)'],
        ];
    }

    public function columnWidths(): array { return ['A' => 80]; }

    public function styles(Worksheet $sheet): array
    {
        return [
            1  => ['font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '1E40AF']]],
            3  => ['font' => ['bold' => true, 'color' => ['rgb' => '374151']]],
            16 => ['font' => ['bold' => true, 'color' => ['rgb' => '374151']]],
        ];
    }
}
