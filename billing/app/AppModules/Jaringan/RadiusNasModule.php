<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Field;
use App\AppModules\Jaringan\Radius\RadNas;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** RADIUS → NAS / Router (RadiusController::nas, tabel `nas`). Simpan = radius.nas.save (input `id` untuk ubah). */
class RadiusNasModule extends RadiusModule
{
    public function key(): string { return 'radius-nas'; }
    public function menuRoutes(): array { return ['radius.nas.index']; }
    public function title(): string { return 'NAS / Router RADIUS'; }
    public function icon(): string { return 'fa-server'; }

    protected function radiusTable(): ?string { return 'nas'; }

    public function query(User $user, Request $request): Builder
    {
        if ($this->radiusProblem()) return $this->offlineQuery(RadNas::class);
        return $this->radiusQuery(RadNas::class);
    }

    public function defaultSort(): array { return ['nasname', 'asc']; }
    public function sortable(): array { return ['nasname' => 'IP / Host', 'shortname' => 'Nama']; }
    public function searchable(): array { return ['nasname', 'shortname']; }

    public function filters(): array
    {
        // Server RADIUS tidak tersedia → tanpa filter (kolomnya tidak ada di builder kosong).
        if ($this->radiusProblem()) return [];
        return [
            Field::make('type', 'Tipe')->type('select')->options(function () {
                try {
                    return self::assoc($this->radius()->connection()->table('nas')->whereNotNull('type')->where('type', '!=', '')
                        ->distinct()->orderBy('type')->pluck('type')->all());
                } catch (\Throwable) {
                    return [];
                }
            }),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->shortname ?: $model->nasname,
            'subtitle' => $model->nasname . ($model->type ? ' · ' . $model->type : ''),
            'meta'     => $model->description ?: null,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('nasname', 'IP / Host'),
            Field::make('shortname', 'Nama'),
            Field::make('type', 'Tipe'),
            Field::make('ports', 'Ports')->type('number'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('nasname', 'IP / Host (nasname)'),
            Field::make('shortname', 'Nama'),
            Field::make('type', 'Tipe'),
            Field::make('ports', 'Ports')->type('number'),
            Field::make('secret', 'Shared Secret'),
            Field::make('server', 'Server'),
            Field::make('community', 'Community'),
            Field::make('description', 'Komentar'),
            Field::make('api_port', 'Port API MikroTik')->type('number'),
            Field::make('api_user', 'User API MikroTik'),
            Field::make('api_pass', 'Password API MikroTik')->type('password'),
        ];
    }

    /** Input sama dengan modal NAS web. */
    public function formFields(): array
    {
        return [
            Field::make('nasname', 'IP / Host NAS')->required()->max(128)->placeholder('192.168.1.1'),
            Field::make('shortname', 'Nama')->max(32),
            Field::make('type', 'Tipe')->max(30)->placeholder('other'),
            Field::make('ports', 'Ports')->type('number'),
            Field::make('secret', 'Shared Secret')->required()->max(60),
            Field::make('server', 'Server')->max(64),
            Field::make('community', 'Community')->max(50),
            Field::make('description', 'Komentar')->max(200),
            Field::make('api_port', 'Port API MikroTik')->type('number')->min(1)->max(65535)
                ->help('Kredensial API untuk memutus sesi langsung ke NAS ini'),
            Field::make('api_user', 'User API MikroTik')->max(64),
            Field::make('api_pass', 'Password API MikroTik')->max(128),
        ];
    }

    /** Nilai edit apa adanya (web menyimpan field kosong = NULL, jadi password API ikut dimuat). */
    public function formValues(Model $model): array
    {
        $out = parent::formValues($model);
        $out['api_pass'] = $model->api_pass ?? null;
        return $out;
    }

    public function routes(): array
    {
        return [
            'store'   => 'radius.nas.save',
            'update'  => null,
            'destroy' => 'radius.nas.delete',
        ];
    }

    protected function webDefaults(): array
    {
        return array_fill_keys(['shortname', 'type', 'ports', 'server', 'community', 'description', 'api_port', 'api_user', 'api_pass'], '');
    }

    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        return $model ? ['id' => $model->id] : [];
    }

    public function actions(): array
    {
        return [
            $this->radiusEditAction('radius.nas.save', fn ($m) => ['id' => $m->id]),
        ];
    }
}
