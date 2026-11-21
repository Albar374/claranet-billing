<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Metode saat uang titipan benar-benar diterima/disetor ke kantor.
     *   - titip_settled_method   : cash | transfer (null = belum/ tidak dicatat)
     *   - titip_settled_bank_info: rekening tujuan saat transfer (Bank — No a/n Nama)
     * Nullable & idempotent — data lama tetap berjalan. Hidup di kedua DB.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (!Schema::hasColumn('payments', 'titip_settled_method')) {
                $table->string('titip_settled_method', 20)->nullable()->after('titip_settled_by');
            }
            if (!Schema::hasColumn('payments', 'titip_settled_bank_info')) {
                $table->string('titip_settled_bank_info', 255)->nullable()->after('titip_settled_method');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            foreach (['titip_settled_method', 'titip_settled_bank_info'] as $col) {
                if (Schema::hasColumn('payments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
