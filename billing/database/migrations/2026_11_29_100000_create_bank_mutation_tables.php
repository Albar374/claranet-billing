<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MUTASI BANK OTOMATIS — transfer bank dengan kode unik dicocokkan otomatis ke invoice.
 *  - invoice_transfer_codes : kode unik (1..999) per invoice; nominal transfer = sisa tagihan + kode.
 *                             Invoice-nya sendiri TIDAK diubah (kode hanya ditambahkan ke nominal transfer).
 *                             Per perusahaan (berdampingan dengan tabel invoices).
 *  - bank_mutations         : mutasi masuk (webhook Moota / impor CSV / input manual), idempoten via
 *                             external_id. Dipakai dari koneksi `mysql` (global, sama seperti settings &
 *                             rekening bank) — invoice tujuan dicatat sebagai (invoice_connection, invoice_id).
 *  - bank_mutation_logs     : jejak audit (masuk, cocok otomatis/manual, abaikan, impor, pengaturan).
 * Dijalankan di koneksi A & B (tabel ada di keduanya). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('invoice_transfer_codes')) {
            Schema::create('invoice_transfer_codes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('invoice_id')->unique();
                $t->unsignedSmallInteger('code');
                $t->decimal('base_amount', 14, 2)->default(0);      // sisa tagihan saat kode diterbitkan
                $t->decimal('transfer_amount', 14, 2)->default(0)->index(); // ceil(base) + code
                $t->timestamp('issued_at')->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('bank_mutations')) {
            Schema::create('bank_mutations', function (Blueprint $t) {
                $t->id();
                $t->string('external_id', 191)->unique();           // mutation_id Moota / hash isi
                $t->string('source', 20)->default('webhook');      // webhook | import | manual
                $t->string('bank', 50)->nullable();
                $t->string('account', 60)->nullable();
                $t->string('type', 4)->default('CR');               // CR (selalu; DB tidak disimpan)
                $t->decimal('amount', 14, 2)->default(0)->index();
                $t->text('description')->nullable();
                $t->timestamp('mutation_date')->nullable()->index();
                $t->string('status', 20)->default('unmatched')->index(); // matched | review | unmatched | ignored
                $t->string('match_type', 10)->nullable();          // auto | manual
                $t->string('invoice_connection', 20)->nullable();
                $t->unsignedBigInteger('invoice_id')->nullable();
                $t->string('invoice_number', 60)->nullable()->index();
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->string('customer_name', 150)->nullable();
                $t->unsignedBigInteger('payment_id')->nullable();
                $t->decimal('paid_amount', 14, 2)->nullable();      // masuk ke invoice
                $t->decimal('extra_amount', 14, 2)->nullable();     // selisih (kode unik / lebih bayar)
                $t->string('extra_handling', 10)->nullable();       // ignore | saldo
                $t->json('candidates')->nullable();
                $t->string('note', 255)->nullable();
                $t->unsignedBigInteger('matched_by')->nullable();
                $t->timestamp('matched_at')->nullable();
                $t->longText('raw')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('bank_mutation_logs')) {
            Schema::create('bank_mutation_logs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('bank_mutation_id')->nullable()->index();
                $t->string('action', 30)->index();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('user_name', 120)->nullable();
                $t->string('message', 500)->nullable();
                $t->json('data')->nullable();
                $t->timestamp('created_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_mutation_logs');
        Schema::dropIfExists('bank_mutations');
        Schema::dropIfExists('invoice_transfer_codes');
    }
};
