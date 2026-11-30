<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PERSETUJUAN BERJENJANG — approval_requests: permintaan maker–checker atas aksi sensitif.
 *  - action_key  : kunci aksi di ActionRegistry (handler yang memutar ulang aksi saat disetujui)
 *  - payload     : JSON berisi semua yang dibutuhkan handler untuk memutar ulang aksi
 *  - fingerprint : sha256(aksi|subjek|pembuat|payload) — dedup permintaan pending identik
 *  - status      : pending | executed | rejected | cancelled | expired | failed
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('approval_requests')) return;

        Schema::create('approval_requests', function (Blueprint $t) {
            $t->id();
            $t->string('action_key', 60)->index();
            $t->string('subject_type', 150)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('subject_label', 191)->nullable();
            $t->string('summary', 255);
            $t->json('payload')->nullable();
            $t->decimal('amount', 14, 2)->nullable();
            $t->text('reason')->nullable();
            $t->string('status', 20)->default('pending');
            $t->string('fingerprint', 64)->nullable()->index();
            $t->unsignedBigInteger('requested_by')->nullable()->index();
            $t->string('requested_name', 150)->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->string('decided_name', 150)->nullable();
            $t->text('decision_note')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamp('executed_at')->nullable();
            $t->text('result_message')->nullable();
            $t->text('error')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};
