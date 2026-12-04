<?php

namespace App\Imports\Jaringan;

use App\Imports\Concerns\ImportHelpers;
use App\Models\Odc;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Penyesuaian massal kapasitas port ODC (Kapasitas Jaringan). HANYA MENGUBAH ODC yang sudah ada — tidak membuat ODC baru.
 * Kolom: nama_odc*, kapasitas_port*, odp_terhubung (info, diabaikan).
 * - Dicocokkan dengan NAMA ODC milik ISP (reseller_id NULL, tidak membedakan huruf besar/kecil). Nama kembar → baris ditolak.
 * - Disimpan lewat model Eloquent. Idempoten: nilai sama → dilewati.
 */
class OdcCapacityImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public const MAX_PORTS = 1024;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        $odcs = [];
        foreach (Odc::query()->whereNull('reseller_id')->get() as $c) {
            $odcs[mb_strtolower(trim((string) $c->name))][] = $c;
        }
        $seen = [];

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue; // baris kosong

            $name = $this->str($row, 'nama_odc', 'odc', 'nama', 'name');
            if ($name === '') {
                $this->fail("{$line}: kolom 'nama_odc' wajib diisi.");
                continue;
            }
            $key = mb_strtolower($name);
            if (isset($seen[$key])) {
                $this->fail("{$line}: ODC '{$name}' muncul lebih dari sekali di file, dilewati.");
                continue;
            }
            $seen[$key] = true;

            $matches = $odcs[$key] ?? [];
            if (!$matches) {
                $this->fail("{$line}: ODC '{$name}' tidak ditemukan (import ini hanya mengubah ODC yang sudah ada).");
                continue;
            }
            if (count($matches) > 1) {
                $this->fail("{$line}: ada " . count($matches) . " ODC bernama '{$name}' — ubah lewat menu ODC agar tidak salah sasaran.");
                continue;
            }

            $cap = $this->num($row['kapasitas_port'] ?? $row['kapasitas'] ?? $row['capacity'] ?? null);
            if ($cap === null || floor($cap) != $cap || $cap < 1 || $cap > self::MAX_PORTS) {
                $this->fail("{$line}: kolom 'kapasitas_port' wajib berupa bilangan bulat 1–" . self::MAX_PORTS . '.');
                continue;
            }

            /** @var Odc $odc */
            $odc = $matches[0];
            $odc->capacity = (int) $cap;
            if (!$odc->isDirty()) {
                $this->skipped++;
                continue;
            }
            $odc->save();
            $this->updated++;
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}
