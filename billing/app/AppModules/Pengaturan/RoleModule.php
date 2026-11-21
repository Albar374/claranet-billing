<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Http\Controllers\RoleController;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan → Sistem → Manajemen Role (RoleController). Daftar + detail (jumlah user & hak akses,
 * daftar menu yang bisa diakses), tambah, hapus, aksi ganti nama / portal / sensor nominal.
 * Matriks hak akses (roles.update) TETAP di web — update mesin tidak dipakai karena PUT tanpa
 * permissions[] akan mengosongkan semua akses role.
 */
class RoleModule extends PengaturanModule
{
    public const PORTALS = ['admin' => 'Portal Admin', 'reseller' => 'Portal Reseller', 'teknisi' => 'Portal Teknisi', 'gudang' => 'Portal Gudang', 'sales' => 'Portal Sales'];

    public function key(): string { return 'roles'; }
    public function menuRoutes(): array { return ['roles.index']; }
    public function title(): string { return 'Manajemen Role'; }
    public function icon(): string { return 'fa-shield-halved'; }

    /**
     * Sama dengan RoleController::index (Developer disembunyikan). Jumlah user dihitung langsung dari
     * model_has_roles: relasi Spatie users() bergantung guard default, yang di API = sanctum (tanpa model).
     */
    public function query(User $user, Request $request): Builder
    {
        return Role::query()->withCount('permissions')
            ->addSelect(['users_count' => DB::connection('mysql')->table(config('permission.table_names.model_has_roles', 'model_has_roles'))
                ->selectRaw('count(*)')->whereColumn('role_id', 'roles.id')->where('model_type', (new User)->getMorphClass())])
            ->whereNotIn('name', User::developerRoleNames());
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'users_count' => 'Jumlah user', 'permissions_count' => 'Jumlah akses']; }
    public function searchable(): array { return ['name']; }

    public function filters(): array
    {
        return [
            Field::make('portal', 'Portal')->type('select')->options(self::PORTALS)
                ->apply(fn ($q, $v) => $v === 'admin' ? $q->whereNull('portal') : $q->where('portal', $v)),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => (int) $model->users_count . ' user · ' . (int) $model->permissions_count . ' hak akses',
            'badge'    => ['label' => self::PORTALS[$model->portal ?: 'admin'] ?? (string) $model->portal, 'tone' => $model->portal ? 'info' : 'neutral'],
            'meta'     => $model->hide_nominal ? 'Sensor nominal aktif' : null,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Role'),
            Field::make('users_count', 'Jumlah User')->type('number'),
            Field::make('permissions_count', 'Jumlah Hak Akses')->type('number'),
            Field::make('portal', 'Portal')->type('select')->options(self::PORTALS)->value(fn ($m) => $m->portal ?: 'admin'),
            Field::make('hide_nominal', 'Sensor Nominal')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Detail + daftar menu yang bisa diakses (Lihat / Edit) menurut RoleController::menuPermissions. */
    public function detail(Model $model): array
    {
        $out = parent::detail($model);
        $perms = $model->permissions()->pluck('name')->all();
        $have = array_flip($perms);
        $sections = [];
        try {
            foreach (RoleController::menuPermissions() as $section => $items) {
                $fields = [];
                foreach (RoleController::flattenItems(is_array($items) ? ($items['items'] ?? $items) : []) as $item) {
                    $perm = $item['permission'] ?? $item['route'] ?? null;
                    if (!$perm || !isset($have[$perm])) continue;
                    $edit = isset($have[RoleController::editPermissionName($perm)]);
                    $fields[] = ['label' => (string) ($item['label'] ?? $perm), 'value' => $edit ? 'edit' : 'view', 'display' => $edit ? 'Lihat & Edit' : 'Lihat'];
                }
                if ($fields) $sections[] = ['title' => is_string($section) ? $section : ($items['section'] ?? 'Menu'), 'fields' => $fields];
            }
        } catch (\Throwable) {
            // struktur menu berubah — detail tetap tampil tanpa rincian
        }
        if ($sections) $out['sections'] = $sections;

        return $out;
    }

    /** Form tambah = modal web (name). Ubah nama lewat aksi "Ganti Nama" (roles.rename). */
    public function formFields(): array
    {
        return [Field::make('name', 'Nama Role')->required()->max(100)->on('create')];
    }

    public function routes(): array
    {
        return ['store' => 'roles.store', 'destroy' => 'roles.destroy'];
    }

    public function allows(string $ability, Model $model): bool
    {
        if (User::isDeveloperRoleName($model->name)) return false;
        if ($ability === 'delete') return (int) $model->users_count === 0;
        if ($ability === 'portal') return !in_array($model->name, User::ADMIN_ROLES, true);
        return true;
    }

    public function actions(): array
    {
        $m = $this->contextModel();

        return [
            Action::make('rename', 'Ganti Nama')->route('roles.rename')->method('PATCH')->icon('fa-pen')
                ->fields([Field::make('name', 'Nama Role')->required()->max(100)->default($m?->name)]),
            Action::make('portal', 'Atur Portal')->route('roles.set-portal')->icon('fa-door-open')->tone('neutral')
                ->fields([Field::make('portal', 'Portal')->type('select')->required()->options(self::PORTALS)->default($m ? ($m->portal ?: 'admin') : 'admin')]),
            Action::make('hide-nominal', 'Sensor Nominal')->route('roles.hide-nominal')->icon('fa-eye-slash')->tone('warning')
                ->labelUsing(fn ($r) => $r->hide_nominal ? 'Matikan Sensor Nominal' : 'Aktifkan Sensor Nominal')
                ->input(fn ($r) => ['hide_nominal' => $r->hide_nominal ? '0' : '1'])
                ->confirm('Ubah sensor nominal untuk semua user ber-role ini?'),
        ];
    }
}
