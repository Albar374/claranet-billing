<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// autoMigrate menjalankan migration ini per-koneksi (mysql & mysql_b), jadi cukup
// operasi pada koneksi default; jangan hardcode kedua koneksi (biar tidak dobel).
return new class extends Migration
{
    public function up(): void
    {
        // SN untuk rencana barang ONT.
        if (Schema::hasTable('project_ticket_items') && ! Schema::hasColumn('project_ticket_items', 'sn')) {
            Schema::table('project_ticket_items', function (Blueprint $table) {
                $table->string('sn')->nullable()->after('qty');
            });
        }

        // start_date & target_date jadi DATETIME (bisa tanggal + jam) → Waktu Mulai / Waktu Selesai.
        if (Schema::hasColumn('project_tickets', 'start_date')) {
            DB::statement('ALTER TABLE project_tickets MODIFY start_date DATETIME NULL');
        }
        if (Schema::hasColumn('project_tickets', 'target_date')) {
            DB::statement('ALTER TABLE project_tickets MODIFY target_date DATETIME NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('project_ticket_items', 'sn')) {
            Schema::table('project_ticket_items', function (Blueprint $table) {
                $table->dropColumn('sn');
            });
        }
        DB::statement('ALTER TABLE project_tickets MODIFY start_date DATE NULL');
        DB::statement('ALTER TABLE project_tickets MODIFY target_date DATE NULL');
    }
};
