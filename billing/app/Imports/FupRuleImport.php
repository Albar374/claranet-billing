<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Imports\Concerns\LayananImportRow;
use App\Support\Features\Fup\Fup;
use App\Support\Features\Fup\Models\FupRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Aturan FUP per Paket (FUP & Night Boost).
 * Kolom: paket*, aktif, kuota_gb, throttle_upload, throttle_download, malam_aktif, malam_mulai, malam_selesai,
 *        malam_upload, malam_download, malam_tidak_dihitung, malam_saat_throttle.
 * - Kunci alami: PAKET (nama, tanpa beda huruf besar/kecil; paket ISP diutamakan bila nama kembar) — satu aturan
 *   per paket (fup_rules.package_id unik): sudah ada → DIPERBARUI, belum ada → dibuat.
 * - Validasi sama dengan form "Atur" di halaman FUP. Berlaku pada putaran fup:run berikutnya. Tidak menghapus data.
 */
class FupRuleImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, LayananImportRow;

    private const RATE = '/^\d+(?:[.,]\d+)?[kKmMgG]?$/';

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!Fup::ready()) {
            $this->errors[] = 'Tabel FUP belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }

        $packages = $this->packageMap();
        $existing = FupRule::query()->pluck('id', 'package_id')->all();
        $seen = [];

        foreach ($rows as $i => $row) {
            $row  = $row instanceof Collection ? $row->toArray() : (array) $row;
            $line = 'Baris ' . ($i + 2);
            if ($this->blank($row)) continue;

            $pkgName = $this->str($row, 'paket', 'package', 'nama_paket');
            if ($pkgName === '') { $this->fail("{$line}: kolom 'paket' wajib diisi."); continue; }
            $pkgId = $packages[mb_strtolower($pkgName)] ?? null;
            if (!$pkgId) { $this->fail("{$line}: paket '{$pkgName}' tidak ditemukan (lihat sheet Paket)."); continue; }
            if (isset($seen[$pkgId])) { $this->fail("{$line}: paket '{$pkgName}' muncul lebih dari sekali di file, dilewati."); continue; }

            $quota = $this->numOrNull($row, 'kuota_gb', 'kuota');
            if ($quota === false || ($quota !== null && ($quota < 0 || $quota > 1000000))) {
                $this->fail("{$line}: kuota_gb harus angka 0–1.000.000 (kosong/0 = tanpa kuota)."); continue;
            }
            $quota = (float) ($quota ?? 0);

            $tu = $this->str($row, 'throttle_upload', 'throttle_rate_up');
            $td = $this->str($row, 'throttle_download', 'throttle_rate_down');
            $nu = $this->str($row, 'malam_upload', 'night_rate_up');
            $nd = $this->str($row, 'malam_download', 'night_rate_down');
            $bad = null;
            foreach (['throttle_upload' => $tu, 'throttle_download' => $td, 'malam_upload' => $nu, 'malam_download' => $nd] as $col => $v) {
                if ($v !== '' && (mb_strlen($v) > 20 || !preg_match(self::RATE, $v))) { $bad = $col; break; }
            }
            if ($bad) { $this->fail("{$line}: format {$bad} tidak valid (contoh 2M, 512k, 1G)."); continue; }
            if ($quota > 0 && ($tu === '' || $td === '')) {
                $this->fail("{$line}: kuota diisi — throttle_upload & throttle_download wajib diisi."); continue;
            }

            $night = $this->flag($row, false, 'malam_aktif', 'night_enabled');
            $nsRaw = $this->cell($row, 'malam_mulai', 'night_start');
            $neRaw = $this->cell($row, 'malam_selesai', 'night_end');
            $ns = $nsRaw === null ? '' : (string) $this->time($nsRaw);
            $ne = $neRaw === null ? '' : (string) $this->time($neRaw);
            if (($nsRaw !== null && $ns === '') || ($neRaw !== null && $ne === '')) {
                $this->fail("{$line}: jam malam tidak valid (format HH:MM, contoh 23:00)."); continue;
            }
            if ($night && ($ns === '' || $ne === '' || $ns === $ne)) {
                $this->fail("{$line}: jendela malam aktif — malam_mulai & malam_selesai wajib diisi dan berbeda."); continue;
            }
            if ($night && ($nu === '') !== ($nd === '')) {
                $this->fail("{$line}: kecepatan malam — isi malam_upload & malam_download, atau kosongkan keduanya."); continue;
            }
            $uncounted = $this->flag($row, false, 'malam_tidak_dihitung', 'night_uncounted');
            if ($night && $nu === '' && !$uncounted) {
                $this->fail("{$line}: jendela malam aktif — isi kecepatan malam dan/atau malam_tidak_dihitung = ya."); continue;
            }

            FupRule::updateOrCreate(['package_id' => $pkgId], [
                'is_active'           => $this->flag($row, true, 'aktif', 'is_active'),
                'quota_gb'            => $quota > 0 ? $quota : null,
                'throttle_rate_up'    => $tu !== '' ? $tu : null,
                'throttle_rate_down'  => $td !== '' ? $td : null,
                'night_enabled'       => $night,
                'night_start'         => $ns !== '' ? $ns : null,
                'night_end'           => $ne !== '' ? $ne : null,
                'night_rate_up'       => $nu !== '' ? $nu : null,
                'night_rate_down'     => $nd !== '' ? $nd : null,
                'night_uncounted'     => $uncounted,
                'night_for_throttled' => $this->flag($row, true, 'malam_saat_throttle', 'night_for_throttled'),
            ]);
            $seen[$pkgId] = true;
            isset($existing[$pkgId]) ? $this->updated++ : $this->imported++;
        }

        if ($this->imported + $this->updated > 0) {
            Log::info('[FUP] user=' . auth()->id() . " import aturan: {$this->imported} baru, {$this->updated} diperbarui");
        }
    }
}
