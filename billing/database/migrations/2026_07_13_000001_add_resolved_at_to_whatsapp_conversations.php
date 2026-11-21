<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// resolved_at: waktu tiket ditandai "resolve" (status=closed). Auto-replikasi ke mysql_b via AppServiceProvider.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('whatsapp_conversations') && !Schema::hasColumn('whatsapp_conversations', 'resolved_at')) {
            Schema::table('whatsapp_conversations', function (Blueprint $table) {
                $table->timestamp('resolved_at')->nullable()->after('unread_count');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('whatsapp_conversations', 'resolved_at')) {
            Schema::table('whatsapp_conversations', function (Blueprint $table) {
                $table->dropColumn('resolved_at');
            });
        }
    }
};
