<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * notification_channels.qiscus_template_params dipakai QiscusController::saveTemplates,
 * WhatsappService & model NotificationChannel ($fillable), tapi kolomnya hanya pernah
 * dibuat di broadcast_templates → simpan template Qiscus gagal "Unknown column".
 * Isinya JSON array urutan nama variabel body (sama dengan broadcast_templates).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('notification_channels')) return;
        if (Schema::hasColumn('notification_channels', 'qiscus_template_params')) return;

        Schema::table('notification_channels', function (Blueprint $table) {
            $after = Schema::hasColumn('notification_channels', 'qiscus_language_code') ? 'qiscus_language_code' : null;
            $col   = $table->json('qiscus_template_params')->nullable();
            if ($after) $col->after($after);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('notification_channels') && Schema::hasColumn('notification_channels', 'qiscus_template_params')) {
            Schema::table('notification_channels', function (Blueprint $table) {
                $table->dropColumn('qiscus_template_params');
            });
        }
    }
};
