<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Tambah nilai 'survei' ke ENUM type (untuk Tiket Survei).
        DB::statement("ALTER TABLE tickets MODIFY COLUMN type ENUM('gangguan','pemasangan','survei') NOT NULL DEFAULT 'gangguan'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE tickets MODIFY COLUMN type ENUM('gangguan','pemasangan') NOT NULL DEFAULT 'gangguan'");
    }
};
