<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `maps_url` = link Google Maps ASLI yang di-paste operator saat menambah
 * calon pelanggan / pelanggan. Ini link UTAMA untuk dibagikan (dikirim ke
 * tiket teknisi, tombol share di detail tiket & detail pelanggan) — BUKAN
 * link yang direkonstruksi dari koordinat hasil ekstraksi (?q=lat,lng).
 * Koordinat (latitude/longitude) tetap dipakai untuk preview peta.
 *
 * Auto-replicated ke mysql_b lewat AppServiceProvider::autoMigrate().
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['customers', 'prospect_customers'] as $tbl) {
            if (Schema::hasTable($tbl) && !Schema::hasColumn($tbl, 'maps_url')) {
                Schema::table($tbl, function (Blueprint $table) {
                    $table->string('maps_url', 2048)->nullable()->after('longitude');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['customers', 'prospect_customers'] as $tbl) {
            if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'maps_url')) {
                Schema::table($tbl, function (Blueprint $table) {
                    $table->dropColumn('maps_url');
                });
            }
        }
    }
};
