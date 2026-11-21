<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul ABSENSI (Pandawa HR): karyawan, lokasi kantor (geofence), shift,
 * profil wajah, catatan absensi, izin/cuti, sesi login portal /absen,
 * log notifikasi & audit log. Data karyawan TERPISAH dari users admin billing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_office_locations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius_meters')->default(100);
            $table->string('branch_code', 50)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 20)->default('MORNING'); // MORNING | NIGHT | FLEX
            $table->string('start_time', 5);                 // HH:mm
            $table->string('end_time', 5);                   // HH:mm
            $table->unsignedSmallInteger('grace_period_minutes')->default(10);
            $table->unsignedSmallInteger('early_leave_tolerance_minutes')->default(15);
            $table->json('working_days')->nullable();        // [1..7], 1 = Senin
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_employees', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('employee_code', 50)->unique();
            $table->string('phone', 30)->nullable();
            $table->string('title')->nullable();
            $table->string('role', 20)->default('EMPLOYEE'); // SUPER_ADMIN | ADMIN | TEKNISI | STAF_KANTOR | EMPLOYEE
            $table->boolean('is_active')->default(true);
            $table->foreignId('shift_id')->nullable()->constrained('hr_shifts')->nullOnDelete();
            $table->foreignId('office_location_id')->nullable()->constrained('hr_office_locations')->nullOnDelete();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hr_face_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained('hr_employees')->cascadeOnDelete();
            $table->json('reference_descriptor');
            $table->json('samples');
            $table->decimal('confidence_threshold', 4, 3)->default(0.62);
            $table->unsignedSmallInteger('sample_count')->default(0);
            $table->string('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('hr_attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->foreignId('office_location_id')->nullable()->constrained('hr_office_locations')->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('hr_shifts')->nullOnDelete();
            $table->string('attendance_type', 20);  // CHECK_IN | CHECK_OUT
            $table->string('status', 20);           // PRESENT | LATE | EARLY_LEAVE | ABSENT | PENDING | REJECTED
            $table->text('note')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->float('accuracy')->default(0);
            $table->float('distance_meters')->default(0);
            $table->float('face_confidence')->default(0);
            $table->float('liveness_score')->default(0);
            $table->boolean('fake_gps_detected')->default(false);
            $table->string('branch_code', 50)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->timestamp('captured_at')->useCurrent();
            $table->timestamps();

            $table->index(['employee_id', 'captured_at']);
            $table->index(['status', 'captured_at']);
        });

        Schema::create('hr_leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->string('leave_type', 30)->default('LAINNYA');
            $table->text('reason');
            $table->date('date_start');
            $table->date('date_end');
            $table->unsignedSmallInteger('total_days')->default(1);
            $table->decimal('request_hours', 6, 2)->nullable();
            $table->decimal('request_amount', 15, 2)->nullable();
            $table->date('target_date')->nullable();
            $table->string('status', 20)->default('PENDING'); // PENDING | APPROVED | REJECTED
            $table->string('attachment_path')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('notes')->nullable();
            $table->string('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('requested_at')->useCurrent();
            $table->timestamps();

            $table->index(['status', 'requested_at']);
            $table->index(['employee_id', 'requested_at']);
        });

        Schema::create('hr_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->string('token', 80)->unique();
            $table->string('device_name')->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'revoked_at']);
        });

        Schema::create('hr_notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->nullable()->constrained('hr_employees')->nullOnDelete();
            $table->string('channel', 20);    // WHATSAPP | EMAIL
            $table->string('type', 50);
            $table->string('recipient')->nullable();
            $table->json('payload')->nullable();
            $table->string('status', 20)->default('SENT'); // SENT | FAILED | SKIPPED
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamps();

            $table->index(['type', 'sent_at']);
        });

        Schema::create('hr_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor_type', 20)->default('EMPLOYEE'); // EMPLOYEE | ADMIN | SYSTEM
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('action', 80);
            $table->string('entity', 50);
            $table->string('entity_id', 50)->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->timestamps();

            $table->index(['entity', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_audit_logs');
        Schema::dropIfExists('hr_notification_logs');
        Schema::dropIfExists('hr_sessions');
        Schema::dropIfExists('hr_leave_requests');
        Schema::dropIfExists('hr_attendance_records');
        Schema::dropIfExists('hr_face_profiles');
        Schema::dropIfExists('hr_employees');
        Schema::dropIfExists('hr_shifts');
        Schema::dropIfExists('hr_office_locations');
    }
};
