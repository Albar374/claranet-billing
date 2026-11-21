<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\HrDepartmentImport;
use App\Imports\HrOfficeLocationImport;
use App\Imports\HrPositionImport;
use App\Imports\HrShiftImport;
use App\Imports\HrShiftPatternImport;
use App\Models\HrDepartment;
use App\Models\HrEmployee;
use App\Models\HrOfficeLocation;
use App\Models\HrPosition;
use App\Models\HrShift;
use App\Models\HrShiftPattern;

/**
 * SDM / Absensi — data master organisasi & absensi: departemen, jabatan, lokasi kantor,
 * shift kerja, dan pola shift mingguan karyawan. Kolom export = kolom template
 * (bisa diedit lalu diimport ulang; data yang cocok diperbarui, tidak dobel).
 */
class Sdm
{
    private const DEPT_COLS     = ['nama', 'kode'];
    private const POSITION_COLS = ['nama', 'departemen', 'level'];
    private const LOCATION_COLS = ['nama', 'kode_cabang', 'latitude', 'longitude', 'radius_meter', 'alamat', 'aktif'];
    private const SHIFT_COLS    = ['nama', 'tipe', 'jam_masuk', 'jam_pulang', 'toleransi_terlambat', 'toleransi_pulang_cepat', 'hari_kerja', 'aktif'];

