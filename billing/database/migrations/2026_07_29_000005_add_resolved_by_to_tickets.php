<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// autoMigrate menjalankan ini per-koneksi (mysql & mysql_b).
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tickets') && ! Schema::hasColumn('tickets', 'resolved_by')) {
            Schema::table('tickets', function (Blueprint $table) {
                // User yang menandai tiket "resolved" (teknisi dari portal / admin dari edit status).
                $table->unsignedBigInteger('resolved_by')->nullable()->after('resolved_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tickets', 'resolved_by')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->dropColumn('resolved_by');
            });
        }
    }
};
