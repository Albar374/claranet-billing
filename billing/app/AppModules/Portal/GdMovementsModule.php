<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\InventoryTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Gudang → Riwayat Perpindahan (movements): semua transaksi barang gudang admin, filter jenis & tanggal. Hanya baca. */
class GdMovementsModule extends GudangBase
{
    public function key(): string { return 'gd-movements'; }
    public function menuRoutes(): array { return ['gudang.movements']; }
    public function title(): string { return 'Riwayat Perpindahan'; }
    public function icon(): string { return 'fa-arrow-right-arrow-left'; }

    public function query(User $user, Request $request): Builder
    {
        $q = InventoryTransaction::with(['item:id,code,name,inventory_category_id', 'item.category:id,name', 'creator:id,name', 'relatedCustomer:id,name'])
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'));
        self::trxSearch($q, $this->takeSearch($request));
        return $q;
    }

    public function searchable(): array { return ['reference_number', 'sn']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        return [
            Field::make('type', 'Jenis')->type('select')->options(self::TRX_TYPES),
            Field::make('date_from', 'Dari Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('inventory_transactions.created_at', '>=', $v)),
            Field::make('date_to', 'Sampai Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('inventory_transactions.created_at', '<=', $v)),
        ];
    }

    public function row(Model $model): array { return $this->trxRow($model); }
    public function detailFields(): array { return $this->trxDetailFields(); }
}
