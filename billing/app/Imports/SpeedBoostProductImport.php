<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Imports\Concerns\LayananImportRow;
use App\Models\SpeedBoost;
use App\Support\Features\Boost;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Produk Speed Boost.
 * Kolom: nama*, deskripsi, upload, download, profil_mikrotik, durasi_jam*, harga*, urutan, aktif.
 * - Kunci alami: NAMA produk (tanpa beda huruf besar/kecil): sudah ada → DIPERBARUI, belum ada → dibuat.
 * - Aturan sama dengan form produk: salah satu kecepatan diisi → yang lain disamakan; kecepatan atau profil MikroTik
 *   wajib ada; satuan dinormalkan gaya RouterOS (512k, 50M, 1G). Tidak menghapus data / mengubah jaringan.
 */
class SpeedBoostProductImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, LayananImportRow;

    private const RATE = '/^\d+(?:\.\d+)?[kKmMgG]?$/';

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    /** Satuan gaya RouterOS: "512k", "50M", "1G". '' → null (sama dengan BoostAdminController). */
    public static function normRate(string $r): ?string
    {
        if ($r === '') return null;
        $unit = substr($r, -1);
        if (ctype_digit($unit)) return $r;
        return substr($r, 0, -1) . (strtolower($unit) === 'k' ? 'k' : strtoupper($unit));
    }

    public function collection(Collection $rows): void
    {
        if (!Boost::ready()) {
            $this->errors[] = 'Tabel Speed Boost belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }

        $existing = [];
        foreach (SpeedBoost::query()->orderBy('id')->get() as $b) {
            $existing[mb_strtolower(trim((string) $b->name))] ??= $b;
        }
        $seen = [];

        foreach ($rows as $i => $row) {
            $row  = $row instanceof Collection ? $row->toArray() : (array) $row;
            $line = 'Baris ' . ($i + 2);
            if ($this->blank($row)) continue;

            $name = $this->str($row, 'nama', 'name', 'nama_produk');
            if ($name === '' || mb_strlen($name) > 120) { $this->fail("{$line}: kolom 'nama' wajib diisi (maks 120 karakter)."); continue; }
            $key = mb_strtolower($name);
            if (isset($seen[$key])) { $this->fail("{$line}: produk '{$name}' muncul lebih dari sekali di file, dilewati."); continue; }

            $up   = $this->str($row, 'upload', 'rate_limit_up', 'kecepatan_upload');
            $down = $this->str($row, 'download', 'rate_limit_down', 'kecepatan_download');
            if (($up !== '' && (strlen($up) > 20 || !preg_match(self::RATE, $up))) || ($down !== '' && (strlen($down) > 20 || !preg_match(self::RATE, $down)))) {
                $this->fail("{$line}: format kecepatan seperti \"50M\", \"512k\" atau \"1G\"."); continue;
            }
            if ($up === '' && $down !== '') $up = $down;
            if ($down === '' && $up !== '') $down = $up;
            $profile = $this->str($row, 'profil_mikrotik', 'mikrotik_profile', 'profil');
            if (mb_strlen($profile) > 100) { $this->fail("{$line}: profil_mikrotik maks 100 karakter."); continue; }
            if ($up === '' && $profile === '') {
                $this->fail("{$line}: isi kecepatan boost (wajib untuk RADIUS & IP statis) atau profil_mikrotik."); continue;
            }

            $hours = $this->intOrNull($row, 'durasi_jam', 'duration_hours', 'durasi');
            if ($hours === null || $hours === false || $hours < 1 || $hours > 8760) { $this->fail("{$line}: durasi_jam wajib bilangan bulat 1–8760."); continue; }
            $price = $this->numOrNull($row, 'harga', 'price');
            if ($price === null || $price === false || $price < 0 || $price > 100000000) { $this->fail("{$line}: harga wajib angka 0–100.000.000."); continue; }
            $sort = $this->intOrNull($row, 'urutan', 'sort_order', 'sort');
            if ($sort === false || ($sort !== null && ($sort < 0 || $sort > 9999))) { $this->fail("{$line}: urutan harus bilangan bulat 0–9999."); continue; }
            $desc = $this->str($row, 'deskripsi', 'description', 'keterangan');
            if (mb_strlen($desc) > 1000) { $this->fail("{$line}: deskripsi maks 1000 karakter."); continue; }

            $data = [
                'name'             => $name,
                'description'      => $desc !== '' ? $desc : null,
                'rate_limit_up'    => self::normRate($up),
                'rate_limit_down'  => self::normRate($down),
                'mikrotik_profile' => $profile !== '' ? $profile : null,
                'duration_hours'   => $hours,
                'price'            => round($price, 2),
                'is_active'        => $this->flag($row, true, 'aktif', 'is_active'),
                'sort_order'       => (int) ($sort ?? 0),
            ];

            if ($b = $existing[$key] ?? null) {
                $b->update($data);
                $this->updated++;
            } else {
                $existing[$key] = SpeedBoost::create($data);
                $this->imported++;
            }
            $seen[$key] = true;
        }
    }
}
