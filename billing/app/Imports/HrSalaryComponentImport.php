<?php

namespace App\Imports;

use App\Http\Controllers\Api\StaffApiController;
use App\Imports\Concerns\ImportHelpers;
use App\Models\HrSalaryComponent;
use App\Services\AbsensiService;
use App\Services\ActivityLogger;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Komponen Gaji tetap per karyawan (tunjangan / potongan bulanan).
 * Kolom: kode_karyawan (kode/NIK), nama_karyawan, nama_komponen*, jenis* (tunjangan/potongan), nominal*, aktif.
 * - Karyawan dicocokkan via kode karyawan / NIK, lalu nama (case-insensitive).
 * - Karyawan + nama komponen sama (case-insensitive) → DIPERBARUI (jenis, nominal, aktif); selain itu dibuat baru.
 * - Tidak pernah menghapus komponen. Disimpan per model → slip DRAFT dihitung ulang otomatis (observer payroll).
 * Butuh akses edit menu Gaji Karyawan (data gaji sensitif).
 */
class HrSalaryComponentImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        $user = auth()->user();
        if (!$user || !StaffApiController::canEdit($user, 'absensi.salaries.index')) {
            $this->errors[] = 'Anda tidak punya akses edit menu Gaji Karyawan — import komponen gaji dibatalkan.';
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

            $name = $this->str($row, 'nama_komponen', 'komponen');
            if ($name === '') {
                $this->fail($line, "kolom 'nama_komponen' wajib diisi.");
                continue;
            }
            $name = mb_substr($name, 0, 100);

            $typeRaw = $this->str($row, 'jenis', 'tipe');
            $type = HrEmployeeImport::enum($typeRaw, HrSalaryComponent::TYPES, [
                'potong' => 'DEDUCTION', 'pengurang' => 'DEDUCTION', 'tambah' => 'EARNING', 'tambahan' => 'EARNING', 'pendapatan' => 'EARNING',
            ]);
            if ($type === null) {
                $this->fail($line, $typeRaw === '' ? "kolom 'jenis' wajib diisi (tunjangan / potongan)." : "jenis '{$typeRaw}' tidak valid (tunjangan / potongan).");
                continue;
            }

            $amount = $this->num($row['nominal'] ?? null);
            if ($amount === null || $amount < 0 || $amount > 9999999999999) {
                $this->fail($line, "kolom 'nominal' wajib berupa angka ≥ 0.");
                continue;
            }

            $comp = HrSalaryComponent::where('employee_id', $employee->id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first() ?? new HrSalaryComponent();
            $isNew = !$comp->exists;

            $raw = $row['aktif'] ?? null;
            $active = ($raw === null || trim((string) $raw) === '') ? ($isNew ? true : (bool) $comp->is_active) : $this->bool($raw);

            try {
                $comp->forceFill([
                    'employee_id' => $employee->id,
                    'name'        => $isNew ? $name : $comp->name,
                    'type'        => $type,
                    'amount'      => round($amount),
                    'is_active'   => $active,
                ])->save();

                $absensi->audit('salary_component.import', 'hr_salary_component', $comp->id, [
                    'employee' => $employee->full_name, 'name' => $comp->name, 'type' => $type,
                    'amount' => $comp->amount, 'is_active' => $active, 'new' => $isNew,
                ], null, $employee);
                $this->imported++;
            } catch (\Throwable $e) {
                $this->fail($line, 'gagal disimpan: ' . $e->getMessage());
            }
        }

        if ($this->imported > 0) {
            ActivityLogger::log('payroll', 'salary_component_import', "Import komponen gaji: {$this->imported} baris disimpan, {$this->skipped} dilewati");
        }
    }

    private function fail(int $line, string $msg): void
    {
        $this->errors[] = "Baris {$line}: {$msg}";
        $this->skipped++;
    }
}
