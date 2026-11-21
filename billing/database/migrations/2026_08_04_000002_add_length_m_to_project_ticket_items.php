<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `length_m` = panjang kabel (meter) untuk barang project berkategori "Kabel".
 * Barang kabel diukur per METER (bukan qty pcs), mirip ONT yang butuh SN.
 * Sekaligus memastikan kategori inventori "Kabel" ada (admin, reseller_id null).
 *
 * project_ticket_items & inventory di-pin ke 'mysql'; guard hasColumn aman
 * saat autoMigrate mereplay ke mysql_b.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('project_ticket_items') && !Schema::hasColumn('project_ticket_items', 'length_m')) {
            Schema::table('project_ticket_items', function (Blueprint $table) {
                $table->decimal('length_m', 10, 2)->nullable()->after('qty');
            });
        }

        // Kategori "Kabel" (idempotent). Model di-pin ke mysql, jadi tetap
        // menulis ke DB A walau migrasi ini direplay di koneksi lain.
        if (Schema::hasTable('inventory_categories')) {
            \App\Models\InventoryCategory::firstOrCreate(
                ['name' => 'Kabel', 'reseller_id' => null],
                ['description' => 'Kabel fiber optic (diukur per meter)', 'color' => '#f59e0b', 'is_active' => true]
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('project_ticket_items') && Schema::hasColumn('project_ticket_items', 'length_m')) {
            Schema::table('project_ticket_items', function (Blueprint $table) {
                $table->dropColumn('length_m');
            });
        }
        // Kategori "Kabel" sengaja TIDAK dihapus (mungkin sudah dipakai barang).
    }
};
