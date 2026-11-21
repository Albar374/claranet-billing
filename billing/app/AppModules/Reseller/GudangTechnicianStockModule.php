<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InventoryItem;
use App\Models\User;
use App\Models\UserItemHolding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Gudang → Stok Teknisi (ResellerGudangController::stokTeknisi). Barang reseller yang
 * dipegang teknisi reseller (qty > 0). Aksi global "Serahkan ke Teknisi" (teknisi.serahkan) dan aksi
 * baris "Tarik dari Teknisi" (teknisi.tarik) — validasi kepemilikan barang/teknisi tetap di web.
 */
class GudangTechnicianStockModule extends ResellerModule
{
    public function key(): string { return 'reseller-gudang-technician-stock'; }
    public function menuRoutes(): array { return ['reseller.gudang.stok-teknisi']; }
    public function title(): string { return 'Stok Teknisi'; }
    public function icon(): string { return 'fa-screwdriver-wrench'; }

    public function query(User $user, Request $request): Builder
    {
        $itemIds = InventoryItem::where('reseller_id', $this->rid($user))->select('id');
        $q = UserItemHolding::with(['item.category', 'user'])
            ->whereIn('inventory_item_id', $itemIds)
            ->whereIn('user_id', $this->teknisiIds($user))
            ->where('qty', '>', 0);
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->whereHas('item', fn ($i) => $i->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"))
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%")));
        }
        return $q->orderBy('user_id')->orderBy('inventory_item_id');
    }

    public function searchable(): array { return ['user_id']; }

    public function filters(): array
    {
        return [Field::make('user_id', 'Teknisi')->type('select')->options($this->teknisiOptions(false))];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->item?->name ?? '-',
            'subtitle' => collect([$m->user?->name, $m->item?->code, $m->item?->category?->name])->filter()->implode(' · '),
            'meta'     => (int) $m->qty . ' ' . ($m->item?->unit ?: 'pcs'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('teknisi', 'Teknisi')->value(fn ($m) => $m->user?->name),
            Field::make('item', 'Barang')->value(fn ($m) => $m->item?->name),
            Field::make('code', 'Kode')->value(fn ($m) => $m->item?->code),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->item?->category?->name),
            Field::make('qty', 'Jumlah Dipegang')->type('number'),
            Field::make('stock', 'Stok Gudang')->type('number')->value(fn ($m) => $m->item?->stock_current),
            Field::make('updated_at', 'Diperbarui')->type('datetime'),
        ];
    }

    private function itemOptions(): \Closure
    {
        return fn () => InventoryItem::where('reseller_id', $this->rid())->where('is_active', true)->orderBy('name')->get()
            ->mapWithKeys(fn ($i) => [$i->id => $i->name . ' (stok ' . (int) $i->stock_current . ')'])->all();
    }

    public function actions(): array
    {
        return [
            // Modal "Serahkan Barang" (stok-teknisi): inventory_item_id, user_id, quantity, sn, notes.
            Action::make('serahkan', 'Serahkan ke Teknisi')->route('reseller.gudang.teknisi.serahkan')->icon('fa-hand-holding')->global()
                ->params(fn () => [])
                ->fields([
                    Field::make('inventory_item_id', 'Barang')->type('select')->required()->options($this->itemOptions()),
                    Field::make('user_id', 'Teknisi')->type('select')->required()->options($this->teknisiOptions(false)),
                    Field::make('quantity', 'Jumlah')->type('number')->required()->min(1)->default(1),
                    Field::make('sn', 'Serial Number')->max(100),
                    Field::make('notes', 'Catatan')->max(255),
                ]),
            // Modal "Tarik" per baris: barang & teknisi dari baris.
            Action::make('tarik', 'Tarik dari Teknisi')->route('reseller.gudang.teknisi.tarik')->icon('fa-rotate-left')->tone('warning')
                ->params(fn () => [])
                ->fields([
                    Field::make('quantity', 'Jumlah')->type('number')->required()->min(1)->default(1),
                    Field::make('notes', 'Catatan')->max(255),
                ])
                ->input(fn ($m) => ['inventory_item_id' => $m->inventory_item_id, 'user_id' => $m->user_id]),
        ];
    }
}
