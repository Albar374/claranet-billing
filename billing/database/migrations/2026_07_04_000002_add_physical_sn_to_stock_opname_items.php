<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_opname_items', function (Blueprint $table) {
            // Daftar SN fisik yang tercatat saat opname (khusus barang ONT), dipisah koma.
            $table->text('physical_sn')->nullable()->after('physical_stock');
        });
    }

    public function down(): void
    {
        Schema::table('stock_opname_items', function (Blueprint $table) {
            $table->dropColumn('physical_sn');
        });
    }
};
