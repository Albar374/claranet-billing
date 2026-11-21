<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospect_customers', function (Blueprint $table) {
            if (!Schema::hasColumn('prospect_customers', 'pppoe_username'))
                $table->string('pppoe_username')->nullable()->after('notes');
            if (!Schema::hasColumn('prospect_customers', 'pppoe_password'))
                $table->string('pppoe_password')->nullable()->after('pppoe_username');
            if (!Schema::hasColumn('prospect_customers', 'ip_address'))
                $table->string('ip_address', 45)->nullable()->after('pppoe_password');
            if (!Schema::hasColumn('prospect_customers', 'mikrotik_device_id'))
                $table->foreignId('mikrotik_device_id')->nullable()->constrained('mikrotik_devices')->nullOnDelete()->after('ip_address');
            if (!Schema::hasColumn('prospect_customers', 'olt_device_id'))
                $table->foreignId('olt_device_id')->nullable()->constrained('olt_devices')->nullOnDelete()->after('mikrotik_device_id');
            if (!Schema::hasColumn('prospect_customers', 'olt_type'))
                $table->string('olt_type', 10)->default('gpon')->after('olt_device_id');
            if (!Schema::hasColumn('prospect_customers', 'olt_port'))
                $table->string('olt_port', 30)->nullable()->after('olt_type');
            if (!Schema::hasColumn('prospect_customers', 'olt_ont_id'))
                $table->string('olt_ont_id', 20)->nullable()->after('olt_port');
            if (!Schema::hasColumn('prospect_customers', 'modem_sn'))
                $table->string('modem_sn')->nullable()->after('olt_ont_id');
            if (!Schema::hasColumn('prospect_customers', 'odp_id'))
                $table->foreignId('odp_id')->nullable()->constrained('odps')->nullOnDelete()->after('modem_sn');
            if (!Schema::hasColumn('prospect_customers', 'billing_date'))
                $table->unsignedTinyInteger('billing_date')->default(1)->after('odp_id');
            if (!Schema::hasColumn('prospect_customers', 'join_date'))
                $table->date('join_date')->nullable()->after('billing_date');
            if (!Schema::hasColumn('prospect_customers', 'tax_enabled'))
                $table->boolean('tax_enabled')->default(true)->after('join_date');
        });
    }

    public function down(): void
    {
        Schema::table('prospect_customers', function (Blueprint $table) {
            $table->dropForeign(['mikrotik_device_id']);
            $table->dropForeign(['olt_device_id']);
            $table->dropForeign(['odp_id']);
            $table->dropColumn([
                'pppoe_username','pppoe_password','ip_address',
                'mikrotik_device_id','olt_device_id','olt_type','olt_port','olt_ont_id',
                'modem_sn','odp_id','billing_date','join_date','tax_enabled',
            ]);
        });
    }
};
