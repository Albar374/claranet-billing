<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NOTIFIKASI APLIKASI PELANGGAN: kolom `target` (JSON ringkas {"screen":"invoice","id":12}) agar aplikasi
 * tahu layar yang dibuka saat notifikasi diketuk (feed GET /api/pelanggan/notifikasi/feed).
 * Disimpan sebagai string (bukan tipe JSON) supaya bisa dibandingkan langsung untuk cegah duplikat.
 * Lihat App\Support\Features\CustomerNotifier.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('customer_notifications')) return;

        if (!Schema::hasColumn('customer_notifications', 'target')) {
            Schema::table('customer_notifications', function (Blueprint $table) {
                $table->string('target', 120)->nullable()->after('url');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customer_notifications') && Schema::hasColumn('customer_notifications', 'target')) {
            Schema::table('customer_notifications', function (Blueprint $table) {
                $table->dropColumn('target');
            });
        }
    }
};
