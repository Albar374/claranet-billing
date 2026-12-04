<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KEAMANAN LOGIN — 2FA, kunci akun, perangkat tepercaya & riwayat login.
 *  - user_security            : status 2FA per user (secret TOTP terenkripsi, metode totp|wa, kode pemulihan
 *                               DI-HASH), penghitung gagal password & locked_until. Tabel terpisah dari `users`
 *                               agar secret tidak pernah ikut serialisasi model User / sinkronisasi DB B.
 *  - security_trusted_devices : "ingat perangkat ini" (token cookie disimpan sebagai hash sha256).
 *  - login_events             : riwayat login (success|failed|locked|logout|2fa_failed|2fa_success), kanal web|staff-app.
 * Model dipin ke koneksi `mysql` (sama dengan User); tabel dibuat di kedua koneksi agar skema selaras. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_security')) {
            Schema::create('user_security', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->unique();
                $t->string('two_factor_method', 10)->nullable();        // totp | wa (null = 2FA mati)
                $t->text('two_factor_secret')->nullable();              // terenkripsi (cast encrypted)
                $t->timestamp('two_factor_confirmed_at')->nullable();
                $t->text('two_factor_recovery_codes')->nullable();      // JSON array hash HMAC-SHA256
                $t->unsignedBigInteger('totp_last_step')->nullable();   // cegah pemakaian ulang kode TOTP
                $t->unsignedSmallInteger('failed_logins')->default(0);
                $t->timestamp('last_failed_at')->nullable();
                $t->timestamp('locked_until')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('security_trusted_devices')) {
            Schema::create('security_trusted_devices', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->index();
                $t->char('token_hash', 64)->unique();
                $t->string('label', 120)->nullable();
                $t->string('ip', 45)->nullable();
                $t->timestamp('last_used_at')->nullable();
                $t->timestamp('expires_at')->nullable()->index();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('login_events')) {
            Schema::create('login_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('login', 191)->nullable();                  // identitas yang dicoba (username/email)
                $t->string('event', 20);                                // success|failed|locked|logout|2fa_failed|2fa_success
                $t->string('channel', 20)->default('web');              // web | staff-app
                $t->string('ip', 45)->nullable();
                $t->string('user_agent', 255)->nullable();
                $t->string('device', 120)->nullable();                 // label ringkas: "Chrome · Windows"
                $t->string('note', 191)->nullable();
                $t->timestamp('created_at')->nullable()->index();
                $t->index(['user_id', 'created_at']);
                $t->index(['event', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('login_events');
        Schema::dropIfExists('security_trusted_devices');
        Schema::dropIfExists('user_security');
    }
};
