<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Fitur "Regional Paket": pengelompokan wilayah/regional untuk paket internet
     * dan pelanggan. Tabel hidup di kedua DB (Perusahaan A & B) lewat autoMigrate.
     * Kolom regional_id pada packages & customers nullable — pelanggan/paket lama
     * yang belum punya regional tetap berjalan normal.
     */
    public function up(): void
    {
        Schema::create('regionals', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('code', 50)->nullable();
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('packages', function (Blueprint $table) {
            if (!Schema::hasColumn('packages', 'regional_id')) {
                $table->unsignedBigInteger('regional_id')->nullable()->after('reseller_id');
                $table->index('regional_id');
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'regional_id')) {
                $table->unsignedBigInteger('regional_id')->nullable()->after('zone_id');
                $table->index('regional_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            if (Schema::hasColumn('packages', 'regional_id')) {
                $table->dropIndex(['regional_id']);
                $table->dropColumn('regional_id');
            }
        });
        Schema::table('customers', function (Blueprint $table) {
            if (Schema::hasColumn('customers', 'regional_id')) {
                $table->dropIndex(['regional_id']);
                $table->dropColumn('regional_id');
            }
        });
        Schema::dropIfExists('regionals');
    }
};
