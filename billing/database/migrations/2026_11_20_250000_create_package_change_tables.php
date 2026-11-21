<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur UPGRADE — Ubah Paket Mandiri (upgrade/downgrade) + Cuti Berlangganan.
 *  - package_change_requests : pengajuan ganti paket (prorata dihitung saat diajukan & saat diterapkan)
 *  - subscription_holds      : pengajuan cuti berlangganan 1–3 bulan (isolir terjadwal tanpa tagihan)
 * Dibuat di kedua DB perusahaan (A & B) karena tabel customers terpisah per DB. Idempotent.
 */
return new class extends Migration
{
    private function conns(): array
    {
        $out = [];
        foreach (['mysql', 'mysql_b'] as $c) {
            if (!config("database.connections.{$c}")) continue;
            try { DB::connection($c)->getPdo(); $out[] = $c; } catch (\Throwable) {}
        }
        return $out ?: [DB::getDefaultConnection()];
    }

    public function up(): void
    {
        foreach ($this->conns() as $c) {
            $s = Schema::connection($c);
            if (!$s->hasTable('package_change_requests')) {
                $s->create('package_change_requests', function (Blueprint $t) {
                    $t->id();
                    $t->unsignedBigInteger('customer_id')->index();
                    $t->unsignedBigInteger('reseller_id')->nullable()->index(); // null = pelanggan ISP; isi = diproses mitra
                    $t->unsignedBigInteger('from_package_id')->nullable();
                    $t->unsignedBigInteger('to_package_id');
                    $t->string('direction', 10);                 // upgrade | downgrade | same
                    $t->decimal('old_price', 15, 2)->default(0);
                    $t->decimal('new_price', 15, 2)->default(0);
                    $t->date('period_start')->nullable();
                    $t->date('period_end')->nullable();
                    $t->unsignedSmallInteger('remaining_days')->default(0);
                    $t->unsignedSmallInteger('total_days')->default(0);
                    $t->decimal('prorata_amount', 15, 2)->default(0); // + tagihan selisih, - kredit
                    // pending | applied | rejected | cancelled | failed
                    $t->string('status', 20)->default('pending')->index();
                    $t->string('source', 20)->default('portal');  // portal | api | admin | reseller
                    $t->text('customer_note')->nullable();
                    $t->text('admin_note')->nullable();
                    $t->unsignedBigInteger('invoice_id')->nullable();   // invoice selisih (upgrade)
                    $t->string('credit_ref', 120)->nullable();          // referensi kredit (downgrade)
                    $t->text('apply_log')->nullable();
                    $t->unsignedBigInteger('processed_by')->nullable();
                    $t->timestamp('processed_at')->nullable();
                    $t->timestamps();
                });
            }
            if (!$s->hasTable('subscription_holds')) {
                $s->create('subscription_holds', function (Blueprint $t) {
                    $t->id();
                    $t->unsignedBigInteger('customer_id')->index();
                    $t->unsignedBigInteger('reseller_id')->nullable()->index();
                    $t->unsignedTinyInteger('months')->default(1);
                    $t->date('start_date');
                    $t->date('end_date');                         // tanggal aktif kembali
                    // pending | scheduled | active | completed | rejected | cancelled
                    $t->string('status', 20)->default('pending')->index();
                    $t->string('source', 20)->default('portal');
                    $t->text('reason')->nullable();
                    $t->text('admin_note')->nullable();
                    $t->string('prev_status', 30)->nullable();
                    $t->text('log')->nullable();
                    $t->unsignedBigInteger('processed_by')->nullable();
                    $t->timestamp('processed_at')->nullable();
                    $t->timestamp('started_at')->nullable();
                    $t->timestamp('resumed_at')->nullable();
                    $t->timestamps();
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->conns() as $c) {
            Schema::connection($c)->dropIfExists('subscription_holds');
            Schema::connection($c)->dropIfExists('package_change_requests');
        }
    }
};
