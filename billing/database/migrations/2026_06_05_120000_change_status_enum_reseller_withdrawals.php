<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Skema pencairan dana baru: 3 tahap workflow.
     *   pending     → menunggu  (reseller bisa cancel/edit)
     *   processing  → di proses oleh admin (reseller TIDAK BISA cancel/edit, tidak bisa ajukan lagi)
     *   completed   → selesai (dengan bukti pembayaran)
     *   rejected    → ditolak (status final non-completed, tetap dipertahankan)
     *
     * Migrasi data: 'approved' lama → 'completed'.
     */
    public function up(): void
    {
        // 1. Ubah enum jadi string sementara (MySQL safe-ish), atau langsung MODIFY enum.
        //    Pakai DB::statement untuk MODIFY agar bisa langsung ALTER enum.
        DB::statement("ALTER TABLE reseller_withdrawals MODIFY COLUMN status ENUM('pending','processing','completed','approved','rejected') NOT NULL DEFAULT 'pending'");

        // 2. Migrate data: approved → completed
        DB::table('reseller_withdrawals')->where('status', 'approved')->update(['status' => 'completed']);

        // 3. Buang nilai 'approved' lama dari enum
        DB::statement("ALTER TABLE reseller_withdrawals MODIFY COLUMN status ENUM('pending','processing','completed','rejected') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        // Reverse: completed/processing → approved untuk schema lama
        DB::statement("ALTER TABLE reseller_withdrawals MODIFY COLUMN status ENUM('pending','processing','completed','approved','rejected') NOT NULL DEFAULT 'pending'");
        DB::table('reseller_withdrawals')->whereIn('status', ['completed', 'processing'])->update(['status' => 'approved']);
        DB::statement("ALTER TABLE reseller_withdrawals MODIFY COLUMN status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending'");
    }
};
