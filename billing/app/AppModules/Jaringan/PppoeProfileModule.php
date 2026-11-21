<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\IpPool;
use App\Models\MikrotikDevice;
use App\Models\PppoeProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Mikrotik → Profile PPPoE (PppoeProfileController). Tulis/aktif-nonaktif/hapus di web otomatis
 * sinkron ke MikroTik tujuan (mikrotik_ids, kosong = semua MikroTik admin aktif).
 * Profile sistem ISOLIR tidak bisa dihapus/dinonaktifkan (ditolak web).
 */
class PppoeProfileModule extends JaringanModule
{
    public function key(): string { return 'mikrotik-profiles'; }
    public function menuRoutes(): array { return ['pppoe-profiles.index']; }
    public function title(): string { return 'Profile PPPoE'; }
    public function icon(): string { return 'fa-sliders'; }

    /** Sama dengan PppoeProfileController::index — profile admin, urut kecepatan lalu nama. */
    public function query(User $user, Request $request): Builder
    {
        $speedExpr = "CASE
                WHEN rate_limit_up LIKE '%G' OR rate_limit_up LIKE '%g' THEN CAST(SUBSTRING(rate_limit_up, 1, CHAR_LENGTH(rate_limit_up)-1) AS UNSIGNED) * 1073741824
                WHEN rate_limit_up LIKE '%M' OR rate_limit_up LIKE '%m' THEN CAST(SUBSTRING(rate_limit_up, 1, CHAR_LENGTH(rate_limit_up)-1) AS UNSIGNED) * 1048576
                WHEN rate_limit_up LIKE '%k' OR rate_limit_up LIKE '%K' THEN CAST(SUBSTRING(rate_limit_up, 1, CHAR_LENGTH(rate_limit_up)-1) AS UNSIGNED) * 1024
                ELSE CAST(rate_limit_up AS UNSIGNED) END";

        return PppoeProfile::whereNull('reseller_id')->orderByRaw($speedExpr . ' ASC')->orderBy('name');
    }

