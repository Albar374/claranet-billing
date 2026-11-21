<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pppoe_profiles', function (Blueprint $table) {
            $table->string('dns_1', 45)->nullable()->after('remote_address');
            $table->string('dns_2', 45)->nullable()->after('dns_1');
        });

        // Backfill default DNS untuk SEMUA profile existing — agar saat sync ke MikroTik
        // langsung terisi tanpa perlu admin edit satu per satu.
        DB::table('pppoe_profiles')->update([
            'dns_1' => '103.250.14.251',
            'dns_2' => '103.250.14.252',
        ]);
    }

    public function down(): void
    {
        Schema::table('pppoe_profiles', function (Blueprint $table) {
            $table->dropColumn(['dns_1', 'dns_2']);
        });
    }
};
