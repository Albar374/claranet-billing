<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Tambah regional_id (nullable) ke calon pelanggan (prospect_customers),
     * mengikuti kolom regional pada packages & customers. Hidup di kedua DB
     * lewat autoMigrate. Data lama tanpa regional tetap berjalan.
     */
    public function up(): void
    {
        Schema::table('prospect_customers', function (Blueprint $table) {
            if (!Schema::hasColumn('prospect_customers', 'regional_id')) {
                $table->unsignedBigInteger('regional_id')->nullable()->after('zone_id');
                $table->index('regional_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('prospect_customers', function (Blueprint $table) {
            if (Schema::hasColumn('prospect_customers', 'regional_id')) {
                $table->dropIndex(['regional_id']);
                $table->dropColumn('regional_id');
            }
        });
    }
};
