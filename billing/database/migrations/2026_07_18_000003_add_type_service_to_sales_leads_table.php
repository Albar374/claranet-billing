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
            if (!Schema::hasColumn('sales_leads', 'lead_type')) {
                // home = pelanggan rumahan (pilih paket), dedicated = layanan dedicated (isi layanan)
                $table->enum('lead_type', ['home', 'dedicated'])->default('home')->after('status');
            }
            if (!Schema::hasColumn('sales_leads', 'service')) {
                $table->string('service', 200)->nullable()->after('package_id');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('sales_leads')) return;
        Schema::table('sales_leads', function (Blueprint $table) {
            $table->dropColumn(['lead_type', 'service']);
        });
    }
};
