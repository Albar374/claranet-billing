<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Insert default PPH 21 = 2.5% jika belum ada
        DB::table('settings')->updateOrInsert(
            ['key' => 'pph21_percent'],
            [
                'key'   => 'pph21_percent',
                'value' => '2.5',
                'label' => 'PPH 21 (%)',
                'type'  => 'number',
                'group' => 'kemitraan',
            ]
        );

        // Bersihkan cache helper agar setting() langsung baca nilai baru
        Cache::forget('setting.pph21_percent');
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'pph21_percent')->delete();
        Cache::forget('setting.pph21_percent');
    }
};
