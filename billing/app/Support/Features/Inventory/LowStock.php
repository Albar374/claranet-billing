<?php

namespace App\Support\Features\Inventory;

use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\StaffNotification;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * STOK MENIPIS — deteksi barang gudang admin (reseller_id NULL, aktif) dengan stock_current <= stock_minimum
 * (stock_minimum > 0), peringatan harian ke staf gudang/inventaris (+ WA ringkasan opsional), dan draft
 * pembelian (purchase_drafts / purchase_draft_items) dengan status draft|ordered|received|cancelled.
 *
 * Inventaris dipakai bersama A & B dan dipin ke koneksi mysql (InventoryItem::$connection) → semua tabel
 * fitur ini dibaca/ditulis di koneksi mysql.
 *
 * Saklar (setting):
 *   inventory_lowstock_enabled     (default 1) — halaman, perintah harian, notifikasi
 *   inventory_reorder_multiplier   (default 2) — saran pesan = multiplier × minimum − stok sekarang
 *   inventory_lowstock_wa          (opsional)  — nomor WA penerima ringkasan, pisahkan koma / baris baru
 */
class LowStock
{
    public const CONN = 'mysql';
    public const STATUSES = ['draft', 'ordered', 'received', 'cancelled'];
    public const STAFF_NOTIF_TYPE = 'inventory_low_stock';
    public const PERMISSIONS = ['inventory.low-stock', 'inventory.index'];

    public static function enabled(): bool
    {
        return (string) setting('inventory_lowstock_enabled', '1') !== '0';
    }

    public static function multiplier(): float
    {
        $m = (float) setting('inventory_reorder_multiplier', '2');
        return $m >= 1 ? $m : 2.0;
    }

