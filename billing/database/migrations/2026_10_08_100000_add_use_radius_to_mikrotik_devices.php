<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flag per-MikroTik: use_radius. Bila aktif, MikroTik ini mengautentikasi PPPoE
 * lewat RADIUS → billing TIDAK push secret/profile langsung ke MikroTik ini,
 * cukup sinkron RADIUS + putus sesi via API NAS (kredensial di tabel nas RADIUS).
 * Ditambahkan di kedua DB perusahaan (A & B).
 */
return new class extends Migration
{
    private array $conns = ['mysql', 'mysql_b'];

    public function up(): void
    {
        foreach ($this->conns as $c) {
            if (Schema::connection($c)->hasTable('mikrotik_devices')
                && !Schema::connection($c)->hasColumn('mikrotik_devices', 'use_radius')) {
                Schema::connection($c)->table('mikrotik_devices', function (Blueprint $t) {
                    $t->boolean('use_radius')->default(false)->after('is_active');
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->conns as $c) {
            if (Schema::connection($c)->hasColumn('mikrotik_devices', 'use_radius')) {
                Schema::connection($c)->table('mikrotik_devices', function (Blueprint $t) {
                    $t->dropColumn('use_radius');
                });
            }
        }
    }
};
