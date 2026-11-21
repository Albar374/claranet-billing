<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul FINANCE — Anggaran & Biaya Rutin.
 *
 *  - finance_budgets    : anggaran pengeluaran per kategori per bulan (YYYY-MM).
 *  - finance_recurrings : transaksi berulang bulanan (gaji, sewa, upstream, dll.) yang
 *                         dicatat otomatis ke finance_transactions oleh scheduler
 *                         (perintah `finance:recurring`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('finance_budgets')) {
            Schema::create('finance_budgets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')->constrained('finance_categories')->cascadeOnDelete();
                $table->char('period', 7); // YYYY-MM
                $table->decimal('amount', 15, 2)->default(0);
                $table->string('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['category_id', 'period']);
                $table->index('period');
            });
        }

        if (!Schema::hasTable('finance_recurrings')) {
            Schema::create('finance_recurrings', function (Blueprint $table) {
                $table->id();
                $table->enum('type', ['income', 'expense'])->default('expense');
                $table->foreignId('account_id')->constrained('finance_accounts')->cascadeOnDelete();
                $table->foreignId('category_id')->nullable()->constrained('finance_categories')->nullOnDelete();
                $table->decimal('amount', 15, 2);
                $table->string('description');
                $table->unsignedTinyInteger('day_of_month')->default(1); // 1–28
                $table->boolean('is_active')->default(true);
                $table->char('last_generated_period', 7)->nullable(); // YYYY-MM terakhir yang sudah dicatat
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['is_active', 'day_of_month']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_recurrings');
        Schema::dropIfExists('finance_budgets');
    }
};
