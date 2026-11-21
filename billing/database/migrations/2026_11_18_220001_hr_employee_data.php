<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data HR (kontrak bersama docs/hr-finance-v2-contract.md §6–§7):
 * data pribadi karyawan, saldo cuti tahunan, kontrak kerja (PKWT/PKWTT) + pengingat,
 * dokumen karyawan (storage privat), riwayat jabatan/gaji, dan resign/offboarding.
 * Semua langkah dijaga hasTable/hasColumn supaya aman dijalankan ulang.
 */
return new class extends Migration
{
    /** Kolom baru hr_employees: nama => definisi. */
    private function employeeColumns(): array
    {
        return [
            'nik'               => fn (Blueprint $t) => $t->string('nik', 20)->nullable(),
            'npwp'              => fn (Blueprint $t) => $t->string('npwp', 25)->nullable(),
            'birth_place'       => fn (Blueprint $t) => $t->string('birth_place', 100)->nullable(),
            'birth_date'        => fn (Blueprint $t) => $t->date('birth_date')->nullable(),
            'gender'            => fn (Blueprint $t) => $t->string('gender', 1)->nullable(),
            'address'           => fn (Blueprint $t) => $t->text('address')->nullable(),
            'marital_status'    => fn (Blueprint $t) => $t->string('marital_status', 5)->nullable(),
            'emergency_contact' => fn (Blueprint $t) => $t->string('emergency_contact', 150)->nullable(),
            'resigned_at'       => fn (Blueprint $t) => $t->date('resigned_at')->nullable(),
        ];
    }

    public function up(): void
    {
        if (Schema::hasTable('hr_employees')) {
            foreach ($this->employeeColumns() as $col => $def) {
                if (!Schema::hasColumn('hr_employees', $col)) {
                    Schema::table('hr_employees', function (Blueprint $table) use ($def) {
                        $def($table);
                    });
                }
            }
        }

        if (!Schema::hasTable('hr_leave_balances')) {
            Schema::create('hr_leave_balances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
                $table->smallInteger('year');
                $table->smallInteger('quota')->default(0);
                $table->smallInteger('carried_over')->default(0);
                $table->smallInteger('adjustment')->default(0); // bisa negatif
                $table->string('notes')->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['employee_id', 'year']);
            });
        }

        if (!Schema::hasTable('hr_employee_contracts')) {
            Schema::create('hr_employee_contracts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
                $table->string('contract_type', 12);           // PROBATION | PKWT | PKWTT | MAGANG | HARIAN
                $table->string('contract_number', 50)->nullable();
                $table->date('start_date');
                $table->date('end_date')->nullable();
                $table->string('file_path')->nullable();       // disk local (privat)
                $table->text('notes')->nullable();
                $table->string('status', 10)->default('ACTIVE'); // ACTIVE | ENDED | RENEWED
                $table->date('reminded_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['status', 'end_date']);
                $table->index(['employee_id', 'start_date']);
            });
        }

        if (!Schema::hasTable('hr_employee_documents')) {
            Schema::create('hr_employee_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
                $table->string('doc_type', 15);
                $table->string('doc_number', 60)->nullable();
                $table->string('file_path')->nullable();
                $table->date('expires_at')->nullable();
                $table->string('notes')->nullable();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['employee_id', 'doc_type']);
            });
        }

        if (!Schema::hasTable('hr_employee_histories')) {
            Schema::create('hr_employee_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
                $table->string('change_type', 12);  // POSITION | DEPARTMENT | STATUS | SALARY | CONTRACT | RESIGN
                $table->date('effective_date');
                $table->string('old_value')->nullable();
                $table->string('new_value')->nullable();
                $table->string('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['employee_id', 'effective_date']);
            });
        }

        if (!Schema::hasTable('hr_offboardings')) {
            Schema::create('hr_offboardings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
                $table->string('type', 15);                     // RESIGN | PHK | KONTRAK_HABIS | PENSIUN | MENINGGAL | LAINNYA
                $table->date('notice_date');
                $table->date('last_working_date');
                $table->text('reason')->nullable();
                $table->string('status', 10)->default('PROCESS'); // PROCESS | DONE | CANCELLED
                $table->json('checklist')->nullable();
                $table->json('assets')->nullable();
                $table->json('settlement')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'last_working_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_offboardings');
        Schema::dropIfExists('hr_employee_histories');
        Schema::dropIfExists('hr_employee_documents');
        Schema::dropIfExists('hr_employee_contracts');
        Schema::dropIfExists('hr_leave_balances');

        if (Schema::hasTable('hr_employees')) {
            $cols = array_values(array_filter(array_keys($this->employeeColumns()), fn ($c) => Schema::hasColumn('hr_employees', $c)));
            if ($cols) {
                Schema::table('hr_employees', function (Blueprint $table) use ($cols) {
                    $table->dropColumn($cols);
                });
            }
        }
    }
};
