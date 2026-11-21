<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\HrLeaveBalance;
use App\Services\AbsensiService;
use App\Services\ActivityLogger;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Saldo Cuti tahunan. Kolom: kode_karyawan (kode/NIK), nama_karyawan, tahun*, jatah*,
 * sisa_tahun_lalu, penyesuaian (boleh negatif), catatan.
 * - Karyawan dicocokkan via kode karyawan / NIK, lalu nama (case-insensitive).
 * - Karyawan + tahun sudah ada → DIPERBARUI (sama dengan form Saldo Cuti); belum ada → dibuat.
 *   Sel sisa_tahun_lalu / penyesuaian / catatan kosong = nilai lama dipertahankan (0 untuk baris baru).
 */
class HrLeaveBalanceImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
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

            $year = $this->int($row['tahun'] ?? null);
            if ($year === null || $year < 2000 || $year > 2100) {
                $this->fail($line, "kolom 'tahun' wajib diisi (2000–2100).");
                continue;
            }
            $quota = $this->int($row['jatah'] ?? null);
            if ($quota === null || $quota < 0 || $quota > 365) {
                $this->fail($line, "kolom 'jatah' wajib diisi, bilangan bulat 0–365.");
                continue;
            }

            $existing = HrLeaveBalance::where('employee_id', $employee->id)->where('year', $year)->first();
            $vals = [];
            $err  = null;
            foreach (['sisa_tahun_lalu' => ['carried_over', 0], 'penyesuaian' => ['adjustment', -365]] as $col => [$field, $min]) {
                $raw = $row[$col] ?? null;
                if ($raw === null || trim((string) $raw) === '') {
                    $vals[$field] = $existing ? (int) $existing->{$field} : 0;
                    continue;
                }
                $n = $this->int($raw);
                if ($n === null || $n < $min || $n > 365) $err ??= "{$col} harus bilangan bulat {$min}–365.";
                else $vals[$field] = $n;
            }
            if ($err) {
                $this->fail($line, $err);
                continue;
            }
            $notes = $this->str($row, 'catatan');

            try {
                $balance = HrLeaveBalance::updateOrCreate(
                    ['employee_id' => $employee->id, 'year' => $year],
                    [
                        'quota'        => $quota,
                        'carried_over' => $vals['carried_over'],
                        'adjustment'   => $vals['adjustment'],
                        'notes'        => $notes !== '' ? mb_substr($notes, 0, 255) : $existing?->notes,
                        'updated_by'   => auth()->id(),
                    ]
                );

                $absensi->audit('IMPORT_LEAVE_BALANCE', 'LEAVE_BALANCE', $balance->id, [
                    'employee_id' => $employee->id, 'year' => $balance->year, 'quota' => $balance->quota,
                    'carried_over' => $balance->carried_over, 'adjustment' => $balance->adjustment,
                ]);
                $this->imported++;
            } catch (\Throwable $e) {
                $this->fail($line, 'gagal disimpan: ' . $e->getMessage());
            }
        }

        if ($this->imported > 0) {
            ActivityLogger::log('hr', 'import_leave_balance', "Import saldo cuti: {$this->imported} baris disimpan, {$this->skipped} dilewati");
        }
    }

    /** Bilangan bulat dari sel (null bila kosong / bukan bilangan bulat). */
    private function int(mixed $v): ?int
    {
        if ($v === null || trim((string) $v) === '') return null;
        $n = $this->num($v);
        return ($n === null || floor($n) != $n) ? null : (int) $n;
    }

    private function fail(int $line, string $msg): void
    {
        $this->errors[] = "Baris {$line}: {$msg}";
        $this->skipped++;
    }
}
