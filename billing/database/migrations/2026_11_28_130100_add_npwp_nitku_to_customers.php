<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LAPORAN PAJAK: identitas pajak pembeli untuk ekspor e-Faktur PPN.
 *  - customers.npwp  : NPWP pelanggan (PKP). Hanya pelanggan ber-NPWP yang masuk CSV e-Faktur.
 *  - customers.nitku : NITKU (Nomor Identitas Tempat Kegiatan Usaha) — opsional.
 * Per perusahaan (A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('customers')) return;
        Schema::table('customers', function (Blueprint $t) {
            if (!Schema::hasColumn('customers', 'npwp')) {
                $t->string('npwp', 30)->nullable();
            }
            if (!Schema::hasColumn('customers', 'nitku')) {
                $t->string('nitku', 30)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('customers')) return;
        Schema::table('customers', function (Blueprint $t) {
            foreach (['nitku', 'npwp'] as $c) {
                if (Schema::hasColumn('customers', $c)) $t->dropColumn($c);
            }
        });
    }
};
