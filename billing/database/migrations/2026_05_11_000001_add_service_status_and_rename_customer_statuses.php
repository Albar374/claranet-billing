<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Expand enum to include off_sementara (before data migration)
        DB::statement("ALTER TABLE customers MODIFY COLUMN status ENUM('active','pending','suspended','disconnected','inactive','temporarily_off','off_sementara') NOT NULL DEFAULT 'active'");

        // 2. Add service_status column if not yet added
        if (!Schema::hasColumn('customers', 'service_status')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->enum('service_status', ['aktif', 'isolir'])->default('aktif')->after('status');
            });
        }

        // 3. Migrate suspended → status='active', service_status='isolir'
        DB::statement("UPDATE customers SET status='active', service_status='isolir' WHERE status='suspended'");

        // 4. Rename temporarily_off → off_sementara
        DB::statement("UPDATE customers SET status='off_sementara' WHERE status='temporarily_off'");

        // 5. Remove old enum values (trim to new schema)
        DB::statement("ALTER TABLE customers MODIFY COLUMN status ENUM('active','inactive','off_sementara') NOT NULL DEFAULT 'active'");
    }

    public function down(): void
    {
        // Restore enum with all old values
        DB::statement("ALTER TABLE customers MODIFY COLUMN status ENUM('active','pending','suspended','disconnected','inactive','temporarily_off','off_sementara') NOT NULL DEFAULT 'active'");

        // Reverse data migrations
        DB::statement("UPDATE customers SET status='suspended' WHERE service_status='isolir'");
        DB::statement("UPDATE customers SET status='temporarily_off' WHERE status='off_sementara'");

        // Remove off_sementara, restore original enum
        DB::statement("ALTER TABLE customers MODIFY COLUMN status ENUM('active','pending','suspended','disconnected','inactive','temporarily_off') NOT NULL DEFAULT 'active'");

        // Drop service_status column
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('service_status');
        });
    }
};
