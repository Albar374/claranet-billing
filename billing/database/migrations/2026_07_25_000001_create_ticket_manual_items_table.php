<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Barang terpasang MANUAL pada tiket (khusus gangguan): teknisi mengetik nama
 * barang bebas + memilih jenis (kategori gudang), qty, dan SN bila jenis ONT.
 * Tidak memotong stok — sekadar catatan barang yang dipakai saat perbaikan.
 *
 * Per-DB (ikut koneksi tiket). Kategori disimpan sebagai NAMA (string) agar
 * aman lintas-DB (inventory_categories di-pin ke mysql/shared).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_manual_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ticket_id')->index();
            $table->string('name');
            $table->string('category')->nullable();   // nama jenis dari gudang
            $table->unsignedInteger('quantity')->default(1);
            $table->string('sn')->nullable();          // hanya bila jenis ONT
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_manual_items');
    }
};
