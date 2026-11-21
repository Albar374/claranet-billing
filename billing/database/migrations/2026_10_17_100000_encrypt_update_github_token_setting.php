<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enkripsi GitHub token update yang masih tersimpan plaintext di settings.
 * Idempoten (lewati nilai berawalan "enc:"). Settings di-pin ke mysql, tapi
 * autoMigrate menjalankan migration ini di kedua DB → proses koneksi yang sedang
 * dimigrasi saja (tabel settings DB B, bila ada, ikut terenkripsi).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('settings')) return;

        $rows = DB::table('settings')->where('key', 'update_github_token')->get(['id', 'value']);
        foreach ($rows as $row) {
            $val = trim((string) $row->value);
            if ($val === '' || str_starts_with($val, 'enc:')) continue;
            DB::table('settings')->where('id', $row->id)->update([
                'value'      => 'enc:' . Crypt::encryptString($val),
                'updated_at' => now(),
            ]);
        }
        Cache::forget('setting.update_github_token');
    }

    public function down(): void
    {
        // Tidak didekripsi balik — menyimpan token plaintext tidak diinginkan.
    }
};
