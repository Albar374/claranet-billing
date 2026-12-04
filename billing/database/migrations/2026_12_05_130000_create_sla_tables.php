<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SLA TIKET & ESKALASI.
 *  - sla_policies : target respons & penyelesaian (jam) per jenis tiket (tickets.type) × prioritas (tickets.priority);
 *                   kolom null = berlaku untuk semua. Opsi jam kerja (business_hours) atau 24/7, tangga eskalasi
 *                   (warn_percent = level 1, l3_after_hours = level 3 setelah lewat target, l2_role = role level 2).
 *  - ticket_sla   : batas waktu yang sudah dihitung per tiket (tabel tickets), waktu respons/selesai, status
 *                   pelanggaran dan level eskalasi terakhir (agar sla:check idempoten).
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sla_policies')) {
            Schema::create('sla_policies', function (Blueprint $t) {
                $t->id();
                $t->string('name', 120);
                $t->string('ticket_type', 30)->nullable();          // gangguan | pemasangan | survei | null = semua
                $t->string('priority', 20)->nullable();             // low | medium | high | critical | null = semua
                $t->decimal('response_hours', 8, 2)->default(2);
                $t->decimal('resolve_hours', 8, 2)->default(24);
                $t->boolean('business_hours')->default(false);      // true = hanya jam kerja (setting sla_work_*), false = 24/7
                $t->unsignedTinyInteger('warn_percent')->default(75); // level 1 saat X% target terpakai
                $t->decimal('l3_after_hours', 8, 2)->default(4);    // level 3 saat lewat target + Y jam
                $t->string('l2_role', 100)->nullable();             // role level 2 (null = setting sla_l2_role)
                $t->boolean('is_active')->default(true);
                $t->timestamps();
                $t->index(['is_active', 'ticket_type', 'priority']);
            });
        }

        if (!Schema::hasTable('ticket_sla')) {
            Schema::create('ticket_sla', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ticket_id')->unique();
                $t->unsignedBigInteger('policy_id')->nullable()->index();
                $t->timestamp('response_due_at')->nullable();
                $t->timestamp('resolve_due_at')->nullable();
                $t->timestamp('response_warn_at')->nullable();
                $t->timestamp('resolve_warn_at')->nullable();
                $t->timestamp('responded_at')->nullable();
                $t->timestamp('resolved_at')->nullable();
                $t->boolean('response_breached')->default(false);
                $t->boolean('resolve_breached')->default(false);
                $t->unsignedInteger('paused_minutes')->default(0);
                $t->unsignedTinyInteger('escalation_level')->default(0);
                $t->timestamp('last_escalated_at')->nullable();
                $t->timestamps();
                $t->index(['resolved_at', 'resolve_due_at']);
                $t->index(['escalation_level']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_sla');
        Schema::dropIfExists('sla_policies');
    }
};
