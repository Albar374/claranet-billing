<?php
namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\HrDepartment;
use App\Models\HrPosition;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Jabatan. Kolom: nama (wajib), departemen (nama ATAU kode departemen, opsional),
 * level (1–10, default 1).
 * - Departemen dicocokkan case-insensitive; bila tidak ditemukan baris DILEWATI
 *   (import Departemen dulu) — departemen tidak dibuat otomatis agar salah ketik tidak jadi data baru.
 * - Jabatan dengan nama + departemen yang sama (case-insensitive) sudah ada → level DIPERBARUI.
 */
class HrPositionImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        // Departemen: nama & kode (lowercase) => id.
        $depts = [];
        foreach (HrDepartment::all() as $d) {
            $depts[mb_strtolower(trim($d->name))] ??= $d->id;
        }
        foreach (HrDepartment::whereNotNull('code')->get() as $d) {
            $depts[mb_strtolower(trim($d->code))] ??= $d->id;
        }

        // Jabatan yang ada: "nama|department_id" => model.
        $existing = [];
        foreach (HrPosition::all() as $p) {
            $existing[mb_strtolower(trim($p->name)) . '|' . ($p->department_id ?? 0)] ??= $p;
        }

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }

            $name     = $this->str($row, 'nama', 'name', 'jabatan');
            $deptName = $this->str($row, 'departemen', 'department', 'divisi');
            $levelRaw = $this->str($row, 'level');

            if ($name === '') {
                $this->errors[] = "{$line}: kolom 'nama' wajib diisi.";
                $this->skipped++;
                continue;
            }
            if (mb_strlen($name) > 191) {
                $this->errors[] = "{$line}: nama maksimal 191 karakter.";
                $this->skipped++;
                continue;
            }

            $deptId = null;
            if ($deptName !== '') {
                $deptId = $depts[mb_strtolower($deptName)] ?? null;
                if (!$deptId) {
                    $this->errors[] = "{$line}: departemen '{$deptName}' tidak ditemukan (import Departemen dulu), dilewati.";
                    $this->skipped++;
                    continue;
                }
            }

            $level = null;
            if ($levelRaw !== '') {
                $num = $this->num($levelRaw);
                if ($num === null || $num < 1 || $num > 10 || floor($num) != $num) {
                    $this->errors[] = "{$line}: level harus angka bulat 1–10.";
                    $this->skipped++;
                    continue;
                }
                $level = (int) $num;
            }

            $key = mb_strtolower($name) . '|' . ($deptId ?? 0);
            if ($pos = $existing[$key] ?? null) {
                if ($level === null || (int) $pos->level === $level) {
                    $this->skipped++; // sama persis → tidak ada perubahan
                    continue;
                }
                $pos->update(['level' => $level]);
            } else {
                $pos = HrPosition::create(['name' => $name, 'department_id' => $deptId, 'level' => $level ?? 1]);
                $existing[$key] = $pos;
            }
            $this->imported++;
        }
    }
}
