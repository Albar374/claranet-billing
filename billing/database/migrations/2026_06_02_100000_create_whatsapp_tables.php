<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel untuk integrasi WhatsApp Business Cloud API (WABA dari Meta).
 *
 * Flow:
 *   1. Customer kirim WA -> Meta -> webhook -> save ke whatsapp_messages (direction=in)
 *   2. Admin balas dari chat UI -> WabaService::send() -> save ke whatsapp_messages (direction=out)
 *
 * Auto-replicated ke mysql_b lewat AppServiceProvider::autoMigrate().
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('whatsapp_contacts')) {
            Schema::create('whatsapp_contacts', function (Blueprint $table) {
                $table->id();
                $table->string('wa_number', 32)->unique();   // E.164 format tanpa +, mis. 628123456789
                $table->string('name', 191)->nullable();      // dari profile WA
                $table->string('profile_pic_url', 500)->nullable();
                $table->unsignedBigInteger('customer_id')->nullable()->index(); // auto-link kalau cocok
                $table->timestamp('last_message_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('whatsapp_conversations')) {
            Schema::create('whatsapp_conversations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('contact_id');
                $table->enum('status', ['open', 'closed'])->default('open')->index();
                $table->unsignedBigInteger('assigned_to')->nullable();
                $table->unsignedInteger('unread_count')->default(0);
                $table->timestamp('last_message_at')->nullable()->index();
                $table->timestamps();

                $table->foreign('contact_id')->references('id')->on('whatsapp_contacts')->onDelete('cascade');
                $table->index(['status', 'last_message_at']);
            });
        }

        if (!Schema::hasTable('whatsapp_messages')) {
            Schema::create('whatsapp_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('conversation_id');
                $table->unsignedBigInteger('contact_id');
                $table->string('wa_message_id', 191)->nullable()->unique(); // idempotency dari Meta (wamid.xxx)
                $table->enum('direction', ['in', 'out']);
                $table->enum('type', ['text', 'image', 'audio', 'video', 'document', 'location', 'sticker', 'reaction', 'system'])->default('text');
                $table->text('content')->nullable();          // body text
                $table->string('media_url', 500)->nullable(); // untuk type media
                $table->string('media_mime_type', 100)->nullable();
                $table->text('media_caption')->nullable();
                $table->enum('status', ['queued', 'sent', 'delivered', 'read', 'failed'])->default('queued')->index();
                $table->text('error_message')->nullable();
                $table->json('raw_payload')->nullable();       // debug, simpan full payload Meta
                $table->unsignedBigInteger('sent_by')->nullable(); // user_id admin yang kirim (out only)
                $table->timestamp('sent_at')->nullable()->index();
                $table->timestamps();

                $table->foreign('conversation_id')->references('id')->on('whatsapp_conversations')->onDelete('cascade');
                $table->foreign('contact_id')->references('id')->on('whatsapp_contacts')->onDelete('cascade');
                $table->index(['conversation_id', 'created_at']);
            });
        }

        // Seed default settings (idempotent)
        $defaults = [
            'waba_enabled'              => '0',
            'waba_phone_number_id'      => '',
            'waba_business_account_id'  => '',
            'waba_access_token'         => '',
            'waba_app_secret'           => '',
            'waba_verify_token'         => '',  // auto-generate saat enable
            'waba_api_version'          => 'v18.0',
        ];
        foreach ($defaults as $key => $val) {
            \DB::table('settings')->insertOrIgnore([
                'key'   => $key,
                'value' => $val,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_conversations');
        Schema::dropIfExists('whatsapp_contacts');

        \DB::table('settings')->whereIn('key', [
            'waba_enabled', 'waba_phone_number_id', 'waba_business_account_id',
            'waba_access_token', 'waba_app_secret', 'waba_verify_token', 'waba_api_version',
        ])->delete();
    }
};
