<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Services\DeveloperRoleContextService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Pengaturan → Sistem → Manajemen User (UserController). Tambah/ubah/hapus + role persis form web
 * (role Developer/Administrator hanya bisa diberikan Developer; perusahaan & izin switch hanya
 * tampil untuk Developer; Vendor hanya untuk role teknisi). Aksi: aktif/nonaktif, reset PIN kunci layar.
 * Akses tambahan per-user & login-sebagai tetap di web.
 */
class UserModule extends PengaturanModule
{
    public const COMPANIES = ['' => '-- Shared (semua perusahaan) --', '1' => 'Pandawa NET', '2' => 'PT. Pandawa Global Telematika'];

    public function key(): string { return 'users'; }
    public function menuRoutes(): array { return ['users.index']; }
    public function title(): string { return 'Manajemen User'; }
    public function icon(): string { return 'fa-user-gear'; }

    /** Sama dengan UserController::canAssignDeveloperRole (Developer asli, tidak sedang switch context). */
    private function canAssignDeveloper(?User $u = null): bool
    {
        $u ??= $this->user;
        return $u && $u->isDeveloper() && !app(DeveloperRoleContextService::class)->isActingAsRole($u);
    }

    private function isDeveloperActor(): bool
    {
        return (bool) $this->user?->isDeveloper();
    }

