<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE customers MODIFY COLUMN status ENUM('active','pending','suspended','disconnected','inactive','temporarily_off') NOT NULL DEFAULT 'active'");
    }

    public function down(): void
    {
        // Move temporarily_off back to active before removing the enum value
        DB::statement("UPDATE customers SET status = 'active' WHERE status = 'temporarily_off'");
        DB::statement("ALTER TABLE customers MODIFY COLUMN status ENUM('active','pending','suspended','disconnected','inactive') NOT NULL DEFAULT 'active'");
    }
};
