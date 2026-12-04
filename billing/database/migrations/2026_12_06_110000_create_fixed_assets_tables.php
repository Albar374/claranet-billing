<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ASET TETAP & PENYUSUTAN
 *  - fixed_assets              : register aset (kategori, perolehan, residu, umur ekonomis bulan, metode garis lurus /
 *                                saldo menurun ganda, lokasi POP/area/kantor, nomor seri, tautan opsional ke item
 *                                inventaris) + data pelepasan (jual / hapus) dengan laba/rugi.
 *  - fixed_asset_depreciations : penyusutan yang sudah DIBUKUKAN per aset per bulan (unik aset+periode → idempoten),
 *                                opsional tertaut jurnal Akuntansi (acc_journals, source_type fixed_asset_depr).
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('fixed_assets')) {
            Schema::create('fixed_assets', function (Blueprint $t) {
                $t->id();
                $t->string('code', 60)->unique();
                $t->string('name', 150);
                $t->string('category', 30)->default('lainnya')->index();
                $t->date('acquisition_date');
                $t->decimal('cost', 15, 2)->default(0);
                $t->decimal('residual_value', 15, 2)->default(0);
                $t->unsignedInteger('useful_life_months')->default(60);
                $t->string('method', 20)->default('straight_line');      // straight_line | double_declining
                $t->string('location_type', 20)->nullable();             // pop | zone | office | other
                $t->unsignedBigInteger('location_id')->nullable();
                $t->string('location_note', 150)->nullable();
                $t->string('serial_number', 100)->nullable()->index();
                $t->unsignedBigInteger('inventory_item_id')->nullable()->index();
                $t->text('notes')->nullable();
                $t->string('status', 20)->default('active')->index();    // active | disposed
                $t->date('disposed_at')->nullable();
                $t->string('disposal_type', 20)->nullable();             // sold | written_off
                $t->decimal('disposal_price', 15, 2)->nullable();
                $t->decimal('disposal_book_value', 15, 2)->nullable();
                $t->decimal('disposal_gain', 15, 2)->nullable();         // + laba / − rugi
                $t->string('disposal_note', 255)->nullable();
                $t->unsignedBigInteger('disposal_journal_id')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->index(['location_type', 'location_id']);
            });
        }

        if (!Schema::hasTable('fixed_asset_depreciations')) {
            Schema::create('fixed_asset_depreciations', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('fixed_asset_id');
                $t->char('period', 7);                                   // YYYY-MM
                $t->decimal('amount', 15, 2)->default(0);
                $t->decimal('accumulated', 15, 2)->default(0);
                $t->decimal('book_value', 15, 2)->default(0);
                $t->unsignedBigInteger('journal_id')->nullable();
                $t->string('journal_note', 255)->nullable();             // alasan jurnal tidak dibuat
                $t->timestamps();
                $t->unique(['fixed_asset_id', 'period']);
                $t->index('period');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_asset_depreciations');
        Schema::dropIfExists('fixed_assets');
    }
};
