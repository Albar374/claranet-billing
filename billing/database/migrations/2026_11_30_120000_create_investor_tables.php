<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BAGI HASIL INVESTOR — investor membiayai area jaringan (ODP/ODC/POP/zona/regional) dan menerima
 * persentase pendapatan pelanggan di area tsb.
 *  - investors                  : data investor + token link berbagi (tanpa login)
 *  - investor_contracts         : kontrak investasi (modal, tanggal mulai, % bagi hasil, dasar paid|billed,
 *                                 tanpa PPN, potongan biaya tetap / bulan, berhenti saat balik modal)
 *  - investor_contract_scopes   : cakupan area kontrak (scope_type odp|odc|pop|zone|regional + id + nama snapshot)
 *  - investor_statements        : laporan bulanan per kontrak (draft → approved → paid), unik per (kontrak, periode)
 *  - investor_statement_lines   : rincian pelanggan / invoice / pembayaran yang dihitung pada laporan
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('investors')) {
            Schema::create('investors', function (Blueprint $t) {
                $t->id();
                $t->string('name', 150);
                $t->string('phone', 30)->nullable();          // nomor WA
                $t->string('bank_name', 100)->nullable();
                $t->string('bank_account', 60)->nullable();
                $t->string('bank_holder', 150)->nullable();
                $t->text('notes')->nullable();
                $t->string('share_token', 40)->nullable()->unique();
                $t->boolean('share_enabled')->default(false);
                $t->boolean('is_active')->default(true);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('investor_contracts')) {
            Schema::create('investor_contracts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('investor_id')->index();
                $t->string('name', 150);                       // label kontrak, mis. "ODP Blok A"
                $t->decimal('capital_amount', 15, 2)->default(0);
                $t->date('start_date');
                $t->date('end_date')->nullable();
                $t->decimal('share_percent', 5, 2)->default(0);
                $t->string('basis', 10)->default('paid');      // paid | billed
                $t->boolean('exclude_tax')->default(true);
                $t->decimal('monthly_cost', 15, 2)->default(0);
                $t->string('cost_note', 150)->nullable();
                $t->boolean('stop_at_payback')->default(false);
                $t->string('status', 20)->default('active');   // active | paused | completed | ended
                $t->text('notes')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['status', 'start_date']);
            });
        }

        if (!Schema::hasTable('investor_contract_scopes')) {
            Schema::create('investor_contract_scopes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('contract_id')->index();
                $t->string('scope_type', 20);                  // odp | odc | pop | zone | regional
                $t->unsignedBigInteger('scope_id');
                $t->string('scope_name', 150)->nullable();
                $t->timestamps();
                $t->unique(['contract_id', 'scope_type', 'scope_id'], 'inv_scope_unique');
            });
        }

        if (!Schema::hasTable('investor_statements')) {
            Schema::create('investor_statements', function (Blueprint $t) {
                $t->id();
                $t->string('number', 40)->unique();
                $t->unsignedBigInteger('investor_id')->index();
                $t->unsignedBigInteger('contract_id');
                $t->char('period', 7);                         // YYYY-MM
                $t->date('period_start');
                $t->date('period_end');
                $t->string('basis', 10)->default('paid');
                $t->decimal('share_percent', 5, 2)->default(0);
                $t->unsignedInteger('customers_count')->default(0);
                $t->unsignedInteger('items_count')->default(0);
                $t->decimal('gross_amount', 15, 2)->default(0); // nominal pembayaran/tagihan
                $t->decimal('tax_amount', 15, 2)->default(0);   // PPN yang dikeluarkan
                $t->decimal('base_amount', 15, 2)->default(0);  // dasar bagi hasil
                $t->decimal('share_amount', 15, 2)->default(0);
                $t->decimal('cost_amount', 15, 2)->default(0);
                $t->decimal('net_amount', 15, 2)->default(0);   // dibayarkan ke investor
                $t->boolean('capped')->default(false);          // dibatasi sisa modal (balik modal)
                $t->string('status', 20)->default('draft');     // draft | approved | paid
                $t->timestamp('generated_at')->nullable();
                $t->unsignedBigInteger('generated_by')->nullable();
                $t->timestamp('approved_at')->nullable();
                $t->unsignedBigInteger('approved_by')->nullable();
                $t->date('paid_at')->nullable();
                $t->unsignedBigInteger('paid_by')->nullable();
                $t->string('payout_method', 30)->nullable();
                $t->string('payout_reference', 120)->nullable();
                $t->string('proof_path', 255)->nullable();      // disk privat 'local'
                $t->unsignedBigInteger('finance_transaction_id')->nullable();
                $t->timestamp('wa_sent_at')->nullable();
                $t->text('notes')->nullable();
                $t->timestamps();
                $t->unique(['contract_id', 'period'], 'inv_stmt_contract_period');
                $t->index(['status', 'period']);
            });
        }

        if (!Schema::hasTable('investor_statement_lines')) {
            Schema::create('investor_statement_lines', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('statement_id')->index();
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->string('customer_name', 150)->nullable();
                $t->string('area_name', 150)->nullable();
                $t->unsignedBigInteger('invoice_id')->nullable();
                $t->string('invoice_number', 60)->nullable();
                $t->unsignedBigInteger('payment_id')->nullable();
                $t->date('ref_date')->nullable();
                $t->decimal('amount', 15, 2)->default(0);
                $t->decimal('tax_amount', 15, 2)->default(0);
                $t->decimal('base_amount', 15, 2)->default(0);
                $t->decimal('share_amount', 15, 2)->default(0);
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_statement_lines');
        Schema::dropIfExists('investor_statements');
        Schema::dropIfExists('investor_contract_scopes');
        Schema::dropIfExists('investor_contracts');
        Schema::dropIfExists('investors');
    }
};
