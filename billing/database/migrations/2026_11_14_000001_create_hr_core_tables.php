<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HRIS tahap 1 (port fitur PGT Attendance): organisasi karyawan (departemen, jabatan,
 * atasan, kontrak, koordinator), koreksi absensi, dan reimbursement dengan alur
 * persetujuan koordinator → finance → transfer (tercatat ke buku kas Keuangan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_departments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 30)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('hr_positions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('department_id')->nullable()->constrained('hr_departments')->nullOnDelete();
            $table->unsignedTinyInteger('level')->default(1);
            $table->timestamps();
        });

        Schema::table('hr_employees', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('title')->constrained('hr_departments')->nullOnDelete();
            $table->foreignId('position_id')->nullable()->after('department_id')->constrained('hr_positions')->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->after('position_id')->constrained('hr_employees')->nullOnDelete();
            // Kelompok "role sama" untuk koordinator & visibilitas. Kosong = role billing pertama.
            $table->string('hr_group', 50)->nullable()->after('manager_id');
            // KETUA | WAKIL — koordinator kelompoknya (menyetujui tahap 1). Null = bukan koordinator.
            $table->string('coordinator_level', 10)->nullable()->after('hr_group');
            $table->string('employment_status', 20)->default('TETAP')->after('coordinator_level');
            $table->date('joined_at')->nullable()->after('employment_status');
            $table->date('contract_end_date')->nullable()->after('joined_at');
            $table->string('timezone', 50)->nullable()->after('contract_end_date');
            $table->unsignedSmallInteger('leave_balance')->default(12)->after('timezone');
            // Rekening terakhir dipakai di pengajuan uang (prefill form berikutnya).
            $table->string('bank_name', 100)->nullable()->after('leave_balance');
            $table->string('bank_account_number', 50)->nullable()->after('bank_name');
            $table->string('bank_account_holder', 100)->nullable()->after('bank_account_number');
        });

        Schema::create('hr_attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->string('request_number', 30)->unique();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->date('date');
            $table->time('check_in_time')->nullable();
            $table->time('check_out_time')->nullable();
            $table->text('reason');
            $table->string('attachment_path')->nullable();
            $table->string('status', 20)->default('PENDING'); // PENDING | APPROVED | REJECTED
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reviewer_name')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->boolean('direct')->default(false); // dibuat & langsung diterapkan oleh HR
            $table->timestamps();
            $table->index(['status', 'date']);
            $table->index(['employee_id', 'date']);
        });

        Schema::create('hr_reimbursements', function (Blueprint $table) {
            $table->id();
            $table->string('request_number', 30)->unique();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->string('category', 100);
            $table->date('transaction_date');
            $table->decimal('amount', 14, 2)->default(0);           // nominal diajukan
            $table->decimal('approved_amount', 14, 2)->nullable();   // nominal final (finance)
            $table->text('description')->nullable();
            $table->string('attachment_path')->nullable();           // bukti belanja
            $table->string('bank_name', 100);
            $table->string('account_number', 50);
            $table->string('account_holder', 100);
            // PENDING_COORDINATOR → PENDING_FINANCE → APPROVED_FINANCE → TRANSFERRED | REJECTED
            $table->string('status', 30);
            $table->foreignId('coordinator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('coordinator_at')->nullable();
            $table->foreignId('finance_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finance_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->string('transfer_proof_path')->nullable();
            $table->timestamp('transferred_at')->nullable();
            $table->foreignId('finance_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->foreignId('finance_transaction_id')->nullable()->constrained('finance_transactions')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['employee_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_reimbursements');
        Schema::dropIfExists('hr_attendance_corrections');
        Schema::table('hr_employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('manager_id');
            $table->dropConstrainedForeignId('position_id');
            $table->dropConstrainedForeignId('department_id');
            $table->dropColumn(['hr_group', 'coordinator_level', 'employment_status', 'joined_at', 'contract_end_date',
                'timezone', 'leave_balance', 'bank_name', 'bank_account_number', 'bank_account_holder']);
        });
        Schema::dropIfExists('hr_positions');
        Schema::dropIfExists('hr_departments');
    }
};
