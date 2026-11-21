<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\StockOpname;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Gudang → Stok Opname (opname / opnameStore / opnameHistory / opnameShow): daftar sesi opname,
 * detail hasil per barang. Tambah = satu sesi opname untuk satu barang di aplikasi
 * (web: physical[itemId] + sn[itemId] untuk banyak barang sekaligus).
 */
class GdOpnameModule extends GudangBase
{
    public function key(): string { return 'gd-opname'; }
    public function menuRoutes(): array { return ['gudang.opname']; }
    public function title(): string { return 'Stok Opname'; }
    public function icon(): string { return 'fa-clipboard-check'; }

    public function query(User $user, Request $request): Builder
    {
        return StockOpname::with('creator:id,name')->withCount('items');
    }

    public function searchable(): array { return ['code', 'location']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->code,
            'subtitle' => collect([$model->location ?: 'Semua lokasi', $model->creator?->name])->filter()->implode(' · '),
            'badge'    => $model->adjusted_items > 0 ? ['label' => $model->adjusted_items . ' disesuaikan', 'tone' => 'warning'] : ['label' => 'Sesuai', 'tone' => 'success'],
            'meta'     => $model->total_items . ' barang · ' . Field::formatDate($model->created_at),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('code', 'Kode Opname'),
            Field::make('location', 'Lokasi'),
            Field::make('note', 'Catatan')->type('textarea'),
            Field::make('total_items', 'Total Barang')->type('number'),
            Field::make('adjusted_items', 'Barang Disesuaikan')->type('number'),
            Field::make('creator_name', 'Oleh')->value(fn ($m) => $m->creator?->name),
            Field::make('created_at', 'Tanggal')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        $model->loadMissing('items.item:id,code,name,unit,location');
        return parent::detail($model) + ['sections' => [
            ['title' => 'Hasil per Barang', 'fields' => $model->items->map(fn ($i) => self::line(
                ($i->item?->name ?? '-') . ' (' . ($i->item?->code ?? '-') . ')', (int) $i->difference,
                'Sistem ' . $i->system_stock . ' · Fisik ' . $i->physical_stock . ' · Selisih ' . ($i->difference > 0 ? '+' : '') . $i->difference
                    . ($i->physical_sn ? ' · SN ' . $i->physical_sn : '')
            ))->values()->all()],
        ]];
    }

    public function formFields(): array
    {
        return [
            Field::make('item_id', 'Barang')->type('select')->remote()->required()->on('create'),
            Field::make('physical', 'Stok Fisik')->type('number')->required()->min(0)->on('create')->help('Barang ONT: dihitung dari SN yang ada'),
            Field::make('sn', 'SN Fisik (ONT)')->type('textarea')->max(4000)->on('create')->help('Pisahkan dengan koma — SN yang benar-benar ada'),
            Field::make('location', 'Lokasi')->max(100)->on('create'),
            Field::make('note', 'Catatan')->type('textarea')->max(500)->on('create'),
        ];
    }

    /** Web: physical[itemId] + sn[itemId] + location + note. */
    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        $id = (string) ($data['item_id'] ?? '');
        return [
            'physical' => $id !== '' ? [$id => $data['physical'] ?? null] : [],
            'sn'       => $id !== '' && !empty($data['sn']) ? [$id => $data['sn']] : [],
            'location' => $data['location'] ?? null,
            'note'     => $data['note'] ?? null,
        ];
    }

    public function routes(): array
    {
        return ['store' => 'gudang.opname.store', 'show' => 'gudang.opname.show'];
    }

    public function options(string $field, string $q): array
    {
        return $field === 'item_id' ? self::itemOptions($q) : [];
    }
}
