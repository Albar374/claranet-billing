<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SMART DISPATCH: riwayat status perjalanan teknisi per tiket (Berangkat / Tiba di lokasi).
 * ticket_type = 'ticket' (tabel tickets: gangguan, pemasangan, survei). Status kerja/selesai
 * diturunkan dari status tiket yang sudah ada (in_progress → working, resolved/closed → done).
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ticket_tech_status')) {
            Schema::create('ticket_tech_status', function (Blueprint $t) {
                $t->id();
                $t->string('ticket_type', 30)->default('ticket');
                $t->unsignedBigInteger('ticket_id');
                $t->unsignedBigInteger('user_id');
                $t->string('status', 20);                       // on_the_way | arrived | working | done
                $t->unsignedSmallInteger('eta_minutes')->nullable();
                $t->decimal('lat', 10, 7)->nullable();
                $t->decimal('lng', 10, 7)->nullable();
                $t->timestamp('created_at')->nullable();
                $t->index(['ticket_type', 'ticket_id', 'created_at']);
                $t->index(['user_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_tech_status');
    }
};
