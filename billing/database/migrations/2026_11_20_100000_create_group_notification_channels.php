<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi Grup: saluran tujuan (grup Telegram / grup WhatsApp) untuk event
 * tiket & pemberitahuan, plus log pengiriman.
 *
 * Nama tabel `group_notification_*` karena `notification_channels` sudah dipakai
 * untuk mapping notification_type → gateway WA.
 *
 * reseller_id sengaja TANPA foreign key: data saluran di-pin ke koneksi 'mysql'
 * sementara reseller bisa berasal dari DB Perusahaan B (company_conn = 'mysql_b').
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('group_notification_channels')) {
            Schema::create('group_notification_channels', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('type', 20);                       // telegram | whatsapp_group
                $table->string('owner_type', 20)->default('isp'); // isp | reseller
                $table->unsignedBigInteger('reseller_id')->nullable()->index();
                $table->string('company_conn', 20)->nullable();   // null = semua perusahaan
                $table->text('config')->nullable();               // encrypted:array
                $table->json('events')->nullable();
                $table->json('filters')->nullable();
                $table->json('templates')->nullable();
                $table->json('options')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_sent_at')->nullable();
                $table->text('last_error')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->index(['is_active', 'owner_type']);
            });
        }

        if (!Schema::hasTable('group_notification_logs')) {
            Schema::create('group_notification_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('channel_id')->constrained('group_notification_channels')->cascadeOnDelete();
                $table->string('event', 50);
                $table->string('subject_type', 50)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->string('dedupe_key', 150)->nullable();
                $table->string('status', 10);                     // sent | failed | skipped
                $table->text('message')->nullable();
                $table->text('error')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['channel_id', 'created_at']);
                $table->index(['channel_id', 'dedupe_key']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('group_notification_logs');
        Schema::dropIfExists('group_notification_channels');
    }
};
