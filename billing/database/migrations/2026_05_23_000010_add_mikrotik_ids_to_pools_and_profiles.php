<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tambah kolom mikrotik_ids (JSON) ke ip_pools & pppoe_profiles.
 *
 * Menyimpan daftar ID MikroTik tujuan sinkronisasi:
 *  - NULL / kosong → sinkron ke SEMUA MikroTik admin aktif (perilaku lama, default)
 *  - [1,3,5]       → sinkron hanya ke MikroTik tersebut
 *
 * ISOLIR tetap selalu sinkron ke semua MikroTik (kolom ini diabaikan untuk ISOLIR).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ip_pools', function (Blueprint $table) {
            if (!Schema::hasColumn('ip_pools', 'mikrotik_ids')) {
                $table->json('mikrotik_ids')->nullable()->after('comment');
            }
        });

        Schema::table('pppoe_profiles', function (Blueprint $table) {
            if (!Schema::hasColumn('pppoe_profiles', 'mikrotik_ids')) {
                $table->json('mikrotik_ids')->nullable()->after('description');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ip_pools', function (Blueprint $table) {
            if (Schema::hasColumn('ip_pools', 'mikrotik_ids')) {
                $table->dropColumn('mikrotik_ids');
            }
        });

        Schema::table('pppoe_profiles', function (Blueprint $table) {
            if (Schema::hasColumn('pppoe_profiles', 'mikrotik_ids')) {
                $table->dropColumn('mikrotik_ids');
            }
        });
    }
};
