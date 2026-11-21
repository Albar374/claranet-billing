<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hapus fitur multi-gudang: lokasi gudang hanya 1, tabel warehouses tak dipakai lagi.
 * Kolom inventory_items.location DIPERTAHANKAN (tetap dipakai read-only). Di kedua DB
 * (mysql + mysql_b) karena tabel warehouses dibuat di keduanya. Guard hasTable agar idempoten.
 */
return new class extends Migration
{
    private array $connections = ['mysql', 'mysql_b'];

    public function up(): void
    {
        foreach ($this->connections as $conn) {
            if (!config("database.connections.{$conn}")) continue;
            Schema::connection($conn)->dropIfExists('warehouses');
        }
    }

    public function down(): void
    {
        foreach ($this->connections as $conn) {
            if (!config("database.connections.{$conn}")) continue;
            if (Schema::connection($conn)->hasTable('warehouses')) continue;
            Schema::connection($conn)->create('warehouses', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100)->unique();
                $table->string('address')->nullable();
                $table->text('notes')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }
};
