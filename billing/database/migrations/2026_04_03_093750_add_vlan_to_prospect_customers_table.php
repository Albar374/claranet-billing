<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('prospect_customers', function (Blueprint $table) {
            if (!Schema::hasColumn('prospect_customers', 'vlan'))
                $table->unsignedSmallInteger('vlan')->nullable()->after('olt_ont_id');
            if (!Schema::hasColumn('prospect_customers', 'user_vlan'))
                $table->unsignedSmallInteger('user_vlan')->nullable()->after('vlan');
        });
    }

    public function down(): void
    {
        Schema::table('prospect_customers', function (Blueprint $table) {
            $table->dropColumn(['vlan', 'user_vlan']);
        });
    }
};
