<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Samakan PAKET ADMIN/PERUSAHAAN (reseller_id IS NULL) antara Perusahaan A (mysql)
 * & B (mysql_b) dengan ID identik.
 *
 *   php artisan app:sync-packages-to-b [--dry-run]
 *
 * Langkah:
 *  1. Rekonsiliasi: paket admin yang HANYA ada di B (id belum ada di A) → salin ke A
 *     (agar pelanggan B yang mereferensikan package_id itu tetap valid setelah sync).
 *  2. Mirror: semua paket admin A → B (updateOrInsert by id).
 *  3. Bersihkan: paket admin di B yang id-nya tak ada di A dihapus HANYA bila tak
 *     dipakai pelanggan B (aman; kalau dipakai, sudah terangkat ke A di langkah 1).
 *
 * Paket RESELLER (reseller_id terisi) TIDAK disentuh (FK reseller per-perusahaan).
 */
class SyncPackagesToCompanyB extends Command
{
    protected $signature   = 'app:sync-packages-to-b {--dry-run : Hanya tampilkan rencana perubahan}';
    protected $description = 'Samakan paket admin (reseller_id null) antara Perusahaan A & B dengan id identik.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $A   = CompanyContext::CONNECTION_A;
        $B   = CompanyContext::CONNECTION_B;

        $adminA = DB::connection($A)->table('packages')->whereNull('reseller_id')->get()->keyBy('id');
        $adminB = DB::connection($B)->table('packages')->whereNull('reseller_id')->get()->keyBy('id');

        $this->info("Sync paket admin: {$A} ↔ {$B}" . ($dry ? ' (DRY RUN)' : ''));
        $this->line("Paket admin A: " . $adminA->keys()->implode(', ') . ' | B: ' . $adminB->keys()->implode(', '));

        // 1. Paket admin B-only → salin ke A (id belum dipakai di A)
        $lifted = 0;
        foreach ($adminB as $id => $row) {
            if ($adminA->has($id)) continue;
            // id sudah terpakai di A oleh paket lain (mis. paket reseller)? cek tabel penuh.
            $idExistsInA = DB::connection($A)->table('packages')->where('id', $id)->exists();
            if ($idExistsInA) {
                $this->warn("  ! Paket B#{$id} '{$row->name}' tak bisa diangkat ke A (id {$id} sudah dipakai baris lain di A). Lewati.");
                continue;
            }
            $this->line("  + Angkat paket B#{$id} '{$row->name}' → A");
            if (!$dry) {
                DB::connection($A)->table('packages')->insert((array) $row);
            }
            $lifted++;
        }

        // Refresh daftar A setelah pengangkatan
        if (!$dry && $lifted) {
            $adminA = DB::connection($A)->table('packages')->whereNull('reseller_id')->get()->keyBy('id');
        }

        // 2. Mirror semua paket admin A → B (updateOrInsert by id)
        $mirrored = 0;
        foreach ($adminA as $id => $row) {
            $this->line("  ⇒ Mirror paket A#{$id} '{$row->name}' → B");
            if (!$dry) {
                DB::connection($B)->table('packages')->updateOrInsert(['id' => $id], (array) $row);
            }
            $mirrored++;
        }

        // 3. Hapus paket admin B yang tak ada di A & tidak dipakai pelanggan B
        $removed = 0;
        $aIds = $adminA->keys()->all();
        foreach ($adminB as $id => $row) {
            if (in_array($id, $aIds, true)) continue;
            $usedInB = DB::connection($B)->table('customers')->where('package_id', $id)->exists();
            if ($usedInB) {
                $this->warn("  ! Paket admin B#{$id} '{$row->name}' tak ada di A tapi DIPAKAI pelanggan B — dibiarkan.");
                continue;
            }
            $this->line("  - Hapus paket admin B#{$id} '{$row->name}' (tak ada di A, tak dipakai)");
            if (!$dry) {
                DB::connection($B)->table('packages')->where('id', $id)->delete();
            }
            $removed++;
        }

        $this->newLine();
        $this->info("Selesai. Diangkat ke A: {$lifted} · Mirror ke B: {$mirrored} · Dihapus di B: {$removed}");
        return self::SUCCESS;
    }
}
