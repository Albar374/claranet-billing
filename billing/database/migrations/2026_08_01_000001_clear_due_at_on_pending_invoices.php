<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rapikan data lama: invoice yang jatuh temponya sudah diundur (pending_due_date)
 * tapi masih menyimpan due_at (countdown "24 jam") — jamnya bikin JS menampilkan
 * "Waktu Habis" walau sudah dipending. Samakan due_date = tanggal undur & hapus due_at,
 * konsisten dgn ManualInvoiceController/InvoiceController::setPendingDue.
 *
 * Jalan di kedua DB (mysql + mysql_b) via autoMigrate (usingConnection men-set default).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('invoices')
            ->whereNotNull('pending_due_date')
            ->whereNotNull('due_at')
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->update([
                'due_date' => DB::raw('pending_due_date'),
                'due_at'   => null,
            ]);
    }

    public function down(): void
    {
        // Tidak bisa dikembalikan (nilai due_at lama tak disimpan) — no-op.
    }
};
