<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Expand enum to include 'in_progress', then remap old values
        \DB::statement("ALTER TABLE customer_dismantles MODIFY COLUMN equipment_status ENUM('not_taken','pending_gudang','approved','in_progress','taken') NOT NULL DEFAULT 'not_taken'");
        \DB::statement("UPDATE customer_dismantles SET equipment_status = 'in_progress' WHERE equipment_status IN ('pending_gudang','approved')");
        \DB::statement("ALTER TABLE customer_dismantles MODIFY COLUMN equipment_status ENUM('not_taken','in_progress','taken') NOT NULL DEFAULT 'not_taken'");
        // Backfill technician_ids
        \DB::statement("UPDATE dismantle_tickets SET technician_ids = JSON_ARRAY(technician_id) WHERE technician_id IS NOT NULL AND technician_ids IS NULL");
        \DB::statement("UPDATE dismantle_tickets SET status = 'done', completed_at = NOW() WHERE status = 'pending_stok'");
    }

    public function down(): void
    {
        \DB::statement("ALTER TABLE customer_dismantles MODIFY COLUMN equipment_status ENUM('not_taken','pending_gudang','approved','in_progress','taken') NOT NULL DEFAULT 'not_taken'");
    }
};
