<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MONITORING TRAFIK UPLINK (CONTRACT T):
 *  - uplink_interfaces       : interface WAN/uplink terdaftar per router peta (network_routers) + kapasitas kontrak.
 *                              Kredensial API diambil dari mikrotik_devices (mikrotik_device_id @ device_connection).
 *                              last_* = baseline counter terakhir untuk hitung bps dari selisih byte.
 *  - uplink_traffic_samples  : sampel mentah per menit (bps dari selisih counter) — disimpan traffic_raw_days (default 7).
 *  - uplink_traffic_hourly   : rollup per jam (avg/max/p95) — disimpan ±400 hari.
 * Infrastruktur dipakai bersama A & B (model dipin ke mysql); migrasi idempotent & aman dijalankan di kedua koneksi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('uplink_interfaces')) {
            Schema::create('uplink_interfaces', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('router_id')->index();                 // → network_routers.id
                $t->unsignedBigInteger('mikrotik_device_id')->nullable();      // sumber kredensial API
                $t->string('device_connection', 20)->default('mysql');         // koneksi tempat mikrotik_devices berada
                $t->string('interface_name', 100);
                $t->string('label', 120)->nullable();
                $t->unsignedBigInteger('pop_id')->nullable()->index();
                $t->unsignedInteger('capacity_mbps')->nullable();              // kapasitas uplink kontrak
                $t->string('direction_hint', 5)->default('wan');               // wan | lan
                $t->boolean('is_active')->default(true);
                $t->unsignedTinyInteger('warn_percent')->nullable();           // null = setting global
                $t->unsignedBigInteger('last_rx_bytes')->nullable();
                $t->unsignedBigInteger('last_tx_bytes')->nullable();
                $t->timestamp('last_counter_at')->nullable();
                $t->timestamp('last_polled_at')->nullable();
                $t->string('last_error', 255)->nullable();
                $t->string('last_alert_level', 10)->nullable();                // warn | critical
                $t->date('last_alert_date')->nullable();
                $t->timestamps();
                $t->index(['mikrotik_device_id', 'device_connection']);
            });
        }

        if (!Schema::hasTable('uplink_traffic_samples')) {
            Schema::create('uplink_traffic_samples', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('interface_id');
                $t->timestamp('sampled_at')->nullable();
                $t->unsignedBigInteger('rx_bps')->default(0);
                $t->unsignedBigInteger('tx_bps')->default(0);
                $t->unsignedBigInteger('rx_bytes_total')->default(0);
                $t->unsignedBigInteger('tx_bytes_total')->default(0);
                $t->index(['interface_id', 'sampled_at']);
                $t->index('sampled_at');
            });
        }

        if (!Schema::hasTable('uplink_traffic_hourly')) {
            Schema::create('uplink_traffic_hourly', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('interface_id');
                $t->dateTime('hour');
                $t->unsignedBigInteger('avg_rx_bps')->default(0);
                $t->unsignedBigInteger('avg_tx_bps')->default(0);
                $t->unsignedBigInteger('max_rx_bps')->default(0);
                $t->unsignedBigInteger('max_tx_bps')->default(0);
                $t->unsignedBigInteger('p95_rx_bps')->default(0);
                $t->unsignedBigInteger('p95_tx_bps')->default(0);
                $t->unsignedInteger('samples')->default(0);
                $t->unique(['interface_id', 'hour']);
                $t->index('hour');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('uplink_traffic_hourly');
        Schema::dropIfExists('uplink_traffic_samples');
        Schema::dropIfExists('uplink_interfaces');
    }
};
