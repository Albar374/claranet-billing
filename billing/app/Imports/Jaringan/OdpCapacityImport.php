<?php

namespace App\Imports\Jaringan;

use App\Imports\Concerns\ImportHelpers;
use App\Models\Odc;
use App\Models\Odp;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Penyesuaian massal kapasitas port ODP (Kapasitas Jaringan). HANYA MENGUBAH ODP yang sudah ada — tidak membuat
 * ODP baru (ODP dibuat di menu ODP / import KML, yang memberi kapasitas bawaan 8 port).
 * Kolom: nama_odp*, kapasitas_port*, odc (nama ODC; kosong = master ODC tidak diubah), port_terpakai (info, diabaikan).
 * - Dicocokkan dengan NAMA ODP milik ISP (reseller_id NULL, tidak membedakan huruf besar/kecil). Nama kembar → baris ditolak.
 * - Disimpan lewat model Eloquent (observer mirror ODP ke perusahaan B tetap jalan). Idempoten: nilai sama → dilewati.
 */
class OdpCapacityImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public const MAX_PORTS = 1024;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        $odps = [];
        foreach (Odp::query()->whereNull('reseller_id')->get() as $o) {
            $odps[mb_strtolower(trim((string) $o->name))][] = $o;
        }
        $odcs = [];
        foreach (Odc::query()->whereNull('reseller_id')->get(['id', 'name']) as $c) {
            $odcs[mb_strtolower(trim((string) $c->name))][] = (int) $c->id;
        }
        $seen = [];

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue; // baris kosong

            $name = $this->str($row, 'nama_odp', 'odp', 'nama', 'name');
            if ($name === '') {
                $this->fail("{$line}: kolom 'nama_odp' wajib diisi.");
                continue;
            }
            $key = mb_strtolower($name);
            if (isset($seen[$key])) {
                $this->fail("{$line}: ODP '{$name}' muncul lebih dari sekali di file, dilewati.");
                continue;
            }
            $seen[$key] = true;

            $matches = $odps[$key] ?? [];
            if (!$matches) {
                $this->fail("{$line}: ODP '{$name}' tidak ditemukan (import ini hanya mengubah ODP yang sudah ada).");
                continue;
            }
            if (count($matches) > 1) {
                $this->fail("{$line}: ada " . count($matches) . " ODP bernama '{$name}' — ubah lewat menu ODP agar tidak salah sasaran.");
                continue;
            }

            $cap = $this->num($row['kapasitas_port'] ?? $row['kapasitas'] ?? $row['capacity'] ?? null);
            if ($cap === null || floor($cap) != $cap || $cap < 1 || $cap > self::MAX_PORTS) {
                $this->fail("{$line}: kolom 'kapasitas_port' wajib berupa bilangan bulat 1–" . self::MAX_PORTS . '.');
                continue;
            }

            $odcName = $this->str($row, 'odc', 'nama_odc');
            $odcId = null;
            if ($odcName !== '') {
                $ids = $odcs[mb_strtolower($odcName)] ?? [];
                if (count($ids) !== 1) {
                    $this->fail("{$line}: ODC '{$odcName}' " . ($ids ? 'bernama kembar' : 'tidak ditemukan') . '.');
                    continue;
                }
                $odcId = $ids[0];
            }

            /** @var Odp $odp */
            $odp = $matches[0];
            $odp->capacity = (int) $cap;
            if ($odcId !== null) $odp->odc_id = $odcId;
            if (!$odp->isDirty()) {
                $this->skipped++;
                continue;
            }
            $odp->save();
            $this->updated++;
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}
