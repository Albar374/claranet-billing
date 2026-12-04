<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PENARIKAN PERANGKAT PELANGGAN BERHENTI — rincian perangkat per tugas tarik.
 * Tugas tarik = tiket dismantle existing (dismantle_tickets / customer_dismantles), tabel ini hanya menambah
 * baris perangkat per tiket beserta hasilnya:
 *  - device_retrieval_items : perangkat yang harus ditarik (dari transaksi inventaris "keluar ke pelanggan" bila ada,
 *                             atau teks bebas ONT/router dari data pelanggan), hasil per perangkat
 *                             (returned_good | damaged | lost | refused), foto opsional, transaksi stok yang dibuat,
 *                             tanda perlu ditagih (hilang) dan jejak pengingat WA.
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('device_retrieval_items')) return;

        Schema::create('device_retrieval_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('dismantle_ticket_id')->index();
            $t->unsignedBigInteger('customer_id')->index();
            $t->string('source', 20)->default('manual');                    // inventory | customer | manual
            $t->unsignedBigInteger('inventory_transaction_id')->nullable()->index(); // transaksi "out" ke pelanggan (DB A)
            $t->unsignedBigInteger('inventory_item_id')->nullable();
            $t->string('name', 150);
            $t->string('sn', 500)->nullable();
            $t->unsignedInteger('qty')->default(1);
            $t->decimal('unit_value', 15, 2)->default(0);                   // nilai per unit (laporan perangkat hilang)
            $t->string('outcome', 20)->nullable();                          // null = belum kembali
            $t->string('notes', 500)->nullable();
            $t->string('photo', 255)->nullable();
            $t->unsignedBigInteger('processed_by')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->unsignedBigInteger('stock_transaction_id')->nullable();     // transaksi in/damaged yang dibuat (DB A)
            $t->string('stock_note', 255)->nullable();
            $t->boolean('charge_flag')->default(false);                     // hilang → perlu ditagih
            $t->timestamp('charged_at')->nullable();
            $t->string('charge_note', 255)->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->unsignedSmallInteger('reminder_count')->default(0);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['outcome', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_retrieval_items');
    }
};
