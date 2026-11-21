<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Absensi tidak lagi punya portal/login sendiri: karyawan = user billing yang
 * role-nya wajib absen. hr_employees menjadi "profil absensi" per user
 * (shift, lokasi kantor, kode karyawan, wajah). Akun & sesi terpisah dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Data absensi masih baru (mulai dari kosong) — bersihkan agar kolom user_id bisa wajib & unik.
        DB::table('hr_audit_logs')->delete();
        DB::table('hr_notification_logs')->delete();
        DB::table('hr_leave_requests')->delete();
        DB::table('hr_attendance_records')->delete();
        DB::table('hr_face_profiles')->delete();
        Schema::dropIfExists('hr_sessions');
        DB::table('hr_employees')->delete();

        Schema::table('hr_employees', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->dropColumn(['email', 'password', 'role', 'last_login_at']);
        });

        Schema::table('hr_employees', function (Blueprint $table) {
            $table->foreignId('user_id')->after('id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('employee_code', 50)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('hr_employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->string('email')->nullable()->unique();
            $table->string('password')->nullable();
            $table->string('role', 20)->default('EMPLOYEE');
            $table->timestamp('last_login_at')->nullable();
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
        });
    }
};
