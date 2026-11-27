<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STOK MENIPIS: draft pembelian (purchase_drafts + purchase_draft_items) dan log peringatan
 * harian per barang (inventory_lowstock_alerts, cegah notifikasi ganda di hari yang sama).
 * Inventaris dipakai bersama & dipin ke koneksi A (mysql); migrasi tetap aman di koneksi B.
 * Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('purchase_drafts')) {
            Schema::create('purchase_drafts', function (Blueprint $t) {
                $t->id();
                $t->string('number', 40)->unique();
                $t->string('status', 20)->default('draft')->index(); // draft|ordered|received|cancelled
                $t->string('supplier_name')->nullable();
                $t->text('notes')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamp('ordered_at')->nullable();
                $t->timestamp('received_at')->nullable();
                $t->unsignedBigInteger('received_by')->nullable();
                $t->timestamp('cancelled_at')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('purchase_draft_items')) {
            Schema::create('purchase_draft_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('purchase_draft_id')->index();
                $t->unsignedBigInteger('inventory_item_id')->nullable()->index();
                $t->string('item_code', 50)->nullable();
                $t->string('item_name');
                $t->string('unit', 30)->nullable();
                $t->integer('stock_current')->default(0);
                $t->integer('stock_minimum')->default(0);
                $t->unsignedInteger('qty')->default(0);
                $t->decimal('unit_price', 15, 2)->default(0);
                $t->unsignedInteger('received_qty')->default(0);
                $t->boolean('stock_added')->default(false);   // stok sudah ditambah otomatis saat diterima
                $t->string('receive_note', 255)->nullable();  // alasan bila tidak ditambah otomatis (mis. barang ber-SN)
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('inventory_lowstock_alerts')) {
            Schema::create('inventory_lowstock_alerts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('inventory_item_id');
                $t->date('alert_date');
                $t->integer('stock_current')->default(0);
                $t->integer('stock_minimum')->default(0);
                $t->timestamp('created_at')->nullable();
                $t->unique(['inventory_item_id', 'alert_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_lowstock_alerts');
        Schema::dropIfExists('purchase_draft_items');
        Schema::dropIfExists('purchase_drafts');
    }
};
