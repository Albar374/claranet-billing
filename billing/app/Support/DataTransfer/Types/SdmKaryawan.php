<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Http\Controllers\Api\StaffApiController;
use App\Imports\HrEmployeeImport;
use App\Imports\HrLeaveBalanceImport;
use App\Imports\HrSalaryComponentImport;
use App\Imports\HrSalaryProfileImport;
use App\Models\HrDepartment;
use App\Models\HrEmployee;
use App\Models\HrLeaveBalance;
use App\Models\HrOfficeLocation;
use App\Models\HrPosition;
use App\Models\HrSalaryComponent;
use App\Models\HrSalaryProfile;
use App\Models\HrShift;
use App\Models\User;

/**
 * SDM / Payroll — data per karyawan: profil karyawan, komponen gaji tetap, profil gaji, saldo cuti.
 * Kolom export = kolom template (bisa diedit lalu diimport ulang; data yang cocok diperbarui, tidak dobel).
 * Data gaji sensitif: export hanya untuk user dengan akses menu Gaji Karyawan, import butuh akses edit-nya.
 */
class SdmKaryawan
{
    private const EMPLOYEE_COLS = [
        'kode_karyawan', 'email_user', 'nama', 'telepon', 'jabatan', 'departemen', 'jabatan_master', 'shift',
        'lokasi_kantor', 'atasan', 'kelompok', 'koordinator', 'status_kerja', 'tanggal_bergabung', 'akhir_kontrak',
        'jatah_cuti', 'nik', 'npwp', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin', 'alamat', 'status_perkawinan',
        'kontak_darurat', 'nama_bank', 'nomor_rekening', 'nama_pemilik_rekening', 'aktif',
    ];

    private const COMPONENT_COLS = ['kode_karyawan', 'nama_karyawan', 'nama_komponen', 'jenis', 'nominal', 'aktif'];

    private const PROFILE_COLS = [
        'kode_karyawan', 'nama_karyawan', 'tipe_gaji', 'gaji_pokok', 'upah_harian', 'tunjangan_tetap',
        'transport_per_hari', 'makan_per_hari', 'lembur_per_jam', 'potongan_telat_per_kejadian',
        'potongan_telat_per_menit', 'mode_potongan_absen', 'potongan_absen_per_hari', 'metode_pajak', 'persen_pajak',
        'pajak_ditanggung_perusahaan', 'status_ptkp', 'mode_bpjs', 'persen_bpjs', 'bpjs_kesehatan', 'bpjs_jht',
        'bpjs_jp', 'bpjs_jkk_jkm', 'tarif_jkk', 'dasar_upah_bpjs', 'aktif', 'catatan',
    ];

    private const LEAVE_COLS = ['kode_karyawan', 'nama_karyawan', 'tahun', 'jatah', 'sisa_tahun_lalu', 'penyesuaian', 'catatan'];

    private const SALARY_MENU = 'absensi.salaries.index';

