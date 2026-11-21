<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    // Selalu gunakan DB perusahaan A (master) untuk autentikasi & role —
    // agar tidak ikut berpindah saat admin perusahaan B login.
    protected $connection = 'mysql';

    public const DEVELOPER_ROLE = 'Developer';
    public const LEGACY_DEVELOPER_ROLE = 'super-admin';
    public const LEGACY_DEVELOPER_ROLE_ALT = 'superadmin';

    // Role dashboard admin — HARUS selalu portal=admin (null). Dijaga agar tak bisa
    // di-set ke portal non-admin (bug: admin dilempar ke portal reseller saat login).
    public const ADMIN_ROLES = ['Administrator', 'Helpdesk', 'Admin Keuangan'];

    // Nilai portal yang dianggap "bukan admin" — user hanya boleh akses portal masing-masing
    public const NON_ADMIN_PORTALS = ['reseller', 'teknisi', 'gudang', 'sales'];

    // Fallback legacy (untuk role lama yang belum punya kolom portal di DB)
    public const PORTAL_ROLES = ['Reseller', 'Teknisi', 'Gudang'];

    // Nama role teknisi (dibandingkan case-insensitive). Seeder membuat 'teknisi',
    // sementara portal/produksi memakai 'Teknisi' — Spatie hasRole()/role() case-sensitive.
    public const TEKNISI_ROLE = 'teknisi';

    protected $fillable = ['company_id','can_switch_company','name','username','email','password','phone','avatar','admin_theme','hide_nominal','is_active','last_login','last_login_ip','sales_token'];
    protected $hidden = ['password','remember_token','lock_pin'];
    protected $casts = ['email_verified_at'=>'datetime','last_login'=>'datetime','is_active'=>'boolean','can_switch_company'=>'boolean','hide_nominal'=>'boolean','lock_pin_set_at'=>'datetime','password'=>'hashed'];

    public function scopeActive($query) { return $query->where('is_active', true); }

    /**
     * Apakah user ini boleh berpindah konteks perusahaan A/B via tombol switch navbar.
     * HANYA untuk user dashboard admin — bukan role portal (teknisi/gudang/reseller).
     * Dipakai oleh SetCompanyContext (session override) & CompanySwitchController (gate server-side).
     */
    public function canSwitchCompany(): bool
    {
        return (bool) $this->can_switch_company && !$this->isPortalOnly();
    }

    public function tickets() { return $this->belongsToMany(Ticket::class, 'ticket_technicians'); }

    /**
     * Daftar user dengan role tertentu, di-resolve PASTI lewat connection 'mysql'.
     * Dipakai di context multi-company — RBAC (roles, model_has_roles) hanya
     * tersedia lengkap di mysql, sedangkan mysql_b biasanya kosong.
     *
     * Saat default connection sudah mysql_b (admin Co. B), `User::role(...)`
     * akan return kosong karena Spatie ngecek di mysql_b. Gunakan helper ini
     * untuk fetch list teknisi/admin/dll. di form dropdown.
     */
    public static function withRoleScoped(string $roleName, array $columns = ['*']): \Illuminate\Database\Eloquent\Collection
    {
        $original = \Illuminate\Support\Facades\DB::getDefaultConnection();
        try {
            \Illuminate\Support\Facades\DB::setDefaultConnection('mysql');
            return static::roleInsensitive($roleName)->where('is_active', true)->orderBy('name')->get($columns);
        } finally {
            \Illuminate\Support\Facades\DB::setDefaultConnection($original);
        }
    }

    /**
     * Teknisi yang boleh dipilih untuk penugasan tiket. $resellerId null = tiket ISP →
     * teknisi ISP saja (teknisi mitra dikecualikan). $resellerId terisi = tiket mitra →
     * hanya teknisi milik reseller tsb. $columns wajib memuat 'id' (atau '*').
     */
    public static function assignableTeknisi(array $columns = ['*'], ?int $resellerId = null): \Illuminate\Database\Eloquent\Collection
    {
        $all = static::withRoleScoped(static::TEKNISI_ROLE, $columns);

        if ($resellerId) {
            $reseller = \App\Models\Reseller::find($resellerId);
            $conn = $reseller?->getConnectionName() ?: config('database.default');
            $ids = $reseller
                ? \Illuminate\Support\Facades\DB::connection($conn)->table('reseller_teknisi')
                    ->where('reseller_id', $resellerId)->pluck('user_id')->map(fn ($v) => (int) $v)->all()
                : [];
            return $all->filter(fn ($u) => in_array((int) $u->id, $ids, true))->values();
        }

        $mitra = static::teknisiMitraUserIds();
        return $mitra ? $all->reject(fn ($u) => in_array((int) $u->id, $mitra, true))->values() : $all;
    }

    /** Teknisi ISP (tanpa teknisi mitra) — untuk picker penugasan tiket ISP. */
    public static function ispTeknisi(array $columns = ['*']): \Illuminate\Database\Eloquent\Collection
    {
        return static::assignableTeknisi($columns, null);
    }

    /**
     * Role (guard web) yang namanya cocok case-insensitive — 'Teknisi' = 'teknisi'.
     * Tidak melempar RoleDoesNotExist seperti Role::findByName() bila ejaan beda.
     */
    public static function rolesNamedInsensitive(string|array $roleNames): \Illuminate\Database\Eloquent\Collection
    {
        $names = array_map('mb_strtolower', (array) $roleNames);

        return Role::query()
            ->where('guard_name', 'web')
            ->get()
            ->filter(fn ($r) => in_array(mb_strtolower($r->name), $names, true))
            ->values();
    }

    /** Role teknisi yang benar-benar ada di DB (apa pun kapitalisasinya), atau null. */
    public static function teknisiRole(): ?Role
    {
        return static::rolesNamedInsensitive(static::TEKNISI_ROLE)->first();
    }

    /** Pengganti User::role($nama) yang kebal beda huruf besar/kecil nama role. */
    public function scopeRoleInsensitive($query, string|array $roleNames)
    {
        return $query->role(static::rolesNamedInsensitive($roleNames));
    }

    /** Cek role case-insensitive (Spatie hasRole() case-sensitive). */
    public function hasRoleInsensitive(string|array $roleNames): bool
    {
        $names = array_map('mb_strtolower', (array) $roleNames);

        return $this->roles->contains(fn ($r) => in_array(mb_strtolower($r->name), $names, true));
    }

    public function isTeknisiRole(): bool
    {
        return $this->hasRoleInsensitive(static::TEKNISI_ROLE);
    }

    /** Cache per-request hasil resellerIdAsTeknisi() (false = belum dihitung). */
    protected int|null|false $resellerIdAsTeknisiCache = false;

    /**
     * ID reseller (mitra) pemilik akun teknisi ini — dari pivot reseller_teknisi — atau null
     * bila teknisi ISP / bukan teknisi. Pivot ada di koneksi default (sama seperti
     * TeknisiPortalController::getResellerId); bila kosong, cek juga koneksi perusahaan lain
     * (teknisi reseller Perusahaan B yang sedang di konteks A, dan sebaliknya).
     */
    public function resellerIdAsTeknisi(): ?int
    {
        if ($this->resellerIdAsTeknisiCache !== false) return $this->resellerIdAsTeknisiCache;
        if (!$this->id) return null;

        $default = \Illuminate\Support\Facades\DB::getDefaultConnection();
        $conns = array_values(array_unique(array_merge([$default], app(\App\Services\CompanyContext::class)->allConnections())));
        foreach ($conns as $conn) {
            try {
                $id = \Illuminate\Support\Facades\DB::connection($conn)->table('reseller_teknisi')
                    ->where('user_id', $this->id)->value('reseller_id');
            } catch (\Throwable) {
                $id = null; // koneksi B tidak dikonfigurasi / tabel belum ada
            }
            if ($id) return $this->resellerIdAsTeknisiCache = (int) $id;
        }

        return $this->resellerIdAsTeknisiCache = null;
    }

    /** Teknisi milik mitra/reseller (bukan teknisi ISP). */
    public function isTeknisiMitra(): bool
    {
        return $this->resellerIdAsTeknisi() !== null;
    }

    /**
     * Semua user_id teknisi mitra (semua koneksi perusahaan). Dipakai untuk mengecualikan
     * teknisi mitra dari daftar teknisi ISP (dropdown penugasan, absensi/HR, dsb.).
     *
     * @return int[]
     */
    public static function teknisiMitraUserIds(): array
    {
        $ids = [];
        foreach (app(\App\Services\CompanyContext::class)->allConnections() as $conn) {
            try {
                $ids = array_merge($ids, \Illuminate\Support\Facades\DB::connection($conn)
                    ->table('reseller_teknisi')->pluck('user_id')->map(fn ($v) => (int) $v)->all());
            } catch (\Throwable) {
                // koneksi tidak tersedia — lewati
            }
        }
        return array_values(array_unique($ids));
    }

    public function itemHoldings() { return $this->hasMany(UserItemHolding::class); }

    public function reseller() { return $this->hasOne(Reseller::class, 'user_id'); }

    /** Cache per-request hasil hidesNominal(). */
    protected ?bool $hidesNominalCache = null;

    /**
     * Sensor Nominal efektif: aktif bila di-set per user (Akses Tambahan) ATAU salah satu
     * role-nya mengaktifkan "Sembunyikan Nominal" (Manajemen Role). Developer tidak
     * pernah tersensor kecuali sedang "acting as" role yang menyensor.
     */
    public function hidesNominal(): bool
    {
        if ($this->hidesNominalCache !== null) return $this->hidesNominalCache;

        if ($this->hide_nominal) return $this->hidesNominalCache = true;

        if ($this->isDeveloper()) {
            $acting = app(\App\Services\DeveloperRoleContextService::class)->activeRoleFor($this);
            return $this->hidesNominalCache = (bool) ($acting?->hide_nominal);
        }

        return $this->hidesNominalCache = $this->roles->contains(fn ($r) => (bool) $r->hide_nominal);
    }

    public function isDeveloper(): bool
    {
        return $this->hasRole(static::developerRoleNames());
    }

    /**
     * Total pemasukan/pendapatan mitra (reseller) hanya boleh dilihat Developer.
     * Role admin lain (Administrator, Admin Keuangan, dst.) melihatnya tersembunyi.
     * Developer yang sedang "acting as" role lain ikut tersembunyi agar pratinjau akurat.
     */
    public function canSeeMitraRevenue(): bool
    {
        if (!$this->isDeveloper()) return false;
        return app(\App\Services\DeveloperRoleContextService::class)->activeRoleFor($this) === null;
    }

    /**
     * Apakah user boleh melakukan aksi tulis (tambah/edit/hapus) pada sebuah menu.
     * Developer & Administrator selalu boleh; role lain harus punya permission "{route}.edit".
     * Aman untuk permission yang belum ada di DB (tidak melempar PermissionDoesNotExist).
     */
    public function canEditMenu(string $route): bool
    {
        if ($this->isDeveloper() || $this->hasRole('Administrator')) return true;

        $editPerm = \App\Http\Controllers\RoleController::editPermissionName($route);

        $exists = \App\Models\Permission::where('name', $editPerm)
            ->where('guard_name', 'web')
            ->exists();

        return $exists && $this->can($editPerm);
    }

    /**
     * Cek apakah user HANYA memiliki role dengan portal non-admin
     * (reseller/teknisi/gudang) dan tidak punya role admin/developer.
     * Membaca kolom `portal` di tabel roles; fallback ke nama role legacy.
     */
    public function isPortalOnly(): bool
    {
        if ($this->isDeveloper()) return false;

        $roles = $this->roles;
        if ($roles->isEmpty()) return false;

        // SAFETY NET: pemilik role admin (Administrator/Helpdesk/Admin Keuangan)
        // TIDAK PERNAH portal-only, walau kolom `portal` role-nya salah di-set ke
        // portal non-admin. Cegah admin dilempar ke portal reseller/teknisi/gudang.
        if ($roles->pluck('name')->intersect(static::ADMIN_ROLES)->isNotEmpty()) {
            return false;
        }

        $allPortal = $roles->every(function ($role) {
            // Role admin jangan pernah dihitung portal walau kolom portal korup.
            if (in_array($role->name, static::ADMIN_ROLES, true)) return false;
            // Cek kolom portal di DB
            if (!empty($role->portal)) {
                return in_array($role->portal, static::NON_ADMIN_PORTALS, true);
            }
            // Fallback: cek nama role legacy
            return static::isLegacyPortalRoleName($role->name);
        });

        // Teknisi MITRA selalu portal-only walau role teknisi-nya belum ber-kolom portal
        // (mis. role 'teknisi' hasil seeder) — jangan sampai staf reseller masuk dashboard
        // admin ISP dan melihat data ISP.
        return $allPortal || $this->isTeknisiMitra();
    }

    /**
     * Portal non-admin utama user ini: 'reseller'|'teknisi'|'gudang'|'sales', atau null (admin).
     * Membaca kolom `portal` role; fallback ke nama role legacy. Dipakai untuk memilih
     * layout yang benar di halaman shared seperti /profile (bukan sekadar nama role,
     * karena role portal boleh bernama bebas asal kolom portal-nya benar).
     */
    public function portalType(): ?string
    {
        if ($this->isDeveloper()) return null;

        $portalRole = $this->roles->first(function ($role) {
            if (in_array($role->name, static::ADMIN_ROLES, true)) return false;
            if (!empty($role->portal)) {
                return in_array($role->portal, static::NON_ADMIN_PORTALS, true);
            }
            return static::isLegacyPortalRoleName($role->name);
        });

        if (!$portalRole) return $this->isTeknisiMitra() ? 'teknisi' : null;
        $portal = $portalRole->portal ?: strtolower($portalRole->name);
        return in_array($portal, static::NON_ADMIN_PORTALS, true) ? $portal : null;
    }

    public function portalRedirectPath(): string
    {
        // Cari role pertama yang punya portal non-admin (abaikan role admin walau
        // kolom portal-nya korup — mereka bukan portal).
        $portalRole = $this->roles->first(function ($role) {
            if (in_array($role->name, static::ADMIN_ROLES, true)) return false;
            if (!empty($role->portal)) {
                return in_array($role->portal, static::NON_ADMIN_PORTALS, true);
            }
            return static::isLegacyPortalRoleName($role->name);
        });

        $portal = $portalRole?->portal;

        // Fallback ke nama role jika kolom portal belum diset
        if (empty($portal) && $portalRole) {
            $portal = strtolower($portalRole->name);
        }
        if (empty($portal) && $this->isTeknisiMitra()) {
            $portal = 'teknisi';
        }

        return match($portal) {
            'reseller' => '/reseller',
            'teknisi'  => '/teknisi',
            'gudang'   => '/gudang',
            'sales'    => '/sales-portal',
            default    => '/',
        };
    }

    /**
     * Role lama tanpa kolom `portal` yang dianggap role portal berdasar namanya —
     * case-insensitive ('teknisi' hasil seeder = 'Teknisi').
     */
    public static function isLegacyPortalRoleName(?string $name): bool
    {
        return in_array(mb_strtolower((string) $name), array_map('mb_strtolower', static::PORTAL_ROLES), true);
    }

    public static function legacyDeveloperRoleNames(): array
    {
        return [
            static::LEGACY_DEVELOPER_ROLE,
            static::LEGACY_DEVELOPER_ROLE_ALT,
        ];
    }

    public static function developerRoleNames(): array
    {
        return [
            static::DEVELOPER_ROLE,
            ...static::legacyDeveloperRoleNames(),
        ];
    }

    public static function isDeveloperRoleName(?string $roleName): bool
    {
        return in_array($roleName, static::developerRoleNames(), true);
    }
}