    /** Sama dengan UserController::index (user Developer disembunyikan dari non-Developer). */
    public function query(User $user, Request $request): Builder
    {
        $q = User::query()->with('roles');
        if (!$this->canAssignDeveloper($user)) {
            $q->whereDoesntHave('roles', fn ($r) => $r->whereIn('name', User::developerRoleNames()));
        }
        return $q;
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'created_at' => 'Tanggal dibuat', 'last_login' => 'Login terakhir']; }
    public function searchable(): array { return ['name', 'username', 'email', 'phone']; }

    private static function roleLabel(?string $name): string
    {
        if ($name === null) return '-';
        return User::isDeveloperRoleName($name) ? User::DEVELOPER_ROLE : ucfirst($name);
    }

    public function filters(): array
    {
        return [
            Field::make('role', 'Role')->type('select')
                ->options(function () {
                    $q = \Spatie\Permission\Models\Role::orderBy('name');
                    if (!$this->canAssignDeveloper()) $q->whereNotIn('name', User::developerRoleNames());
                    return $q->pluck('name')->mapWithKeys(fn ($n) => [$n => self::roleLabel($n)])->all();
                })
                ->apply(fn ($q, $v) => $q->whereHas('roles', fn ($r) => $r->where('name', $v))),
            Field::make('status', 'Status')->type('select')->options(['1' => 'Aktif', '0' => 'Nonaktif'])
                ->apply(fn ($q, $v) => $q->where('is_active', (string) $v === '1')),
        ];
    }

    public function row(Model $model): array
    {
        $role = $model->roles->first()?->name;
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => '@' . $model->username . ' · ' . self::roleLabel($role),
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => $model->email,
        ];
    }

    private static function isVendor(Model $u): bool
    {
        try {
            return Vendor::on('mysql')->where('user_id', $u->id)->where('is_active', true)->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    public function detailFields(): array
    {
        $f = [
            Field::make('name', 'Nama Lengkap'),
            Field::make('username', 'Username'),
            Field::make('email', 'Email')->type('email'),
            Field::make('phone', 'No. HP')->type('phone'),
            Field::make('role', 'Role')->value(fn ($m) => self::roleLabel($m->roles->first()?->name)),
            Field::make('is_vendor', 'Vendor')->type('toggle')->value(fn ($m) => self::isVendor($m)),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('last_login', 'Login Terakhir')->type('datetime'),
            Field::make('last_login_ip', 'IP Login Terakhir'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
        if ($this->isDeveloperActor()) {
            array_splice($f, 6, 0, [
                Field::make('company_id', 'Perusahaan')->type('select')->options(self::COMPANIES)->value(fn ($m) => $m->company_id === null ? '' : (string) $m->company_id),
                Field::make('can_switch_company', 'Boleh berpindah perusahaan (A/B)')->type('toggle'),
            ]);
        }
        return $f;
    }

    /** Opsi role sama dengan UserController::availableRoles (Administrator dipertahankan bila user sudah Administrator). */
    private function roleOptions(bool $keepAdministrator): array
    {
        $roles = Role::all();
        if (!$this->canAssignDeveloper()) {
            $roles = $roles->reject(fn ($r) => User::isDeveloperRoleName($r->name));
            if (!$keepAdministrator) $roles = $roles->reject(fn ($r) => strcasecmp($r->name, 'Administrator') === 0);
        }
        return $roles->values()->mapWithKeys(fn ($r) => [$r->name => self::roleLabel($r->name)])->all();
    }

    /** Input sama dengan users/create & users/edit (name, username, email, phone, role, is_vendor, company_id, can_switch_company, password(+confirmation)). */
    public function formFields(): array
    {
        $ctx = $this->contextModel();
        $f = [
            Field::make('name', 'Nama Lengkap')->required()->max(100),
            Field::make('username', 'Username')->required()->max(100),
            Field::make('email', 'Email')->type('email')->required(),
            Field::make('phone', 'No. HP')->type('phone'),
            Field::make('role', 'Role')->type('select')->required()
                ->options(fn () => $this->roleOptions((bool) $ctx?->hasRole('Administrator')))
                ->value(fn ($m) => $m->roles->first()?->name),
            Field::make('is_vendor', 'Vendor')->type('toggle')->default(false)->showIf('role', '=', 'teknisi')
                ->value(fn ($m) => self::isVendor($m))
                ->help('Teknisi ini juga jadi Vendor (bagi hasil dari invoice lunas pelanggannya)'),
        ];
        if ($this->isDeveloperActor()) {
            $f[] = Field::make('company_id', 'Perusahaan')->type('select')->options(self::COMPANIES)->default('')
                ->value(fn ($m) => $m->company_id === null ? '' : (string) $m->company_id)
                ->help('Biarkan kosong untuk staff shared (teknisi/gudang/sales)');
            $f[] = Field::make('can_switch_company', 'Boleh berpindah perusahaan (A/B)')->type('toggle')->default(false)
                ->help('Hanya untuk user dashboard admin');
        }
        $f[] = Field::make('password', 'Password')->type('password')->required()->min(8)->on('create');
        $f[] = Field::make('password_confirmation', 'Konfirmasi Password')->type('password')->required()->on('create');
        $f[] = Field::make('new_password', 'Password Baru')->type('password')->input('password')->min(8)->on('edit')
            ->help('Kosongkan jika tidak ingin mengubah password');
        $f[] = Field::make('new_password_confirmation', 'Konfirmasi Password Baru')->type('password')->input('password_confirmation')->on('edit');

        return $f;
    }

    /** Checkbox web tidak terkirim saat tidak dicentang; vendor hanya relevan untuk teknisi. */
    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        $input = parent::toWebInput($data, $mode, $model);
        foreach (['is_vendor', 'can_switch_company'] as $k) {
            if (isset($input[$k]) && $input[$k] !== '1') unset($input[$k]);
        }
        if (strtolower((string) ($input['role'] ?? '')) !== 'teknisi') unset($input['is_vendor']);
        return $input;
    }

    public function routes(): array
    {
        return ['store' => 'users.store', 'update' => 'users.update', 'destroy' => 'users.destroy', 'edit' => 'users.edit'];
    }

    /** Sama dengan abortIfDeveloperProtected + larangan hapus akun sendiri. */
    public function allows(string $ability, Model $model): bool
    {
        if ($model->isDeveloper() && !$this->isDeveloperActor()) return false;
        if ($ability === 'delete' && $model->id === $this->user?->id) return false;
        return true;
    }

    public function actions(): array
    {
        return [
            Action::make('toggle', 'Aktif/Nonaktif')->route('users.toggle')->icon('fa-power-off')
                ->labelUsing(fn ($m) => $m->is_active ? 'Nonaktifkan' : 'Aktifkan')
                ->confirm('Ubah status user ini?'),
            Action::make('reset-lock-pin', 'Reset PIN Kunci Layar')->route('users.reset-lock-pin')->icon('fa-key')->tone('warning')
                ->confirm('Reset PIN kunci layar user ini? User akan diminta membuat PIN baru saat login.'),
        ];
    }
}
