<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\User;
use App\Models\UserItemHolding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Gudang → Laporan → Barang di Teknisi (reportTeknisi): holding > 0 per teknisi & barang, urut nama teknisi. Hanya baca. */
class GdReportTeknisiModule extends GudangBase
{
    public function key(): string { return 'gd-report-teknisi'; }
    public function menuRoutes(): array { return ['gudang.reports.teknisi']; }
    public function title(): string { return 'Barang di Teknisi'; }
    public function icon(): string { return 'fa-user-gear'; }

    public function query(User $user, Request $request): Builder
    {
        $q = UserItemHolding::with(['user:id,name,phone', 'item:id,code,name,unit,inventory_category_id', 'item.category:id,name'])
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))
            ->where('user_item_holdings.qty', '>', 0)
            ->join('users', 'users.id', '=', 'user_item_holdings.user_id')
            ->select('user_item_holdings.*')
            ->orderBy('users.name');
        if (($s = $this->takeSearch($request)) !== '') {
            $q->whereHas('item', fn ($i) => $i->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function searchable(): array { return ['item.name', 'item.code']; }
    /** Urutan query (nama teknisi). */
    public function defaultSort(): array { return []; }
    public function sortable(): array { return []; }

    public function filters(): array
    {
        return [Field::make('user_id', 'Teknisi')->type('select')->options(self::teknisiOptions())
            ->apply(fn ($q, $v) => $q->where('user_item_holdings.user_id', $v))];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => ($model->item?->name ?? '-') . ' × ' . $model->qty,
            'subtitle' => $model->user?->name,
            'badge'    => ['label' => self::num($model->qty) . ' ' . ($model->item?->unit ?? ''), 'tone' => 'info'],
            'meta'     => collect([$model->item?->code, $model->item?->category?->name])->filter()->implode(' · ') ?: null,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('teknisi', 'Teknisi')->value(fn ($m) => $m->user?->name),
            Field::make('phone', 'Telepon')->type('phone')->value(fn ($m) => $m->user?->phone),
            Field::make('item_name', 'Barang')->value(fn ($m) => $m->item?->name),
            Field::make('item_code', 'Kode')->value(fn ($m) => $m->item?->code),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->item?->category?->name),
            Field::make('qty', 'Jumlah')->type('number'),
            Field::make('sns', 'SN Dipegang')->type('textarea')->value(fn ($m) => strtoupper($m->item?->category?->name ?? '') === 'ONT'
                ? (implode(', ', $m->item->technicianHeldSns((int) $m->user_id)) ?: null) : null),
        ];
    }
}
