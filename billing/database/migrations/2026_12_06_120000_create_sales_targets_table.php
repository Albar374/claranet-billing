<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TARGET SALES & PAPAN PERINGKAT — target bulanan per sales (master `sales`, DB A) dan per area (zona).
 *  - period            : 'YYYY-MM'
 *  - scope             : sales | area
 *  - scope_key         : 'sales:{sales.id}' | 'area:{zones.id}' → unik per (period, scope_key) (hindari NULL di indeks unik)
 *  - target_customers  : jumlah pelanggan baru
 *  - target_mrc        : nilai MRC baru (harga paket bulanan pelanggan baru)
 *  - target_leads      : jumlah lead (opsional)
 * Capaian TIDAK disimpan — dihitung langsung dari data pelanggan & lead (App\Support\Features\SalesTarget\SalesPerformance).
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_targets')) return;

        Schema::create('sales_targets', function (Blueprint $t) {
            $t->id();
            $t->string('period', 7);                                  // YYYY-MM
            $t->string('scope', 10)->default('sales');                // sales | area
            $t->string('scope_key', 40);                              // sales:{id} | area:{id}
            $t->unsignedBigInteger('sales_id')->nullable()->index();  // sales.id (DB A, lintas perusahaan)
            $t->unsignedBigInteger('zone_id')->nullable()->index();   // zones.id (perusahaan ini)
            $t->unsignedInteger('target_customers')->default(0);
            $t->decimal('target_mrc', 14, 2)->default(0);
            $t->unsignedInteger('target_leads')->nullable();
            $t->string('notes', 255)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['period', 'scope_key']);
            $t->index(['period', 'scope']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_targets');
    }
};
