<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul Penggajian (payroll) — gaji dihitung dari absensi.
 * - hr_salary_profiles   : profil gaji per karyawan (sekali set, berlaku terus sampai diubah)
 * - hr_salary_components : komponen tambahan tetap per karyawan (tunjangan / potongan)
 * - hr_payroll_periods   : periode gaji bulanan (DRAFT → APPROVED → PAID)
 * - hr_payslips          : slip gaji per karyawan per periode
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_salary_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->unique()->constrained('hr_employees')->cascadeOnDelete();
            $t->string('salary_type', 10)->default('MONTHLY'); // MONTHLY | DAILY
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->decimal('daily_rate', 15, 2)->default(0);
            $t->decimal('fixed_allowance', 15, 2)->default(0);
            $t->decimal('transport_per_day', 15, 2)->default(0);
            $t->decimal('meal_per_day', 15, 2)->default(0);
            $t->decimal('overtime_rate_per_hour', 15, 2)->default(0);
            $t->decimal('late_deduction_per_occurrence', 15, 2)->default(0);
            $t->decimal('late_deduction_per_minute', 15, 2)->default(0);
            $t->string('absent_deduction_mode', 10)->default('PRORATE'); // PRORATE | FIXED
            $t->decimal('absent_deduction_amount', 15, 2)->default(0);
            $t->decimal('bpjs_percent', 5, 2)->default(0);
            $t->decimal('tax_percent', 5, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('notes')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('hr_salary_components', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $t->string('name', 100);
            $t->string('type', 10); // EARNING | DEDUCTION
            $t->decimal('amount', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('hr_payroll_periods', function (Blueprint $t) {
            $t->id();
            $t->char('period', 7)->unique(); // YYYY-MM
            $t->date('start_date');
            $t->date('end_date');
            $t->string('status', 12)->default('DRAFT'); // DRAFT | APPROVED | PAID
            $t->unsignedInteger('employee_count')->default(0);
            $t->decimal('total_gross', 15, 2)->default(0);
            $t->decimal('total_deductions', 15, 2)->default(0);
            $t->decimal('total_net', 15, 2)->default(0);
            $t->timestamp('calculated_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('paid_at')->nullable();
            $t->foreignId('finance_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $t->foreignId('finance_transaction_id')->nullable()->constrained('finance_transactions')->nullOnDelete();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'start_date', 'end_date']);
        });

        Schema::create('hr_payslips', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payroll_period_id')->constrained('hr_payroll_periods')->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $t->string('slip_number', 30)->unique();
            $t->string('status', 12)->default('DRAFT'); // ikut status periode
            $t->string('salary_type', 10)->default('MONTHLY');
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->unsignedSmallInteger('scheduled_days')->default(0);
            $t->unsignedSmallInteger('present_days')->default(0);
            $t->unsignedSmallInteger('late_count')->default(0);
            $t->unsignedInteger('late_minutes')->default(0);
            $t->unsignedSmallInteger('early_leave_count')->default(0);
            $t->unsignedSmallInteger('paid_leave_days')->default(0);
            $t->unsignedSmallInteger('unpaid_leave_days')->default(0);
            $t->unsignedSmallInteger('absent_days')->default(0);
            $t->decimal('overtime_hours', 6, 2)->default(0);
            $t->json('earnings')->nullable();    // [{code, label, amount}]
            $t->json('deductions')->nullable();  // [{code, label, amount}]
            $t->json('adjustments')->nullable(); // [{label, amount}] manual HR, tidak hilang saat hitung ulang
            $t->decimal('gross', 15, 2)->default(0);
            $t->decimal('total_deductions', 15, 2)->default(0);
            $t->decimal('net', 15, 2)->default(0);
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
            $t->timestamp('calculated_at')->nullable();
            $t->string('notes')->nullable();
            $t->timestamps();
            $t->unique(['payroll_period_id', 'employee_id']);
            $t->index(['employee_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_payslips');
        Schema::dropIfExists('hr_payroll_periods');
        Schema::dropIfExists('hr_salary_components');
        Schema::dropIfExists('hr_salary_profiles');
    }
};
