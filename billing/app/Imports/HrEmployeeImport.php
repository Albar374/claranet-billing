<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\HrDepartment;
use App\Models\HrEmployee;
use App\Models\HrOfficeLocation;
use App\Models\HrPosition;
use App\Models\HrShift;
use App\Models\User;
use App\Services\AbsensiService;
use App\Services\ActivityLogger;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Karyawan (profil absensi/HR). Karyawan = akun user billing → import TIDAK PERNAH membuat akun user baru.
 *
 * Pencocokan baris → karyawan yang sudah ada: kode_karyawan → email_user (email / username akun) → nik → nama
 * (case-insensitive; nama hanya bila tidak ganda).
 * - Ketemu  → DIPERBARUI: hanya kolom yang terisi yang diterapkan; sel kosong = nilai lama dipertahankan.
 * - Tidak ketemu → profil dibuat untuk akun user di email_user (akun wajib sudah ada & belum punya profil).
 * Nama & telepon default diambil dari akun user (seperti sinkron profil otomatis).
 * Kolom 'jabatan' = teks jabatan bebas; 'jabatan_master' = master Jabatan. Relasi (departemen, jabatan master, shift, lokasi kantor, atasan) dicocokkan dengan nama/kode.
 * Disimpan lewat Eloquent update() → observer riwayat (jabatan/departemen/status kerja) tetap berjalan.
 */
class HrEmployeeImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        $departments = $this->nameIndex(HrDepartment::get(['id', 'name', 'code']), ['name', 'code']);
        $positions   = HrPosition::get(['id', 'name', 'department_id']);
        $shifts      = $this->nameIndex(HrShift::get(['id', 'name']), ['name']);
        $locations   = $this->nameIndex(HrOfficeLocation::get(['id', 'name', 'branch_code']), ['name', 'branch_code']);
        $absensi     = app(AbsensiService::class);

        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $row  = $row->toArray();
            if (!array_filter($row, fn ($v) => $v !== null && trim((string) $v) !== '')) {
                continue; // baris kosong
            }

            $code      = self::text($row['kode_karyawan'] ?? $row['kode'] ?? null);
            $userRef   = self::text($row['email_user'] ?? $row['email'] ?? $row['username'] ?? null);
            $nik       = self::text($row['nik'] ?? null);
            $name      = $this->str($row, 'nama', 'nama_karyawan', 'full_name');

            if ($code === '' && $userRef === '' && $nik === '' && $name === '') {
                $this->fail($line, "isi minimal salah satu kolom 'kode_karyawan', 'email_user', 'nik' atau 'nama'.");
                continue;
            }

            // ── Akun user (opsional untuk karyawan lama, wajib untuk profil baru) ──
            $user = null;
            if ($userRef !== '') {
                $user = User::with('roles')->whereRaw('LOWER(email) = ?', [mb_strtolower($userRef)])->first()
                    ?? User::with('roles')->whereRaw('LOWER(username) = ?', [mb_strtolower($userRef)])->first();
                if (!$user) {
                    $this->fail($line, "akun user '{$userRef}' tidak ditemukan. Buat akunnya dulu di menu Pengguna (import tidak membuat akun baru).");
                    continue;
                }
            }

            // ── Cari karyawan yang sudah ada ──
            $employee = null;
            if ($code !== '') {
                $employee = HrEmployee::whereRaw('LOWER(employee_code) = ?', [mb_strtolower($code)])->first();
            }
            if (!$employee && $user) {
                $employee = HrEmployee::where('user_id', $user->id)->first();
            }
            if (!$employee && $nik !== '') {
                $employee = HrEmployee::where('nik', $nik)->first();
            }
            if (!$employee && $name !== '' && !$user) {
                $byName = HrEmployee::whereRaw('LOWER(full_name) = ?', [mb_strtolower($name)])->get();
                if ($byName->count() > 1) {
                    $this->fail($line, "nama '{$name}' dimiliki lebih dari satu karyawan — isi kode_karyawan atau email_user.");
                    continue;
                }
                $employee = $byName->first();
            }

            if ($employee && $user && (int) $employee->user_id !== (int) $user->id) {
                $this->fail($line, "kode/NIK karyawan milik '{$employee->full_name}', bukan akun '{$userRef}'.");
                continue;
            }

            $isNew = false;
            if (!$employee) {
                if (!$user) {
                    $this->fail($line, 'karyawan tidak ditemukan. Untuk karyawan baru isi kolom email_user dengan email/username akun user yang sudah ada.');
                    continue;
                }
                if ($user->portalType() === 'reseller' || in_array($user->id, User::teknisiMitraUserIds())) {
                    $this->fail($line, "akun '{$userRef}' adalah akun mitra/reseller, bukan karyawan.");
                    continue;
                }
                $isNew = true;
            }

            // ── Kumpulkan perubahan (sel kosong = tidak diubah) ──
            $data = [];
            $err  = null;

            if ($code !== '') {
                $dup = HrEmployee::whereRaw('LOWER(employee_code) = ?', [mb_strtolower($code)])
                    ->when($employee, fn ($q) => $q->where('id', '!=', $employee->id))
                    ->when(!$employee && $user, fn ($q) => $q->where('user_id', '!=', $user->id))
                    ->exists();
                if ($dup) {
                    $this->fail($line, "kode karyawan '{$code}' sudah dipakai karyawan lain.");
                    continue;
                }
                $data['employee_code'] = mb_substr($code, 0, 50);
            }

            $phone = self::text($row['telepon'] ?? $row['phone'] ?? null);
            if ($phone !== '') $data['phone'] = mb_substr($phone, 0, 30);

            $title = $this->str($row, 'jabatan', 'title');
            if ($title !== '') $data['title'] = mb_substr($title, 0, 191);

            if (($v = $this->str($row, 'departemen')) !== '') {
                if (!($id = $departments[mb_strtolower($v)] ?? null)) $err ??= "departemen '{$v}' tidak ditemukan.";
                else $data['department_id'] = $id;
            }

            if (($v = $this->str($row, 'jabatan_master')) !== '') {
                $deptId = $data['department_id'] ?? $employee?->department_id;
                $match  = $positions->filter(fn ($p) => mb_strtolower(trim($p->name)) === mb_strtolower($v));
                // Nama jabatan sama di beberapa departemen → utamakan yang departemennya cocok.
                $pos = $match->count() > 1 ? ($match->firstWhere('department_id', $deptId) ?? $match->first()) : $match->first();
                if (!$pos) $err ??= "jabatan '{$v}' tidak ditemukan di master Jabatan.";
                else $data['position_id'] = $pos->id;
            }

            if (($v = $this->str($row, 'shift')) !== '') {
                if (!($id = $shifts[mb_strtolower($v)] ?? null)) $err ??= "shift '{$v}' tidak ditemukan.";
                else $data['shift_id'] = $id;
            }

            if (($v = $this->str($row, 'lokasi_kantor', 'lokasi')) !== '') {
                if (!($id = $locations[mb_strtolower($v)] ?? null)) $err ??= "lokasi kantor '{$v}' tidak ditemukan.";
                else $data['office_location_id'] = $id;
            }

            if (($v = self::text($row['atasan'] ?? null)) !== '') {
                $mgr = HrEmployee::whereRaw('LOWER(employee_code) = ?', [mb_strtolower($v)])->first();
                if (!$mgr) {
                    $byName = HrEmployee::whereRaw('LOWER(full_name) = ?', [mb_strtolower($v)])->get();
                    $mgr = $byName->count() === 1 ? $byName->first() : null;
                }
                if (!$mgr) $err ??= "atasan '{$v}' tidak ditemukan (isi kode karyawan atasan).";
                elseif ($employee && $mgr->id === $employee->id) $err ??= 'atasan tidak boleh diri sendiri.';
                else $data['manager_id'] = $mgr->id;
            }

            if (($v = $this->str($row, 'kelompok', 'hr_group')) !== '') $data['hr_group'] = mb_substr($v, 0, 50);

            if (($v = $this->str($row, 'koordinator', 'coordinator_level')) !== '') {
                $lv = self::enum($v, HrEmployee::COORDINATOR_LEVELS, ['koordinator' => 'KETUA', 'ketua' => 'KETUA', 'wakil' => 'WAKIL']);
                if ($lv === null && in_array(mb_strtolower($v), ['-', 'tidak', 'bukan'], true)) $data['coordinator_level'] = null;
                elseif ($lv === null) $err ??= "koordinator '{$v}' tidak valid (KETUA / WAKIL / tidak).";
                else $data['coordinator_level'] = $lv;
            }

            if (($v = $this->str($row, 'status_kerja', 'employment_status')) !== '') {
                $st = self::enum($v, HrEmployee::EMPLOYMENT_STATUSES, ['tetap' => 'TETAP', 'kontrak' => 'KONTRAK', 'freelance' => 'FREELANCE', 'magang' => 'MAGANG']);
                if ($st === null) $err ??= "status kerja '{$v}' tidak valid (TETAP / KONTRAK / FREELANCE / MAGANG).";
                else $data['employment_status'] = $st;
            }

            foreach (['tanggal_bergabung' => 'joined_at', 'akhir_kontrak' => 'contract_end_date', 'tanggal_lahir' => 'birth_date'] as $col => $field) {
                $raw = $row[$col] ?? null;
                if ($raw === null || trim((string) $raw) === '') continue;
                $d = $this->date($raw);
                if (!$d) $err ??= "{$col} '{$raw}' bukan tanggal yang valid (pakai YYYY-MM-DD).";
                elseif ($field === 'birth_date' && $d >= now()->toDateString()) $err ??= 'tanggal lahir harus sebelum hari ini.';
                else $data[$field] = $d;
            }

            $raw = $row['jatah_cuti'] ?? null;
            if ($raw !== null && trim((string) $raw) !== '') {
                $n = $this->num($raw);
                if ($n === null || $n < 0 || $n > 365 || floor($n) != $n) $err ??= 'jatah_cuti harus bilangan bulat 0–365.';
                else $data['leave_balance'] = (int) $n;
            }

            if ($nik !== '') $data['nik'] = mb_substr($nik, 0, 20);
            if (($v = self::text($row['npwp'] ?? null)) !== '') $data['npwp'] = mb_substr($v, 0, 25);
            if (($v = $this->str($row, 'tempat_lahir')) !== '') $data['birth_place'] = mb_substr($v, 0, 100);

            if (($v = $this->str($row, 'jenis_kelamin', 'gender')) !== '') {
                $g = self::enum($v, HrEmployee::GENDERS, ['laki' => 'L', 'pria' => 'L', 'wanita' => 'P']);
                if ($g === null) $err ??= "jenis kelamin '{$v}' tidak valid (L / P).";
                else $data['gender'] = $g;
            }

            if (($v = $this->str($row, 'alamat')) !== '') $data['address'] = mb_substr($v, 0, 1000);

            if (($v = $this->str($row, 'status_perkawinan')) !== '') {
                $m = self::enum($v, HrEmployee::MARITAL_STATUSES, ['belum kawin' => 'TK', 'kawin' => 'K', 'menikah' => 'K', 'lajang' => 'TK']);
                if ($m === null) $err ??= "status perkawinan '{$v}' tidak valid (TK / K / CH / CM).";
                else $data['marital_status'] = $m;
            }

            if (($v = $this->str($row, 'kontak_darurat')) !== '') $data['emergency_contact'] = mb_substr($v, 0, 150);
            if (($v = $this->str($row, 'nama_bank')) !== '') $data['bank_name'] = mb_substr($v, 0, 100);
            if (($v = self::text($row['nomor_rekening'] ?? null)) !== '') $data['bank_account_number'] = mb_substr($v, 0, 50);
            if (($v = $this->str($row, 'nama_pemilik_rekening')) !== '') $data['bank_account_holder'] = mb_substr($v, 0, 100);

            $raw = $row['aktif'] ?? null;
            if ($raw !== null && trim((string) $raw) !== '') $data['is_active'] = $this->bool($raw);

            if ($err) {
                $this->fail($line, $err);
                continue;
            }

            try {
                if ($isNew) {
                    // Sama dengan sinkron profil otomatis (nama/telepon/kode default dari akun user).
                    $employee = AbsensiService::profileFor($user);
                }
                $employee->update($data);

                $absensi->audit($isNew ? 'IMPORT_CREATE_EMPLOYEE' : 'IMPORT_UPDATE_EMPLOYEE', 'EMPLOYEE', $employee->id, [
                    'fields' => array_keys($data),
                ]);
                $this->imported++;
            } catch (\Throwable $e) {
                $this->fail($line, 'gagal disimpan: ' . $e->getMessage());
            }
        }

        if ($this->imported > 0) {
            ActivityLogger::log('hr', 'import_employee', "Import data karyawan: {$this->imported} baris disimpan, {$this->skipped} dilewati");
        }
    }

    private function fail(int $line, string $msg): void
    {
        $this->errors[] = "Baris {$line}: {$msg}";
        $this->skipped++;
    }

    /** lowercase(nama/kode) => id dari koleksi master. */
    private function nameIndex(Collection $items, array $fields): array
    {
        $out = [];
        foreach ($items as $m) {
            foreach ($fields as $f) {
                $v = trim((string) ($m->{$f} ?? ''));
                if ($v !== '' && !isset($out[mb_strtolower($v)])) $out[mb_strtolower($v)] = $m->id;
            }
        }
        return $out;
    }

    /**
     * Teks "bernomor" (kode, NIK, NPWP, rekening, HP): sel angka dari Excel (int/float/notasi E) diubah
     * kembali ke digit utuh tanpa ".0".
     */
    public static function text(mixed $v): string
    {
        if ($v === null) return '';
        if (is_int($v)) return (string) $v;
        if (is_float($v)) {
            return floor($v) == $v ? number_format($v, 0, '', '') : rtrim(rtrim(sprintf('%.6F', $v), '0'), '.');
        }
        return trim((string) $v);
    }

    /** Cocokkan nilai enum: kunci (TETAP), label (Karyawan Tetap) atau alias, case-insensitive. */
    public static function enum(string $v, array $options, array $aliases = []): ?string
    {
        $l = mb_strtolower(trim($v));
        foreach ($options as $key => $label) {
            if ($l === mb_strtolower((string) $key) || $l === mb_strtolower((string) $label)) return (string) $key;
        }
        return $aliases[$l] ?? null;
    }

    /**
     * Cari karyawan dari referensi kode karyawan / NIK, lalu nama (case-insensitive).
     * Mengembalikan HrEmployee, atau string pesan galat (tanpa prefiks "Baris N").
     * Dipakai juga oleh import profil gaji, komponen gaji & saldo cuti.
     */
    public static function resolveEmployee(string $ref, string $name): HrEmployee|string
    {
        if ($ref === '' && $name === '') {
            return "kolom 'kode_karyawan' atau 'nama_karyawan' wajib diisi.";
        }
        if ($ref !== '') {
            $e = HrEmployee::whereRaw('LOWER(employee_code) = ?', [mb_strtolower($ref)])->first()
                ?? HrEmployee::where('nik', $ref)->first();
            if ($e) return $e;
            if ($name === '') return "karyawan dengan kode/NIK '{$ref}' tidak ditemukan.";
        }
        $byName = HrEmployee::whereRaw('LOWER(full_name) = ?', [mb_strtolower($name)])->get();
        if ($byName->count() > 1) return "nama '{$name}' dimiliki lebih dari satu karyawan — isi kode_karyawan.";
        return $byName->first() ?? "karyawan '" . ($ref !== '' ? $ref : $name) . "' tidak ditemukan.";
    }
}
