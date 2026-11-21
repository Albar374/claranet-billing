<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Simpan hasil "Cek DOKU" (recheck) invoice double agar persisten (tak hilang saat reload).
 * Shared (pin mysql) — menyimpan hasil untuk KEDUA perusahaan, dibedakan kolom `company` (a/b),
 * karena invoice_id auto-increment bisa sama antar DB. Unik per (company, invoice_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('doku_check_results')) return;

        Schema::create('doku_check_results', function (Blueprint $table) {
            $table->id();
            $table->char('company', 1);                 // 'a' | 'b'
            $table->unsignedBigInteger('invoice_id');   // id invoice di DB perusahaan tsb
            $table->string('invoice_number')->nullable();
            $table->string('status', 20);               // paid | paid_diff | unpaid | cash | error | noconfig
            $table->boolean('is_paid')->default(false); // DOKU konfirmasi PAID
            $table->boolean('amount_match')->default(false);
            $table->boolean('applied')->default(false); // status invoice ikut diupdate lunas
            $table->decimal('doku_amount', 15, 2)->nullable();
            $table->decimal('invoice_amount', 15, 2)->nullable();
            $table->string('doku_txn_id')->nullable();
            $table->string('payer_name')->nullable();
            $table->unsignedBigInteger('checked_by')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['company', 'invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doku_check_results');
    }
};
