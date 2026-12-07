<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MODUL PERANGKAT IoT — Aturan & Peringatan.
 *  - iot_rules       : aturan (lingkup perangkat/jenis/lokasi, metrik + operator + ambang, durasi, jendela jadwal,
 *                      tingkat, aksi WA/cabang/staf/tiket/insiden, cooldown, pulih otomatis). Template bawaan
 *                      (template_key) disemai NONAKTIF.
 *  - iot_alerts      : peringatan per aturan × perangkat (open | acknowledged | resolved).
 *  - iot_rule_states : sejak kapan kondisi aturan terpenuhi terus-menerus per perangkat (untuk durasi).
 * Per perusahaan (dijalankan di koneksi A & B). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('iot_rules')) {
            Schema::create('iot_rules', function (Blueprint $t) {
                $t->id();
                $t->string('name', 150);
                $t->string('template_key', 40)->nullable()->unique();  // template bawaan (seed sekali)
                $t->unsignedBigInteger('device_id')->nullable()->index(); // lingkup: perangkat tertentu
                $t->string('device_type', 30)->nullable();               // atau jenis perangkat
                $t->string('location_type', 20)->nullable();             // pop|odc|odp|office|customer|other
                $t->unsignedBigInteger('location_id')->nullable();
                $t->string('metric', 40)->nullable();                    // kosong untuk operator offline
                $t->string('operator', 10)->default('>');                // > >= < <= == != offline
                $t->double('threshold')->nullable();
                $t->unsignedInteger('duration_minutes')->default(0);
                $t->json('schedule')->nullable();                        // {mode:inside|outside, days:[1..7], from, to}
                $t->string('severity', 10)->default('warning');          // info|warning|critical
                $t->json('actions')->nullable();
                $t->unsignedInteger('cooldown_minutes')->default(30);
                $t->boolean('auto_resolve')->default(true);
                $t->boolean('is_active')->default(false);
                $t->timestamps();
                $t->index(['is_active', 'metric']);
            });
        }

        if (!Schema::hasTable('iot_alerts')) {
            Schema::create('iot_alerts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('rule_id')->index();
                $t->unsignedBigInteger('device_id')->index();
                $t->string('status', 15)->default('open');                // open|acknowledged|resolved
                $t->string('severity', 10)->default('warning');
                $t->string('message', 500)->nullable();
                $t->timestamp('started_at')->nullable();
                $t->timestamp('resolved_at')->nullable();
                $t->double('last_value')->nullable();
                $t->unsignedBigInteger('acknowledged_by')->nullable();
                $t->timestamp('acknowledged_at')->nullable();
                $t->unsignedBigInteger('ticket_id')->nullable();
                $t->unsignedBigInteger('incident_id')->nullable();
                $t->timestamp('notified_at')->nullable();
                $t->timestamps();
                $t->index(['rule_id', 'device_id', 'status']);
                $t->index(['status', 'started_at']);
            });
        }

        if (!Schema::hasTable('iot_rule_states')) {
            Schema::create('iot_rule_states', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('rule_id');
                $t->unsignedBigInteger('device_id');
                $t->timestamp('since')->nullable();
                $t->timestamps();
                $t->unique(['rule_id', 'device_id']);
            });
        }

        // Template aturan bawaan — NONAKTIF, sekali per template_key (tidak menimpa ubahan admin).
        $now = now();
        $workdays = ['mode' => 'outside', 'days' => [1, 2, 3, 4, 5, 6], 'from' => '08:00', 'to' => '17:00'];
        $templates = [
            ['pln_down_pop', 'PLN padam di POP', null, 'pop', 'mains', '==', 0, 1, null, 'critical',
                ['branch_targets' => true, 'staff_roles' => ['Administrator'], 'create_incident' => true]],
            ['ups_battery_low', 'UPS baterai < 30%', 'ups', null, 'battery_pct', '<', 30, 0, null, 'critical',
                ['branch_targets' => true, 'staff_roles' => ['Administrator']]],
            ['temp_high', 'Suhu > 40°C', null, null, 'temperature', '>', 40, 5, null, 'warning',
                ['branch_targets' => true, 'staff_roles' => ['Administrator']]],
            ['door_after_hours', 'Pintu terbuka di luar jam kerja', 'sensor_door', null, 'door_open', '==', 1, 0, $workdays, 'warning',
                ['branch_targets' => true, 'staff_roles' => ['Administrator']]],
            ['device_offline', 'Perangkat offline > 10 menit', null, null, null, 'offline', null, 10, null, 'warning',
                ['staff_roles' => ['Administrator']]],
        ];
        foreach ($templates as [$key, $name, $type, $loc, $metric, $op, $thr, $dur, $sched, $sev, $actions]) {
            try {
                if (DB::table('iot_rules')->where('template_key', $key)->exists()) continue;
                DB::table('iot_rules')->insert([
                    'name' => $name, 'template_key' => $key, 'device_type' => $type, 'location_type' => $loc,
                    'metric' => $metric, 'operator' => $op, 'threshold' => $thr, 'duration_minutes' => $dur,
                    'schedule' => $sched ? json_encode($sched) : null, 'severity' => $sev,
                    'actions' => json_encode($actions), 'cooldown_minutes' => 30, 'auto_resolve' => true,
                    'is_active' => false, 'created_at' => $now, 'updated_at' => $now,
                ]);
            } catch (\Throwable) {
                // seed gagal tidak boleh menggagalkan migrasi
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('iot_rule_states');
        Schema::dropIfExists('iot_alerts');
        Schema::dropIfExists('iot_rules');
    }
};
