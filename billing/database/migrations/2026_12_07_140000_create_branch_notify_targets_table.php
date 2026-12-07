<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MULTI CABANG — operasional per cabang: tujuan notifikasi WhatsApp per cabang.
 *  - branch_notify_targets : per cabang + event (ticket.created, ticket.overdue, payment.received,
 *                            customer.new) → grup WA (JID …@g.us) atau nomor WA. Dikirim SELAIN
 *                            notifikasi grup/kanal yang sudah ada (tidak pernah menggantikannya).
 * Per perusahaan (dijalankan di koneksi A & B — id cabang per perusahaan). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('branch_notify_targets')) {
            Schema::create('branch_notify_targets', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('branch_id')->index();
                $t->string('event', 40);                    // ticket.created | ticket.overdue | payment.received | customer.new
                $t->string('target_type', 10);              // group | number
                $t->string('value', 120);                   // JID grup (…@g.us) atau nomor WA (62…)
                $t->string('label', 120)->nullable();
                $t->boolean('is_active')->default(true);
                $t->timestamp('last_sent_at')->nullable();
                $t->string('last_error', 500)->nullable();
                $t->timestamps();
                $t->index(['branch_id', 'event', 'is_active']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_notify_targets');
    }
};
