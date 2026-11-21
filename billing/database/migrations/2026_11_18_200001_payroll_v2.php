<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penggajian v2 (docs/hr-finance-v2-contract.md §3–§5, §8):
 * - hr_salary_profiles : PPh21 TER (PTKP, metode, ditanggung perusahaan) & BPJS resmi
 * - hr_payroll_periods : jenis periode REGULAR | THR | BONUS (unique(period) → unique(period, type)),
 *                        total reimburse / cicilan kasbon / biaya perusahaan
 * - hr_payslips        : iuran perusahaan, rincian pajak, masa kerja (THR)
 * - hr_commission_rules & hr_commissions : komisi sales & teknisi
 * Semua langkah diberi guard hasTable/hasColumn/hasIndex supaya aman dijalankan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Profil gaji: pajak & BPJS ─────────────────────────────────────────
        if (Schema::hasTable('hr_salary_profiles')) {
            $cols = [
                'ptkp_status'          => fn (Blueprint $t) => $t->string('ptkp_status', 5)->default('TK/0'),
                'tax_method'           => fn (Blueprint $t) => $t->string('tax_method', 10)->default('PERCENT'),
                'tax_borne_by_company' => fn (Blueprint $t) => $t->boolean('tax_borne_by_company')->default(false),
                'bpjs_mode'            => fn (Blueprint $t) => $t->string('bpjs_mode', 10)->default('PERCENT'),
                'bpjs_kesehatan'       => fn (Blueprint $t) => $t->boolean('bpjs_kesehatan')->default(true),
                'bpjs_jht'             => fn (Blueprint $t) => $t->boolean('bpjs_jht')->default(true),
                'bpjs_jp'              => fn (Blueprint $t) => $t->boolean('bpjs_jp')->default(true),
                'bpjs_jkk_jkm'         => fn (Blueprint $t) => $t->boolean('bpjs_jkk_jkm')->default(true),
                'jkk_rate'             => fn (Blueprint $t) => $t->decimal('jkk_rate', 5, 2)->default(0.24),
                'bpjs_wage_base'       => fn (Blueprint $t) => $t->decimal('bpjs_wage_base', 15, 2)->nullable(),
            ];
            foreach ($cols as $name => $def) {
                if (!Schema::hasColumn('hr_salary_profiles', $name)) {
                    Schema::table('hr_salary_profiles', fn (Blueprint $t) => $def($t));
                }
            }
        }

        // ── Periode gaji: jenis & total tambahan ─────────────────────────────
        if (Schema::hasTable('hr_payroll_periods')) {
            $cols = [
                'type'                 => fn (Blueprint $t) => $t->string('type', 10)->default('REGULAR')->after('period'),
                'label'                => fn (Blueprint $t) => $t->string('label', 100)->nullable(),
                'pay_date'             => fn (Blueprint $t) => $t->date('pay_date')->nullable(),
                'bonus_multiplier'     => fn (Blueprint $t) => $t->decimal('bonus_multiplier', 6, 2)->nullable(),
                'total_reimburse'      => fn (Blueprint $t) => $t->decimal('total_reimburse', 15, 2)->default(0),
                'total_loan_deduction' => fn (Blueprint $t) => $t->decimal('total_loan_deduction', 15, 2)->default(0),
                'total_employer_cost'  => fn (Blueprint $t) => $t->decimal('total_employer_cost', 15, 2)->default(0),
            ];
            foreach ($cols as $name => $def) {
                if (!Schema::hasColumn('hr_payroll_periods', $name)) {
                    Schema::table('hr_payroll_periods', fn (Blueprint $t) => $def($t));
                }
            }

            // unique(period) → unique(period, type): THR/BONUS boleh di bulan yang sama dengan gaji bulanan.
            if (!Schema::hasIndex('hr_payroll_periods', 'hr_payroll_periods_period_type_unique')) {
                Schema::table('hr_payroll_periods', fn (Blueprint $t) => $t->unique(['period', 'type'], 'hr_payroll_periods_period_type_unique'));
            }
            if (Schema::hasIndex('hr_payroll_periods', 'hr_payroll_periods_period_unique')) {
                Schema::table('hr_payroll_periods', fn (Blueprint $t) => $t->dropUnique('hr_payroll_periods_period_unique'));
            }
        }

        // ── Slip: iuran perusahaan, rincian pajak, masa kerja ────────────────
        if (Schema::hasTable('hr_payslips')) {
            $cols = [
                'employer_contributions' => fn (Blueprint $t) => $t->json('employer_contributions')->nullable(),
                'tax_details'            => fn (Blueprint $t) => $t->json('tax_details')->nullable(),
                'tenure_months'          => fn (Blueprint $t) => $t->unsignedSmallInteger('tenure_months')->nullable(),
            ];
            foreach ($cols as $name => $def) {
                if (!Schema::hasColumn('hr_payslips', $name)) {
                    Schema::table('hr_payslips', fn (Blueprint $t) => $def($t));
                }
            }
        }

        // ── Komisi ───────────────────────────────────────────────────────────
        if (!Schema::hasTable('hr_commission_rules')) {
            Schema::create('hr_commission_rules', function (Blueprint $t) {
                $t->id();
                $t->string('name', 100);
                $t->string('source', 20);                 // NEW_CUSTOMER | TICKET_RESOLVED
                $t->string('ticket_type', 30)->nullable(); // filter tickets.type; null = semua
                $t->string('amount_type', 10);            // FIXED | PERCENT_PACKAGE
                $t->decimal('amount', 15, 2)->default(0);
                $t->boolean('is_active')->default(true);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('hr_commissions')) {
            Schema::create('hr_commissions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
                $t->foreignId('rule_id')->constrained('hr_commission_rules')->cascadeOnDelete();
                $t->string('source_type', 20);            // customer | ticket
                $t->unsignedBigInteger('source_id');
                $t->string('description', 255);
                $t->decimal('amount', 15, 2)->default(0);
                $t->date('earned_date');
                $t->foreignId('payslip_id')->nullable()->constrained('hr_payslips')->nullOnDelete();
                $t->string('status', 10)->default('PENDING'); // PENDING | PAID | CANCELLED
                $t->timestamps();
                $t->unique(['rule_id', 'source_type', 'source_id']);
                $t->index(['employee_id', 'status', 'earned_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_commissions');
        Schema::dropIfExists('hr_commission_rules');

        if (Schema::hasTable('hr_payslips')) {
            foreach (['employer_contributions', 'tax_details', 'tenure_months'] as $c) {
                if (Schema::hasColumn('hr_payslips', $c)) {
                    Schema::table('hr_payslips', fn (Blueprint $t) => $t->dropColumn($c));
                }
            }
        }

        if (Schema::hasTable('hr_payroll_periods')) {
            // Kembalikan unique(period) — periode THR/BONUS dihapus dulu agar tidak bentrok.
            if (Schema::hasColumn('hr_payroll_periods', 'type')) {
                \Illuminate\Support\Facades\DB::table('hr_payroll_periods')->where('type', '!=', 'REGULAR')->delete();
            }
            if (!Schema::hasIndex('hr_payroll_periods', 'hr_payroll_periods_period_unique')) {
                Schema::table('hr_payroll_periods', fn (Blueprint $t) => $t->unique('period', 'hr_payroll_periods_period_unique'));
            }
            if (Schema::hasIndex('hr_payroll_periods', 'hr_payroll_periods_period_type_unique')) {
                Schema::table('hr_payroll_periods', fn (Blueprint $t) => $t->dropUnique('hr_payroll_periods_period_type_unique'));
            }
            foreach (['type', 'label', 'pay_date', 'bonus_multiplier', 'total_reimburse', 'total_loan_deduction', 'total_employer_cost'] as $c) {
                if (Schema::hasColumn('hr_payroll_periods', $c)) {
                    Schema::table('hr_payroll_periods', fn (Blueprint $t) => $t->dropColumn($c));
                }
            }
        }

        if (Schema::hasTable('hr_salary_profiles')) {
            foreach (['ptkp_status', 'tax_method', 'tax_borne_by_company', 'bpjs_mode', 'bpjs_kesehatan', 'bpjs_jht',
                      'bpjs_jp', 'bpjs_jkk_jkm', 'jkk_rate', 'bpjs_wage_base'] as $c) {
                if (Schema::hasColumn('hr_salary_profiles', $c)) {
                    Schema::table('hr_salary_profiles', fn (Blueprint $t) => $t->dropColumn($c));
                }
            }
        }
    }
};
