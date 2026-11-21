<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Gudang → Riwayat (ResellerGudangController::riwayat). Mutasi stok barang milik
 * reseller (read-only), cari nama/kode barang, filter tipe.
 */
class GudangHistoryModule extends ResellerModule
{
    public const TYPES = ['in' => 'Masuk', 'out' => 'Keluar', 'adjustment' => 'Penyesuaian', 'damaged' => 'Rusak'];
    public const TONES = ['in' => 'success', 'out' => 'warning', 'adjustment' => 'info', 'damaged' => 'danger'];

    public function key(): string { return 'reseller-gudang-history'; }
    public function menuRoutes(): array { return ['reseller.gudang.riwayat']; }
    public function title(): string { return 'Riwayat Gudang'; }
    public function icon(): string { return 'fa-clock-rotate-left'; }

    public function query(User $user, Request $request): Builder
    {
        $itemIds = InventoryItem::where('reseller_id', $this->rid($user))->select('id');
        $q = InventoryTransaction::with(['item', 'creator'])->whereIn('inventory_item_id', $itemIds);
        if (($s = $this->takeSearch($request)) !== '') {
            $q->whereHas('item', fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
        }
        return $q->latest();
    }

    public function searchable(): array { return ['reference_number']; }
    public function filters(): array { return [Field::make('type', 'Tipe')->type('select')->options(self::TYPES)]; }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->item?->name ?? '-',
            'subtitle' => collect([$m->reference_number, $m->reason])->filter()->implode(' · '),
            'badge'    => ['label' => self::TYPES[$m->type] ?? $m->type, 'tone' => self::TONES[$m->type] ?? 'neutral'],
            'meta'     => 'Qty ' . (int) $m->quantity . ' (' . (int) $m->stock_before . '→' . (int) $m->stock_after . ') · ' . Field::formatDate($m->created_at),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('reference_number', 'No. Ref'),
            Field::make('item', 'Barang')->value(fn ($m) => $m->item ? $m->item->name . ' (' . $m->item->code . ')' : null),
            Field::make('type', 'Tipe')->type('select')->options(self::TYPES)->badge(self::TONES),
            Field::make('quantity', 'Qty')->type('number'),
            Field::make('stock_before', 'Stok Sebelum')->type('number'),
            Field::make('stock_after', 'Stok Sesudah')->type('number'),
            Field::make('reason', 'Keterangan'),
            Field::make('sn', 'Serial Number'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('creator', 'Oleh')->value(fn ($m) => $m->creator?->name),
            Field::make('created_at', 'Tanggal')->type('datetime'),
        ];
    }
}
