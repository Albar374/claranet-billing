<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Relokasi kini bisa memindahkan ZONA pelanggan juga (toggle mandiri `move_zone`
 * + `new_zone_id`), selain OLT/ODP/MikroTik yang sudah ada. Diset saat buat tiket
 * / aktivasi, diterapkan ke customer saat tiket diselesaikan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('relocation_tickets', function (Blueprint $table) {
            $table->boolean('move_zone')->default(false)->after('move_odp');
            $table->unsignedBigInteger('new_zone_id')->nullable()->after('move_zone');
        });
    }

    public function down(): void
    {
        Schema::table('relocation_tickets', function (Blueprint $table) {
            $table->dropColumn(['move_zone', 'new_zone_id']);
        });
    }
};
