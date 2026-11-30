<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BOOKING JADWAL PEMASANGAN (sisi pelanggan) — catatan pesan WA otomatis per booking agar
 * pengingat H-1 (booking:remind) idempoten: satu baris per (booking, event, tanggal+slot).
 * Reschedule ke tanggal/slot lain → slot_key baru → pengingat dikirim lagi untuk jadwal baru.
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('install_booking_notices')) {
            Schema::create('install_booking_notices', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('booking_id')->index();
                $t->string('event', 20);                       // reminder (dicadangkan: booked/rescheduled/cancelled)
                $t->string('slot_key', 40);                    // "Y-m-d|slot_id"
                $t->string('status', 10)->default('pending');  // pending | sent | failed
                $t->timestamp('sent_at')->nullable();
                $t->timestamps();
                $t->unique(['booking_id', 'event', 'slot_key'], 'ibn_booking_event_slot_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('install_booking_notices');
    }
};