    public static function types(): array
    {
        return [
            'hr-karyawan' => [
                'group' => 'sdm', 'label' => 'Karyawan', 'title' => 'Import Data Karyawan',
                'desc'  => 'Profil karyawan: kode, departemen, jabatan, shift, lokasi, data pribadi & rekening. Akun user harus sudah ada.',
                'icon'  => 'fa-users', 'color' => 'purple',
                'cols'  => 'kode_karyawan / email_user*, departemen, jabatan_master, shift, lokasi_kantor, status_kerja, nik, …',
                'import'   => HrEmployeeImport::class,
                'template' => fn () => new TemplateExport('Data Karyawan', self::EMPLOYEE_COLS,
                    [[
                        'EMP001', 'budi@contoh.com', 'Budi Santoso', '081234567890', 'Teknisi Senior', 'Teknik', 'Teknisi Lapangan',
                        'Pagi', 'PUSAT', '', '', '', 'TETAP', '2024-01-15', '', 12, '3201010101900001', '', 'Bandung',
                        '1990-01-01', 'L', 'Jl. Contoh No. 1', 'K', 'Siti (istri) 081298765432', 'BCA', '1234567890', 'Budi Santoso', 'ya',
                    ]],
                    [
                        '• Karyawan = akun user billing. Import TIDAK membuat akun user baru — buat akunnya dulu di menu Pengguna.',
                        '• Pencocokan: kode_karyawan → email_user → nik → nama (tanpa beda huruf besar/kecil).',
                        '  Cocok → DIPERBARUI hanya kolom yang terisi; sel kosong tidak mengubah data lama.',
                        '  Tidak cocok → profil karyawan dibuat untuk akun di email_user (wajib, isi email ATAU username akun).',
                        '• nama hanya untuk pencocokan — nama karyawan selalu mengikuti nama akun user.',
                        '• kode_karyawan: unik, maks. 50 karakter. Kode yang sudah dipakai karyawan lain → baris dilewati.',
                        '• jabatan: teks jabatan bebas. jabatan_master: nama jabatan dari master Jabatan (sheet "Jabatan").',
                        '• departemen (nama/kode), shift (nama), lokasi_kantor (nama/kode cabang): harus sudah ada — lihat sheet referensi.',
                        '• atasan: kode karyawan (atau nama) atasan langsung. kelompok: kelompok persetujuan (kosong = role user).',
                        '• koordinator: KETUA / WAKIL / tidak. status_kerja: TETAP / KONTRAK / FREELANCE / MAGANG.',
                        '• Tanggal (tanggal_bergabung, akhir_kontrak, tanggal_lahir): format YYYY-MM-DD. jatah_cuti: 0–365 hari/tahun.',
                        '• jenis_kelamin: L / P. status_perkawinan: TK (belum kawin) / K (kawin) / CH (cerai hidup) / CM (cerai mati).',
                        '• nik, npwp, telepon, nomor_rekening: ketik sebagai teks (format sel Text) agar angka tidak dibulatkan Excel.',
                        '• aktif: ya/tidak (tidak = dibebaskan dari absensi). Data karyawan tidak pernah dihapus lewat import.',
                    ],
                    self::employeeRefSheets()),
                'export'   => fn () => new RowsExport('Data Karyawan', self::EMPLOYEE_COLS,
                    HrEmployee::query()->with(['user', 'department', 'position', 'shift', 'officeLocation', 'manager'])
                        ->orderBy('full_name')->get()->map(fn (HrEmployee $e) => [
                            $e->employee_code, $e->user?->email ?: $e->user?->username, $e->full_name, $e->phone, $e->title,
                            $e->department?->name, $e->position?->name, $e->shift?->name, $e->officeLocation?->name,
                            $e->manager?->employee_code ?: $e->manager?->full_name, $e->hr_group, $e->coordinator_level,
                            $e->employment_status, $e->joined_at, $e->contract_end_date, (int) $e->leave_balance,
                            $e->nik, $e->npwp, $e->birth_place, $e->birth_date, $e->gender, $e->address, $e->marital_status,
                            $e->emergency_contact, $e->bank_name, $e->bank_account_number, $e->bank_account_holder, (bool) $e->is_active,
                        ])),
                'count'    => fn () => HrEmployee::query()->count(),
            ],

            'hr-komponen-gaji' => [
                'group' => 'sdm', 'label' => 'Komponen Gaji', 'title' => 'Import Komponen Gaji',
                'desc'  => 'Tunjangan / potongan tetap bulanan per karyawan.',
                'icon'  => 'fa-list-check', 'color' => 'emerald',
                'cols'  => 'kode_karyawan / nama_karyawan*, nama_komponen*, jenis*, nominal*, aktif',
                'import'   => HrSalaryComponentImport::class,
                'template' => fn () => new TemplateExport('Komponen Gaji', self::COMPONENT_COLS,
                    [
                        ['EMP001', 'Budi Santoso', 'Tunjangan Jabatan', 'tunjangan', 500000, 'ya'],
                        ['EMP001', 'Budi Santoso', 'Iuran Koperasi', 'potongan', 50000, 'ya'],
                    ],
                    [
                        '• kode_karyawan (kode karyawan atau NIK) / nama_karyawan: karyawan dicocokkan lewat kode/NIK, lalu nama.',
                        '• nama_komponen (wajib): maks. 100 karakter. jenis (wajib): tunjangan / potongan.',
                        '• nominal (wajib): angka rupiah per bulan, mis. 500000 atau 500.000. aktif: ya/tidak (default ya).',
                        '• Duplikat: karyawan + nama_komponen sama (tanpa beda huruf besar/kecil) → jenis/nominal/aktif DIPERBARUI.',
                        '• Komponen yang tidak ada di file TIDAK dihapus. Slip gaji DRAFT dihitung ulang otomatis.',
                        '• Butuh akses edit menu Gaji Karyawan.',
                    ],
                    ['Karyawan' => self::employeeRef()]),
                'export'   => function () {
                    self::authorizeSalary();
                    return new RowsExport('Komponen Gaji', self::COMPONENT_COLS,
                        HrSalaryComponent::query()->with('employee')->get()
                            ->sortBy(fn ($c) => mb_strtolower((string) $c->employee?->full_name) . '|' . $c->type . '|' . mb_strtolower($c->name))
                            ->map(fn (HrSalaryComponent $c) => [
                                $c->employee?->employee_code ?: $c->employee?->nik, $c->employee?->full_name, $c->name,
                                $c->type === 'DEDUCTION' ? 'potongan' : 'tunjangan', (float) $c->amount, (bool) $c->is_active,
                            ])->values());
                },
                'count'    => fn () => HrSalaryComponent::query()->count(),
            ],

            'hr-profil-gaji' => [
                'group' => 'sdm', 'label' => 'Profil Gaji', 'title' => 'Import Profil Gaji Karyawan',
                'desc'  => 'Gaji pokok/upah harian, tunjangan, lembur, potongan, PPh 21 & BPJS per karyawan.',
                'icon'  => 'fa-money-bill-wave', 'color' => 'green',
                'cols'  => 'kode_karyawan / nama_karyawan*, tipe_gaji, gaji_pokok, upah_harian, …, metode_pajak, status_ptkp, mode_bpjs',
                'import'   => HrSalaryProfileImport::class,
                'template' => fn () => new TemplateExport('Profil Gaji', self::PROFILE_COLS,
                    [[
                        'EMP001', 'Budi Santoso', 'bulanan', 5000000, 0, 500000, 20000, 25000, 30000, 25000, 0,
                        'prorata', 0, 'TER', 0, 'tidak', 'K/1', 'OFFICIAL', 0, 'ya', 'ya', 'ya', 'ya', 0.24, '', 'ya', '',
                    ]],
                    [
                        '• kode_karyawan (kode karyawan atau NIK) / nama_karyawan: karyawan dicocokkan lewat kode/NIK, lalu nama.',
                        '• Satu profil per karyawan. Sudah ada → DIPERBARUI hanya kolom yang terisi (sel kosong = nilai lama).',
                        '  Belum ada → dibuat; sel kosong memakai default (nominal 0, prorata, PPh persen, BPJS persen, PTKP TK/0, aktif).',
                        '• tipe_gaji: bulanan (gaji_pokok wajib > 0) / harian (upah_harian wajib > 0).',
                        '• Nominal rupiah (gaji_pokok … potongan_absen_per_hari, dasar_upah_bpjs): angka ≥ 0, mis. 5000000 atau 5.000.000.',
                        '• mode_potongan_absen: prorata (prorata gaji pokok) / tetap (potongan_absen_per_hari per hari tidak hadir).',
                        '• metode_pajak: NONE (tidak dipotong) / PERCENT (persen_pajak % bruto) / TER (PPh 21 TER PP 58/2023).',
                        '• status_ptkp: ' . implode(', ', HrSalaryProfile::PTKP_STATUSES) . '. pajak_ditanggung_perusahaan: ya/tidak.',
                        '• mode_bpjs: NONE / PERCENT (persen_bpjs % gaji pokok) / OFFICIAL (tarif resmi; pilih program bpjs_kesehatan,',
                        '  bpjs_jht, bpjs_jp, bpjs_jkk_jkm = ya/tidak, minimal satu ya). tarif_jkk: 0,24–1,74 (%).',
                        '• dasar_upah_bpjs: kosong/0 = gaji pokok + tunjangan tetap. aktif: ya/tidak. catatan: maks. 255 karakter.',
                        '• Perubahan gaji tercatat di riwayat karyawan; slip gaji DRAFT dihitung ulang otomatis.',
                        '• Butuh akses edit menu Gaji Karyawan.',
                    ],
                    ['Karyawan' => self::employeeRef()]),
                'export'   => function () {
                    self::authorizeSalary();
                    return new RowsExport('Profil Gaji', self::PROFILE_COLS,
                        HrSalaryProfile::query()->with('employee')->get()
                            ->sortBy(fn ($p) => mb_strtolower((string) $p->employee?->full_name))
                            ->map(fn (HrSalaryProfile $p) => [
                                $p->employee?->employee_code ?: $p->employee?->nik, $p->employee?->full_name,
                                $p->salary_type === 'DAILY' ? 'harian' : 'bulanan',
                                (float) $p->base_salary, (float) $p->daily_rate, (float) $p->fixed_allowance,
                                (float) $p->transport_per_day, (float) $p->meal_per_day, (float) $p->overtime_rate_per_hour,
                                (float) $p->late_deduction_per_occurrence, (float) $p->late_deduction_per_minute,
                                $p->absent_deduction_mode === 'FIXED' ? 'tetap' : 'prorata', (float) $p->absent_deduction_amount,
                                $p->tax_method, (float) $p->tax_percent, (bool) $p->tax_borne_by_company, $p->ptkp_status,
                                $p->bpjs_mode, (float) $p->bpjs_percent, (bool) $p->bpjs_kesehatan, (bool) $p->bpjs_jht,
                                (bool) $p->bpjs_jp, (bool) $p->bpjs_jkk_jkm, (float) $p->jkk_rate,
                                $p->bpjs_wage_base !== null ? (float) $p->bpjs_wage_base : '', (bool) $p->is_active, $p->notes,
                            ])->values());
                },
                'count'    => fn () => HrSalaryProfile::query()->count(),
            ],

            'hr-saldo-cuti' => [
                'group' => 'sdm', 'label' => 'Saldo Cuti', 'title' => 'Import Saldo Cuti',
                'desc'  => 'Jatah cuti tahunan, sisa tahun lalu & penyesuaian per karyawan per tahun.',
                'icon'  => 'fa-umbrella-beach', 'color' => 'cyan',
                'cols'  => 'kode_karyawan / nama_karyawan*, tahun*, jatah*, sisa_tahun_lalu, penyesuaian, catatan',
                'import'   => HrLeaveBalanceImport::class,
                'template' => fn () => new TemplateExport('Saldo Cuti', self::LEAVE_COLS,
                    [['EMP001', 'Budi Santoso', (int) now()->year, 12, 3, 0, '']],
                    [
                        '• kode_karyawan (kode karyawan atau NIK) / nama_karyawan: karyawan dicocokkan lewat kode/NIK, lalu nama.',
                        '• tahun (wajib): 2000–2100. jatah (wajib): jatah cuti tahun itu, 0–365 hari.',
                        '• sisa_tahun_lalu: 0–365 hari. penyesuaian: -365 s/d 365 hari (boleh negatif). catatan: maks. 255 karakter.',
                        '• Duplikat: karyawan + tahun sama → DIPERBARUI (seperti form Saldo Cuti). Sel sisa_tahun_lalu/penyesuaian/catatan',
                        '  kosong = nilai lama dipertahankan (0 untuk data baru). Cuti terpakai dihitung otomatis dari izin cuti yang disetujui.',
                    ],
                    ['Karyawan' => self::employeeRef()]),
                'export'   => fn () => new RowsExport('Saldo Cuti', self::LEAVE_COLS,
                    HrLeaveBalance::query()->with('employee')->get()
                        ->sortBy(fn ($b) => sprintf('%04d', 9999 - (int) $b->year) . '|' . mb_strtolower((string) $b->employee?->full_name))
                        ->map(fn (HrLeaveBalance $b) => [
                            $b->employee?->employee_code ?: $b->employee?->nik, $b->employee?->full_name, (int) $b->year,
                            (int) $b->quota, (int) $b->carried_over, (int) $b->adjustment, $b->notes,
                        ])->values()),
                'count'    => fn () => HrLeaveBalance::query()->count(),
            ],
        ];
    }

