<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda "boleh berpindah perusahaan A/B" untuk user dashboard admin tertentu.
 * Di-set Developer di Manajemen User. Hanya berlaku utk user admin (bukan portal-only).
 *
 * Ditambahkan ke KEDUA DB (mysql + mysql_b) karena tabel users di-mirror ke DB B
 * (UserObserver) untuk memenuhi FK. Guard hasColumn agar idempoten.
 */
return new class extends Migration
{
    private array $connections = ['mysql', 'mysql_b'];

    public function up(): void
    {
        foreach ($this->connections as $conn) {
            if (!config("database.connections.{$conn}")) continue;
            if (Schema::connection($conn)->hasColumn('users', 'can_switch_company')) continue;
            Schema::connection($conn)->table('users', function (Blueprint $table) {
                $table->boolean('can_switch_company')->default(false)->after('company_id');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->connections as $conn) {
            if (!config("database.connections.{$conn}")) continue;
            if (!Schema::connection($conn)->hasColumn('users', 'can_switch_company')) continue;
            Schema::connection($conn)->table('users', function (Blueprint $table) {
                $table->dropColumn('can_switch_company');
            });
        }
    }
};
