<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MULTI CABANG — entitas cabang (branch) + penugasan user ke cabang.
 *  - branches    : master cabang + profil (dipakai identitas cabang di tagihan).
 *  - branch_user : user (tabel users di koneksi mysql) yang dibatasi ke cabang tsb.
 *                  Disimpan per perusahaan karena id cabang per perusahaan.
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $t) {
                $t->id();
                $t->string('code', 30)->unique();
                $t->string('name', 120);
                $t->boolean('is_active')->default(true)->index();
                $t->string('address', 255)->nullable();
                $t->string('phone', 30)->nullable();
                $t->string('whatsapp', 30)->nullable();
                $t->string('email', 120)->nullable();
                $t->unsignedBigInteger('head_user_id')->nullable()->index(); // → users.id (koneksi mysql)
                $t->json('bank_accounts')->nullable();                     // [{bank, number, holder}]
                $t->text('invoice_note')->nullable();
                $t->string('logo_path', 255)->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('branch_user')) {
            Schema::create('branch_user', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('branch_id')->index();
                $t->unsignedBigInteger('user_id')->index();
                $t->timestamps();
                $t->unique(['branch_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_user');
        Schema::dropIfExists('branches');
    }
};
