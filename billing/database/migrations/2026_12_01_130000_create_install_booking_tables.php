<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BOOKING JADWAL PEMASANGAN — calon pelanggan / admin memilih slot jadwal pemasangan.
 *  - install_booking_slots        : template slot mingguan. weekday 1=Senin … 7=Minggu (ISO), start_time/end_time "HH:MM",
 *                                   quota = maks booking per tanggal untuk slot ini. Cakupan opsional: zone_id (area) ATAU
 *                                   regional_id; keduanya null = berlaku umum. team_role (nama role tim) & assigned_user_id
 *                                   = penanggung jawab default booking dari slot ini.
 *  - install_booking_closed_dates : tanggal tutup / libur (zone_id null = semua area).
 *  - install_bookings             : booking per request pemasangan. Jam disalin dari slot saat dipesan. token 40 karakter
 *                                   untuk halaman self-service pelanggan. status booked | rescheduled | cancelled | done | no_show.
 * Request pemasangan dipin ke DB A (InstallationRequest::$connection = 'mysql'), model booking ikut dipin ke koneksi yang
 * sama. Tabel tetap dibuat di A & B (pola fitur per perusahaan). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('install_booking_slots')) {
            Schema::create('install_booking_slots', function (Blueprint $t) {
                $t->id();
                $t->unsignedTinyInteger('weekday');                    // 1=Senin … 7=Minggu
                $t->string('start_time', 5);                           // HH:MM
                $t->string('end_time', 5);                             // HH:MM
                $t->unsignedSmallInteger('quota')->default(1);
                $t->unsignedBigInteger('zone_id')->nullable()->index();
                $t->unsignedBigInteger('regional_id')->nullable()->index();
                $t->string('team_role', 100)->nullable();
                $t->unsignedBigInteger('assigned_user_id')->nullable();
                $t->boolean('is_active')->default(true);
                $t->string('notes', 255)->nullable();
                $t->timestamps();
                $t->index(['is_active', 'weekday']);
            });
        }

        if (!Schema::hasTable('install_booking_closed_dates')) {
            Schema::create('install_booking_closed_dates', function (Blueprint $t) {
                $t->id();
                $t->date('date')->index();
                $t->unsignedBigInteger('zone_id')->nullable();
                $t->string('reason', 150)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('install_bookings')) {
            Schema::create('install_bookings', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('installation_request_id')->index();
                $t->unsignedBigInteger('slot_id')->nullable();
                $t->date('booking_date');
                $t->string('start_time', 5);
                $t->string('end_time', 5);
                $t->unsignedBigInteger('zone_id')->nullable();
                $t->string('status', 20)->default('booked');           // booked | rescheduled | cancelled | done | no_show
                $t->string('token', 40)->unique();
                $t->string('source', 20)->default('online');           // online | admin | sales | teknisi
                $t->unsignedSmallInteger('reschedule_count')->default(0);
                $t->unsignedBigInteger('assigned_user_id')->nullable()->index();
                $t->string('assigned_role', 100)->nullable();
                $t->string('customer_name', 150)->nullable();
                $t->string('customer_phone', 30)->nullable();
                $t->text('notes')->nullable();
                $t->string('rescheduled_by', 50)->nullable();
                $t->timestamp('rescheduled_at')->nullable();
                $t->string('cancelled_by', 50)->nullable();
                $t->string('cancel_reason', 255)->nullable();
                $t->timestamp('cancelled_at')->nullable();
                $t->timestamp('done_at')->nullable();
                $t->unsignedBigInteger('done_by')->nullable();
                $t->timestamp('no_show_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['booking_date', 'slot_id', 'status']);
                $t->index(['status', 'booking_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('install_bookings');
        Schema::dropIfExists('install_booking_closed_dates');
        Schema::dropIfExists('install_booking_slots');
    }
};
