<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE prospect_customers MODIFY COLUMN status ENUM('pending','approved','ticketed','activated','on_hold') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        // Pulihkan prospect ber-status on_hold ke pending dulu agar enum bisa diturunkan
        DB::table('prospect_customers')->where('status', 'on_hold')->update(['status' => 'pending']);
        DB::statement("ALTER TABLE prospect_customers MODIFY COLUMN status ENUM('pending','approved','ticketed','activated') NOT NULL DEFAULT 'pending'");
    }
};