    /** Urutan default = urutan web (kecepatan), jadi tanpa kolom sort default. */
    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['name' => 'Nama', 'created_at' => 'Tanggal dibuat']; }
    public function searchable(): array { return ['name', 'description', 'rate_limit_up', 'rate_limit_down']; }

    private function mikrotikOptions(): \Closure
    {
        return fn () => MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->pluck('name', 'id')->all();
    }

    private function poolOptions(): \Closure
    {
        return fn () => IpPool::whereNull('reseller_id')->orderBy('name')->pluck('name')->unique()->mapWithKeys(fn ($n) => [$n => $n])->all();
    }

    public function filters(): array
    {
        return [
            $this->statusFilter(),
            // Web: profile yang menarget MikroTik itu ATAU "Semua" (mikrotik_ids kosong).
            Field::make('mikrotik_id', 'MikroTik')->type('select')->options($this->mikrotikOptions())
                ->apply(fn ($q, $v) => $q->where(fn ($w) => $w->whereNull('mikrotik_ids')->orWhere('mikrotik_ids', '[]')
                    ->orWhere('mikrotik_ids', '')->orWhereRaw('JSON_CONTAINS(mikrotik_ids, ?)', [(string) (int) $v]))),
        ];
    }

    private static function targetLabel(Model $m): string
    {
        if (strcasecmp((string) $m->name, 'ISOLIR') === 0 || empty($m->mikrotik_ids)) return 'Semua MikroTik';
        $names = MikrotikDevice::whereIn('id', (array) $m->mikrotik_ids)->orderBy('name')->pluck('name')->all();
        return $names ? implode(', ', $names) : 'Semua MikroTik';
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => '↑' . $model->rate_limit_up . ' / ↓' . $model->rate_limit_down . ($model->remote_address ? ' · Pool ' . $model->remote_address : ''),
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => $model->description ?: null,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Profile'),
            Field::make('max_limit', 'Max Limit')->value(fn ($m) => $m->rate_limit_up . ' / ' . $m->rate_limit_down),
            Field::make('remote_address', 'Remote Pool'),
            Field::make('is_active', 'Status')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Profile'),
            Field::make('max_limit', 'Max Limit (Up / Down)')->value(fn ($m) => $m->rate_limit_up . ' / ' . $m->rate_limit_down),
            Field::make('burst_limit', 'Burst Limit')->value(fn ($m) => $m->burst_limit_up || $m->burst_limit_down ? ($m->burst_limit_up ?: '-') . ' / ' . ($m->burst_limit_down ?: '-') : null),
            Field::make('burst_threshold', 'Burst Threshold')->value(fn ($m) => $m->burst_threshold_up || $m->burst_threshold_down ? ($m->burst_threshold_up ?: '-') . ' / ' . ($m->burst_threshold_down ?: '-') : null),
            Field::make('burst_time', 'Burst Time'),
            Field::make('priority', 'Priority')->type('number'),
            Field::make('limit_at', 'Limit At')->value(fn ($m) => $m->limit_at_up || $m->limit_at_down ? ($m->limit_at_up ?: '-') . ' / ' . ($m->limit_at_down ?: '-') : null),
            Field::make('rate_limit', 'Rate Limit MikroTik')->value(fn ($m) => $m->rate_limit),
            Field::make('local_address', 'Local Address'),
            Field::make('remote_address', 'Remote Address / Pool'),
            Field::make('dns', 'DNS')->value(fn ($m) => $m->effectiveDns1() . ', ' . $m->effectiveDns2()),
            Field::make('session_timeout', 'Session Timeout'),
            Field::make('idle_timeout', 'Idle Timeout'),
            Field::make('targets', 'Sinkron ke')->value(fn ($m) => self::targetLabel($m)),
            Field::make('description', 'Deskripsi'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('updated_at', 'Diperbarui')->type('datetime'),
        ];
    }

    /**
     * Input sama dengan modal profile web. Catatan: tambah dari aplikasi = request JSON →
     * web memakai validasi "modal" (burst/priority/limit-at/address/timeout wajib diisi).
     */
    public function formFields(): array
    {
        $req = 'Wajib saat tambah dari aplikasi';
        return [
            Field::make('name', 'Nama Profile')->required()->max(50)->placeholder('Contoh: paket-10mbps')
                ->help('Harus sama persis dengan nama profile di Mikrotik.'),
            Field::make('rate_limit_up', 'Max Limit Upload')->required()->placeholder('10M'),
            Field::make('rate_limit_down', 'Max Limit Download')->required()->placeholder('10M'),
            Field::make('burst_limit_up', 'Burst Limit Upload')->placeholder('20M')->help($req),
            Field::make('burst_limit_down', 'Burst Limit Download')->placeholder('20M')->help($req),
            Field::make('burst_threshold_up', 'Burst Threshold Upload')->placeholder('8M')->help($req),
            Field::make('burst_threshold_down', 'Burst Threshold Download')->placeholder('8M')->help($req),
            Field::make('burst_time', 'Burst Time')->placeholder('8')->help($req),
            Field::make('priority', 'Priority')->type('select')
                ->options(['1' => '1 — Tertinggi', '2' => '2', '3' => '3', '4' => '4', '5' => '5', '6' => '6', '7' => '7', '8' => '8 — Terendah (default)'])
                ->value(fn ($m) => $m->priority !== null ? (string) $m->priority : null)->help($req),
            Field::make('limit_at_up', 'Limit At Upload')->placeholder('1M')->help($req),
            Field::make('limit_at_down', 'Limit At Download')->placeholder('1M')->help($req),
            Field::make('local_address', 'Local Address')->placeholder('Kosongkan jika default')->help($req),
            Field::make('remote_address', 'Remote Address / Pool')->type('select')->options($this->poolOptions())->help($req),
            Field::make('dns_1', 'DNS 1')->default('103.250.14.251'),
            Field::make('dns_2', 'DNS 2')->default('103.250.14.252'),
            Field::make('session_timeout', 'Session Timeout')->placeholder('0')->help($req),
            Field::make('idle_timeout', 'Idle Timeout')->placeholder('0')->help($req),
            Field::make('description', 'Deskripsi'),
            Field::make('mikrotik_ids', 'Sinkron ke MikroTik')->type('multiselect')->options($this->mikrotikOptions())
                ->value(fn ($m) => array_map('intval', (array) ($m->mikrotik_ids ?? [])))
                ->help('Kosongkan = semua MikroTik aktif'),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'pppoe-profiles.store',
            'update'  => 'pppoe-profiles.update',
            'destroy' => 'pppoe-profiles.destroy',
        ];
    }

    public function allows(string $ability, Model $model): bool
    {
        // Profile sistem ISOLIR tidak bisa dihapus (web juga menolak).
        return !($ability === 'delete' && strcasecmp((string) $model->name, 'ISOLIR') === 0);
    }

    public function actions(): array
    {
        return [
            Action::make('toggle', 'Aktif/Nonaktif')->route('pppoe-profiles.toggle')->icon('fa-power-off')
                ->labelUsing(fn ($m) => $m->is_active ? 'Nonaktifkan' : 'Aktifkan')
                ->confirm('Ubah status profile? Nonaktif = profile dihapus dari MikroTik, aktif = ditambahkan lagi.'),
            Action::make('sync-all', 'Sinkron Semua ke MikroTik')->route('pppoe-profiles.sync-all')->icon('fa-rotate')->global()
                ->tone('warning')->confirm('Tulis ulang SEMUA profile PPPoE ke SEMUA Mikrotik aktif?'),
        ];
    }
}
