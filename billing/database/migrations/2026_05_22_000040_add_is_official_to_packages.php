<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah flag is_official ke packages.
     * - reseller_id NULL + is_official = true → paket muncul di portal SEMUA reseller
     *   dan profile MikroTik-nya otomatis tersinkron ke MikroTik reseller.
     * - reseller_id NULL + is_official = false → paket internal admin (hanya untuk
     *   pelanggan utama admin, tidak tampil di reseller).
     */
    public function up(): void
    {
        if (!Schema::hasTable('packages') || Schema::hasColumn('packages', 'is_official')) return;

        Schema::table('packages', function (Blueprint $t) {
            $t->boolean('is_official')->default(false)->after('is_active');
            $t->index('is_official');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('packages') || !Schema::hasColumn('packages', 'is_official')) return;
        Schema::table('packages', function (Blueprint $t) {
            try { $t->dropIndex(['is_official']); } catch (\Throwable) {}
            $t->dropColumn('is_official');
        });
    }
};
