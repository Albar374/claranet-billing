<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Tambah discount_note ke invoices untuk catat sumber/keterangan diskon
     * yang ter-snapshot saat invoice di-generate (audit trail).
     * Kolom discount_amount sudah ada di schema asli.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('invoices', 'discount_note')) {
                $table->string('discount_note', 255)->nullable()->after('discount_amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (Schema::hasColumn('invoices', 'discount_note')) {
                $table->dropColumn('discount_note');
            }
        });
    }
};
