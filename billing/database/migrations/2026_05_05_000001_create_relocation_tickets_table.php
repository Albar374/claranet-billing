<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('relocation_tickets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->foreign('customer_id')->references('id')->on('customers')->onDelete('cascade');
            $table->string('ticket_number', 30)->unique();
            $table->unsignedBigInteger('technician_id')->nullable();
            $table->foreign('technician_id')->references('id')->on('users')->nullOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();

            // Status
            $table->enum('status', ['pending', 'in_progress', 'done', 'cancelled'])->default('pending');

            // Old location (snapshot at creation)
            $table->text('old_address')->nullable();
            $table->decimal('old_latitude', 10, 7)->nullable();
            $table->decimal('old_longitude', 10, 7)->nullable();

            // New location (filled by admin/teknisi)
            $table->text('new_address')->nullable();
            $table->decimal('new_latitude', 10, 7)->nullable();
            $table->decimal('new_longitude', 10, 7)->nullable();

            // OLT migration
            $table->boolean('move_olt')->default(false);
            $table->unsignedBigInteger('new_olt_device_id')->nullable();
            $table->foreign('new_olt_device_id')->references('id')->on('olt_devices')->nullOnDelete();
            $table->string('new_olt_port', 50)->nullable();
            $table->string('new_olt_ont_id', 50)->nullable();
            $table->string('new_olt_sn', 100)->nullable();
            $table->string('new_pppoe_username', 100)->nullable();
            $table->string('new_pppoe_password', 100)->nullable();
            $table->string('new_ip_address', 50)->nullable();

            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('relocation_tickets');
    }
};
