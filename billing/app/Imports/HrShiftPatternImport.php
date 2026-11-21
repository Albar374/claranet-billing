<?php
namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\HrEmployee;
use App\Models\HrShift;
use App\Models\HrShiftPattern;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Pola Shift Mingguan (jadwal permanen, berlaku terus sampai diubah).
 * Kolom: kode_karyawan* (atau nama_karyawan bila kode kosong & nama unik), senin … minggu
 * berisi NAMA shift (case-insensitive) atau "Libur"/"-"/kosong = libur.
 * - Pola karyawan yang sudah ada DIPERBARUI per hari (sama dengan menyimpan pola di Jadwal Shift);
 *   baris yang ke-7 harinya kosong DILEWATI agar pola lama tidak terhapus tak sengaja.
 * - Satu nama shift tidak dikenal → seluruh baris dilewati (tidak ada perubahan sebagian).
 * - Shift default karyawan ikut diset ke shift yang paling sering dipakai pola.
 */
class HrShiftPatternImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    /** ISO weekday => heading kolom (sama dengan template). */
    public const DAY_COLUMNS = [1 => 'senin', 2 => 'selasa', 3 => 'rabu', 4 => 'kamis', 5 => 'jumat', 6 => 'sabtu', 7 => 'minggu'];

    private const OFF_WORDS = ['libur', 'off', '-', 'tidak', 'cuti'];

    public function collection(Collection $rows): void
    {
        $byCode = [];
        $byName = [];
        foreach (HrEmployee::query()->get() as $e) {
            if ($e->employee_code) {
                $byCode[mb_strtolower(trim($e->employee_code))] = $e;
            }
            $n = mb_strtolower(trim((string) $e->full_name));
            $byName[$n] = isset($byName[$n]) ? false : $e; // false = nama ganda (ambigu)
        }

        $shifts = [];
        foreach (HrShift::orderBy('id')->get(['id', 'name']) as $s) {
            $shifts[mb_strtolower(trim($s->name))] ??= $s->id;
        }

        $userId = auth()->id();

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }

            $code = $this->str($row, 'kode_karyawan', 'employee_code', 'kode', 'nik_karyawan');
            $name = $this->str($row, 'nama_karyawan', 'nama', 'karyawan');

            if ($code !== '') {
                $emp = $byCode[mb_strtolower($code)] ?? null;
                if (!$emp) {
                    $this->errors[] = "{$line}: karyawan dengan kode '{$code}' tidak ditemukan, dilewati.";
                    $this->skipped++;
                    continue;
                }
            } elseif ($name !== '') {
                $emp = $byName[mb_strtolower($name)] ?? null;
                if (!$emp) {
                    $this->errors[] = $emp === false
                        ? "{$line}: nama karyawan '{$name}' lebih dari satu, isi kode_karyawan. Dilewati."
                        : "{$line}: karyawan '{$name}' tidak ditemukan, dilewati.";
                    $this->skipped++;
                    continue;
                }
            } else {
                $this->errors[] = "{$line}: kolom 'kode_karyawan' wajib diisi.";
                $this->skipped++;
                continue;
            }

            // Hari → shift_id|null (libur). Validasi semua dulu sebelum menyimpan.
            $days    = [];
            $filled  = 0;
            $unknown = [];
            foreach (self::DAY_COLUMNS as $wd => $col) {
                $val = $this->str($row, $col, ...($col === 'jumat' ? ['jum_at'] : []));
                if ($val === '') {
                    $days[$wd] = null;
                    continue;
                }
                $filled++;
                $key = mb_strtolower($val);
                if (in_array($key, self::OFF_WORDS, true)) {
                    $days[$wd] = null;
                } elseif (isset($shifts[$key])) {
                    $days[$wd] = (int) $shifts[$key];
                } else {
                    $unknown[] = "{$col}: '{$val}'";
                }
            }

            if ($filled === 0) {
                $this->errors[] = "{$line}: kolom senin–minggu kosong semua, dilewati (pola lama tidak diubah).";
                $this->skipped++;
                continue;
            }
            if ($unknown) {
                $this->errors[] = "{$line}: shift tidak ditemukan (" . implode(', ', $unknown) . '), dilewati.';
                $this->skipped++;
                continue;
            }

            $current = HrShiftPattern::where('employee_id', $emp->id)->get()->keyBy('weekday');
            $changed = false;
            foreach ($days as $wd => $shiftId) {
                $old = $current->get($wd);
                if (!$old || self::id($old->shift_id) !== $shiftId) {
                    $changed = true;
                    break;
                }
            }
            if (!$changed) {
                $this->skipped++; // pola sama persis
                continue;
            }

            DB::transaction(function () use ($emp, $days, $current, $userId) {
                foreach ($days as $wd => $shiftId) {
                    $old = $current->get($wd);
                    if ($old && self::id($old->shift_id) === $shiftId) {
                        continue;
                    }
                    HrShiftPattern::updateOrCreate(
                        ['employee_id' => $emp->id, 'weekday' => $wd],
                        ['shift_id' => $shiftId, 'updated_by' => $userId]
                    );
                }
                $main = collect($days)->filter()->countBy()->sortDesc()->keys()->first();
                if ($main && (int) $emp->shift_id !== (int) $main) {
                    $emp->forceFill(['shift_id' => (int) $main])->save();
                }
            });
            $this->imported++;
        }
    }

    private static function id(mixed $v): ?int
    {
        return $v === null || $v === '' ? null : (int) $v;
    }
}
