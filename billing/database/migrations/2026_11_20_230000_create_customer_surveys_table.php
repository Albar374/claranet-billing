<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Survei kepuasan pelanggan (fitur CSAT):
 *  - kind=csat : 1 baris per tiket gangguan/pemasangan yang ditutup (rating 1-5 + aspek).
 *  - kind=nps  : survei NPS periodik (0-10) untuk sampel pelanggan aktif (period = Y-m).
 * Diakses publik lewat token unik (/survei/{token}). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_surveys')) return;

        Schema::create('customer_surveys', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10)->default('csat');           // csat | nps
            $table->string('token', 64)->unique();
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->string('ticket_type', 20)->nullable();           // gangguan | pemasangan
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('prospect_id')->nullable();
            $table->unsignedBigInteger('reseller_id')->nullable();
            $table->json('technician_ids')->nullable();              // snapshot teknisi saat tiket ditutup
            $table->string('period', 7)->nullable();                 // NPS: Y-m
            $table->string('name', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->boolean('wa_sent')->default(false);
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();       // 1-5
            $table->unsignedTinyInteger('aspect_speed')->nullable();
            $table->unsignedTinyInteger('aspect_friendliness')->nullable();
            $table->unsignedTinyInteger('aspect_quality')->nullable();
            $table->unsignedTinyInteger('nps_score')->nullable();    // 0-10
            $table->text('comment')->nullable();
            $table->unsignedBigInteger('followup_ticket_id')->nullable();
            $table->timestamps();

            $table->unique(['kind', 'ticket_id']);
            $table->index(['kind', 'responded_at']);
            $table->index(['kind', 'period']);
            $table->index('customer_id');
            $table->index('reseller_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_surveys');
    }
};
