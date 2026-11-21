<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Default lama verifikasi MyAsistant 24 jam → 1 jam.
 *
 * Mengubah default di config/services.php saja TIDAK cukup: IntegrasiGateway::setting()
 * hanya memakai default bila baris settings-nya belum ada / kosong, sedangkan halaman
 * Pengaturan menyimpan SEMUA kolom sekaligus — instalasi yang pernah menekan "Simpan"
 * (mis. hanya untuk mengubah batas permintaan) sudah menyimpan `integrasi_verifikasi_jam = 24`
 * dan akan tetap 24 jam selamanya.
 *
 * Yang diturunkan hanya nilai yang masih merupakan default lama:
 *   1. nilainya persis "24" (angka lain = pilihan admin, jangan disentuh), DAN
 *   2. tidak ada jejak di system_logs bahwa admin memang MEMILIH 24. IntegrasiSettingController
 *      mencatat `integrasi.settings.updated` dengan metadata before/after hanya untuk kolom yang
 *      BERUBAH; jadi 24 yang sekadar ikut tersimpan dari default tidak pernah tercatat, sedangkan
 *      admin yang menurunkan 48 → 24 meninggalkan catatan dan nilainya dipertahankan.
 *
 * Idempoten. Settings di-pin ke mysql, tapi autoMigrate menjalankan migration ini di kedua DB →
 * proses koneksi yang sedang dimigrasi saja.
 */
return new class extends Migration
{
    private const KEY       = 'integrasi_verifikasi_jam';
    private const LAMA      = '24';
    private const BARU      = '1';
    private const CACHE_KEY = 'setting.' . self::KEY;

    public function up(): void
    {
        if (!Schema::hasTable('settings')) return;

        $row = DB::table('settings')->where('key', self::KEY)->first(['id', 'value']);
        if (!$row || trim((string) $row->value) !== self::LAMA) return;   // belum tersimpan / angka pilihan admin
        if ($this->dipilihAdmin()) return;                                 // 24 memang disengaja

        DB::table('settings')->where('id', $row->id)->update([
            'value'      => self::BARU,
            'updated_at' => now(),
        ]);
        Cache::forget(self::CACHE_KEY);
    }

    public function down(): void
    {
        // Tidak dinaikkan balik: setelah migrasi, nilai 1 tidak bisa dibedakan dari
        // angka yang dipilih admin. Admin bisa menaikkannya lagi dari halaman Pengaturan.
    }

    /** Apakah ada catatan admin mengubah `verifikasi_jam` menjadi 24 (bukan sekadar ikut default)? */
    private function dipilihAdmin(): bool
    {
        try {
            if (!Schema::hasTable('system_logs')) return false;

            $logs = DB::table('system_logs')
                ->where('action', 'integrasi.settings.updated')
                ->where('metadata', 'like', '%verifikasi_jam%')
                ->orderByDesc('id')->limit(50)
                ->pluck('metadata');

            foreach ($logs as $raw) {
                $after = json_decode((string) $raw, true)['after']['verifikasi_jam'] ?? null;
                if ($after === null) continue;
                return trim((string) $after) === self::LAMA;   // perubahan TERAKHIR yang menyentuh kolom ini
            }
        } catch (\Throwable) {
            // tabel log tidak tersedia/berbeda → jatuh ke aturan nilai saja
        }
        return false;
    }
};
