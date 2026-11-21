<?php

namespace App\AppModules\Reference;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\Regional;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Pengaturan → Zona (SettingController::zones dkk). Modul referensi: relasi regional,
 * filter regional/status, jumlah pelanggan, aksi aktif/nonaktif lewat bulk-action web.
 */
class ZoneModule extends AppModule
{
    public function key(): string { return 'zones'; }
    public function menuRoutes(): array { return ['settings.zones']; }
    public function title(): string { return 'Zona'; }
    public function icon(): string { return 'fa-map-marker-alt'; }

    /** Sama dengan SettingController::zones — zona ISP (tanpa reseller). */
    public function query(User $user, Request $request): Builder
    {
        return Zone::whereNull('reseller_id')->safeMode()->with('regional')->withCount('customers');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'customers_count' => 'Jumlah pelanggan', 'created_at' => 'Tanggal dibuat']; }
    public function searchable(): array { return ['name', 'description']; }

    private function regionalOptions(): \Closure
    {
        return fn () => Regional::active()->orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [
            Field::make('regional_id', 'Regional')->type('select')->options($this->regionalOptions()),
            Field::make('status', 'Status')->type('select')
                ->options(['active' => 'Aktif', 'inactive' => 'Nonaktif'])
                ->apply(fn ($q, $v) => $q->where('is_active', $v === 'active')),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->regional?->name ?? 'Tanpa regional',
            'badge'    => $model->is_active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'neutral'],
            'meta'     => number_format((int) $model->customers_count, 0, ',', '.') . ' pelanggan',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Zona'),
            Field::make('regional', 'Regional')->value(fn ($m) => $m->regional?->name),
            Field::make('customers_count', 'Pelanggan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Zona'),
            Field::make('regional', 'Regional')->type('select')->value(fn ($m) => $m->regional_id)
                ->display(fn ($v, $m) => $m?->regional?->name ?? '-'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('customers_count', 'Jumlah Pelanggan')->type('number'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
            Field::make('updated_at', 'Diperbarui')->type('datetime'),
        ];
    }

    /**
     * Input sama dengan form web (zones-create / modal edit): name, regional_id, description, is_active.
     * Key `regional` dipetakan ke input `regional_id` (error 422 dikembalikan dengan key `regional`).
     * storeZone selalu membuat zona aktif, jadi is_active hanya di form edit.
     */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Zona')->required()->placeholder('cth: Zona Utara'),
            Field::make('regional', 'Regional')->type('select')->input('regional_id')
                ->options($this->regionalOptions())->value(fn ($m) => $m->regional_id)
                ->help('Opsional — wilayah paket untuk zona ini'),
            Field::make('description', 'Deskripsi')->type('textarea')->placeholder('Keterangan wilayah zona...'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true)->on('edit'),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'settings.zones.store',
            'update'  => 'settings.zones.update',
            'destroy' => 'settings.zones.delete',
            'edit'    => 'settings.zones.edit',
        ];
    }

    public function actions(): array
    {
        return [
            // Web memakai bulk-action (ids[] + action enable/disable) untuk ubah status.
            Action::make('toggle', 'Aktif/Nonaktif')->route('settings.zones.bulk-action')->icon('fa-power-off')
                ->labelUsing(fn ($m) => $m->is_active ? 'Nonaktifkan' : 'Aktifkan')
                ->params(fn () => [])
                ->input(fn ($m) => ['ids' => [$m->id], 'action' => $m->is_active ? 'disable' : 'enable'])
                ->confirm('Ubah status zona ini?'),
        ];
    }

    public function options(string $field, string $q): array
    {
        if (in_array($field, ['regional', 'regional_id'], true)) {
            return Regional::active()
                ->when($q !== '', fn ($w) => $w->where('name', 'like', '%' . $q . '%'))
                ->orderBy('name')->limit(50)->get(['id', 'name'])
                ->map(fn ($r) => ['value' => $r->id, 'label' => $r->name])->all();
        }
        return [];
    }
}
