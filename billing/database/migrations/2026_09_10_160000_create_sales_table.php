<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master daftar Sales (tenaga penjual). Di-pin ke DB A (mysql) — satu sumber
 * untuk kedua perusahaan, mengikuti pola SalesLead. Nama sales bisa diambil
 * dari data yang sudah ada (user role sales, sales_name di leads & pelanggan).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales')) return;
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('phone', 30)->nullable();
            $table->unsignedBigInteger('user_id')->nullable(); // link ke user portal sales bila ada
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
