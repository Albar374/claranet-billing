<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('onu_data', function (Blueprint $table) {
            // MAC perangkat di belakang ONU (untuk auto-link ke pelanggan via MAC PPPoE).
            $table->string('mac_address', 32)->nullable()->after('onu_name');
            $table->index('mac_address');
        });
    }

    public function down(): void
    {
        Schema::table('onu_data', function (Blueprint $table) {
            $table->dropIndex(['mac_address']);
            $table->dropColumn('mac_address');
        });
    }
};
