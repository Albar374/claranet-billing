<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Imports\Concerns\LayananImportRow;
use App\Support\Features\Fup\Fup;
use App\Support\Features\Fup\Models\FupTopup;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Produk Tambahan Kuota FUP.
 * Kolom: nama*, deskripsi, paket, kuota_gb*, harga*, berlaku_hari, urutan, aktif.
 * - Kunci alami: NAMA + PAKET (nama tanpa beda huruf besar/kecil; paket kosong = semua paket ber-FUP):
 *   sudah ada → DIPERBARUI, belum ada → dibuat. Validasi sama dengan form produk di halaman FUP. Tidak menghapus data.
 */
class FupTopupImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, LayananImportRow;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public static function key(string $name, ?int $packageId): string
    {
        return mb_strtolower(trim($name)) . '|' . (int) $packageId;
    }

    public function collection(Collection $rows): void
    {
        if (!Fup::ready()) {
            $this->errors[] = 'Tabel FUP belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }

        $packages = $this->packageMap();
        $existing = [];
        foreach (FupTopup::query()->orderBy('id')->get() as $t) {
            $existing[self::key((string) $t->name, $t->package_id)] ??= $t;
        }
        $seen = [];

        foreach ($rows as $i => $row) {
            $row  = $row instanceof Collection ? $row->toArray() : (array) $row;
            $line = 'Baris ' . ($i + 2);
            if ($this->blank($row)) continue;

            $name = $this->str($row, 'nama', 'name', 'nama_produk');
            if ($name === '' || mb_strlen($name) > 120) { $this->fail("{$line}: kolom 'nama' wajib diisi (maks 120 karakter)."); continue; }

            $pkgName = $this->str($row, 'paket', 'package');
            $pkgId = null;
            if ($pkgName !== '' && !in_array(mb_strtolower($pkgName), ['semua', 'semua paket', 'all'], true)) {
                $pkgId = $packages[mb_strtolower($pkgName)] ?? null;
                if (!$pkgId) { $this->fail("{$line}: paket '{$pkgName}' tidak ditemukan (lihat sheet Paket; kosongkan untuk semua paket)."); continue; }
            }
            $key = self::key($name, $pkgId);
            if (isset($seen[$key])) { $this->fail("{$line}: produk '{$name}' (paket yang sama) muncul lebih dari sekali di file, dilewati."); continue; }

            $gb = $this->numOrNull($row, 'kuota_gb', 'gb', 'kuota');
            if ($gb === null || $gb === false || $gb < 0.1 || $gb > 100000) { $this->fail("{$line}: kuota_gb wajib angka 0,1–100.000."); continue; }
            $price = $this->numOrNull($row, 'harga', 'price');
            if ($price === null || $price === false || $price < 0 || $price > 100000000) { $this->fail("{$line}: harga wajib angka 0–100.000.000."); continue; }
            $days = $this->intOrNull($row, 'berlaku_hari', 'days', 'hari');
            if ($days === false || ($days !== null && ($days < 0 || $days > 366))) { $this->fail("{$line}: berlaku_hari harus bilangan bulat 0–366 (0 = sampai akhir periode)."); continue; }
            $sort = $this->intOrNull($row, 'urutan', 'sort');
            if ($sort === false || ($sort !== null && ($sort < -1000 || $sort > 1000))) { $this->fail("{$line}: urutan harus bilangan bulat -1000–1000."); continue; }
            $desc = $this->str($row, 'deskripsi', 'description', 'keterangan');
            if (mb_strlen($desc) > 1000) { $this->fail("{$line}: deskripsi maks 1000 karakter."); continue; }

            $data = [
                'name'        => $name,
                'description' => $desc !== '' ? $desc : null,
                'package_id'  => $pkgId,
                'gb'          => round($gb, 2),
                'price'       => round($price, 2),
                'days'        => (int) ($days ?? 0),
                'sort'        => (int) ($sort ?? 0),
                'is_active'   => $this->flag($row, true, 'aktif', 'is_active'),
            ];

            if ($t = $existing[$key] ?? null) {
                $t->update($data);
                $this->updated++;
            } else {
                $existing[$key] = FupTopup::create($data);
                $this->imported++;
            }
            $seen[$key] = true;
        }
    }
}