    public static function types(): array
    {
        $patternCols = array_merge(['kode_karyawan', 'nama_karyawan'], array_values(HrShiftPatternImport::DAY_COLUMNS));

        return [
            'hr-departemen' => [
                'group' => 'sdm', 'label' => 'Departemen', 'title' => 'Import Departemen',
                'desc'  => 'Daftar departemen/divisi karyawan.',
                'icon'  => 'fa-sitemap', 'color' => 'blue',
                'cols'  => 'nama*, kode',
                'import'   => HrDepartmentImport::class,
                'template' => fn () => new TemplateExport('Departemen', self::DEPT_COLS,
                    [['Teknik', 'TEK'], ['Keuangan', 'FIN'], ['Customer Service', '']],
                    [
                        '• nama (wajib): nama departemen/divisi, maks. 191 karakter.',
                        '• kode (opsional): kode unik departemen, maks. 30 karakter.',
                        '• Duplikat: dicocokkan lewat KODE bila diisi, selain itu lewat NAMA (tanpa beda huruf besar/kecil).',
                        '  Data yang cocok DIPERBARUI (nama/kode), bukan ditambah. Kode kosong tidak menghapus kode lama.',
                        '• Kode yang sudah dipakai departemen lain → baris dilewati. Baris yang sama persis dengan data lama dihitung dilewati.',
                    ]),
                'export'   => fn () => new RowsExport('Departemen', self::DEPT_COLS,
                    HrDepartment::query()->orderBy('name')->get()->map(fn ($d) => [$d->name, $d->code])),
                'count'    => fn () => HrDepartment::query()->count(),
            ],

            'hr-jabatan' => [
                'group' => 'sdm', 'label' => 'Jabatan', 'title' => 'Import Jabatan',
                'desc'  => 'Jabatan/posisi per departemen beserta level.',
                'icon'  => 'fa-id-badge', 'color' => 'indigo',
                'cols'  => 'nama*, departemen, level',
                'import'   => HrPositionImport::class,
                'template' => fn () => new TemplateExport('Jabatan', self::POSITION_COLS,
                    [['Manager Teknik', 'Teknik', 5], ['Teknisi Lapangan', 'Teknik', 1], ['Direktur', '', 10]],
                    [
                        '• nama (wajib): nama jabatan, maks. 191 karakter.',
                        '• departemen (opsional): NAMA atau KODE departemen yang sudah ada (lihat sheet "Departemen"). Kosong = tanpa departemen.',
                        '  Departemen yang tidak ditemukan → baris dilewati. Import Departemen terlebih dahulu.',
                        '• level (opsional): angka bulat 1–10 (makin tinggi makin senior), default 1.',
                        '• Duplikat: jabatan dengan nama + departemen yang sama (tanpa beda huruf besar/kecil) → level DIPERBARUI, tidak ditambah.',
                    ],
                    ['Departemen' => array_merge([['nama', 'kode']],
                        HrDepartment::query()->orderBy('name')->get()->map(fn ($d) => [$d->name, $d->code])->all())]),
                'export'   => fn () => new RowsExport('Jabatan', self::POSITION_COLS,
                    HrPosition::query()->with('department')->orderBy('department_id')->orderByDesc('level')->orderBy('name')->get()
                        ->map(fn ($p) => [$p->name, $p->department?->name, (int) $p->level])),
                'count'    => fn () => HrPosition::query()->count(),
            ],

            'hr-lokasi-kantor' => [
                'group' => 'sdm', 'label' => 'Lokasi Kantor', 'title' => 'Import Lokasi Kantor',
                'desc'  => 'Titik lokasi absensi (koordinat & radius).',
                'icon'  => 'fa-location-dot', 'color' => 'teal',
                'cols'  => 'nama*, kode_cabang*, latitude*, longitude*, radius_meter, alamat, aktif',
                'import'   => HrOfficeLocationImport::class,
                'template' => fn () => new TemplateExport('Lokasi Kantor', self::LOCATION_COLS,
                    [['Kantor Pusat', 'PUSAT', '-6.2087634', '106.8455990', 100, 'Jl. Merdeka No. 1, Jakarta', 'ya']],
                    [
                        '• nama (wajib untuk lokasi baru): nama lokasi, maks. 191 karakter.',
                        '• kode_cabang (wajib): kode unik lokasi, maks. 50 karakter — dipakai untuk mencocokkan data.',
                        '• latitude & longitude (wajib untuk lokasi baru): koordinat desimal dengan titik, mis. -6.2087634 dan 106.8455990',
                        '  (salin dari Google Maps). Agar tidak diubah Excel, ketik sebagai teks / format sel Text.',
                        '• radius_meter (opsional): jarak maksimal absen dari titik, 10–100000 meter, default 100.',
                        '• alamat (opsional), aktif: ya/tidak (default ya).',
                        '• Duplikat: kode_cabang yang sudah ada (tanpa beda huruf besar/kecil) → DIPERBARUI dengan kolom yang diisi;',
                        '  kolom kosong tidak mengubah data lama.',
                    ]),
                'export'   => fn () => new RowsExport('Lokasi Kantor', self::LOCATION_COLS,
                    HrOfficeLocation::query()->orderBy('name')->get()->map(fn ($l) => [
                        $l->name, $l->branch_code,
                        $l->latitude !== null ? (string) $l->latitude : '',
                        $l->longitude !== null ? (string) $l->longitude : '',
                        (int) $l->radius_meters, $l->address, (bool) $l->is_active,
                    ])),
                'count'    => fn () => HrOfficeLocation::query()->count(),
            ],

            'hr-shift' => [
                'group' => 'sdm', 'label' => 'Shift', 'title' => 'Import Shift Kerja',
                'desc'  => 'Jam kerja, toleransi, dan hari kerja tiap shift.',
                'icon'  => 'fa-clock', 'color' => 'amber',
                'cols'  => 'nama*, tipe, jam_masuk*, jam_pulang*, toleransi_terlambat, toleransi_pulang_cepat, hari_kerja, aktif',
                'import'   => HrShiftImport::class,
                'template' => fn () => new TemplateExport('Shift Kerja', self::SHIFT_COLS,
                    [
                        ['Pagi', 'MORNING', '08:00', '17:00', 10, 15, 'Sen, Sel, Rab, Kam, Jum, Sab', 'ya'],
                        ['Malam', 'NIGHT', '22:00', '06:00', 10, 15, 'Senin-Jumat', 'ya'],
                    ],
                    [
                        '• nama (wajib): nama shift, maks. 100 karakter — dipakai untuk mencocokkan data.',
                        '• tipe (opsional): MORNING/Pagi, NIGHT/Malam, FLEX/Fleksibel (default MORNING). Lihat sheet "Tipe".',
                        '• jam_masuk & jam_pulang (wajib untuk shift baru): format HH:MM, mis. 08:00. Jam pulang lebih kecil dari',
                        '  jam masuk = shift melewati tengah malam (mis. 22:00 → 06:00).',
                        '• toleransi_terlambat & toleransi_pulang_cepat (opsional): menit 0–600, default 10 dan 15.',
                        '• hari_kerja (opsional): "Sen, Sel, Rab", "1,2,3" (1 = Senin … 7 = Minggu), rentang "Senin-Jumat" / "1-5",',
                        '  atau "setiap hari". Default untuk shift baru: Senin–Sabtu.',
                        '• aktif (opsional): ya/tidak, default ya.',
                        '• Duplikat: nama shift yang sudah ada (tanpa beda huruf besar/kecil) → DIPERBARUI dengan kolom yang diisi;',
                        '  kolom kosong tidak mengubah data lama.',
                    ],
                    ['Tipe' => array_merge([['tipe', 'keterangan']],
                        collect(HrShift::TYPES)->map(fn ($label, $code) => [$code, $label])->values()->all())]),
                'export'   => fn () => new RowsExport('Shift Kerja', self::SHIFT_COLS,
                    HrShift::query()->orderBy('start_time')->orderBy('name')->get()->map(fn ($s) => [
                        $s->name, $s->type, $s->start_time, $s->end_time,
                        (int) $s->grace_period_minutes, (int) $s->early_leave_tolerance_minutes,
                        self::daysLabel($s->working_days), (bool) $s->is_active,
                    ])),
                'count'    => fn () => HrShift::query()->count(),
            ],

            'hr-pola-shift' => [
                'group' => 'sdm', 'label' => 'Pola Shift', 'title' => 'Import Pola Shift Mingguan',
                'desc'  => 'Jadwal shift tetap per karyawan (Senin–Minggu), berlaku sampai diubah.',
                'icon'  => 'fa-calendar-week', 'color' => 'purple',
                'cols'  => 'kode_karyawan*, nama_karyawan, senin … minggu (nama shift / Libur)',
                'import'   => HrShiftPatternImport::class,
                'template' => fn () => new TemplateExport('Pola Shift', $patternCols,
                    [['EMP001', 'Budi Santoso', 'Pagi', 'Pagi', 'Pagi', 'Pagi', 'Pagi', 'Pagi', 'Libur']],
                    [
                        '• kode_karyawan (wajib): kode karyawan yang sudah ada (lihat sheet "Karyawan"). Bila kosong, nama_karyawan',
                        '  dipakai (hanya jika namanya unik). nama_karyawan selain itu hanya keterangan.',
                        '• senin … minggu: NAMA shift yang sudah ada (lihat sheet "Shift", tanpa beda huruf besar/kecil),',
                        '  atau "Libur" / "-" / kosong = libur pada hari itu.',
                        '• Pola berlaku setiap minggu sampai diubah lagi (sama seperti menyimpan pola di menu Jadwal Shift).',
                        '  Shift default karyawan ikut diset ke shift yang paling sering dipakai di polanya.',
                        '• Duplikat: pola karyawan yang sudah ada DIPERBARUI. Baris yang ke-7 harinya kosong dilewati',
                        '  (pola lama tidak dihapus). Nama shift tidak dikenal → seluruh baris dilewati.',
                        '• Bila ada dua shift dengan nama sama, yang dipakai shift yang dibuat lebih dulu — beri nama shift yang berbeda.',
                    ],
                    [
                        'Shift' => array_merge([['nama', 'tipe', 'jam_masuk', 'jam_pulang', 'aktif']],
                            HrShift::query()->orderBy('start_time')->orderBy('name')->get()
                                ->map(fn ($s) => [$s->name, $s->type, $s->start_time, $s->end_time, (bool) $s->is_active])->all()),
                        'Karyawan' => array_merge([['kode_karyawan', 'nama_karyawan']],
                            HrEmployee::query()->where('is_active', true)->orderBy('full_name')->get(['employee_code', 'full_name'])
                                ->map(fn ($e) => [$e->employee_code, $e->full_name])->all()),
                    ]),
                'export'   => fn () => new RowsExport('Pola Shift', $patternCols, self::patternRows()),
                'count'    => fn () => HrShiftPattern::query()->distinct()->count('employee_id'),
            ],
        ];
    }

