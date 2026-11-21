<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Telegram per reseller (bot milik reseller sendiri):
 *  - resellers.telegram_bot_config : token, username, bot_name, enabled, customer_notif, teknisi_notif, last_update_id
 *  - resellers.telegram_templates  : template pesan kustom (key sama dengan template WA reseller)
 *  - reseller_telegram_links       : chat Telegram pelanggan/teknisi yang sudah menautkan via /start <kode>
 * Auto-replicated ke mysql_b lewat AppServiceProvider::autoMigrate(). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('resellers')) {
            if (!Schema::hasColumn('resellers', 'telegram_bot_config')) {
                Schema::table('resellers', function (Blueprint $t) {
                    $t->json('telegram_bot_config')->nullable();
                });
            }
            if (!Schema::hasColumn('resellers', 'telegram_templates')) {
                Schema::table('resellers', function (Blueprint $t) {
                    $t->json('telegram_templates')->nullable();
                });
            }
        }

        if (!Schema::hasTable('reseller_telegram_links')) {
            Schema::create('reseller_telegram_links', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('reseller_id')->index();
                $t->string('linkable_type', 20);            // customer | teknisi
                $t->unsignedBigInteger('linkable_id');      // customers.id | users.id
                $t->string('chat_id', 40)->index();
                $t->string('username')->nullable();
                $t->string('first_name')->nullable();
                $t->timestamp('linked_at')->nullable();
                $t->timestamps();
                $t->unique(['reseller_id', 'linkable_type', 'linkable_id'], 'rtl_reseller_linkable_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_telegram_links');

        if (Schema::hasTable('resellers')) {
            foreach (['telegram_templates', 'telegram_bot_config'] as $col) {
                if (Schema::hasColumn('resellers', $col)) {
                    Schema::table('resellers', function (Blueprint $t) use ($col) {
                        $t->dropColumn($col);
                    });
                }
            }
        }
    }
};
