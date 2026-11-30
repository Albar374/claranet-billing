<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEWA TIANG & IZIN JARINGAN — registri tiang, kontrak sewa tiang, pembayaran sewa, izin jaringan.
 *  - poles                  : registri tiang. owner_type pln|telkom|pemda|sendiri|lainnya, owner_name, lat/lng, alamat,
 *                             zone_id / regional_id, tautan opsional odp_id / odc_id, status active|planned|damaged|removed,
 *                             photo (path disk private, disajikan lewat controller berizin).
 *  - pole_leases            : kontrak sewa tiang ke pemilik (lessor). Jumlah tiang = daftar tiang (pole_lease_items)
 *                             bila ada, selain itu pole_count. Harga per tiang per periode (monthly|yearly),
 *                             start/end, next_due_date (jatuh tempo berikutnya), reminded_for / overdue_notified_for
 *                             = tanggal jatuh tempo yang sudah diingatkan (idempoten poles:remind).
 *  - pole_lease_items       : tiang yang tercakup kontrak (unik lease_id + pole_id).
 *  - pole_lease_payments    : pembayaran per periode (period_start..period_end), bukti di disk private,
 *                             finance_transaction_id bila dicatat sebagai pengeluaran Transaksi Kas.
 *  - pole_permits           : izin jaringan (jenis, penerbit, nomor, berlaku dari/sampai, dokumen di disk private),
 *                             cakupan scope_type all|area|poles (+ zone_id / regional_id / pole_permit_items).
 *  - pole_permit_items      : tiang yang tercakup izin (scope_type = poles).
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('poles')) {
            Schema::create('poles', function (Blueprint $t) {
                $t->id();
                $t->string('code', 60)->index();
                $t->string('owner_type', 20)->default('pln')->index();   // pln | telkom | pemda | sendiri | lainnya
                $t->string('owner_name', 150)->nullable();
                $t->decimal('latitude', 10, 7)->nullable();
                $t->decimal('longitude', 10, 7)->nullable();
                $t->string('address', 255)->nullable();
                $t->unsignedBigInteger('zone_id')->nullable()->index();
                $t->unsignedBigInteger('regional_id')->nullable()->index();
                $t->unsignedBigInteger('odp_id')->nullable()->index();
                $t->unsignedBigInteger('odc_id')->nullable()->index();
                $t->string('status', 20)->default('active')->index();     // active | planned | damaged | removed
                $t->string('photo', 255)->nullable();
                $t->text('notes')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('pole_leases')) {
            Schema::create('pole_leases', function (Blueprint $t) {
                $t->id();
                $t->string('name', 150);
                $t->string('lessor_type', 20)->default('pln');           // sama dengan poles.owner_type
                $t->string('lessor_name', 150);
                $t->string('lessor_contact', 150)->nullable();
                $t->string('contract_number', 100)->nullable();
                $t->unsignedInteger('pole_count')->default(0);
                $t->decimal('price_per_pole', 14, 2)->default(0);
                $t->string('billing_period', 10)->default('monthly');     // monthly | yearly
                $t->date('start_date');
                $t->date('end_date')->nullable();
                $t->date('next_due_date')->nullable();
                $t->string('status', 20)->default('active');             // active | ended | cancelled
                $t->unsignedBigInteger('finance_account_id')->nullable();
                $t->unsignedBigInteger('finance_category_id')->nullable();
                $t->date('reminded_for')->nullable();
                $t->date('overdue_notified_for')->nullable();
                $t->text('notes')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['status', 'next_due_date']);
            });
        }

        if (!Schema::hasTable('pole_lease_items')) {
            Schema::create('pole_lease_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('lease_id');
                $t->unsignedBigInteger('pole_id')->index();
                $t->timestamps();
                $t->unique(['lease_id', 'pole_id']);
            });
        }

        if (!Schema::hasTable('pole_lease_payments')) {
            Schema::create('pole_lease_payments', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('lease_id')->index();
                $t->date('period_start');
                $t->date('period_end');
                $t->decimal('amount', 14, 2)->default(0);
                $t->date('paid_at');
                $t->string('method', 30)->default('transfer');
                $t->string('reference', 120)->nullable();
                $t->string('proof_path', 255)->nullable();
                $t->unsignedBigInteger('finance_transaction_id')->nullable();
                $t->text('notes')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['lease_id', 'period_start']);
            });
        }

        if (!Schema::hasTable('pole_permits')) {
            Schema::create('pole_permits', function (Blueprint $t) {
                $t->id();
                $t->string('permit_type', 30)->default('lainnya');
                $t->string('title', 150);
                $t->string('issuer', 150);
                $t->string('permit_number', 120)->nullable();
                $t->date('valid_from')->nullable();
                $t->date('valid_until')->nullable();
                $t->string('document_path', 255)->nullable();
                $t->string('scope_type', 10)->default('all');            // all | area | poles
                $t->unsignedBigInteger('zone_id')->nullable();
                $t->unsignedBigInteger('regional_id')->nullable();
                $t->string('scope_note', 255)->nullable();
                $t->string('status', 20)->default('active');             // active | revoked
                $t->date('reminded_for')->nullable();
                $t->date('overdue_notified_for')->nullable();
                $t->text('notes')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['status', 'valid_until']);
            });
        }

        if (!Schema::hasTable('pole_permit_items')) {
            Schema::create('pole_permit_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('permit_id');
                $t->unsignedBigInteger('pole_id')->index();
                $t->timestamps();
                $t->unique(['permit_id', 'pole_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pole_permit_items');
        Schema::dropIfExists('pole_permits');
        Schema::dropIfExists('pole_lease_payments');
        Schema::dropIfExists('pole_lease_items');
        Schema::dropIfExists('pole_leases');
        Schema::dropIfExists('poles');
    }
};
