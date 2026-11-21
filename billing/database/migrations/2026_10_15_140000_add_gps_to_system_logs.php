<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('system_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('system_logs', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('location');
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            }
        });
    }

    public function down(): void
    {
        Schema::table('system_logs', function (Blueprint $table) {
            foreach (['latitude', 'longitude'] as $c) {
                if (Schema::hasColumn('system_logs', $c)) $table->dropColumn($c);
            }
        });
    }
};
