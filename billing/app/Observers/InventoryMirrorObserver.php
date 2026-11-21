<?php

namespace App\Observers;

use App\Services\CompanyContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Mirror generic untuk semua model inventory (InventoryItem, InventoryCategory,
 * InventoryUnit, InventoryTransaction, ItemRequest, ItemRequestItem,
 * UserItemHolding).
 *
 * Model-model tersebut di-pin ke koneksi `mysql` (DB A = single source of truth).
 * Observer ini menyalin setiap save/delete ke `mysql_b` agar:
 *   1. FK constraints di DB B yang mereference inventory tables tetap valid
 *      (mis. invoice_items.inventory_item_id pada invoice DB B)
 *   2. Snapshot data tetap konsisten di kedua DB sebagai cadangan
 *
 * Pola: mengikuti UserObserver — single direction (DB A → DB B), tidak
 * dua-arah, supaya tidak ada race condition / id collision.
 */
class InventoryMirrorObserver
{
    public function saved(Model $model): void
    {
        try {
            $row = $model->getAttributes();
            // Pastikan tidak ada nilai serialized aneh — Eloquent attributes sudah raw.
            DB::connection(CompanyContext::CONNECTION_B)
                ->table($model->getTable())
                ->updateOrInsert(['id' => $model->getKey()], $row);
        } catch (\Throwable $e) {
            Log::warning('[InventoryMirror] Gagal mirror save ke DB B', [
                'table'   => $model->getTable(),
                'id'      => $model->getKey(),
                'error'   => $e->getMessage(),
            ]);
        }
    }

    public function deleted(Model $model): void
    {
        try {
            DB::connection(CompanyContext::CONNECTION_B)
                ->table($model->getTable())
                ->where('id', $model->getKey())
                ->delete();
        } catch (\Throwable $e) {
            Log::warning('[InventoryMirror] Gagal mirror delete ke DB B', [
                'table'   => $model->getTable(),
                'id'      => $model->getKey(),
                'error'   => $e->getMessage(),
            ]);
        }
    }
}
