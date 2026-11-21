<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'vlan')) {
                $table->unsignedSmallInteger('vlan')->nullable()->after('olt_sn');
            }
            if (!Schema::hasColumn('customers', 'user_vlan')) {
                $table->unsignedSmallInteger('user_vlan')->nullable()->after('vlan');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['vlan', 'user_vlan']);
        });
    }
};
