<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WEBHOOK & API KEY MITRA.
 *  - partner_api_keys           : kunci API per mitra (hanya hash SHA-256 yang disimpan; kunci asli tampil sekali),
 *                                 scope (JSON), allowlist IP opsional, batas permintaan per menit, kedaluwarsa, aktif.
 *  - partner_api_logs           : log permintaan API mitra (metode, path, status, durasi ms, IP) — dipangkas sesuai retensi.
 *  - partner_webhooks           : endpoint webhook keluar (URL, secret terenkripsi, event yang dilanggan, aktif).
 *  - partner_webhook_deliveries : antrian + log pengiriman (payload, status pending/sent/failed, percobaan, backoff).
 * Per perusahaan (dijalankan di koneksi A & B; kunci & webhook milik perusahaan tempat dibuat). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('partner_api_keys')) {
            Schema::create('partner_api_keys', function (Blueprint $t) {
                $t->id();
                $t->string('name', 120);
                $t->string('key_prefix', 20)->index();             // awal kunci untuk dikenali di daftar (bukan rahasia)
                $t->string('key_hash', 64)->unique();              // sha256(kunci)
                $t->text('scopes')->nullable();                    // JSON array scope
                $t->text('ip_allowlist')->nullable();              // IP / CIDR per baris; kosong = semua IP
                $t->unsignedInteger('rate_limit')->default(0);     // permintaan/menit; 0 = pakai setting default
                $t->timestamp('expires_at')->nullable();
                $t->boolean('is_active')->default(true);
                $t->timestamp('last_used_at')->nullable();
                $t->string('last_used_ip', 45)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->string('note', 255)->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('partner_api_logs')) {
            Schema::create('partner_api_logs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('key_id')->nullable()->index();
                $t->string('method', 10);
                $t->string('path', 255);
                $t->unsignedSmallInteger('status')->default(0);
                $t->unsignedInteger('duration_ms')->default(0);
                $t->string('ip', 45)->nullable();
                $t->timestamp('created_at')->nullable()->index();
            });
        }

        if (!Schema::hasTable('partner_webhooks')) {
            Schema::create('partner_webhooks', function (Blueprint $t) {
                $t->id();
                $t->string('name', 120);
                $t->string('url', 500);
                $t->text('secret');                                 // terenkripsi (cast encrypted)
                $t->text('events')->nullable();                     // JSON array event
                $t->boolean('is_active')->default(true);
                $t->timestamp('last_delivery_at')->nullable();
                $t->unsignedSmallInteger('last_status')->nullable();
                $t->unsignedInteger('failure_count')->default(0);   // gagal beruntun (reset saat sukses)
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('partner_webhook_deliveries')) {
            Schema::create('partner_webhook_deliveries', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('webhook_id')->index();
                $t->string('event', 50);
                $t->string('event_id', 40)->index();                // id event (sama untuk semua webhook penerima)
                $t->longText('payload');
                $t->string('status', 20)->default('pending');       // pending | sent | failed
                $t->unsignedTinyInteger('attempts')->default(0);
                $t->timestamp('next_attempt_at')->nullable();
                $t->timestamp('last_attempt_at')->nullable();
                $t->unsignedSmallInteger('response_status')->nullable();
                $t->text('response_body')->nullable();               // dipotong 1000 karakter
                $t->string('error', 255)->nullable();
                $t->unsignedInteger('duration_ms')->nullable();
                $t->timestamps();
                $t->index(['status', 'next_attempt_at']);
                $t->index(['created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_webhook_deliveries');
        Schema::dropIfExists('partner_webhooks');
        Schema::dropIfExists('partner_api_logs');
        Schema::dropIfExists('partner_api_keys');
    }
};
