<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\User;
use App\Models\UserItemHolding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Gudang → Stok Teknisi (holdings / teknisiItems / handOverToTeknisi): agregat per teknisi
 * (total qty & jenis barang gudang admin). Detail = barang yang dipegang. Aksi global
 * "Serahkan ke Teknisi" (gudang.holdings.handover).
 */
class GdHoldingsModule extends GudangBase
{
    public function key(): string { return 'gd-holdings'; }
    public function menuRoutes(): array { return ['gudang.holdings']; }
    public function title(): string { return 'Stok Teknisi'; }
    public function icon(): string { return 'fa-user-tag'; }

    public function query(User $user, Request $request): Builder
    {
        $q = User::roleInsensitive(User::TEKNISI_ROLE)
            ->whereNotIn('users.id', User::teknisiMitraUserIds()) // teknisi mitra = Gudang Mitra, bukan gudang ISP
            ->select('users.id', 'users.name', 'users.phone', 'users.email')
            ->leftJoin('user_item_holdings', 'users.id', '=', 'user_item_holdings.user_id')
            ->leftJoin('inventory_items', 'inventory_items.id', '=', 'user_item_holdings.inventory_item_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN inventory_items.reseller_id IS NULL THEN user_item_holdings.qty END), 0) as total_qty')
            ->selectRaw('COUNT(DISTINCT CASE WHEN user_item_holdings.qty > 0 AND inventory_items.reseller_id IS NULL THEN user_item_holdings.inventory_item_id END) as item_count')
            ->groupBy('users.id', 'users.name', 'users.phone', 'users.email');
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('users.name', 'like', "%{$s}%")->orWhere('users.phone', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function searchable(): array { return ['name', 'phone']; }
    public function defaultSort(): array { return ['name', 'asc']; }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->phone,
            'badge'    => ['label' => self::num($model->total_qty) . ' unit', 'tone' => (int) $model->total_qty > 0 ? 'info' : 'neutral'],
            'meta'     => (int) $model->item_count . ' jenis barang',
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Teknisi'),
            Field::make('phone', 'Telepon')->type('phone'),
            Field::make('email', 'Email')->type('email'),
            Field::make('total_qty', 'Total Barang')->type('number'),
            Field::make('item_count', 'Jenis Barang')->type('number'),
        ];
    }

    public function detail(Model $model): array
    {
        $holdings = UserItemHolding::with(['item.category:id,name'])->where('user_id', $model->id)
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))->where('qty', '>', 0)->orderByDesc('created_at')->get();
        return parent::detail($model) + ['sections' => [
            ['title' => 'Barang Dipegang', 'fields' => $holdings->map(fn ($h) => self::line(
                ($h->item?->name ?? '-') . ' (' . ($h->item?->code ?? '-') . ')', (int) $h->qty,
                self::num($h->qty) . ' ' . ($h->item?->unit ?? '') . ($h->item?->category ? ' · ' . $h->item->category->name : '')
            ))->values()->all()],
        ]];
    }

    public function actions(): array
    {
        return [
            Action::make('handover', 'Serahkan ke Teknisi')->route('gudang.holdings.handover')->icon('fa-hand-holding')->global()
                ->fields([
                    Field::make('user_id', 'Teknisi')->type('select')->required()->options(self::teknisiOptions()),
                    Field::make('inventory_item_id', 'Barang')->type('select')->remote()->required(),
                    Field::make('qty', 'Jumlah')->type('number')->required()->min(1)->default(1),
                    Field::make('sn', 'Serial Number')->type('textarea')->max(2000)->help('Wajib untuk ONT, sejumlah qty, pisahkan koma'),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500),
                ]),
        ];
    }

    public function options(string $field, string $q): array
    {
        return $field === 'inventory_item_id' ? self::itemOptions($q, true) : [];
    }
}
