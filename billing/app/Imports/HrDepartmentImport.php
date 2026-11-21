<?php
namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\HrDepartment;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Departemen. Kolom: nama (wajib), kode (opsional, unik).
 * - Dicocokkan dengan data yang ada lewat KODE bila diisi, selain itu lewat NAMA
 *   (keduanya case-insensitive) → data yang cocok DIPERBARUI (nama/kode), bukan dobel.
 * - Kode kosong di file tidak menghapus kode yang sudah ada.
 * - Baris yang isinya sama persis dengan data yang ada dihitung dilewati.
 */
class HrDepartmentImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        $byName = [];
        $byCode = [];
        foreach (HrDepartment::all() as $d) {
            $byName[mb_strtolower(trim($d->name))] ??= $d;
            if ($d->code !== null && $d->code !== '') {
                $byCode[mb_strtolower(trim($d->code))] = $d;
            }
        }

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue; // baris kosong
            }

            $name = $this->str($row, 'nama', 'name', 'departemen');
            $code = $this->str($row, 'kode', 'code');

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
            if (mb_strlen($code) > 30) {
                $this->errors[] = "{$line}: kode maksimal 30 karakter.";
                $this->skipped++;
                continue;
            }

            $nKey = mb_strtolower($name);
            $cKey = mb_strtolower($code);
            $dept = ($code !== '' ? ($byCode[$cKey] ?? null) : null) ?? ($byName[$nKey] ?? null);

            // Kode milik departemen lain → jangan timpa.
            if ($code !== '' && isset($byCode[$cKey]) && $dept && $byCode[$cKey]->id !== $dept->id) {
                $this->errors[] = "{$line}: kode '{$code}' sudah dipakai departemen '{$byCode[$cKey]->name}', dilewati.";
                $this->skipped++;
                continue;
            }

            if ($dept) {
                $dept->name = $name;
                if ($code !== '') {
                    $dept->code = $code;
                }
                if (!$dept->isDirty()) {
                    $this->skipped++;
                    continue;
                }
                $dept->save();
            } else {
                $dept = HrDepartment::create(['name' => $name, 'code' => $code !== '' ? $code : null]);
            }

            $byName[$nKey] = $dept;
            if ($dept->code) {
                $byCode[mb_strtolower($dept->code)] = $dept;
            }
            $this->imported++;
        }
    }
}
