<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modul FINANCE — sistem keuangan & laporan.
 *
 * Tiga tabel baru (tidak menduplikasi income invoice/payment yang sudah ada):
 *  - finance_accounts     : akun kas / bank / e-wallet (punya saldo awal).
 *  - finance_categories   : kategori pemasukan/pengeluaran.
 *  - finance_transactions : buku transaksi (pemasukan, pengeluaran, transfer).
 *
 * Pendapatan dari pembayaran invoice tetap di tabel `payments`; modul finance
 * menampilkannya di laporan (Laba Rugi = pendapatan usaha) tanpa menyalin baris
 * agar tidak terjadi dobel hitung.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('type', ['cash', 'bank', 'ewallet', 'other'])->default('cash');
            $table->string('bank_name')->nullable();
            $table->string('account_number')->nullable();
            $table->string('account_holder')->nullable();
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->string('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('finance_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('type', ['income', 'expense']);
            $table->string('color', 20)->nullable();
            $table->string('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['type', 'is_active']);
        });

        Schema::create('finance_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('trx_number')->unique();
            $table->enum('type', ['income', 'expense', 'transfer']);
            $table->foreignId('account_id')->constrained('finance_accounts')->cascadeOnDelete();
            // Tujuan transfer (hanya untuk type=transfer).
            $table->foreignId('to_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('finance_categories')->nullOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('trx_date');
            $table->string('description')->nullable();
            $table->string('reference')->nullable();
            // Tautan opsional ke pembayaran invoice (bila suatu saat disetor ke kas).
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->string('attachment')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['type', 'trx_date']);
            $table->index('account_id');
            $table->index('category_id');
            $table->index('trx_date');
        });

        // Data awal: akun kas default + kategori umum (idempoten via cek kosong).
        if (DB::table('finance_accounts')->count() === 0) {
            DB::table('finance_accounts')->insert([
                'name' => 'Kas Utama', 'type' => 'cash', 'opening_balance' => 0,
                'is_active' => true, 'sort_order' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        if (DB::table('finance_categories')->count() === 0) {
            $now = now();
            $rows = [];
            $income = ['Pendapatan Lain-lain', 'Penjualan Perangkat', 'Pendapatan Instalasi', 'Pendapatan Mutasi/Setoran'];
            $expense = ['Gaji & Upah', 'Operasional Kantor', 'Perangkat & Material', 'Biaya Internet/Upstream',
                        'Listrik & Utilitas', 'Sewa', 'Transport & BBM', 'Marketing & Promosi',
                        'Pemeliharaan Jaringan', 'Pajak & Retribusi', 'Lain-lain'];
            $i = 0;
            foreach ($income as $n)  { $rows[] = ['name' => $n, 'type' => 'income',  'is_active' => true, 'sort_order' => $i++, 'created_at' => $now, 'updated_at' => $now]; }
            $i = 0;
            foreach ($expense as $n) { $rows[] = ['name' => $n, 'type' => 'expense', 'is_active' => true, 'sort_order' => $i++, 'created_at' => $now, 'updated_at' => $now]; }
            DB::table('finance_categories')->insert($rows);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_transactions');
        Schema::dropIfExists('finance_categories');
        Schema::dropIfExists('finance_accounts');
    }
};
