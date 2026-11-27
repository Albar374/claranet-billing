<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat CS aplikasi pelanggan (AppChat): percakapan CS Online kini bisa berasal dari
 * WhatsApp ('wa', semua percakapan lama) atau dari aplikasi pelanggan ('app').
 *
 *  - channel     : 'wa' | 'app' (default 'wa')
 *  - customer_id : pemilik percakapan app (id di DB perusahaannya)
 *  - company     : 'a' | 'b' — perusahaan pemilik customer_id (tabel whatsapp_* dipakai bersama)
 *
 * Satu percakapan channel app per (company, customer_id). Idempoten.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('whatsapp_conversations')) return;

        $hasChannel  = Schema::hasColumn('whatsapp_conversations', 'channel');
        $hasCustomer = Schema::hasColumn('whatsapp_conversations', 'customer_id');
        $hasCompany  = Schema::hasColumn('whatsapp_conversations', 'company');

        if (!$hasChannel || !$hasCustomer || !$hasCompany) {
            Schema::table('whatsapp_conversations', function (Blueprint $table) use ($hasChannel, $hasCustomer, $hasCompany) {
                if (!$hasChannel)  $table->string('channel', 10)->default('wa')->index();
                if (!$hasCustomer) $table->unsignedBigInteger('customer_id')->nullable();
                if (!$hasCompany)  $table->char('company', 1)->nullable();
            });
        }

        if (!$hasCustomer) {
            Schema::table('whatsapp_conversations', function (Blueprint $table) {
                $table->index(['channel', 'customer_id', 'company'], 'wa_conv_channel_customer_idx');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('whatsapp_conversations')) return;
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            if (Schema::hasColumn('whatsapp_conversations', 'customer_id')) {
                $table->dropIndex('wa_conv_channel_customer_idx');
            }
        });
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            foreach (['company', 'customer_id', 'channel'] as $col) {
                if (Schema::hasColumn('whatsapp_conversations', $col)) $table->dropColumn($col);
            }
        });
    }
};
