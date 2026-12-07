<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\Branch;
use App\Support\Features\Branch\BranchAdmin;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import pemetaan Zona → Cabang (perusahaan aktif). Kolom: zona* (nama zona), kode_cabang (kosong = lepas dari cabang).
 * Hanya mengubah zones.branch_id; pelanggan lama ikut setelah "Sinkronkan" di halaman Cabang (pelanggan baru otomatis).
 * Butuh izin kelola Cabang.
 */
class BranchZoneMapImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public const HEADINGS = ['zona', 'kode_cabang'];

    public const MAX_ROWS = 5000;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!BranchAdmin::ready()) {
            $this->errors[] = 'Tabel Cabang belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }
        if (auth()->user() && !BranchAdmin::canManage()) {
            $this->errors[] = 'Anda tidak memiliki akses ubah (' . BranchAdmin::PERMISSION_EDIT . ') untuk data cabang — import dibatalkan.';
            $this->skipped += $rows->count();
            return;
        }

        $zones = [];
        foreach (DB::table('zones')->get(['id', 'name']) as $z) {
            $zones[mb_strtolower(trim((string) $z->name))][] = (int) $z->id;
        }
        $branches = Branch::query()->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [mb_strtoupper((string) $code) => (int) $id])->all();
        $map = [];
        $n = 0;

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue;
            if (++$n > self::MAX_ROWS) {
                $this->fail('Maksimal ' . self::MAX_ROWS . ' baris per impor — sisa baris dilewati.');
                break;
            }

            $zoneName = $this->str($row, 'zona', 'zone', 'area');
            $ids = $zones[mb_strtolower($zoneName)] ?? [];
            if ($zoneName === '' || !$ids) {
                $this->fail("{$line}: zona \"{$zoneName}\" tidak ditemukan.");
                continue;
            }
            if (count($ids) > 1) {
                $this->fail("{$line}: ada lebih dari satu zona bernama \"{$zoneName}\".");
                continue;
            }
            $code = mb_strtoupper($this->str($row, 'kode_cabang', 'cabang', 'kode'));
            if ($code !== '' && !isset($branches[$code])) {
                $this->fail("{$line}: kode cabang \"{$code}\" tidak ditemukan.");
                continue;
            }
            if (array_key_exists($ids[0], $map)) {
                $this->fail("{$line}: zona \"{$zoneName}\" muncul lebih dari sekali di file, dilewati.");
                continue;
            }
            $map[$ids[0]] = $code === '' ? '' : $branches[$code];
        }

        // Baris yang sudah sesuai (tanpa perubahan) tidak dihitung gagal maupun diperbarui.
        $this->updated += $map ? BranchAdmin::applyMap('zones', $map) : 0;
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}
