<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Isi kabel fiber = banyak core warna (mis. kabel distribusi 12 core).
 * `cores` = array hex warna berurutan; `color` tetap dipakai sbg warna utama
 * (core pertama) untuk kompatibilitas kabel lama yang satu warna.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('fiber_links', 'cores')) return;
        Schema::table('fiber_links', function (Blueprint $table) {
            $table->json('cores')->nullable()->after('color');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('fiber_links', 'cores')) return;
        Schema::table('fiber_links', function (Blueprint $table) {
            $table->dropColumn('cores');
        });
    }
};
