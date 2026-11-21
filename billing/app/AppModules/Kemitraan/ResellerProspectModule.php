<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\AppModules\Pelanggan\ProspectModule;
use App\Models\Addon;
use App\Models\Package;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Calon Pelanggan (prospects.index?from=kemitraan): prospek RESELLER status 'pending'.
 * Tambah lewat prospects.store-reseller (form prospects/create-reseller), ubah/hapus & aksi
 * approve/pending/tiket survei sama dengan Calon Pelanggan ISP.
 */
class ResellerProspectModule extends ProspectModule
{
    public function key(): string { return 'kemitraan-prospects'; }
    public function menuRoutes(): array { return ['prospects.index@kemitraan']; }
    public function permission(): string { return 'prospects.index'; }
    public function title(): string { return 'Calon Pelanggan Reseller'; }
    public function icon(): string { return 'fa-user-plus'; }

    /** ProspectCustomerController::index dengan from=kemitraan → reseller_id NOT NULL. */
    public function query(User $user, Request $request): Builder
    {
        $q = self::baseQuery('pending')->with('reseller');
        $this->scopeKemitraan($q, $request);
        $this->applySearch($q, $this->takeSearch($request));

        return $q;
    }

    /**
     * Konteks from=kemitraan (selalu, modul ini khusus varian Kemitraan): filter reseller web
     * angka = reseller tsb; tanpa filter = semua prospek reseller.
     */
    protected function scopeKemitraan(Builder $q, Request $request): void
    {
        $rid = $this->filterValue($request, 'reseller_id');
        $rid && is_numeric($rid) ? $q->where('reseller_id', (int) $rid) : $q->whereNotNull('reseller_id');
    }

    public function filters(): array
    {
        return [
            // Dibaca di query() (scope dasar web).
            Field::make('reseller_id', 'Reseller')->type('select')
                ->options(fn () => Reseller::safeMode()->orderBy('name')->pluck('name', 'id')->all())->apply(fn () => null),
            Field::make('zone_id', 'Zona')->type('select')
                ->options(fn () => Zone::whereNotNull('reseller_id')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    public function row(Model $model): array
    {
        $row = parent::row($model);
        $row['meta'] = collect([$model->reseller?->name, $model->zone?->name])->filter()->implode(' · ') ?: null;
        return $row;
    }

    public function detailFields(): array
    {
        $f = array_values(array_filter(parent::detailFields(), fn (Field $f) => $f->key() !== 'regional'));
        array_splice($f, 1, 0, [Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name)]);
        return $f;
    }

    /** Form prospects/create-reseller (tambah) & prospects/edit (ubah). Regional tidak dipakai reseller. */
    public function formFields(): array
    {
        $replace = [
            'zone_id' => Field::make('zone_id', 'Zona')->type('select')->required()
                ->options(fn () => Zone::with('reseller:id,name')->whereNotNull('reseller_id')->orderBy('name')->get()
                    ->mapWithKeys(fn ($z) => [$z->id => $z->name . ' · ' . ($z->reseller?->name ?? '-')])->all())
                ->help('Zona milik reseller terpilih'),
            'package_id' => Field::make('package_id', 'Paket Internet')->type('select')->required()
                ->options(fn () => Package::with('reseller:id,name')->where('is_active', true)->where('is_hidden', false)
                    ->where(fn ($q) => $q->whereNotNull('reseller_id')->orWhere(fn ($w) => $w->whereNull('reseller_id')->where('is_official', true)))
                    ->orderBy('price')->get()
                    ->mapWithKeys(fn ($p) => [$p->id => $p->name . ' · ' . Field::formatMoney($p->price) . ' · ' . ($p->reseller?->name ?? 'Official')])->all())
                ->help('Paket official atau milik reseller terpilih'),
            'addon_ids' => Field::make('addon_ids', 'Addon')->type('multiselect')
                ->options(fn () => Addon::active()->whereNotNull('reseller_id')->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())
                ->value(fn ($m) => array_values(array_map('intval', $m->addon_ids ?: []))),
            // Lokasi opsional di form reseller.
            'latitude' => Field::make('latitude', 'Latitude')->type('number')->min(-90)->max(90),
            'longitude' => Field::make('longitude', 'Longitude')->type('number')->min(-180)->max(180),
        ];
        $out = [
            Field::make('reseller_id', 'Reseller')->type('select')->required()->on('create')
                ->options(fn () => Reseller::safeMode()->orderBy('name')->pluck('name', 'id')->all()),
        ];
        foreach ($this->prospectFormFields(true) as $f) {
            if ($f->key() === 'regional_id') continue;
            $out[] = $replace[$f->key()] ?? $f;
        }
        return $out;
    }

    public function routes(): array
    {
        return ['store' => 'prospects.store-reseller', 'update' => 'prospects.update', 'destroy' => 'prospects.destroy', 'show' => 'prospects.show'];
    }
}
