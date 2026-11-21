<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tandai setiap percakapan dengan session_id gateway lokal tempat pesan masuk.
 * Dipakai CS Online untuk HANYA menampilkan percakapan dari sesi WhatsApp miliknya
 * (cs_wa_session), terpisah dari gateway/sesi lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('whatsapp_conversations')
            && !Schema::hasColumn('whatsapp_conversations', 'session_id')) {
            Schema::table('whatsapp_conversations', function (Blueprint $table) {
                $table->string('session_id', 64)->nullable()->index()->after('contact_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('whatsapp_conversations')
            && Schema::hasColumn('whatsapp_conversations', 'session_id')) {
            Schema::table('whatsapp_conversations', function (Blueprint $table) {
                $table->dropColumn('session_id');
            });
        }
    }
};
