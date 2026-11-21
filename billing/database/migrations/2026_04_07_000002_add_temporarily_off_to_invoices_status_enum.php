<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE invoices MODIFY COLUMN status ENUM('unpaid','partial','paid','overdue','cancelled','temporarily_off') NOT NULL DEFAULT 'unpaid'");
    }

    public function down(): void
    {
        DB::statement("UPDATE invoices SET status = 'cancelled' WHERE status = 'temporarily_off'");
        DB::statement("ALTER TABLE invoices MODIFY COLUMN status ENUM('unpaid','partial','paid','overdue','cancelled') NOT NULL DEFAULT 'unpaid'");
    }
};
