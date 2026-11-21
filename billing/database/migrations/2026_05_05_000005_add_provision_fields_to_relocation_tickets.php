<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('relocation_tickets', function (Blueprint $table) {
            // ONU type for OLT registration (e.g. ZTE-F660)
            $table->string('new_olt_type', 100)->nullable()->after('new_olt_sn');
            // PPPoE profile name for Mikrotik provisioning
            $table->string('new_pppoe_profile', 100)->nullable()->after('new_ip_address');
            // New field data photos (JSON array of storage paths)
            $table->json('field_photos')->nullable()->after('new_house_photo');
            // Provisioning timestamps
            $table->timestamp('olt_provisioned_at')->nullable()->after('completed_at');
            $table->timestamp('mikrotik_provisioned_at')->nullable()->after('olt_provisioned_at');
        });
    }

    public function down(): void
    {
        Schema::table('relocation_tickets', function (Blueprint $table) {
            $table->dropColumn([
                'new_olt_type', 'new_pppoe_profile', 'field_photos',
                'olt_provisioned_at', 'mikrotik_provisioned_at',
            ]);
        });
    }
};
