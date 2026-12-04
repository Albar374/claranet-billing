<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Imports\Concerns\LayananImportRow;
use App\Models\SpeedBoost;
use App\Support\Features\Loyalty\Loyalty;
use App\Support\Features\Loyalty\LoyaltyReward;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Katalog Hadiah Poin Loyalitas.
 * Kolom: nama*, deskripsi, tipe* (saldo | boost | potongan_tagihan), poin*, nilai, speed_boost, urutan, aktif.
 * - Kunci alami: NAMA hadiah (tanpa beda huruf besar/kecil): sudah ada → DIPERBARUI, belum ada → dibuat.
 * - Aturan sama dengan form hadiah: tipe boost wajib speed_boost (nama produk Speed Boost) & nilai = 0;
 *   tipe saldo / potongan_tagihan wajib nilai (Rp) > 0. Tidak menghapus data.
 */
class LoyaltyRewardImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, LayananImportRow;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    /** Teks tipe di file → kunci LoyaltyReward::TYPES. */
    public static function parseType(string $raw): ?string
    {
        $s = str_replace([' ', '-'], '_', mb_strtolower(trim($raw)));
        return match (true) {
            in_array($s, ['saldo', 'wallet'], true) => 'saldo',
            in_array($s, ['boost', 'speed_boost', 'voucher_speed_boost'], true) => 'boost',
            in_array($s, ['invoice_discount', 'potongan_tagihan', 'potongan', 'diskon_tagihan'], true) => 'invoice_discount',
            default => null,
        };
    }

    public static function typeLabel(string $type): string
    {
        return $type === 'invoice_discount' ? 'potongan_tagihan' : $type;
    }

    public function collection(Collection $rows): void
    {
        if (!Loyalty::ready()) {
            $this->errors[] = 'Tabel Poin Loyalitas belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }

        $existing = [];
        foreach (LoyaltyReward::query()->orderBy('id')->get() as $r) {
            $existing[mb_strtolower(trim((string) $r->name))] ??= $r;
        }
        $boosts = [];
        if (Schema::hasTable('speed_boosts')) {
            foreach (SpeedBoost::query()->orderBy('id')->get(['id', 'name']) as $b) {
                $boosts[mb_strtolower(trim((string) $b->name))] ??= (int) $b->id;
            }
        }
        $seen = [];

        foreach ($rows as $i => $row) {
            $row  = $row instanceof Collection ? $row->toArray() : (array) $row;
            $line = 'Baris ' . ($i + 2);
            if ($this->blank($row)) continue;

            $name = $this->str($row, 'nama', 'name', 'nama_hadiah');
            if ($name === '' || mb_strlen($name) > 120) { $this->fail("{$line}: kolom 'nama' wajib diisi (maks 120 karakter)."); continue; }
            $key = mb_strtolower($name);
            if (isset($seen[$key])) { $this->fail("{$line}: hadiah '{$name}' muncul lebih dari sekali di file, dilewati."); continue; }

            $typeRaw = $this->str($row, 'tipe', 'type', 'jenis');
            $type = self::parseType($typeRaw);
            if (!$type) { $this->fail("{$line}: tipe '{$typeRaw}' tidak dikenal (pilihan: saldo, boost, potongan_tagihan)."); continue; }

            $points = $this->intOrNull($row, 'poin', 'points');
            if ($points === null || $points === false || $points < 1 || $points > 10000000) { $this->fail("{$line}: poin wajib bilangan bulat 1–10.000.000."); continue; }
            $value = $this->intOrNull($row, 'nilai', 'value', 'nilai_rp');
            if ($value === false || ($value !== null && ($value < 0 || $value > 100000000))) { $this->fail("{$line}: nilai harus bilangan bulat 0–100.000.000."); continue; }
            $sort = $this->intOrNull($row, 'urutan', 'sort');
            if ($sort === false || ($sort !== null && ($sort < 0 || $sort > 9999))) { $this->fail("{$line}: urutan harus bilangan bulat 0–9999."); continue; }
            $desc = $this->str($row, 'deskripsi', 'description', 'keterangan');
            if (mb_strlen($desc) > 500) { $this->fail("{$line}: deskripsi maks 500 karakter."); continue; }

            $boostId = null;
            if ($type === 'boost') {
                $boostName = $this->str($row, 'speed_boost', 'produk_boost', 'boost');
                if ($boostName === '') { $this->fail("{$line}: tipe boost — kolom speed_boost (nama produk Speed Boost) wajib diisi."); continue; }
                $boostId = $boosts[mb_strtolower($boostName)] ?? null;
                if (!$boostId) { $this->fail("{$line}: produk Speed Boost '{$boostName}' tidak ditemukan (lihat sheet Speed Boost)."); continue; }
                $value = 0;
            } elseif ((int) $value <= 0) {
                $this->fail("{$line}: nilai (Rp) wajib diisi untuk hadiah saldo / potongan tagihan."); continue;
            }

            $data = [
                'name'           => $name,
                'description'    => $desc !== '' ? $desc : null,
                'type'           => $type,
                'points'         => $points,
                'value'          => (int) $value,
                'speed_boost_id' => $boostId,
                'sort'           => (int) ($sort ?? 0),
                'is_active'      => $this->flag($row, true, 'aktif', 'is_active'),
            ];

            if ($r = $existing[$key] ?? null) {
                $r->update($data);
                $this->updated++;
            } else {
                $existing[$key] = LoyaltyReward::create($data);
                $this->imported++;
            }
            $seen[$key] = true;
        }
    }
}