    /** @return string[] */
    public static function waNumbers(): array
    {
        $raw = (string) setting('inventory_lowstock_wa', '');
        $out = [];
        foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $p) {
            $d = preg_replace('/\D+/', '', $p);
            if (strlen($d) >= 8) $out[$d] = $d;
        }
        return array_values($out);
    }

    public static function ready(): bool
    {
        try {
            return Schema::connection(self::CONN)->hasTable('purchase_drafts')
                && Schema::connection(self::CONN)->hasTable('purchase_draft_items')
                && Schema::connection(self::CONN)->hasTable('inventory_lowstock_alerts');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Saran jumlah pesan: multiplier × minimum − stok sekarang (minimal 1). */
    public static function suggestedQty(int $current, int $minimum): int
    {
        return max(1, (int) ceil(self::multiplier() * $minimum - $current));
    }

    /** Barang di bawah/sama dengan stok minimum. */
    public static function items(): Collection
    {
        return InventoryItem::on(self::CONN)
            ->whereNull('reseller_id')
            ->where('is_active', true)
            ->where('stock_minimum', '>', 0)
            ->whereColumn('stock_current', '<=', 'stock_minimum')
            ->with('category:id,name')
            ->orderByRaw('(stock_current - stock_minimum) asc')
            ->orderBy('name')
            ->get()
            ->each(fn (InventoryItem $i) => $i->setAttribute('suggested_qty', self::suggestedQty((int) $i->stock_current, (int) $i->stock_minimum)));
    }

    // ── Peringatan harian ─────────────────────────────────────────────────────

    /**
     * Cek stok menipis → catat per barang per hari (dedupe) → notifikasi staf + WA ringkasan
     * untuk barang yang BARU masuk daftar hari ini.
     *
     * @return array{low:int,new:int,users:int,wa:int}
     */
    public static function runAlerts(bool $dry = false): array
    {
        $res = ['low' => 0, 'new' => 0, 'users' => 0, 'wa' => 0];
        $items = self::items();
        $res['low'] = $items->count();
        if ($items->isEmpty() || !self::ready()) return $res;

        $today = now()->toDateString();
        $already = DB::connection(self::CONN)->table('inventory_lowstock_alerts')
            ->where('alert_date', $today)->whereIn('inventory_item_id', $items->pluck('id'))
            ->pluck('inventory_item_id')->map(fn ($v) => (int) $v)->all();
        $new = $items->reject(fn ($i) => in_array((int) $i->id, $already, true))->values();
        $res['new'] = $new->count();
        if ($new->isEmpty() || $dry) return $res;

        $now = now();
        foreach ($new as $i) {
            DB::connection(self::CONN)->table('inventory_lowstock_alerts')->insertOrIgnore([
                'inventory_item_id' => $i->id,
                'alert_date'        => $today,
                'stock_current'     => (int) $i->stock_current,
                'stock_minimum'     => (int) $i->stock_minimum,
                'created_at'        => $now,
            ]);
        }

        $lines = $new->take(10)->map(fn ($i) => "- {$i->name}: {$i->stock_current}/{$i->stock_minimum} {$i->unit}")->all();
        if ($new->count() > 10) $lines[] = '- dan ' . ($new->count() - 10) . ' barang lainnya';
        $title = 'Stok menipis: ' . $new->count() . ' barang';
        $body = implode("\n", $lines);
        $url = Route::has('inventory.low-stock') ? route('inventory.low-stock') : null;

        foreach (self::staffIds() as $uid) {
            try {
                $n = new StaffNotification();
                $n->setConnection(self::CONN);
                $n->forceFill(['user_id' => $uid, 'type' => self::STAFF_NOTIF_TYPE, 'title' => $title, 'body' => mb_substr($body, 0, 500), 'url' => $url])->save();
                $res['users']++;
            } catch (\Throwable $e) {
                Log::info('[LowStock] notifikasi staf gagal: ' . $e->getMessage());
            }
        }

        if (setting('whatsapp_enabled') && ($numbers = self::waNumbers())) {
            $msg = "*Peringatan Stok Menipis* ({$now->format('d/m/Y')})\n" . $body
                . ($url ? "\n\nBuat draft pembelian: {$url}" : '');
            foreach ($numbers as $phone) {
                try {
                    if (app(\App\Services\WhatsappService::class)->send($phone, $msg, null, self::STAFF_NOTIF_TYPE)) $res['wa']++;
                } catch (\Throwable $e) {
                    Log::info('[LowStock] WA gagal: ' . $e->getMessage());
                }
            }
        }
        return $res;
    }

    /** User aktif ber-izin Stok Menipis / Stok Barang, atau ber-role Gudang. */
    public static function staffIds(): array
    {
        $ids = [];
        foreach (self::PERMISSIONS as $perm) {
            try {
                $ids = array_merge($ids, User::permission($perm)->where('is_active', true)->pluck('id')->all());
            } catch (\Throwable) {
                // permission belum ada
            }
        }
        try {
            $ids = array_merge($ids, User::roleInsensitive('gudang')->where('is_active', true)->pluck('id')->all());
        } catch (\Throwable) {
        }
        return array_values(array_unique(array_map('intval', $ids)));
    }

    // ── Draft pembelian ───────────────────────────────────────────────────────

    public static function generateNumber(): string
    {
        $prefix = 'PO-' . now()->format('Ymd') . '-';
        $last = DB::connection(self::CONN)->table('purchase_drafts')
            ->where('number', 'like', $prefix . '%')->orderByDesc('number')->value('number');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;
        return $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Buat draft dari pilihan barang. $qty = [item_id => jumlah] (kosong/<=0 → saran otomatis).
     * Return id draft, atau null bila tidak ada barang valid.
     */
    public static function createDraft(array $itemIds, array $qty = [], ?int $userId = null, ?string $supplier = null, ?string $notes = null): ?int
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds))));
        if (!$itemIds) return null;
        $items = InventoryItem::on(self::CONN)->whereNull('reseller_id')->whereIn('id', $itemIds)->orderBy('name')->get();
        if ($items->isEmpty()) return null;

        return DB::connection(self::CONN)->transaction(function () use ($items, $qty, $userId, $supplier, $notes) {
            $now = now();
            $id = DB::connection(self::CONN)->table('purchase_drafts')->insertGetId([
                'number'        => self::generateNumber(),
                'status'        => 'draft',
                'supplier_name' => $supplier !== null && trim($supplier) !== '' ? mb_substr(trim($supplier), 0, 255) : null,
                'notes'         => $notes !== null && trim($notes) !== '' ? $notes : null,
                'created_by'    => $userId,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            foreach ($items as $i) {
                $q = (int) ($qty[$i->id] ?? 0);
                if ($q <= 0) $q = self::suggestedQty((int) $i->stock_current, (int) $i->stock_minimum);
                DB::connection(self::CONN)->table('purchase_draft_items')->insert([
                    'purchase_draft_id' => $id,
                    'inventory_item_id' => $i->id,
                    'item_code'         => $i->code,
                    'item_name'         => $i->name,
                    'unit'              => $i->unit,
                    'stock_current'     => (int) $i->stock_current,
                    'stock_minimum'     => (int) $i->stock_minimum,
                    'qty'               => $q,
                    'unit_price'        => (float) ($i->cost_price ?? 0),
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);
            }
            return $id;
        });
    }

    public static function draft(int $id): ?object
    {
        return DB::connection(self::CONN)->table('purchase_drafts')->where('id', $id)->first();
    }

    public static function draftItems(int $id): Collection
    {
        return DB::connection(self::CONN)->table('purchase_draft_items')->where('purchase_draft_id', $id)->orderBy('id')->get();
    }

    /** Ubah status ke ordered / cancelled (received lewat receive()). */
    public static function setStatus(int $id, string $status): bool
    {
        $d = self::draft($id);
        if (!$d || !in_array($status, ['ordered', 'cancelled'], true)) return false;
        if (in_array($d->status, ['received', 'cancelled'], true)) return false;
        $col = $status === 'ordered' ? 'ordered_at' : 'cancelled_at';
        return (bool) DB::connection(self::CONN)->table('purchase_drafts')->where('id', $id)
            ->update(['status' => $status, $col => now(), 'updated_at' => now()]);
    }

    /**
     * Tandai diterima. Stok ditambah otomatis (transaksi 'in', sama seperti Barang Masuk) HANYA untuk
     * barang tanpa kewajiban SN (InventoryItem::stockAdjustmentSnError('in', qty, []) === null).
     * Barang ber-SN (mis. ONT) hanya dicatat → input lewat form Barang Masuk di detail barang.
     *
     * @param array $received [draft_item_id => qty diterima] (kosong → qty draft)
     * @return array{added:int,manual:int}|null null bila draft tidak bisa diterima
     */
    public static function receive(int $id, array $received = [], ?int $userId = null): ?array
    {
        $d = self::draft($id);
        if (!$d || in_array($d->status, ['received', 'cancelled'], true)) return null;

        $res = ['added' => 0, 'manual' => 0];
        foreach (self::draftItems($id) as $row) {
            $q = array_key_exists($row->id, $received) ? max(0, (int) $received[$row->id]) : (int) $row->qty;
            $update = ['received_qty' => $q, 'updated_at' => now()];
            $item = $row->inventory_item_id ? InventoryItem::on(self::CONN)->whereNull('reseller_id')->find($row->inventory_item_id) : null;

            if ($q > 0 && $item) {
                $err = null;
                try {
                    $err = $item->stockAdjustmentSnError('in', $q, []);
                } catch (\Throwable $e) {
                    $err = $e->getMessage();
                }
                if ($err === null) {
                    try {
                        DB::connection(self::CONN)->transaction(function () use ($item, $q, $row, $d, $userId) {
                            $locked = InventoryItem::on(self::CONN)->lockForUpdate()->find($item->id);
                            $before = (int) $locked->stock_current;
                            $after = $before + $q;
                            $locked->update(['stock_current' => $after]);
                            InventoryTransaction::create([
                                'reference_number'  => InventoryTransaction::generateRef(),
                                'inventory_item_id' => $locked->id,
                                'type'              => 'in',
                                'quantity'          => $q,
                                'stock_before'      => $before,
                                'stock_after'       => $after,
                                'unit_price'        => (float) $row->unit_price,
                                'reason'            => 'Pembelian',
                                'notes'             => 'Draft pembelian ' . $d->number,
                                'created_by'        => $userId,
                            ]);
                        });
                        $update['stock_added'] = true;
                        $update['receive_note'] = null;
                        $res['added']++;
                    } catch (\Throwable $e) {
                        $update['receive_note'] = mb_substr('Gagal menambah stok: ' . $e->getMessage(), 0, 255);
                        $res['manual']++;
                    }
                } else {
                    $update['receive_note'] = mb_substr('Input manual via Barang Masuk: ' . $err, 0, 255);
                    $res['manual']++;
                }
            } elseif ($q > 0) {
                $update['receive_note'] = 'Barang tidak ditemukan di gudang.';
                $res['manual']++;
            }
            DB::connection(self::CONN)->table('purchase_draft_items')->where('id', $row->id)->update($update);
        }

        DB::connection(self::CONN)->table('purchase_drafts')->where('id', $id)->update([
            'status' => 'received', 'received_at' => now(), 'received_by' => $userId, 'updated_at' => now(),
        ]);
        return $res;
    }
}