    /** [1,2,3] → "Sen, Sel, Rab" (dibaca balik oleh HrShiftImport::parseDays). */
    private static function daysLabel(?array $days): string
    {
        return collect($days ?? [])->map(fn ($d) => (int) $d)->sort()->unique()
            ->map(fn ($d) => HrShift::DAYS[$d] ?? null)->filter()->implode(', ');
    }

    /** Satu baris per karyawan yang punya pola: kode, nama, Senin..Minggu (nama shift / Libur). */
    private static function patternRows(): array
    {
        $shiftNames = HrShift::query()->pluck('name', 'id');
        $patterns   = HrShiftPattern::query()->get()->groupBy('employee_id');
        if ($patterns->isEmpty()) {
            return [];
        }

        return HrEmployee::query()->whereIn('id', $patterns->keys())->orderBy('full_name')->get()
            ->map(function ($e) use ($patterns, $shiftNames) {
                $byDay = $patterns[$e->id]->keyBy('weekday');
                $row   = [$e->employee_code, $e->full_name];
                foreach (array_keys(HrShiftPatternImport::DAY_COLUMNS) as $wd) {
                    $p     = $byDay->get($wd);
                    $row[] = !$p ? '' : ($p->shift_id ? ($shiftNames[$p->shift_id] ?? '') : 'Libur');
                }
                return $row;
            })->all();
    }
}
