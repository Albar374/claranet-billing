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
        // Notifikasi untuk pelanggan (portal)
        Schema::create('customer_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->onDelete('cascade');
            $table->string('type', 50);         // invoice_created, progress_added, ticket_updated
            $table->string('title', 200);
            $table->string('body', 500)->nullable();
            $table->string('url', 300)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['customer_id','read_at']);
        });

        // Notifikasi untuk staff (admin & teknisi)
        Schema::create('staff_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('type', 50);         // progress_added, ticket_created
            $table->string('title', 200);
            $table->string('body', 500)->nullable();
            $table->string('url', 300)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id','read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_notifications');
        Schema::dropIfExists('customer_notifications');
    }
};
