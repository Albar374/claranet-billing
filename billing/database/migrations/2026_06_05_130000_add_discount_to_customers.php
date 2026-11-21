<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Tambah field diskon pelanggan (hanya admin yang bisa atur).
     * Setiap invoice yang di-generate untuk customer ini otomatis dikurangi.
     *
     *  discount_type        : fixed (nominal Rp) | percentage (%)
     *  discount_value       : nilai diskon
     *  discount_period_from : bulan mulai berlaku (tanggal 1 bulan tsb), NULL = tanpa batas awal
     *  discount_period_to   : bulan akhir berlaku (tanggal 1 bulan tsb), NULL = selamanya
     *  discount_note        : catatan diskon (mis. "Promo loyal 2026")
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->enum('discount_type', ['fixed', 'percentage'])->nullable()->after('addon_ids');
            $table->decimal('discount_value', 15, 2)->nullable()->after('discount_type');
            $table->date('discount_period_from')->nullable()->after('discount_value');
            $table->date('discount_period_to')->nullable()->after('discount_period_from');
            $table->string('discount_note', 255)->nullable()->after('discount_period_to');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn([
                'discount_type',
                'discount_value',
                'discount_period_from',
                'discount_period_to',
                'discount_note',
            ]);
        });
    }
};
