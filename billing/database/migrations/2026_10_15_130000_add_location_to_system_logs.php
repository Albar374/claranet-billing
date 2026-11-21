<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('system_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('system_logs', 'location')) {
                // Lokasi perkiraan hasil geolokasi dari IP (mis. "Jakarta, DKI Jakarta, ID").
                $table->string('location', 150)->nullable()->after('ip_address');
            }
        });
    }

    public function down(): void
    {
        Schema::table('system_logs', function (Blueprint $table) {
            if (Schema::hasColumn('system_logs', 'location')) {
                $table->dropColumn('location');
            }
        });
    }
};
