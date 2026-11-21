<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            // is_hidden = paket disembunyikan dari dropdown pemilihan pelanggan baru/edit.
            // Beda dengan is_active: paket hidden tetap aktif untuk pelanggan existing
            // (billing tetap jalan), hanya tidak bisa dipilih ulang.
            $table->boolean('is_hidden')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropColumn('is_hidden');
        });
    }
};
