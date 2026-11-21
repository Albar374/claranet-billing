<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InventoryCategory;
use App\Models\InventoryTransaction;
use App\Models\User;
use App\Models\UserItemHolding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Teknisi → Stok Saya (myItems + my-item-detail): barang yang dipegang teknisi.
 * Aksi per barang: serahkan ke gudang (rusak / perlu cek / kembalikan) & serahkan ke pelanggan.
 */
class TkMyItemsModule extends TeknisiBase
{
    public const TYPES = ['in' => 'Masuk', 'out' => 'Keluar', 'damaged' => 'Rusak', 'check' => 'Perlu Cek', 'adjustment' => 'Penyesuaian'];

    public function key(): string { return 'tk-my-items'; }
    public function menuRoutes(): array { return ['teknisi.my-items']; }
    public function title(): string { return 'Stok Saya'; }
    public function icon(): string { return 'fa-box'; }

    public function query(User $user, Request $request): Builder
    {
        $q = UserItemHolding::with('item.category')->where('user_item_holdings.user_id', $user->id);
        if (($s = $this->takeSearch($request)) !== '') {
            $q->whereHas('item', fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function searchable(): array { return ['item.name', 'item.code']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        return [
            Field::make('category', 'Kategori')->type('select')
                ->options(fn () => $this->categoryOptions('id'))
                ->apply(fn ($q, $v) => $q->whereHas('item', fn ($w) => $w->where('inventory_category_id', $v))),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->item?->name ?? '-',
            'subtitle' => collect([$model->item?->code, $model->item?->category?->name])->filter()->implode(' · ') ?: null,
            'badge'    => ['label' => self::num($model->qty) . ' ' . ($model->item?->unit ?? ''), 'tone' => $model->qty > 0 ? 'info' : 'neutral'],
            'meta'     => 'Diperbarui ' . Field::formatDate($model->updated_at),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('item_name', 'Barang')->value(fn ($m) => $m->item?->name),
            Field::make('item_code', 'Kode')->value(fn ($m) => $m->item?->code),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->item?->category?->name),
            Field::make('qty', 'Jumlah Dipegang')->type('number'),
            Field::make('unit', 'Satuan')->value(fn ($m) => $m->item?->unit),
            Field::make('sns', 'SN Dipegang')->type('textarea')->value(fn ($m) => self::isOnt($m) ? (implode(', ', $m->item->technicianHeldSns((int) $m->user_id)) ?: null) : null),
        ];
    }

    private static function isOnt(Model $m): bool
    {
        return strtoupper($m->item?->category?->name ?? '') === 'ONT';
    }

    public function detail(Model $model): array
    {
        $history = InventoryTransaction::where('inventory_item_id', $model->inventory_item_id)
            ->where('related_type', User::class)->where('related_id', $model->user_id)->latest()->limit(30)->get();
        return parent::detail($model) + ['sections' => [
            ['title' => 'Riwayat', 'fields' => $history->map(fn ($t) => self::line(
                (self::TYPES[$t->type] ?? $t->type) . ' × ' . $t->quantity . ' · ' . $t->reference_number,
                $t->sn,
                collect([$t->reason, $t->sn ? 'SN ' . $t->sn : null, $t->approved_at ? 'Disetujui' : ($t->rejected_at ? 'Ditolak' : (in_array($t->type, ['damaged', 'check', 'in'], true) ? 'Menunggu' : null)), Field::formatDate($t->created_at)])->filter()->implode(' · ')
            ))->values()->all()],
        ]];
    }

    public function actions(): array
    {
        return [
            Action::make('submit', 'Serahkan ke Gudang')->route('teknisi.my-items.submit')->icon('fa-truck-arrow-right')
                ->params(fn ($m) => [$m->inventory_item_id])
                ->visible(fn ($m) => $m && $m->qty > 0)
                ->fields([
                    Field::make('kind', 'Jenis')->type('select')->required()->default('return')
                        ->options(['return' => 'Kembalikan ke Gudang', 'damaged' => 'Rusak', 'check' => 'Perlu Dicek']),
                    Field::make('qty', 'Jumlah')->type('number')->required()->min(1)->default(1)->help('Barang ONT: dihitung dari jumlah SN'),
                    Field::make('sn', 'Serial Number')->max(2000)->help('Wajib untuk ONT, pisahkan koma'),
                    Field::make('location', 'Gudang Tujuan')->max(100)->showIf('kind', '=', 'return'),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500),
                ]),
            Action::make('transfer', 'Serahkan ke Pelanggan')->route('teknisi.transfer-customer.store')->icon('fa-user-check')
                ->params(fn ($m) => [$m->inventory_item_id])
                ->visible(fn ($m) => $m && $m->qty > 0)
                ->fields([
                    Field::make('customer_id', 'Pelanggan')->type('select')->remote()->required(),
                    Field::make('qty', 'Jumlah')->type('number')->required()->min(1)->default(1),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500),
                ]),
        ];
    }
}
