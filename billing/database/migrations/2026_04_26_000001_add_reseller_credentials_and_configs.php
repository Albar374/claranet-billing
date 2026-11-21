<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resellers', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained('users')->nullOnDelete();
            $table->foreignId('mikrotik_device_id')->nullable()->after('user_id')->constrained('mikrotik_devices')->nullOnDelete();
            $table->json('payment_gateway_config')->nullable()->after('mikrotik_device_id');
            $table->json('whatsapp_gateway_config')->nullable()->after('payment_gateway_config');
        });
    }

    public function down(): void
    {
        Schema::table('resellers', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropForeign(['mikrotik_device_id']);
            $table->dropColumn(['user_id', 'mikrotik_device_id', 'payment_gateway_config', 'whatsapp_gateway_config']);
        });
    }
};
