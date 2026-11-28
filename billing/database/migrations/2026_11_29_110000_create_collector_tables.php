<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KOLEKTOR LAPANGAN — penagihan tunai door-to-door oleh staf kolektor.
 *  - collector_assignments : penugasan kolektor (user staf) ke area (zone_id) ATAU pelanggan tertentu
 *                            (customer_id). Penugasan per pelanggan mengalahkan penugasan area.
 *  - collector_visits      : hasil kunjungan per invoice: paid (pembayaran tunai via InvoiceService::pay,
 *                            payment_id terisi) | not_met | promise (promise_date) | refused | other.
 *                            Kunjungan "paid" yang belum disetor = deposit_id null.
 *  - collector_deposits    : setoran harian kolektor ke kasir: expected (jumlah tagihan tertagih),
 *                            declared (diakui kolektor), received (diterima kasir), variance = received - expected.
 *                            status: pending → approved | rejected (rejected melepas kunjungan agar bisa disetor ulang).
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('collector_assignments')) {
            Schema::create('collector_assignments', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->index();
                $t->unsignedBigInteger('zone_id')->nullable()->index();
                $t->unsignedBigInteger('customer_id')->nullable()->index();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['user_id', 'zone_id']);
                $t->index(['user_id', 'customer_id']);
            });
        }

        if (!Schema::hasTable('collector_deposits')) {
            Schema::create('collector_deposits', function (Blueprint $t) {
                $t->id();
                $t->string('number', 40)->nullable()->index();
                $t->unsignedBigInteger('user_id')->index();
                $t->date('deposit_date');
                $t->unsignedInteger('collections_count')->default(0);
                $t->decimal('expected_amount', 14, 2)->default(0);
                $t->decimal('declared_amount', 14, 2)->default(0);
                $t->decimal('received_amount', 14, 2)->nullable();
                $t->decimal('variance', 14, 2)->nullable();
                $t->string('status', 20)->default('pending');   // pending | approved | rejected
                $t->string('note', 255)->nullable();
                $t->string('review_note', 255)->nullable();
                $t->unsignedBigInteger('reviewed_by')->nullable();
                $t->timestamp('reviewed_at')->nullable();
                $t->timestamps();
                $t->index(['status', 'deposit_date']);
                $t->index(['user_id', 'status']);
            });
        }

        if (!Schema::hasTable('collector_visits')) {
            Schema::create('collector_visits', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->index();
                $t->unsignedBigInteger('customer_id')->index();
                $t->unsignedBigInteger('invoice_id')->nullable()->index();
                $t->string('outcome', 20);                       // paid | not_met | promise | refused | other
                $t->date('promise_date')->nullable();
                $t->decimal('amount', 14, 2)->nullable();
                $t->unsignedBigInteger('payment_id')->nullable()->index();
                $t->unsignedBigInteger('deposit_id')->nullable()->index();
                $t->string('note', 255)->nullable();
                $t->decimal('latitude', 10, 7)->nullable();
                $t->decimal('longitude', 10, 7)->nullable();
                $t->timestamp('visited_at')->nullable();
                $t->timestamps();
                $t->index(['user_id', 'outcome', 'deposit_id']);
                $t->index(['user_id', 'visited_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('collector_visits');
        Schema::dropIfExists('collector_deposits');
        Schema::dropIfExists('collector_assignments');
    }
};
