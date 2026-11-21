<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Status setoran untuk titip bayar. Saat pembayaran dititipkan, uang fisik
     * masih dipegang pihak ketiga. Admin menandai "Terima Uang" ketika uang
     * benar-benar diterima/disetor ke kantor.
     *   - titip_settled_at  : kapan uang diterima (null = belum disetor)
     *   - titip_settled_by  : user yang menerima
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->timestamp('titip_settled_at')->nullable()->after('titip_by');
            $table->unsignedBigInteger('titip_settled_by')->nullable()->after('titip_settled_at');
            $table->index('titip_settled_at');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['titip_settled_at']);
            $table->dropColumn(['titip_settled_at', 'titip_settled_by']);
        });
    }
};
