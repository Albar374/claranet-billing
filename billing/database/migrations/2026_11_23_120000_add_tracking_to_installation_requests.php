<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PENDAFTARAN ONLINE: token lacak status publik (/daftar/status/{token}) + hasil cek area
 * (tercover|dekat|belum) saat calon pelanggan mendaftar. Tabel installation_requests
 * dipin ke DB A (model InstallationRequest::$connection = 'mysql').
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('installation_requests')) return;

        if (!Schema::hasColumn('installation_requests', 'track_token')) {
            Schema::table('installation_requests', function (Blueprint $table) {
                $table->string('track_token', 40)->nullable()->unique();
            });
        }
        if (!Schema::hasColumn('installation_requests', 'coverage_status')) {
            Schema::table('installation_requests', function (Blueprint $table) {
                $table->string('coverage_status', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('installation_requests')) return;
        Schema::table('installation_requests', function (Blueprint $table) {
            if (Schema::hasColumn('installation_requests', 'track_token')) {
                $table->dropUnique(['track_token']);
                $table->dropColumn('track_token');
            }
            if (Schema::hasColumn('installation_requests', 'coverage_status')) {
                $table->dropColumn('coverage_status');
            }
        });
    }
};
