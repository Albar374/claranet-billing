<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Tambah regional_id (nullable) ke zona. Hanya relevan untuk zona ISP
     * (reseller_id null); zona reseller tidak memakai regional. Zona lama tanpa
     * regional tetap berjalan & dianggap berlaku di semua regional. Hidup di
     * kedua DB lewat autoMigrate.
     */
    public function up(): void
    {
        Schema::table('zones', function (Blueprint $table) {
            if (!Schema::hasColumn('zones', 'regional_id')) {
                $table->unsignedBigInteger('regional_id')->nullable()->after('reseller_id');
                $table->index('regional_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('zones', function (Blueprint $table) {
            if (Schema::hasColumn('zones', 'regional_id')) {
                $table->dropIndex(['regional_id']);
                $table->dropColumn('regional_id');
            }
        });
    }
};
