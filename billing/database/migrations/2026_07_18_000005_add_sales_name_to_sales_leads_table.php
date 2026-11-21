<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sales_leads')) return;
        Schema::table('sales_leads', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_leads', 'sales_name')) {
                // Nama sales manual (bila sales bukan user terdaftar). Tampilan sales lead:
                // creator?->name (user terdaftar via created_by) ?? sales_name (manual).
                $table->string('sales_name', 150)->nullable()->after('created_by');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('sales_leads')) return;
        Schema::table('sales_leads', function (Blueprint $table) {
            $table->dropColumn('sales_name');
        });
    }
};
