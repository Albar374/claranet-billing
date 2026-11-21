<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modul AKUNTANSI double-entry (kontrak HR × Finance v2 §9).
 *
 *  - acc_accounts      : bagan akun (COA). Akun kas/bank = anak "1-1000 Kas & Bank" yang ditautkan ke
 *                        finance_accounts; akun pendapatan/beban ditautkan ke finance_categories.
 *  - acc_journals      : header jurnal (otomatis dari finance_transactions, manual, atau saldo awal).
 *  - acc_journal_lines : baris debit/kredit.
 *
 * Basis kas: jurnal otomatis dibuat dari buku Transaksi Kas (AccountingService::postFinanceTransaction).
 * Setelah tabel & COA default dibuat, seluruh transaksi kas yang sudah ada di-backfill (sama dengan
 * `php artisan accounting:rebuild`). Backfill dibungkus try/catch — gagal tidak menggagalkan migrasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('acc_accounts')) {
            Schema::create('acc_accounts', function (Blueprint $table) {
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('name', 150);
                $table->string('type', 10);            // ASSET | LIABILITY | EQUITY | REVENUE | EXPENSE
                $table->string('normal_balance', 6);   // DEBIT | CREDIT
                $table->foreignId('parent_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
                $table->foreignId('finance_account_id')->nullable()->unique()->constrained('finance_accounts')->nullOnDelete();
                $table->foreignId('finance_category_id')->nullable()->unique()->constrained('finance_categories')->nullOnDelete();
                $table->string('system_key', 40)->nullable()->unique();
                $table->boolean('is_active')->default(true);
                $table->decimal('opening_balance', 15, 2)->default(0);
                $table->string('description')->nullable();
                $table->timestamps();
                $table->index(['type', 'is_active']);
            });
        }

        if (!Schema::hasTable('acc_journals')) {
            Schema::create('acc_journals', function (Blueprint $table) {
                $table->id();
                $table->string('journal_number', 30)->unique();   // JU-YYYYMM-####
                $table->date('journal_date');
                $table->string('description', 255);
                $table->string('source_type', 30)->nullable();     // finance_transaction | manual | opening
                $table->unsignedBigInteger('source_id')->nullable();
                $table->string('status', 8)->default('POSTED');    // POSTED | VOID
                $table->decimal('total', 15, 2)->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['source_type', 'source_id']);
                $table->index(['status', 'journal_date']);
                $table->index('journal_date');
            });
        }

        if (!Schema::hasTable('acc_journal_lines')) {
            Schema::create('acc_journal_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('journal_id')->constrained('acc_journals')->cascadeOnDelete();
                $table->foreignId('account_id')->constrained('acc_accounts')->restrictOnDelete();
                $table->decimal('debit', 15, 2)->default(0);
                $table->decimal('credit', 15, 2)->default(0);
                $table->string('memo')->nullable();
                $table->timestamps();
                $table->index('account_id');
            });
        }

        $this->seedDefaultAccounts();

        // Backfill: akun kas per finance_account, akun per kategori, saldo awal & jurnal semua transaksi kas.
        try {
            app(\App\Services\AccountingService::class)->rebuild();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** COA default (idempoten per system_key / code). */
    private function seedDefaultAccounts(): void
    {
        $now = now();
        // [code, name, type, system_key, parent_system_key, description]
        $rows = [
            ['1-1000', 'Kas & Bank',                       'ASSET',     'cash_bank',             null, 'Induk akun kas/bank — anak akun dibuat otomatis per Akun Kas & Bank finance'],
            ['1-1200', 'Piutang Usaha',                    'ASSET',     'accounts_receivable',   null, 'Piutang pelanggan (jurnal manual). Neraca juga menampilkan sisa invoice belum lunas sebagai informasi'],
            ['1-1300', 'Piutang Karyawan',                 'ASSET',     'employee_receivable',   null, 'Kasbon karyawan: pencairan (Dr) & pelunasan/potong gaji (Cr)'],
            ['2-1000', 'Hutang Usaha',                     'LIABILITY', 'accounts_payable',      null, 'Hutang vendor (jurnal manual). Neraca juga menampilkan tagihan vendor belum lunas sebagai informasi'],
            ['2-1100', 'Hutang Gaji',                      'LIABILITY', 'salary_payable',        null, null],
            ['2-1200', 'Hutang BPJS & PPh21',              'LIABILITY', 'tax_payable',           null, null],
            ['3-1000', 'Modal',                            'EQUITY',    'equity',                null, null],
            ['3-2000', 'Laba Ditahan',                     'EQUITY',    'retained_earnings',     null, null],
            ['3-9000', 'Saldo Awal',                       'EQUITY',    'opening_equity',        null, 'Lawan saldo awal akun (opening balance)'],
            ['4-1000', 'Pendapatan',                       'REVENUE',   'revenue',               null, 'Induk akun pendapatan — anak akun dibuat otomatis per kategori pemasukan'],
            ['4-9999', 'Pendapatan Lain (Tanpa Kategori)', 'REVENUE',   'uncategorized_income',  null, 'Pemasukan kas tanpa kategori'],
            ['5-1000', 'Beban',                            'EXPENSE',   'expense',               null, 'Induk akun beban — anak akun dibuat otomatis per kategori pengeluaran'],
            ['5-9999', 'Beban Lain (Tanpa Kategori)',      'EXPENSE',   'uncategorized_expense', null, 'Pengeluaran kas tanpa kategori'],
        ];

        foreach ($rows as [$code, $name, $type, $key, $parent, $desc]) {
            if (DB::table('acc_accounts')->where('system_key', $key)->exists()
                || DB::table('acc_accounts')->where('code', $code)->exists()) {
                continue;
            }
            DB::table('acc_accounts')->insert([
                'code'           => $code,
                'name'           => $name,
                'type'           => $type,
                'normal_balance' => in_array($type, ['ASSET', 'EXPENSE'], true) ? 'DEBIT' : 'CREDIT',
                'parent_id'      => null,
                'system_key'     => $key,
                'is_active'      => true,
                'opening_balance' => 0,
                'description'    => $desc,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_journal_lines');
        Schema::dropIfExists('acc_journals');
        Schema::dropIfExists('acc_accounts');
    }
};
