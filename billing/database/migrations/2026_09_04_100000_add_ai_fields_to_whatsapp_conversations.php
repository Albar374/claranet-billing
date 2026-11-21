<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CS Online: chat awal pengaduan pelanggan di-handle AI. Kolom baru di
 * whatsapp_conversations (shared, mysql):
 *  - ai_enabled : AI masih menangani percakapan ini (false = sudah diambil alih agen)
 *  - ai_handoff_at : kapan AI menyerahkan ke agen (butuh manusia)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->boolean('ai_enabled')->default(true)->after('assigned_to');
            $table->timestamp('ai_handoff_at')->nullable()->after('ai_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropColumn(['ai_enabled', 'ai_handoff_at']);
        });
    }
};
