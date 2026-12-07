<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MODUL PERANGKAT IoT (perangkat aftermarket: Tuya, eWeLink, Shelly, MQTT, SNMP UPS, webhook).
 *  - iot_accounts         : akun/koneksi ekosistem (config json non-rahasia; secret = json terenkripsi)
 *  - iot_devices          : perangkat + lokasi (pop/odc/odp/office/customer/other) + status terakhir + hook_token
 *  - iot_readings         : pembacaan mentah (retensi iot_raw_days, default 14)
 *  - iot_readings_hourly  : rollup per jam (avg/min/max/last/samples, retensi 400 hari)
 *  - iot_commands         : log perintah ke perangkat
 *  - iot_events           : timeline perangkat (online/offline/value/command/alert)
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('iot_accounts')) {
            Schema::create('iot_accounts', function (Blueprint $t) {
                $t->id();
                $t->string('driver', 20)->index();             // tuya|ewelink|shelly|mqtt|snmp|webhook
                $t->string('name', 120);
                $t->json('config')->nullable();                // field non-rahasia
                $t->text('secret')->nullable();                // Crypt::encryptString(json field rahasia)
                $t->boolean('is_active')->default(true);
                $t->timestamp('last_sync_at')->nullable();
                $t->text('last_error')->nullable();
                $t->unsignedInteger('fail_count')->default(0); // backoff iot:poll
                $t->timestamp('next_poll_at')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('iot_devices')) {
            Schema::create('iot_devices', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('account_id')->index();
                $t->string('external_id', 191);
                $t->string('name', 150);
                $t->string('type', 30)->default('generic');    // relay|plug|power_meter|sensor_th|sensor_door|sensor_smoke|sensor_water|ups|generic
                $t->json('capabilities')->nullable();
                $t->string('location_type', 20)->nullable();   // pop|odc|odp|office|customer|other
                $t->unsignedBigInteger('location_id')->nullable();
                $t->unsignedBigInteger('branch_id')->nullable()->index();
                $t->text('notes')->nullable();
                $t->boolean('is_active')->default(true);
                $t->boolean('online')->default(false);
                $t->timestamp('last_seen_at')->nullable();
                $t->json('last_values')->nullable();
                $t->string('hook_token', 80)->nullable()->unique();
                $t->timestamps();
                $t->unique(['account_id', 'external_id']);
                $t->index(['location_type', 'location_id']);
                $t->index(['is_active', 'online', 'last_seen_at']);
            });
        }

        if (!Schema::hasTable('iot_readings')) {
            Schema::create('iot_readings', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('device_id');
                $t->string('metric', 40);
                $t->double('value');
                $t->timestamp('recorded_at')->nullable();
                $t->index(['device_id', 'metric', 'recorded_at']);
                $t->index('recorded_at');
            });
        }

        if (!Schema::hasTable('iot_readings_hourly')) {
            Schema::create('iot_readings_hourly', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('device_id');
                $t->string('metric', 40);
                $t->dateTime('hour');
                $t->double('avg')->default(0);
                $t->double('min')->default(0);
                $t->double('max')->default(0);
                $t->double('last')->default(0);
                $t->unsignedInteger('samples')->default(0);
                $t->unique(['device_id', 'metric', 'hour']);
                $t->index('hour');
            });
        }

        if (!Schema::hasTable('iot_commands')) {
            Schema::create('iot_commands', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('device_id')->index();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('action', 20);                      // on|off|toggle|reboot|custom
                $t->json('payload')->nullable();
                $t->string('status', 10);                      // ok|failed
                $t->text('response')->nullable();
                $t->timestamp('created_at')->nullable()->index();
            });
        }

        if (!Schema::hasTable('iot_events')) {
            Schema::create('iot_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('device_id');
                $t->string('type', 20);                        // online|offline|value|command|alert
                $t->string('message', 255)->nullable();
                $t->json('data')->nullable();
                $t->timestamp('created_at')->nullable()->index();
                $t->index(['device_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('iot_events');
        Schema::dropIfExists('iot_commands');
        Schema::dropIfExists('iot_readings_hourly');
        Schema::dropIfExists('iot_readings');
        Schema::dropIfExists('iot_devices');
        Schema::dropIfExists('iot_accounts');
    }
};
