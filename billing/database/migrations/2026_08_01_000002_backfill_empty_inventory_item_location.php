<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backfill lokasi (gudang) barang yang kosong → ikut gudang utama (lokasi paling banyak
 * dipakai, biasanya cuma 1 mis. "Gudang Pusat"). Barang tanpa location bikin serah-terima
 * teknisi tak mencatat "[Dari Gudang: …]" di notes → kolom Gudang di Perpindahan tampil "—".
 * Jalan di kedua DB (mysql + mysql_b) via autoMigrate. Kalau belum ada satupun lokasi acuan,
 * dibiarkan (jangan mengarang nama gudang).
 */
return new class extends Migration
{
    public function up(): void
    {
        $default = DB::table('inventory_items')
            ->whereNotNull('location')->where('location', '!=', '')
            ->groupBy('location')->orderByRaw('COUNT(*) DESC')->limit(1)
            ->value('location');

        if (!$default) return;

        DB::table('inventory_items')
            ->where(fn ($q) => $q->whereNull('location')->orWhere('location', ''))
            ->update(['location' => $default]);
    }

    public function down(): void
    {
        // Tidak bisa dikembalikan (nilai kosong lama tak disimpan) — no-op.
    }
};
