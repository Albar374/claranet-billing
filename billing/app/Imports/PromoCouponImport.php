<?php
namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\Package;
use App\Models\PromoCoupon;
use App\Models\PromoReferralCode;
use App\Support\Features\Promo;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Kode Promo / Kupon (Fitur Promo).
 * Kolom: kode*, nama*, deskripsi, tipe (persen|nominal), nilai*, maks_potongan, berlaku_dari, berlaku_sampai,
 *        kuota_total, kuota_per_pelanggan, paket, khusus_pelanggan_baru, jumlah_bulan, aktif.
 * - Dicocokkan dengan KODE (dinormalisasi huruf besar): sudah ada → DIPERBARUI (jumlah pemakaian tidak diubah),
 *   belum ada → dibuat. Kode yang bentrok dengan kode referal pelanggan dilewati.
 * - Paket dicocokkan dengan NAMA paket (case-insensitive), pisahkan dengan koma; kosong = semua paket.
 * - Tidak pernah menghapus data.
 */
class PromoCouponImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!Promo::ready()) {
            $this->errors[] = 'Tabel promo belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }

        $existing = PromoCoupon::all()->keyBy('code');
        // Nama paket (lowercase) => id; paket ISP (reseller_id NULL) diutamakan bila nama kembar.
        $packages = [];
        foreach (Package::orderByRaw('reseller_id IS NULL DESC')->orderBy('id')->get(['id', 'name', 'reseller_id']) as $p) {
            $packages[mb_strtolower(trim((string) $p->name))] ??= $p->id;
        }
        $seen = [];

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);

            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue; // baris kosong
            }

            $code = Promo::normalize($this->str($row, 'kode', 'code', 'kode_promo'));
            if (strlen($code) < 3 || strlen($code) > 40) {
                $this->fail("{$line}: kolom 'kode' wajib diisi, 3–40 karakter (huruf/angka/_/-).");
                continue;
            }
            if (isset($seen[$code])) {
                $this->fail("{$line}: kode '{$code}' muncul lebih dari sekali di file, dilewati.");
                continue;
            }
            if (PromoReferralCode::where('code', $code)->exists()) {
                $this->fail("{$line}: kode '{$code}' bentrok dengan kode referal pelanggan, dilewati.");
                continue;
            }

            $name = $this->str($row, 'nama', 'name');
            if ($name === '' || mb_strlen($name) > 150) {
                $this->fail("{$line}: kolom 'nama' wajib diisi (maks 150 karakter).");
                continue;
            }

            $typeRaw = mb_strtolower($this->str($row, 'tipe', 'type', 'jenis'));
            $type = match (true) {
                $typeRaw === '' , in_array($typeRaw, ['persen', 'percent', '%', 'persentase'], true) => 'percent',
                in_array($typeRaw, ['nominal', 'rp', 'rupiah', 'potongan'], true)                   => 'nominal',
                default => null,
            };
            if (!$type) {
                $this->fail("{$line}: tipe '{$typeRaw}' tidak dikenal (pilihan: persen, nominal).");
                continue;
            }

            $value = $this->num($this->cell($row, 'nilai', 'value', 'diskon'));
            if ($value === null || $value < 0.01 || ($type === 'percent' && $value > 100)) {
                $this->fail("{$line}: nilai wajib diisi" . ($type === 'percent' ? ' (0,01–100 untuk persen).' : ' (> 0).'));
                continue;
            }

            $maxRaw = $this->str($row, 'maks_potongan', 'max_discount', 'maksimal_potongan');
            $maxDiscount = null;
            if ($type === 'percent' && $maxRaw !== '') {
                $maxDiscount = $this->num($this->cell($row, 'maks_potongan', 'max_discount', 'maksimal_potongan'));
                if ($maxDiscount === null || $maxDiscount < 0) {
                    $this->fail("{$line}: maks_potongan tidak valid.");
                    continue;
                }
            }

            $fromRaw  = $this->str($row, 'berlaku_dari', 'valid_from', 'mulai');
            $untilRaw = $this->str($row, 'berlaku_sampai', 'valid_until', 'sampai');
            $from  = $fromRaw === '' ? null : $this->date($this->cell($row, 'berlaku_dari', 'valid_from', 'mulai'));
            $until = $untilRaw === '' ? null : $this->date($this->cell($row, 'berlaku_sampai', 'valid_until', 'sampai'));
            if (($fromRaw !== '' && !$from) || ($untilRaw !== '' && !$until)) {
                $this->fail("{$line}: format tanggal tidak valid (pakai YYYY-MM-DD atau DD/MM/YYYY).");
                continue;
            }
            if ($from && $until && $until < $from) {
                $this->fail("{$line}: berlaku_sampai tidak boleh sebelum berlaku_dari.");
                continue;
            }

            $quotaTotal = $this->intOrNull($row, 'kuota_total', 'quota_total', 'kuota');
            if ($quotaTotal === false || ($quotaTotal !== null && $quotaTotal < 1)) {
                $this->fail("{$line}: kuota_total harus angka ≥ 1 (kosong = tak terbatas).");
                continue;
            }
            $perCustomer = $this->intOrNull($row, 'kuota_per_pelanggan', 'quota_per_customer');
            $perCustomer = $perCustomer ?? 1;
            if ($perCustomer === false || $perCustomer < 1 || $perCustomer > 100) {
                $this->fail("{$line}: kuota_per_pelanggan harus angka 1–100.");
                continue;
            }
            $months = $this->intOrNull($row, 'jumlah_bulan', 'months', 'bulan');
            $months = $months ?? 1;
            if ($months === false || $months < 1 || $months > 36) {
                $this->fail("{$line}: jumlah_bulan harus angka 1–36.");
                continue;
            }

            // Paket (nama, dipisah koma/titik koma)
            $packageIds = [];
            $unknown    = [];
            $pkgRaw     = $this->str($row, 'paket', 'packages', 'package');
            foreach (preg_split('/[,;|]/', $pkgRaw) ?: [] as $pn) {
                $pn = trim($pn);
                if ($pn === '') continue;
                $id = $packages[mb_strtolower($pn)] ?? null;
                if ($id) {
                    $packageIds[] = $id;
                } else {
                    $unknown[] = $pn;
                }
            }
            if ($unknown) {
                $this->fail("{$line}: paket tidak ditemukan: " . implode(', ', $unknown) . ' (lihat sheet Paket).');
                continue;
            }

            $desc = $this->str($row, 'deskripsi', 'description', 'keterangan');

            $data = [
                'code'               => $code,
                'name'               => $name,
                'description'        => $desc !== '' ? mb_substr($desc, 0, 1000) : null,
                'type'               => $type,
                'value'              => $value,
                'max_discount'       => $maxDiscount,
                'valid_from'         => $from,
                'valid_until'        => $until,
                'quota_total'        => $quotaTotal,
                'quota_per_customer' => $perCustomer,
                'package_ids'        => array_values(array_unique($packageIds)) ?: null,
                'new_customer_only'  => $this->bool($row['khusus_pelanggan_baru'] ?? $row['new_customer_only'] ?? null, false),
                'months'             => $months,
                'is_active'          => $this->bool($row['aktif'] ?? $row['is_active'] ?? null, true),
            ];

            if ($coupon = $existing[$code] ?? null) {
                $coupon->update($data);
            } else {
                $existing[$code] = PromoCoupon::create($data + ['created_by' => auth()->id()]);
            }
            $seen[$code] = true;
            $this->imported++;
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }

    /** Nilai mentah kolom pertama yang terisi (angka Excel tetap angka, agar 1.5 tidak terbaca ribuan). */
    private function cell(array $row, string ...$keys): mixed
    {
        foreach ($keys as $k) {
            $v = $row[$k] ?? null;
            if ($v !== null && trim((string) $v) !== '') {
                return is_string($v) ? trim($v) : $v;
            }
        }
        return null;
    }

    /** Bilangan bulat opsional: null bila kosong, false bila tidak valid. */
    private function intOrNull(array $row, string ...$keys): int|false|null
    {
        $raw = $this->cell($row, ...$keys);
        if ($raw === null) {
            return null;
        }
        $n = $this->num($raw);
        if ($n === null || floor($n) != $n) {
            return false;
        }
        return (int) $n;
    }
}
