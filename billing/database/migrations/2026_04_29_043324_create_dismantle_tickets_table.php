<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dismantle_tickets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_dismantle_id');
            $table->foreign('customer_dismantle_id')->references('id')->on('customer_dismantles')->onDelete('cascade');
            $table->string('ticket_number', 30)->unique();
            $table->unsignedBigInteger('technician_id')->nullable();
            $table->foreign('technician_id')->references('id')->on('users')->nullOnDelete();
            $table->enum('status', ['pending', 'in_progress', 'done', 'cancelled'])->default('pending');
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dismantle_tickets');
    }
};
