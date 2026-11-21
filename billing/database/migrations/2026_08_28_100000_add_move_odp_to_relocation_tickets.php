<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pindah ODP jadi toggle MANDIRI (`move_odp`), lepas dari `move_olt`. Sebelumnya
 * ODP hanya bisa diubah saat "Pindah OLT" aktif → padahal pelanggan bisa pindah
 * ODP tanpa ganti OLT. Backfill: tiket in-flight yang sudah set new_odp_id lewat
 * move_olt → tandai move_odp=true agar ODP-nya tetap diterapkan saat diselesaikan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('relocation_tickets', function (Blueprint $table) {
            $table->boolean('move_odp')->default(false)->after('new_olt_config');
        });

        DB::table('relocation_tickets')
            ->where('move_olt', true)
            ->whereNotNull('new_odp_id')
            ->update(['move_odp' => true]);
    }

    public function down(): void
    {
        Schema::table('relocation_tickets', function (Blueprint $table) {
            $table->dropColumn('move_odp');
        });
    }
};
