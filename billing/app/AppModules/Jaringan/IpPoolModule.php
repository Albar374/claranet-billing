<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\IpPool;
use App\Models\MikrotikDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Mikrotik → IP Pool (IpPoolController). Tambah/ubah/hapus di web langsung sinkron ke MikroTik
 * tujuan (+ address-list). Pool sistem ISOLIR tidak bisa dihapus.
 */
class IpPoolModule extends JaringanModule
{
    public function key(): string { return 'mikrotik-pools'; }
    public function menuRoutes(): array { return ['ip-pools.index']; }
    public function title(): string { return 'IP Pool'; }
    public function icon(): string { return 'fa-network-wired'; }

    /** Sama dengan IpPoolController::index — pool admin (reseller_id NULL), urut nama. */
    public function query(User $user, Request $request): Builder
    {
        return IpPool::whereNull('reseller_id');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'created_at' => 'Tanggal dibuat']; }
    public function searchable(): array { return ['name', 'ranges', 'comment']; }

    private function mikrotikOptions(): \Closure
    {
        return fn () => MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->pluck('name', 'id')->all();
    }

    private static function targetLabel(Model $m): string
    {
        if (strcasecmp((string) $m->name, 'ISOLIR') === 0 || empty($m->mikrotik_ids)) return 'Semua MikroTik';
        $names = MikrotikDevice::whereIn('id', (array) $m->mikrotik_ids)->orderBy('name')->pluck('name')->all();
        return $names ? implode(', ', $names) : 'Semua MikroTik';
    }

    public function row(Model $model): array
    {
        $isolir = strcasecmp((string) $model->name, 'ISOLIR') === 0;
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->ranges,
            'badge'    => $isolir ? ['label' => 'Sistem', 'tone' => 'warning'] : null,
            'meta'     => $model->comment ?: null,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Pool'),
            Field::make('ranges', 'Ranges'),
            Field::make('comment', 'Komentar'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Pool'),
            Field::make('ranges', 'Ranges'),
            Field::make('comment', 'Komentar'),
            Field::make('targets', 'Sinkron ke')->value(fn ($m) => self::targetLabel($m)),
            Field::make('created_at', 'Dibuat')->type('datetime'),
            Field::make('updated_at', 'Diperbarui')->type('datetime'),
        ];
    }

    /** Input sama dengan modal IP Pool web (name, ranges, comment, mikrotik_ids[]). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Pool')->required()->max(100)->placeholder('pool-10mbps'),
            Field::make('ranges', 'Ranges')->required()->max(255)->placeholder('10.10.0.2-10.10.0.254'),
            Field::make('comment', 'Keterangan')->max(255),
            Field::make('mikrotik_ids', 'Sinkron ke MikroTik')->type('multiselect')->options($this->mikrotikOptions())
                ->value(fn ($m) => array_map('intval', (array) ($m->mikrotik_ids ?? [])))
                ->help('Kosongkan = semua MikroTik aktif'),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'ip-pools.store',
            'update'  => 'ip-pools.update',
            'destroy' => 'ip-pools.destroy',
        ];
    }

    public function allows(string $ability, Model $model): bool
    {
        return !($ability === 'delete' && strcasecmp((string) $model->name, 'ISOLIR') === 0);
    }

    public function actions(): array
    {
        return [
            Action::make('sync-all', 'Sinkron Semua ke MikroTik')->route('ip-pools.sync-all')->icon('fa-rotate')->global()
                ->tone('warning')->confirm('Tulis ulang SEMUA IP Pool ke SEMUA Mikrotik aktif?'),
        ];
    }
}
