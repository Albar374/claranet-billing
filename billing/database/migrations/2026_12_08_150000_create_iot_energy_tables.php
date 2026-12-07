<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MODUL PERANGKAT IoT — ENERGI & BIAYA LISTRIK PER POP (1.0.66).
 *  - iot_energy_daily   : kWh harian per perangkat (selisih counter energy_kwh, atau integrasi daya `power` W bila tanpa
 *                         counter) × tarif → biaya. location_type/location_id = snapshot lokasi perangkat saat dihitung.
 *                         Unik (device_id, date) → perhitungan ulang menimpa (idempoten).
 *  - iot_energy_tariffs : tarif Rp/kWh khusus per lokasi (POP/ODC/ODP/kantor/…); tanpa baris → setting iot_energy_tariff.
 *  - iot_devices.energy_exclude : perangkat tidak dihitung di laporan energi (mis. stop kontak di belakang kWh meter utama
 *                         POP, agar tidak terhitung ganda).
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('iot_energy_daily')) {
            Schema::create('iot_energy_daily', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('device_id');
                $t->date('date');
                $t->decimal('kwh', 14, 4)->default(0);
                $t->decimal('tariff', 12, 2)->default(0);           // Rp/kWh yang dipakai
                $t->decimal('cost', 15, 2)->default(0);
                $t->string('method', 10)->default('counter');       // counter | power
                $t->string('location_type', 20)->nullable();        // pop | odc | odp | office | customer | other
                $t->unsignedBigInteger('location_id')->nullable();
                $t->timestamps();
                $t->unique(['device_id', 'date']);
                $t->index(['date']);
                $t->index(['location_type', 'location_id', 'date']);
            });
        }

        if (!Schema::hasTable('iot_energy_tariffs')) {
            Schema::create('iot_energy_tariffs', function (Blueprint $t) {
                $t->id();
                $t->string('location_type', 20);
                $t->unsignedBigInteger('location_id');
                $t->decimal('tariff', 12, 2)->default(0);
                $t->string('notes', 191)->nullable();
                $t->timestamps();
                $t->unique(['location_type', 'location_id']);
            });
        }

        if (Schema::hasTable('iot_devices') && !Schema::hasColumn('iot_devices', 'energy_exclude')) {
            Schema::table('iot_devices', function (Blueprint $t) {
                $t->boolean('energy_exclude')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('iot_devices') && Schema::hasColumn('iot_devices', 'energy_exclude')) {
            Schema::table('iot_devices', function (Blueprint $t) {
                $t->dropColumn('energy_exclude');
            });
        }
        Schema::dropIfExists('iot_energy_tariffs');
        Schema::dropIfExists('iot_energy_daily');
    }
};
