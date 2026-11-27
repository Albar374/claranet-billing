<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MODE AMAN BROADCAST WA: antrian broadcast massal (wa_broadcasts) + penerima (wa_broadcast_items).
 * Diproses scheduler wa:broadcast-run tiap menit (jeda acak, gate balasan per batch, kuota harian).
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('wa_broadcasts')) {
            Schema::create('wa_broadcasts', function (Blueprint $t) {
                $t->id();
                $t->string('source', 50);                 // whatsapp_broadcast | announcement | isolir | incident
                $t->string('title')->nullable();
                $t->text('message')->nullable();          // pesan asal (sebelum diacak)
                $t->unsignedBigInteger('gateway_id')->nullable();
                $t->string('notification_type', 60)->nullable();
                $t->string('status', 20)->default('queued')->index(); // queued|running|paused|done|cancelled
                $t->unsignedInteger('total')->default(0);
                $t->unsignedInteger('sent')->default(0);
                $t->unsignedInteger('failed')->default(0);
                $t->unsignedInteger('replied')->default(0);
                $t->unsignedInteger('current_batch')->default(1);
                $t->unsignedInteger('contacts_batch')->nullable(); // batch terakhir yang kontaknya sudah disimpan
                $t->timestamp('next_send_at')->nullable();
                $t->string('last_error', 500)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->timestamp('finished_at')->nullable();
            });
        }

        if (!Schema::hasTable('wa_broadcast_items')) {
            Schema::create('wa_broadcast_items', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('broadcast_id')->index();
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->string('phone', 30);
                $t->string('name')->nullable();
                $t->text('message');                      // teks final (sudah diacak)
                $t->string('status', 20)->default('pending'); // pending|sent|failed|skipped
                $t->unsignedInteger('batch_no')->nullable();
                $t->timestamp('sent_at')->nullable();
                $t->timestamp('replied_at')->nullable();
                $t->string('error', 500)->nullable();
                $t->timestamps();
                $t->index(['phone', 'sent_at']);
                $t->index(['broadcast_id', 'status']);
                $t->index(['status', 'sent_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_broadcast_items');
        Schema::dropIfExists('wa_broadcasts');
    }
};
