<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            // Target audience: all = semua, isp = pelanggan ISP saja, reseller = pelanggan reseller tertentu
            $table->enum('target_type', ['all', 'isp', 'reseller'])->default('all')->after('send_push');
            $table->unsignedBigInteger('target_reseller_id')->nullable()->after('target_type');
            // Filter zona (opsional, array of zone IDs). Kosong = semua zona.
            $table->json('target_zone_ids')->nullable()->after('target_reseller_id');
            // Channel WhatsApp
            $table->boolean('send_whatsapp')->default(false)->after('target_zone_ids');
            $table->unsignedBigInteger('whatsapp_gateway_id')->nullable()->after('send_whatsapp');
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn([
                'target_type',
                'target_reseller_id',
                'target_zone_ids',
                'send_whatsapp',
                'whatsapp_gateway_id',
            ]);
        });
    }
};
