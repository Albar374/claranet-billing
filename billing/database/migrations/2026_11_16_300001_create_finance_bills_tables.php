<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul FINANCE — Hutang / Tagihan Vendor (accounts payable).
 *
 *  - finance_bills         : tagihan dari supplier/vendor yang wajib dibayar perusahaan.
 *  - finance_bill_payments : riwayat pembayaran (penuh/sebagian). Tiap pembayaran membuat satu
 *                            baris pengeluaran di finance_transactions (transaction_id) pada akun
 *                            kas yang dipilih, sehingga saldo kas & laporan ikut berkurang.
 *
 * Catatan: tabel `vendors` yang ada adalah MITRA bagi hasil (bukan supplier), jadi tagihan
 * hanya menyimpan nama supplier (supplier_name) tanpa relasi vendor_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('finance_bills')) {
            Schema::create('finance_bills', function (Blueprint $table) {
                $table->id();
                $table->string('bill_number')->unique();
                $table->string('supplier_name');
                $table->foreignId('category_id')->nullable()->constrained('finance_categories')->nullOnDelete();
                $table->decimal('amount', 15, 2);
                $table->decimal('paid_amount', 15, 2)->default(0);
                $table->date('bill_date');
                $table->date('due_date');
                $table->enum('status', ['unpaid', 'partial', 'paid', 'void'])->default('unpaid');
                $table->text('description')->nullable();
                $table->string('attachment')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['status', 'due_date']);
                $table->index('supplier_name');
                $table->index('bill_date');
            });
        }

        if (!Schema::hasTable('finance_bill_payments')) {
            Schema::create('finance_bill_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('bill_id')->constrained('finance_bills')->cascadeOnDelete();
                $table->foreignId('account_id')->constrained('finance_accounts');
                $table->decimal('amount', 15, 2);
                $table->date('paid_at');
                // Baris pengeluaran kas yang dibuat untuk pembayaran ini.
                $table->foreignId('transaction_id')->nullable()->constrained('finance_transactions')->nullOnDelete();
                $table->string('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['bill_id', 'paid_at']);
                $table->index('transaction_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_bill_payments');
        Schema::dropIfExists('finance_bills');
    }
};
