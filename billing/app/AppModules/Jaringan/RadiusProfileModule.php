<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Field;
use App\AppModules\Jaringan\Radius\RadGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * RADIUS → Profile (RadiusController::profiles): satu baris per groupname radgroupreply, rate limit
 * (Mikrotik-Rate-Limit) & pool (Framed-Pool) + jumlah user. Simpan = radius.profiles.save
 * (old_name untuk rename), hapus = radius.profiles.delete.
 */
class RadiusProfileModule extends RadiusModule
{
    public const MODES = ['upto' => 'Up To (limit biasa)', 'burst' => 'Burst'];

    public function key(): string { return 'radius-profiles'; }
    public function menuRoutes(): array { return ['radius.profiles.index']; }
    public function title(): string { return 'Profile RADIUS'; }
    public function icon(): string { return 'fa-sliders'; }

    protected function radiusTable(): ?string { return 'radgroupreply'; }

    public function query(User $user, Request $request): Builder
    {
        if ($this->radiusProblem()) return $this->offlineQuery(RadGroup::class);
        return $this->radiusQuery(RadGroup::class)
            ->select('radgroupreply.groupname')
            ->selectRaw("MAX(CASE WHEN radgroupreply.attribute = 'Mikrotik-Rate-Limit' THEN radgroupreply.value END) AS rate_limit")
            ->selectRaw("MAX(CASE WHEN radgroupreply.attribute = 'Framed-Pool' THEN radgroupreply.value END) AS pool")
            ->selectRaw('COUNT(*) AS attrs')
            ->selectRaw('(SELECT COUNT(*) FROM radusergroup ug WHERE ug.groupname = radgroupreply.groupname) AS users_count')
            ->groupBy('radgroupreply.groupname');
    }

    public function defaultSort(): array { return ['groupname', 'asc']; }
    public function sortable(): array { return ['groupname' => 'Nama', 'users_count' => 'Jumlah user']; }
    public function searchable(): array { return ['groupname']; }

    public function filters(): array
    {
        // Server RADIUS tidak tersedia → tanpa filter (kolomnya tidak ada di builder kosong).
        if ($this->radiusProblem()) return [];
        return [
            Field::make('pool', 'IP Pool')->type('select')->options(fn () => self::assoc($this->poolNames()))
                ->apply(fn ($q, $v) => $q->whereIn('radgroupreply.groupname', fn ($s) => $s->select('groupname')->from('radgroupreply')
                    ->where('attribute', 'Framed-Pool')->where('value', $v))),
        ];
    }

    /** Sama dengan RadiusController::parseRateLimit (kebalikan composeRateLimit). */
    public static function parseRateLimit(?string $rate): array
    {
        $out = ['limit_mode' => 'upto', 'limit_up' => '', 'limit_down' => '', 'burst_up' => '', 'burst_down' => '',
            'thresh_up' => '', 'thresh_down' => '', 'time_up' => '', 'time_down' => '', 'priority' => ''];
        $rate = trim((string) $rate);
        if ($rate === '') return $out;
        $tok = preg_split('/\s+/', $rate);
        $pair = function ($s) {
            $p = explode('/', (string) $s);
            return [$p[0] ?? '', $p[1] ?? ($p[0] ?? '')];
        };
        [$out['limit_up'], $out['limit_down']] = $pair($tok[0] ?? '');
        if (count($tok) >= 4) {
            $out['limit_mode'] = 'burst';
            [$out['burst_up'], $out['burst_down']] = $pair($tok[1]);
            [$out['thresh_up'], $out['thresh_down']] = $pair($tok[2]);
            [$out['time_up'], $out['time_down']] = $pair($tok[3]);
            if (isset($tok[4])) $out['priority'] = $tok[4];
        }
        return $out;
    }

    public function row(Model $model): array
    {
        $r = self::parseRateLimit($model->rate_limit);
        return [
            'id'       => $model->groupname,
            'title'    => $model->groupname,
            'subtitle' => $r['limit_up'] !== '' ? '↑' . $r['limit_up'] . ' / ↓' . $r['limit_down'] . ($r['limit_mode'] === 'burst' ? ' · Burst' : '') : 'Tanpa limit',
            'badge'    => $model->pool ? ['label' => $model->pool, 'tone' => 'info'] : null,
            'meta'     => (int) $model->users_count . ' user',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('groupname', 'Nama Profile'),
            Field::make('rate_limit', 'Limit'),
            Field::make('pool', 'IP Pool'),
            Field::make('users_count', 'User')->type('number'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('groupname', 'Nama Profile (group)'),
            Field::make('rate_limit', 'Mikrotik-Rate-Limit'),
            Field::make('limit_mode', 'Tipe')->type('select')->options(self::MODES)->value(fn ($m) => self::parseRateLimit($m->rate_limit)['limit_mode']),
            Field::make('pool', 'IP Pool (Framed-Pool)'),
            Field::make('attrs', 'Jumlah Atribut')->type('number'),
            Field::make('users_count', 'Jumlah User')->type('number'),
        ];
    }

    /** Input sama dengan modal profile web (groupname, limit_mode, limit_*, burst_*, thresh_*, time_*, priority, pool). */
    public function formFields(): array
    {
        $burst = fn (Field $f) => $f->showIf('limit_mode', '=', 'burst');
        $rate = fn (string $k) => fn ($m) => self::parseRateLimit($m->rate_limit)[$k];
        return [
            Field::make('groupname', 'Nama Profile')->required()->max(64),
            Field::make('limit_mode', 'Tipe Limit')->type('select')->options(self::MODES)->default('upto')->value($rate('limit_mode')),
            Field::make('limit_up', 'Limit Upload')->max(20)->placeholder('10M')->value($rate('limit_up'))
                ->help('Kosongkan Upload & Download = tanpa limit'),
            Field::make('limit_down', 'Limit Download')->max(20)->placeholder('10M')->value($rate('limit_down')),
            $burst(Field::make('burst_up', 'Burst Upload')->max(20)->value($rate('burst_up'))),
            $burst(Field::make('burst_down', 'Burst Download')->max(20)->value($rate('burst_down'))),
            $burst(Field::make('thresh_up', 'Threshold Upload')->max(20)->value($rate('thresh_up'))),
            $burst(Field::make('thresh_down', 'Threshold Download')->max(20)->value($rate('thresh_down'))),
            $burst(Field::make('time_up', 'Burst Time Upload')->max(20)->value($rate('time_up'))),
            $burst(Field::make('time_down', 'Burst Time Download')->max(20)->value($rate('time_down'))),
            $burst(Field::make('priority', 'Priority')->max(2)->value($rate('priority'))),
            Field::make('pool', 'IP Pool (Framed-Pool)')->type('select')->options(fn () => self::assoc($this->poolNames())),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'radius.profiles.save',
            'update'  => null,
            'destroy' => 'radius.profiles.delete',
        ];
    }

    /** Form web selalu mengirim old_name (hidden, kosong saat tambah) & pool. */
    protected function webDefaults(): array
    {
        return ['old_name' => '', 'pool' => '', 'limit_mode' => 'upto'];
    }

    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        return $model ? ['groupname' => $model->groupname] : [];
    }

    public function actions(): array
    {
        return [
            $this->radiusEditAction('radius.profiles.save', fn ($m) => ['old_name' => $m->groupname]),
        ];
    }
}
