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
        Schema::create('customer_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->onDelete('cascade');
            $table->unsignedBigInteger('bytes_in')->default(0);   // upload dari pelanggan
            $table->unsignedBigInteger('bytes_out')->default(0);  // download ke pelanggan
            $table->string('uptime', 50)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('caller_id', 50)->nullable();
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->unique('customer_id'); // satu baris per pelanggan, di-upsert
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_usages');
    }
};
