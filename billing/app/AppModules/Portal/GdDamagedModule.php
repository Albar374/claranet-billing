<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\Models\InventoryTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Gudang → Barang Rusak (damaged): transaksi `damaged` disetujui, belum diproses (returned_at NULL).
 * Aksi: kembalikan ke stok / pindah ke perlu dicek. Subkelas GdChecksModule untuk `check`.
 */
class GdDamagedModule extends GudangBase
{
    public function key(): string { return 'gd-damaged'; }
    public function menuRoutes(): array { return ['gudang.damaged']; }
    public function title(): string { return 'Barang Rusak'; }
    public function icon(): string { return 'fa-triangle-exclamation'; }
    protected function trxType(): string { return 'damaged'; }

    public function query(User $user, Request $request): Builder
    {
        $q = InventoryTransaction::with(['item.category', 'relatedCustomer', 'creator'])
            ->where('inventory_transactions.type', $this->trxType())
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))
            ->whereNotNull('approved_at')->whereNull('rejected_at')->whereNull('returned_at');
        self::trxSearch($q, $this->takeSearch($request), false);
        return $q;
    }

    public function searchable(): array { return ['reference_number']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function row(Model $model): array { return $this->trxRow($model); }
    public function detailFields(): array { return $this->trxDetailFields(); }

    public function actions(): array
    {
        $out = [Action::make('return', 'Kembalikan ke Stok')->route('gudang.transactions.return')->icon('fa-rotate-left')->tone('success')
            ->confirm('Kembalikan barang ini ke stok gudang?')];
        $out[] = $this->trxType() === 'damaged'
            ? Action::make('check', 'Pindah ke Perlu Dicek')->route('gudang.transactions.check')->icon('fa-magnifying-glass')->tone('warning')
                ->confirm('Pindahkan barang ini ke daftar perlu dicek?')
            : Action::make('damaged', 'Tandai Rusak')->route('gudang.transactions.damaged')->icon('fa-triangle-exclamation')->tone('danger')
                ->confirm('Tandai barang ini rusak?');
        return $out;
    }
}
