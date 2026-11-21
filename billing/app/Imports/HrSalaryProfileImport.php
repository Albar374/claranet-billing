<?php

namespace App\Imports;

use App\Http\Controllers\Api\StaffApiController;
use App\Imports\Concerns\ImportHelpers;
use App\Models\HrSalaryProfile;
use App\Services\AbsensiService;
use App\Services\ActivityLogger;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Profil Gaji karyawan (satu profil per karyawan, berlaku terus sampai diubah).
 * - Karyawan dicocokkan via kode karyawan / NIK, lalu nama (case-insensitive).
 * - Profil sudah ada → DIPERBARUI; sel kosong = nilai lama dipertahankan. Belum ada → dibuat (sel kosong = default).
 * - Validasi sama dengan form Gaji Karyawan (gaji pokok wajib untuk bulanan, upah harian untuk harian, dst.).
 * - Disimpan lewat Eloquent → riwayat gaji & hitung ulang slip DRAFT otomatis (observer).
 * Butuh akses edit menu Gaji Karyawan (data gaji sensitif).
 */
class HrSalaryProfileImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    /** kolom file => field — nominal uang (dibulatkan seperti form). */
    public const MONEY = [
        'gaji_pokok'                  => 'base_salary',
        'upah_harian'                 => 'daily_rate',
        'tunjangan_tetap'             => 'fixed_allowance',
        'transport_per_hari'          => 'transport_per_day',
        'makan_per_hari'              => 'meal_per_day',
        'lembur_per_jam'              => 'overtime_rate_per_hour',
        'potongan_telat_per_kejadian' => 'late_deduction_per_occurrence',
        'potongan_telat_per_menit'    => 'late_deduction_per_minute',
        'potongan_absen_per_hari'     => 'absent_deduction_amount',
    ];

    public const FLAGS = [
        'pajak_ditanggung_perusahaan' => 'tax_borne_by_company',
        'bpjs_kesehatan'              => 'bpjs_kesehatan',
        'bpjs_jht'                    => 'bpjs_jht',
        'bpjs_jp'                     => 'bpjs_jp',
        'bpjs_jkk_jkm'                => 'bpjs_jkk_jkm',
        'aktif'                       => 'is_active',
    ];

    /** Nilai awal profil baru (sama dengan default kolom tabel). */
    private const DEFAULTS = [
        'salary_type' => 'MONTHLY', 'absent_deduction_mode' => 'PRORATE', 'bpjs_percent' => 0, 'tax_percent' => 0,
        'ptkp_status' => 'TK/0', 'tax_method' => 'PERCENT', 'tax_borne_by_company' => false, 'bpjs_mode' => 'PERCENT',
        'bpjs_kesehatan' => true, 'bpjs_jht' => true, 'bpjs_jp' => true, 'bpjs_jkk_jkm' => true, 'jkk_rate' => 0.24,
        'bpjs_wage_base' => null, 'is_active' => true, 'notes' => null,
    ];

    public function collection(Collection $rows): void
    {
        $user = auth()->user();
        if (!$user || !StaffApiController::canEdit($user, 'absensi.salaries.index')) {
            $this->errors[] = 'Anda tidak punya akses edit menu Gaji Karyawan — import profil gaji dibatalkan.';
            $this->skipped += $rows->count();
            return;
        }

        $absensi = app(AbsensiService::class);

        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $row  = $row->toArray();
            if (!array_filter($row, fn ($v) => $v !== null && trim((string) $v) !== '')) continue;

            $employee = HrEmployeeImport::resolveEmployee(
                HrEmployeeImport::text($row['kode_karyawan'] ?? $row['nik'] ?? null),
                $this->str($row, 'nama_karyawan', 'karyawan')
            );
            if (is_string($employee)) {
                $this->fail($line, $employee);
                continue;
            }

            $profile = HrSalaryProfile::where('employee_id', $employee->id)->first() ?? new HrSalaryProfile();
            $isNew   = !$profile->exists;
            $fill    = $isNew ? self::DEFAULTS : [];
            $err     = null;
            $filled  = fn (string $col) => isset($row[$col]) && trim((string) $row[$col]) !== '';

            if ($filled('tipe_gaji')) {
                $v = HrEmployeeImport::enum((string) $row['tipe_gaji'], HrSalaryProfile::SALARY_TYPES, ['bulan' => 'MONTHLY', 'hari' => 'DAILY']);
                if ($v === null) $err ??= "tipe_gaji '{$row['tipe_gaji']}' tidak valid (bulanan / harian).";
                else $fill['salary_type'] = $v;
            }

            foreach (self::MONEY as $col => $field) {
                if (!$filled($col)) {
                    if ($isNew) $fill[$field] = 0;
                    continue;
                }
                $n = $this->num($row[$col]);
                if ($n === null || $n < 0 || $n > 9999999999999) $err ??= "{$col} harus angka ≥ 0.";
                else $fill[$field] = round($n);
            }

            if ($filled('mode_potongan_absen')) {
                $v = HrEmployeeImport::enum((string) $row['mode_potongan_absen'], HrSalaryProfile::ABSENT_MODES, ['prorata' => 'PRORATE', 'tetap' => 'FIXED', 'nominal' => 'FIXED']);
                if ($v === null) $err ??= "mode_potongan_absen '{$row['mode_potongan_absen']}' tidak valid (prorata / tetap).";
                else $fill['absent_deduction_mode'] = $v;
            }

            if ($filled('metode_pajak')) {
                $v = HrEmployeeImport::enum((string) $row['metode_pajak'], HrSalaryProfile::TAX_METHODS, ['tidak' => 'NONE', 'persen' => 'PERCENT', 'persentase' => 'PERCENT']);
                if ($v === null) $err ??= "metode_pajak '{$row['metode_pajak']}' tidak valid (NONE / PERCENT / TER).";
                else $fill['tax_method'] = $v;
            }

            if ($filled('status_ptkp')) {
                $v = strtoupper(str_replace(' ', '', (string) $row['status_ptkp']));
                if (!in_array($v, HrSalaryProfile::PTKP_STATUSES, true)) $err ??= "status_ptkp '{$row['status_ptkp']}' tidak valid (" . implode(', ', HrSalaryProfile::PTKP_STATUSES) . ').';
                else $fill['ptkp_status'] = $v;
            }

            if ($filled('mode_bpjs')) {
                $v = HrEmployeeImport::enum((string) $row['mode_bpjs'], HrSalaryProfile::BPJS_MODES, ['tidak' => 'NONE', 'persen' => 'PERCENT', 'resmi' => 'OFFICIAL']);
                if ($v === null) $err ??= "mode_bpjs '{$row['mode_bpjs']}' tidak valid (NONE / PERCENT / OFFICIAL).";
                else $fill['bpjs_mode'] = $v;
            }

            foreach (['persen_pajak' => 'tax_percent', 'persen_bpjs' => 'bpjs_percent'] as $col => $field) {
                if (!$filled($col)) continue;
                $n = $this->num($row[$col]);
                if ($n === null || $n < 0 || $n > 100) $err ??= "{$col} harus angka 0–100.";
                else $fill[$field] = round($n, 2);
            }

            if ($filled('tarif_jkk')) {
                $n = $this->num($row['tarif_jkk']);
                if ($n === null || $n < 0.24 || $n > 1.74) $err ??= 'tarif_jkk harus 0,24–1,74 (%).';
                else $fill['jkk_rate'] = round($n, 2);
            }

            if ($filled('dasar_upah_bpjs')) {
                $n = $this->num($row['dasar_upah_bpjs']);
                if ($n === null || $n < 0 || $n > 9999999999999) $err ??= 'dasar_upah_bpjs harus angka ≥ 0.';
                // 0 → null: dasar upah BPJS = gaji pokok + tunjangan tetap (sama dengan form).
                else $fill['bpjs_wage_base'] = $n > 0 ? round($n) : null;
            }

            foreach (self::FLAGS as $col => $field) {
                if ($filled($col)) $fill[$field] = $this->bool($row[$col]);
            }

            if ($filled('catatan')) $fill['notes'] = mb_substr(trim((string) $row['catatan']), 0, 255);

            if ($err) {
                $this->fail($line, $err);
                continue;
            }

            // Validasi gabungan (nilai akhir = nilai file atau nilai lama).
            $final = fn (string $f) => array_key_exists($f, $fill) ? $fill[$f] : $profile->{$f};
            if ($final('salary_type') === 'MONTHLY' && (float) $final('base_salary') <= 0) {
                $this->fail($line, "gaji pokok {$employee->full_name} wajib diisi untuk tipe gaji bulanan.");
                continue;
            }
            if ($final('salary_type') === 'DAILY' && (float) $final('daily_rate') <= 0) {
                $this->fail($line, "upah harian {$employee->full_name} wajib diisi untuk tipe gaji harian.");
                continue;
            }
            if ($final('bpjs_mode') === 'OFFICIAL' && !array_filter([
                $final('bpjs_kesehatan'), $final('bpjs_jht'), $final('bpjs_jp'), $final('bpjs_jkk_jkm'),
            ])) {
                $this->fail($line, "pilih minimal satu program BPJS untuk {$employee->full_name}, atau ubah mode_bpjs ke NONE.");
                continue;
            }

            $fill['employee_id'] = $employee->id;
            $fill['updated_by']  = $user->id;

            try {
                $profile->forceFill($fill)->save();

                $absensi->audit('salary_profile.import', 'hr_salary_profile', $profile->id, [
                    'employee'    => $employee->full_name,
                    'salary_type' => $profile->salary_type,
                    'base_salary' => $profile->base_salary,
                    'daily_rate'  => $profile->daily_rate,
                    'is_active'   => (bool) $profile->is_active,
                    'tax_method'  => $profile->tax_method,
                    'ptkp_status' => $profile->ptkp_status,
                    'bpjs_mode'   => $profile->bpjs_mode,
                    'new'         => $isNew,
                ], null, $employee);
                $this->imported++;
            } catch (\Throwable $e) {
                $this->fail($line, 'gagal disimpan: ' . $e->getMessage());
            }
        }

        if ($this->imported > 0) {
            ActivityLogger::log('payroll', 'salary_profile_import', "Import profil gaji: {$this->imported} karyawan disimpan, {$this->skipped} dilewati");
        }
    }

    private function fail(int $line, string $msg): void
    {
        $this->errors[] = "Baris {$line}: {$msg}";
        $this->skipped++;
    }
}
