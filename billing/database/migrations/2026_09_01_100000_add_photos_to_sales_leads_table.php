<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foto dokumentasi lead (opsional, hingga 5 foto) — disimpan sebagai array path
 * di kolom JSON `photos`. SalesLead di-pin ke DB A, tapi tabel ada di A & B
 * (migrate keduanya agar skema konsisten).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_leads', function (Blueprint $table) {
            $table->json('photos')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('sales_leads', function (Blueprint $table) {
            $table->dropColumn('photos');
        });
    }
};
