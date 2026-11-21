<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospect_customers', function (Blueprint $table) {
            if (!Schema::hasColumn('prospect_customers', 'netmask')) {
                $table->string('netmask', 45)->nullable()->after('ip_address');
            }
            if (!Schema::hasColumn('prospect_customers', 'gateway')) {
                $table->string('gateway', 45)->nullable()->after('netmask');
            }
            if (!Schema::hasColumn('prospect_customers', 'dns')) {
                $table->string('dns', 255)->nullable()->after('gateway');
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'netmask')) {
                $table->string('netmask', 45)->nullable()->after('ip_address');
            }
            if (!Schema::hasColumn('customers', 'gateway')) {
                $table->string('gateway', 45)->nullable()->after('netmask');
            }
            if (!Schema::hasColumn('customers', 'dns')) {
                $table->string('dns', 255)->nullable()->after('gateway');
            }
        });
    }

    public function down(): void
    {
        Schema::table('prospect_customers', function (Blueprint $table) {
            $table->dropColumn(['netmask', 'gateway', 'dns']);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['netmask', 'gateway', 'dns']);
        });
    }
};
