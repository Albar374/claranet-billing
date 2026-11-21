<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('dismantle_tickets', function (Blueprint $table) {
            $table->json('technician_ids')->nullable()->after('technician_id');
            $table->json('equipment_list')->nullable()->after('notes');
        });

        // Update equipment_status: pending_gudang / approved → in_progress
        \DB::statement("UPDATE customer_dismantles SET equipment_status = 'in_progress' WHERE equipment_status IN ('pending_gudang','approved')");
        // Update ticket status: pending_stok → done (stok now auto-done)
        \DB::statement("UPDATE dismantle_tickets SET status = 'done', completed_at = NOW() WHERE status = 'pending_stok'");
        // Backfill technician_ids from existing technician_id
        \DB::statement("UPDATE dismantle_tickets SET technician_ids = JSON_ARRAY(technician_id) WHERE technician_id IS NOT NULL AND technician_ids IS NULL");
    }

    public function down(): void
    {
        Schema::table('dismantle_tickets', function (Blueprint $table) {
            $table->dropColumn(['technician_ids', 'equipment_list']);
        });
    }
};
/* NOTE: this file was already partially applied — see migration 2026_05_02_000002 for equipment_status enum fix */
