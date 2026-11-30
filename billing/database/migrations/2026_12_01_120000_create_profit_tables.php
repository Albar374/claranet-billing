<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LABA PER POP / AREA — laporan laba-rugi bulanan per POP / ODC / Area (zona) / Regional.
 *  - profit_cost_items : biaya per POP/area (bandwidth upstream, listrik, sewa tempat, lainnya).
 *                        source fixed            = nominal tetap per bulan (amount)
 *                               finance_recurring = nominal Biaya Rutin (finance_recurrings.id = source_id)
 *                               finance_category  = total pengeluaran Transaksi Kas kategori tsb di bulan itu
 *                                                   (finance_categories.id = source_id)
 *                               finance_bill      = total Hutang Vendor (finance_bills) supplier source_text yang
 *                                                   bill_date-nya di bulan itu (status ≠ void)
 *                        allocation_percent = porsi biaya yang dibebankan ke POP/area ini (biaya bersama).
 *                        start_period / end_period (YYYY-MM, opsional) = masa berlaku.
 * Pendapatan, bagi hasil investor & biaya teknisi dihitung langsung dari data yang ada (tanpa tabel).
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('profit_cost_items')) {
            Schema::create('profit_cost_items', function (Blueprint $t) {
                $t->id();
                $t->string('scope_type', 20);                       // pop | odc | zone | regional
                $t->unsignedBigInteger('scope_id');
                $t->string('scope_name', 150)->nullable();          // snapshot nama
                $t->string('category', 20)->default('lainnya');     // bandwidth | listrik | sewa | lainnya
                $t->string('name', 150);
                $t->string('source', 20)->default('fixed');         // fixed | finance_recurring | finance_category | finance_bill
                $t->decimal('amount', 15, 2)->default(0);           // nominal tetap / bulan (source fixed)
                $t->unsignedBigInteger('source_id')->nullable();    // id Biaya Rutin / Kategori Keuangan
                $t->string('source_text', 191)->nullable();         // nama supplier Hutang Vendor
                $t->decimal('allocation_percent', 5, 2)->default(100);
                $t->char('start_period', 7)->nullable();            // YYYY-MM
                $t->char('end_period', 7)->nullable();              // YYYY-MM
                $t->boolean('is_active')->default(true);
                $t->text('notes')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['scope_type', 'scope_id']);
                $t->index(['is_active', 'scope_type']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('profit_cost_items');
    }
};
