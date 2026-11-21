<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE prospect_customers MODIFY COLUMN status ENUM('pending','approved','ticketed','activated') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE prospect_customers MODIFY COLUMN status ENUM('pending','approved','activated') NOT NULL DEFAULT 'pending'");
    }
};
