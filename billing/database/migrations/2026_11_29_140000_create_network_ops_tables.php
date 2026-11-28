<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IPAM + KAPASITAS JARINGAN + KESEHATAN INTEGRASI.
 *  - integration_health_checks : riwayat hasil pemeriksaan integrasi (ok|fail|skip) per check_key
 *                                (mis. "radius", "mikrotik:a:3"); changed=1 bila status berubah ok↔fail.
 *  - capacity_alert_marks      : level terakhir yang sudah dinotifikasikan per ODP/ODC (warn|full),
 *                                supaya notifikasi hanya saat level naik.
 * IPAM tidak butuh tabel (baca ip_pools + customers.ip_address + RADIUS).
 * Dijalankan di koneksi A & B (idempotent); fitur hanya memakai tabel di koneksi mysql (A),
 * karena ODP/ODC & pengaturan integrasi bersifat bersama.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('integration_health_checks')) {
            Schema::create('integration_health_checks', function (Blueprint $t) {
                $t->id();
                $t->string('check_key', 100);
                $t->string('component', 30);                 // payment|whatsapp|radius|mikrotik|olt|genieacs
                $t->string('label', 190);
                $t->string('company', 10)->nullable();        // a|b|null (global)
                $t->string('status', 10);                    // ok|fail|skip
                $t->string('message', 500)->nullable();
                $t->unsignedInteger('latency_ms')->nullable();
                $t->string('source', 20)->default('schedule'); // schedule|manual
                $t->boolean('changed')->default(false);
                $t->timestamp('checked_at')->nullable()->index();
                $t->timestamps();
                $t->index(['check_key', 'id']);
                $t->index(['changed', 'id']);
            });
        }

        if (!Schema::hasTable('capacity_alert_marks')) {
            Schema::create('capacity_alert_marks', function (Blueprint $t) {
                $t->id();
                $t->string('kind', 10);                      // odp|odc
                $t->unsignedBigInteger('ref_id');
                $t->string('level', 10);                     // warn|full
                $t->timestamp('notified_at')->nullable();
                $t->timestamps();
                $t->unique(['kind', 'ref_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('capacity_alert_marks');
        Schema::dropIfExists('integration_health_checks');
    }
};
