<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('onu_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('olt_device_id')->constrained('olt_devices')->cascadeOnDelete();
            $table->string('port', 30);
            $table->string('onu_id', 10);
            $table->string('onu_name', 100)->nullable();
            $table->string('serial_number', 50)->nullable();
            $table->string('onu_type', 50)->nullable();
            $table->string('description', 255)->nullable();
            $table->string('phase', 30)->nullable();
            $table->string('status', 20)->nullable();
            $table->decimal('rx_power', 6, 2)->nullable();
            $table->decimal('tx_power', 6, 2)->nullable();
            $table->decimal('olt_rx', 6, 2)->nullable();
            $table->tinyInteger('auth_mode')->default(0);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['olt_device_id', 'port', 'onu_id'], 'onu_data_unique');
            $table->index(['olt_device_id', 'status']);
            $table->index('serial_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onu_data');
    }
};
