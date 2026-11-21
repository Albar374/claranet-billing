<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Fitur "Titip Bayar": pembayaran yang dititipkan lewat pihak ketiga
     * (mis. tetangga, keluarga, kolektor). Invoice tetap bisa dilunaskan,
     * tapi ditandai sebagai titip bayar + siapa yang menitipkan.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->boolean('is_titip')->default(false)->after('notes');
            $table->string('titip_by', 150)->nullable()->after('is_titip');
            $table->index(['is_titip', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['is_titip', 'paid_at']);
            $table->dropColumn(['is_titip', 'titip_by']);
        });
    }
};
