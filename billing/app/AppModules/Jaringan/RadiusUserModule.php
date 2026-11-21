<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Field;
use App\AppModules\Jaringan\Radius\RadCheck;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * RADIUS → Secret / User (RadiusController::users): baris radcheck ber-atribut Cleartext-Password
 * + group dari radusergroup. Simpan = radius.users.save (old_name untuk rename), hapus = radius.users.delete.
 */
class RadiusUserModule extends RadiusModule
{
    public function key(): string { return 'radius-users'; }
    public function menuRoutes(): array { return ['radius.users.index']; }
    public function title(): string { return 'Secret / User RADIUS'; }
    public function icon(): string { return 'fa-user-lock'; }

    protected function radiusTable(): ?string { return 'radcheck'; }

    public function query(User $user, Request $request): Builder
    {
        if ($this->radiusProblem()) return $this->offlineQuery(RadCheck::class);
        return $this->radiusQuery(RadCheck::class)
            ->where('radcheck.attribute', 'Cleartext-Password')
            ->select('radcheck.*')
            ->selectSub(fn ($q) => $q->from('radusergroup')->select('groupname')
                ->whereColumn('radusergroup.username', 'radcheck.username')->limit(1), 'groupname');
    }

    public function defaultSort(): array { return ['username', 'asc']; }
    public function sortable(): array { return ['username' => 'Username']; }
    public function searchable(): array { return ['username']; }

    public function filters(): array
    {
        // Server RADIUS tidak tersedia → tanpa filter (kolomnya tidak ada di builder kosong).
        if ($this->radiusProblem()) return [];
        return [
            Field::make('group', 'Profile')->type('select')->options(fn () => self::assoc($this->groupNames()))
                ->apply(fn ($q, $v) => $q->whereIn('radcheck.username', fn ($s) => $s->select('username')->from('radusergroup')->where('groupname', $v))),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->username,
            'subtitle' => $model->groupname ? 'Profile ' . $model->groupname : 'Tanpa profile',
            'badge'    => $model->groupname ? null : ['label' => 'Tanpa profile', 'tone' => 'warning'],
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('username', 'Username'),
            Field::make('groupname', 'Profile (group)'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('username', 'Username'),
            Field::make('value', 'Password'),
            Field::make('groupname', 'Profile (group)'),
        ];
    }

    /** Input sama dengan modal user web (username, password, group). */
    public function formFields(): array
    {
        return [
            Field::make('username', 'Username')->required()->max(64),
            Field::make('password', 'Password')->required()->max(253)->value(fn ($m) => $m->value),
            Field::make('group', 'Profile (group)')->type('select')->options(fn () => self::assoc($this->groupNames()))
                ->value(fn ($m) => $m->groupname),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'radius.users.save',
            'update'  => null,
            'destroy' => 'radius.users.delete',
        ];
    }

    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        return $model ? ['username' => $model->username] : [];
    }

    public function actions(): array
    {
        return [
            $this->radiusEditAction('radius.users.save', fn ($m) => ['old_name' => $m->username]),
        ];
    }
}
