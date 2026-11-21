<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom reseller_id ke addons.
     * - NULL = milik admin (default lama, tampil di semua tempat admin).
     * - integer = milik reseller tsb, hanya tampil di portal reseller pemilik
     *   saat input/edit pelanggan & calon pelanggan.
     */
    public function up(): void
    {
        if (!Schema::hasTable('addons') || Schema::hasColumn('addons', 'reseller_id')) return;

        Schema::table('addons', function (Blueprint $t) {
            $t->foreignId('reseller_id')->nullable()->after('id')->constrained('resellers')->nullOnDelete();
            $t->index('reseller_id');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('addons') || !Schema::hasColumn('addons', 'reseller_id')) return;
        Schema::table('addons', function (Blueprint $t) {
            try { $t->dropForeign(['reseller_id']); } catch (\Throwable) {}
            try { $t->dropIndex(['reseller_id']); } catch (\Throwable) {}
            $t->dropColumn('reseller_id');
        });
    }
};
