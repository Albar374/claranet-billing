<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Inventaris → Penyerahan (InventoryController::technicianHandover): riwayat serah terima
 * barang gudang ke teknisi + form penyerahan (inventory.teknisi-handover.store).
 */
class InventoryHandoverModule extends InventoryTransactionBase
{
    public function key(): string { return 'inventory-handovers'; }
    public function menuRoutes(): array { return ['inventory.teknisi-handover']; }
    public function title(): string { return 'Penyerahan Barang'; }
    public function icon(): string { return 'fa-truck-ramp-box'; }

    public function query(User $user, Request $request): Builder
    {
        return InventoryTransaction::with(['item:id,code,name', 'creator:id,name'])
            ->where('type', 'out')
            ->where('related_type', User::class)
            ->where('reason', 'Diserahkan ke teknisi');
    }

    public function searchable(): array { return ['item.name', 'item.code', 'sn']; }

    private static function teknisiOptions(): \Closure
    {
        // Gudang ISP: teknisi mitra (reseller_teknisi) tidak ikut — stok mereka dari Gudang Mitra.
        return fn () => User::roleInsensitive(User::TEKNISI_ROLE)->whereNotIn('users.id', User::teknisiMitraUserIds())
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [
            Field::make('teknisi', 'Teknisi')->type('select')->options(self::teknisiOptions())
                ->apply(fn ($q, $v) => $q->where('related_id', $v)),
        ];
    }

    private static function teknisiName(Model $m): ?string
    {
        return User::whereKey($m->related_id)->value('name');
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->item?->name ?? '—',
            'subtitle' => 'Ke ' . (self::teknisiName($model) ?? '—') . ' · ' . $model->reference_number,
            'badge'    => ['label' => 'Qty ' . $model->quantity, 'tone' => 'info'],
            'meta'     => ($model->sn ? 'SN ' . $model->sn . ' · ' : '') . 'oleh ' . ($model->creator?->name ?? '—') . ' · ' . Field::formatDate($model->created_at),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('created_at', 'Tanggal')->type('datetime'),
            Field::make('reference_number', 'Ref'),
            Field::make('item', 'Barang')->value(fn ($m) => $m->item ? $m->item->name . ' (' . $m->item->code . ')' : null),
            Field::make('teknisi', 'Teknisi')->value(fn ($m) => self::teknisiName($m)),
            Field::make('quantity', 'Qty')->type('number'),
            Field::make('sn', 'Serial Number'),
            Field::make('creator', 'Oleh')->value(fn ($m) => $m->creator?->name),
            Field::make('notes', 'Catatan')->type('textarea'),
        ];
    }

    /** Nama input = form penyerahan di inventory/teknisi-handover.blade.php. */
    public function formFields(): array
    {
        return [
            Field::make('user_id', 'Teknisi')->type('select')->required()->options(self::teknisiOptions()),
            Field::make('inventory_item_id', 'Barang Gudang')->type('select')->required()->remote()
                ->help('Hanya barang aktif dengan stok > 0'),
            Field::make('qty', 'Jumlah')->type('number')->required()->min(1)->default(1),
            Field::make('sn', 'Serial Number')->type('textarea')->max(2000)
                ->help('Pisahkan dengan koma — barang ONT wajib SN sebanyak jumlah'),
            Field::make('notes', 'Catatan')->max(500),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'inventory.teknisi-handover.store'];
    }

    public function options(string $field, string $q): array
    {
        if ($field !== 'inventory_item_id') return [];
        $query = InventoryItem::where('is_active', true)->whereNull('reseller_id')->where('stock_current', '>', 0);
        return self::searchOptions($query, $q, 'name', 50,
            fn ($i) => $i->name . ' (' . $i->code . ') · stok ' . $i->stock_current . ' ' . $i->unit, ['code']);
    }
}
