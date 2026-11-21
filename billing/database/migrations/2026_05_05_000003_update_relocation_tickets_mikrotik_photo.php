<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('relocation_tickets', function (Blueprint $table) {
            $table->unsignedBigInteger('new_mikrotik_device_id')->nullable()->after('new_ip_address');
            $table->foreign('new_mikrotik_device_id')->references('id')->on('mikrotik_devices')->nullOnDelete();
            $table->string('new_house_photo')->nullable()->after('new_mikrotik_device_id');
        });
    }

    public function down(): void
    {
        Schema::table('relocation_tickets', function (Blueprint $table) {
            $table->dropForeign(['new_mikrotik_device_id']);
            $table->dropColumn(['new_mikrotik_device_id', 'new_house_photo']);
        });
    }
};