    /** Export data gaji hanya untuk user yang boleh melihat menu Gaji Karyawan. */
    private static function authorizeSalary(): void
    {
        $user = auth()->user();
        abort_unless($user && StaffApiController::canMenu($user, self::SALARY_MENU), 403,
            'Anda tidak punya akses melihat data gaji karyawan.');
    }

    /** Sheet referensi karyawan: kode, NIK, nama, departemen. */
    private static function employeeRef(): array
    {
        return array_merge([['kode_karyawan', 'nik', 'nama', 'departemen', 'aktif']],
            HrEmployee::query()->with('department')->orderBy('full_name')->get()
                ->map(fn ($e) => [$e->employee_code, $e->nik, $e->full_name, $e->department?->name, (bool) $e->is_active])->all());
    }

    private static function employeeRefSheets(): array
    {
        $linked = HrEmployee::query()->pluck('user_id')->flip();

        return [
            'Akun User' => array_merge([['email', 'username', 'nama', 'role', 'sudah_karyawan']],
                User::query()->with('roles')->where('is_active', true)->orderBy('name')->get()
                    ->map(fn ($u) => [$u->email, $u->username, $u->name, $u->roles->pluck('name')->implode(', '), isset($linked[$u->id])])->all()),
            'Departemen' => array_merge([['nama', 'kode']],
                HrDepartment::query()->orderBy('name')->get()->map(fn ($d) => [$d->name, $d->code])->all()),
            'Jabatan' => array_merge([['nama', 'departemen', 'level']],
                HrPosition::query()->with('department')->orderBy('name')->get()
                    ->map(fn ($p) => [$p->name, $p->department?->name, (int) $p->level])->all()),
            'Shift' => array_merge([['nama', 'jam_masuk', 'jam_pulang']],
                HrShift::query()->orderBy('name')->get()->map(fn ($s) => [$s->name, $s->start_time, $s->end_time])->all()),
            'Lokasi Kantor' => array_merge([['nama', 'kode_cabang']],
                HrOfficeLocation::query()->orderBy('name')->get()->map(fn ($l) => [$l->name, $l->branch_code])->all()),
            'Karyawan' => self::employeeRef(),
        ];
    }
}
