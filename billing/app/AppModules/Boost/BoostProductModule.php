<?php

namespace App\AppModules\Boost;

use App\AppModules\Field;
use App\Models\SpeedBoost;
use App\Models\User;
use App\Support\Features\BoostView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Speed Boost → tab "Produk": katalog paket boost (speed_boosts). Ubah produk lewat web admin. */
class BoostProductModule extends BoostBase
{
    public function key(): string { return 'speed-boost-produk'; }
    public function title(): string { return 'Produk Speed Boost'; }
    public function tabLabel(): ?string { return 'Produk'; }

    /** Katalog per perusahaan (konteks aktif), tidak digabung. */
    public function companies(User $user): array { return []; }

    public function query(User $user, Request $request): Builder
    {
        return SpeedBoost::query();
    }

    public function defaultSort(): array { return ['sort_order', 'asc']; }
    public function sortable(): array { return ['sort_order' => 'Urutan', 'price' => 'Harga', 'name' => 'Nama']; }
    public function searchable(): array { return ['name']; }

    public function filters(): array
    {
        return [
            Field::make('is_active', 'Status')->type('select')->options(['1' => 'Aktif', '0' => 'Nonaktif'])
                ->apply(fn ($q, $v) => $q->where('is_active', (string) $v === '1')),
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => BoostView::speedLabel($m) . ' · ' . BoostView::durationLabel($m->duration_hours),
            'badge'    => $m->is_active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'neutral'],
            'meta'     => Field::formatMoney($m->price),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('speed', 'Kecepatan')->value(fn ($m) => BoostView::speedLabel($m)),
            Field::make('rate_limit_down', 'Download'),
            Field::make('rate_limit_up', 'Upload'),
            Field::make('mikrotik_profile', 'Profil MikroTik'),
            Field::make('duration', 'Durasi')->value(fn ($m) => BoostView::durationLabel($m->duration_hours)),
            Field::make('price', 'Harga')->type('money'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }
}
