<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_opnames', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();          // OPN-YYYYMMDD-####
            $table->string('location', 100)->nullable();   // scope lokasi (opsional)
            $table->text('note')->nullable();
            $table->unsignedInteger('total_items')->default(0);      // jumlah barang dihitung
            $table->unsignedInteger('adjusted_items')->default(0);   // barang yang stoknya berubah
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_opname_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stock_opname_id');
            $table->unsignedBigInteger('inventory_item_id');
            $table->integer('system_stock')->default(0);    // stok sistem saat opname
            $table->integer('physical_stock')->default(0);  // stok fisik hasil hitung
            $table->integer('difference')->default(0);       // physical - system
            $table->timestamps();

            $table->index('stock_opname_id');
            $table->index('inventory_item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_opname_items');
        Schema::dropIfExists('stock_opnames');
    }
};
