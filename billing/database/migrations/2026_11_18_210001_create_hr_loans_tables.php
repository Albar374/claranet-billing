<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kasbon / pinjaman karyawan + reimburse dibayar bersama gaji.
 * - hr_loans            : pengajuan kasbon (PENDING → APPROVED → ACTIVE → PAID_OFF; REJECTED/CANCELLED)
 * - hr_loan_repayments  : cicilan (dipotong slip gaji = PAYROLL, atau pelunasan manual Finance = MANUAL)
 * - finance_categories.exclude_from_pl : kategori perpindahan neraca (tidak masuk Laba Rugi)
 * - hr_reimbursements.payout_method / payslip_id : reimburse dibayar via transfer atau bersama gaji
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hr_loans')) {
            Schema::create('hr_loans', function (Blueprint $t) {
                $t->id();
                $t->string('loan_number', 30)->unique(); // KSB-YYYYMM-####
                $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
                $t->decimal('amount', 15, 2);
                $t->decimal('approved_amount', 15, 2)->nullable();
                $t->unsignedSmallInteger('installments');
                $t->decimal('installment_amount', 15, 2)->default(0);
                $t->decimal('paid_amount', 15, 2)->default(0);
                $t->decimal('remaining', 15, 2)->default(0);
                $t->string('purpose', 255);
                $t->string('status', 12)->default('PENDING'); // PENDING | APPROVED | ACTIVE | PAID_OFF | REJECTED | CANCELLED
                $t->char('start_period', 7)->nullable(); // YYYY-MM periode gaji pertama dipotong
                $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('approved_at')->nullable();
                $t->string('rejected_reason')->nullable();
                $t->foreignId('disbursed_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('disbursed_at')->nullable();
                $t->foreignId('finance_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
                $t->foreignId('finance_transaction_id')->nullable()->constrained('finance_transactions')->nullOnDelete();
                $t->text('notes')->nullable();
                $t->timestamps();
                $t->index(['employee_id', 'status']);
                $t->index('status');
            });
        }

        if (!Schema::hasTable('hr_loan_repayments')) {
            Schema::create('hr_loan_repayments', function (Blueprint $t) {
                $t->id();
                $t->foreignId('loan_id')->constrained('hr_loans')->cascadeOnDelete();
                $t->decimal('amount', 15, 2);
                $t->date('paid_date');
                $t->string('source', 10)->default('MANUAL'); // PAYROLL | MANUAL
                $t->foreignId('payslip_id')->nullable()->constrained('hr_payslips')->nullOnDelete();
                $t->foreignId('finance_transaction_id')->nullable()->constrained('finance_transactions')->nullOnDelete();
                $t->string('notes')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->unique(['loan_id', 'payslip_id']);
            });
        }

        if (Schema::hasTable('finance_categories') && !Schema::hasColumn('finance_categories', 'exclude_from_pl')) {
            Schema::table('finance_categories', function (Blueprint $t) {
                $t->boolean('exclude_from_pl')->default(false)->after('is_active');
            });
        }

        if (Schema::hasTable('hr_reimbursements')) {
            if (!Schema::hasColumn('hr_reimbursements', 'payout_method')) {
                Schema::table('hr_reimbursements', function (Blueprint $t) {
                    $t->string('payout_method', 10)->default('TRANSFER')->after('status'); // TRANSFER | PAYROLL
                });
            }
            if (!Schema::hasColumn('hr_reimbursements', 'payslip_id')) {
                Schema::table('hr_reimbursements', function (Blueprint $t) {
                    $t->foreignId('payslip_id')->nullable()->after('payout_method')->constrained('hr_payslips')->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hr_reimbursements')) {
            if (Schema::hasColumn('hr_reimbursements', 'payslip_id')) {
                Schema::table('hr_reimbursements', function (Blueprint $t) {
                    $t->dropConstrainedForeignId('payslip_id');
                });
            }
            if (Schema::hasColumn('hr_reimbursements', 'payout_method')) {
                Schema::table('hr_reimbursements', function (Blueprint $t) {
                    $t->dropColumn('payout_method');
                });
            }
        }
        if (Schema::hasTable('finance_categories') && Schema::hasColumn('finance_categories', 'exclude_from_pl')) {
            Schema::table('finance_categories', function (Blueprint $t) {
                $t->dropColumn('exclude_from_pl');
            });
        }
        Schema::dropIfExists('hr_loan_repayments');
        Schema::dropIfExists('hr_loans');
    }
};
