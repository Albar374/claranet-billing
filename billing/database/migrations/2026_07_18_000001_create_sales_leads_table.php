<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_leads')) return;

        Schema::create('sales_leads', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('whatsapp', 30);
            $table->text('address')->nullable();
            $table->string('email', 150)->nullable();
            $table->string('nik', 30)->nullable();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('maps_pin', 500)->nullable();
            $table->text('notes')->nullable();
            // Pipeline lead: baru → dihubungi → tertarik → konversi (jadi request) / batal
            $table->enum('status', ['baru', 'dihubungi', 'tertarik', 'konversi', 'batal'])->default('baru');
            $table->unsignedBigInteger('converted_request_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('created_by');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_leads');
    }
};
