<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ip_pools', function (Blueprint $table) {
            $table->dropForeign(['mikrotik_device_id']);
            $table->unsignedBigInteger('mikrotik_device_id')->nullable()->change();
            $table->foreign('mikrotik_device_id')->references('id')->on('mikrotik_devices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ip_pools', function (Blueprint $table) {
            $table->dropForeign(['mikrotik_device_id']);
            $table->unsignedBigInteger('mikrotik_device_id')->nullable(false)->change();
            $table->foreign('mikrotik_device_id')->references('id')->on('mikrotik_devices')->cascadeOnDelete();
        });
    }
};
