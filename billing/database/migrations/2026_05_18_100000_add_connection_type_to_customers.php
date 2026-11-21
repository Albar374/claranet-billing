<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'connection_type')) {
                // pppoe / static — null = belum diset (default ke pppoe saat dipakai)
                $table->string('connection_type', 20)->nullable()->after('pppoe_password');
            }
        });

        // Backfill: customer yang sudah punya pppoe_username dianggap pppoe,
        // sisanya yang hanya punya ip_address dianggap static.
        \Illuminate\Support\Facades\DB::statement(
            "UPDATE customers SET connection_type = 'pppoe'
             WHERE connection_type IS NULL AND pppoe_username IS NOT NULL AND pppoe_username <> ''"
        );
        \Illuminate\Support\Facades\DB::statement(
            "UPDATE customers SET connection_type = 'static'
             WHERE connection_type IS NULL AND (pppoe_username IS NULL OR pppoe_username = '')
                                          AND ip_address IS NOT NULL AND ip_address <> ''"
        );
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (Schema::hasColumn('customers', 'connection_type')) {
                $table->dropColumn('connection_type');
            }
        });
    }
};
