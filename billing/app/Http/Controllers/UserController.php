<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DeveloperRoleContextService;
use App\Services\UserImpersonationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\Role;

class UserController extends Controller
{
    public function __construct(
        private UserImpersonationService $userImpersonation,
        private DeveloperRoleContextService $developerRoleContext,
    ) {
    }

    public function index(Request $request)
    {
        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 10;

        $q = User::with('roles');

        // Sembunyikan user Developer dari yang bukan Developer. Hanya Developer
        // (mode normal, tidak sedang switch context) yang boleh lihat user Developer.
        if (!$this->canAssignDeveloperRole()) {
            $devRoleNames = User::developerRoleNames();
            $q->whereDoesntHave('roles', fn($r) => $r->whereIn('name', $devRoleNames));
        }

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->where('name',     'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%")
                  ->orWhere('email',    'like', "%{$search}%")
                  ->orWhere('phone',    'like', "%{$search}%");
            });
        }

        if ($role = $request->input('role')) {
            $q->whereHas('roles', fn($r) => $r->where('name', $role));
        }

        if ($request->filled('status')) {
            $q->where('is_active', $request->input('status') === '1');
        }

        $users = $q->orderBy('name')->paginate($perPage)->withQueryString();

        // Dropdown filter role juga di-sembunyikan Developer dari non-Developer
        $rolesQuery = \Spatie\Permission\Models\Role::orderBy('name');
        if (!$this->canAssignDeveloperRole()) {
            $rolesQuery->whereNotIn('name', User::developerRoleNames());
        }
        $roles = $rolesQuery->pluck('name');

        return view('users.index', compact('users', 'roles'));
    }

    public function bulkAction(Request $request)
    {
        $ids    = array_diff($request->input('ids', []), [auth()->id()]);
        $action = $request->input('action');
        if (empty($ids)) return back()->with('error', 'Tidak ada data dipilih.');

        // Defense in depth: kalau current user bukan Developer (efektif),
        // exclude semua ID milik user Developer dari bulk action.
        if (!$this->canAssignDeveloperRole()) {
            $devUserIds = User::whereHas('roles', fn($r) => $r->whereIn('name', User::developerRoleNames()))
                ->pluck('id')->all();
            $ids = array_values(array_diff($ids, $devUserIds));
            if (empty($ids)) {
                return back()->with('error', 'Tidak ada user yang bisa di-proses (user Developer dilindungi).');
            }
        }

        switch ($action) {
            case 'delete':
                User::whereIn('id', $ids)->delete();
                return back()->with('success', count($ids) . ' user dihapus.');
            case 'disable':
                User::whereIn('id', $ids)->update(['is_active' => false]);
                return back()->with('success', count($ids) . ' user dinonaktifkan.');
            case 'enable':
                User::whereIn('id', $ids)->update(['is_active' => true]);
                return back()->with('success', count($ids) . ' user diaktifkan.');
        }
        return back()->with('error', 'Aksi tidak valid.');
    }

    public function create()
    {
        $roles = $this->availableRoles();
        return view('users.create', compact('roles'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'       => 'required|string|max:100',
            'username'   => 'required|string|unique:users',
            'email'      => 'required|email|unique:users',
            'password'   => 'required|string|min:8|confirmed',
            'phone'      => 'nullable|string',
            'role'       => 'required|exists:roles,name',
            'company_id' => 'nullable|integer|in:1,2',
            'can_switch_company' => 'nullable|boolean',
            'is_vendor'  => 'nullable|boolean',
        ]);

        if (User::isDeveloperRoleName($data['role']) && !$this->canAssignDeveloperRole()) {
            return back()->withInput()->with('error', 'Anda tidak memiliki izin untuk menetapkan role Developer.');
        }
        // Role Administrator (akses penuh) hanya boleh diberikan oleh Developer.
        if ($this->isAdministratorRoleName($data['role']) && !$this->canAssignDeveloperRole()) {
            return back()->withInput()->with('error', 'Hanya Developer yang dapat menambahkan user dengan role Administrator.');
        }

        $user = User::create([
            'company_id' => $data['company_id'] ?? null,
            // Penanda boleh switch perusahaan HANYA boleh di-set oleh Developer.
            'can_switch_company' => auth()->user()->isDeveloper() ? $request->boolean('can_switch_company') : false,
            'name'       => $data['name'],
            'username'   => $data['username'],
            'email'      => $data['email'],
            'password'   => Hash::make($data['password']),
            'phone'      => $data['phone'] ?? null,
            'is_active'  => true,
        ]);

        $user->assignRole($data['role']);
        $this->syncVendorFlag($user, $request->boolean('is_vendor'), strtolower($data['role']) === 'teknisi');
        return redirect()->route('users.index')->with('success', "User {$user->name} berhasil ditambahkan.");
    }

    /**
     * Tandai/lepas user teknisi sebagai VENDOR. Dicentang → buat/aktifkan record
     * Vendor bertaut user_id; tidak dicentang / bukan teknisi → nonaktifkan (jangan
     * hapus agar histori bagi hasil & pencairan tetap utuh).
     */
    private function syncVendorFlag(User $user, bool $isVendor, bool $isTeknisi): void
    {
        // Vendor teknisi = KANONIK di DB A (mysql) agar konsisten lintas-perusahaan.
        $vendor = \App\Models\Vendor::on('mysql')->where('user_id', $user->id)->first();
        if ($isTeknisi && $isVendor) {
            if ($vendor) {
                $vendor->update(['is_active' => true]);
            } else {
                $v = new \App\Models\Vendor([
                    'user_id'              => $user->id,
                    'name'                 => $user->name,
                    'owner_name'           => $user->name,
                    'phone'                => $user->phone,
                    'email'                => $user->email,
                    'profit_share_percent' => 0,
                    'is_active'            => true,
                ]);
                $v->setConnection('mysql')->save();
            }
        } elseif ($vendor) {
            $vendor->update(['is_active' => false]);
            // Fix 7: pencairan pending saat vendor dinonaktifkan → tolak otomatis
            // supaya tak menggantung (vendor kehilangan akses menu).
            \App\Models\VendorWithdrawal::where('vendor_id', $vendor->id)
                ->where('status', \App\Models\VendorWithdrawal::STATUS_PENDING)
                ->update([
                    'status'      => \App\Models\VendorWithdrawal::STATUS_REJECTED,
                    'notes'       => 'Otomatis ditolak: vendor dinonaktifkan.',
                    'approved_by' => auth()->id(),
                    'approved_at' => now(),
                ]);
        }
    }

    public function show(User $user)
    {
        return redirect()->route('users.edit', $user);
    }

    public function edit(User $user)
    {
        $this->abortIfDeveloperProtected($user);
        // Sertakan Administrator bila user ini memang sudah Administrator, agar form
        // non-Developer tidak diam-diam menurunkan role-nya saat disimpan.
        $roles = $this->availableRoles($user->hasRole('Administrator'));
        $isVendor = \App\Models\Vendor::on('mysql')->where('user_id', $user->id)->where('is_active', true)->exists();
        return view('users.edit', compact('user', 'roles', 'isVendor'));
    }

    public function update(Request $request, User $user)
    {
        $this->abortIfDeveloperProtected($user);
        $data = $request->validate([
            'name'       => 'required|string',
            'username'   => 'required|string|max:100|unique:users,username,' . $user->id,
            'email'      => 'required|email|unique:users,email,' . $user->id,
            'phone'      => 'nullable|string',
            'role'       => 'required|exists:roles,name',
            'company_id' => 'nullable|integer|in:1,2',
            'can_switch_company' => 'nullable|boolean',
            'is_vendor'  => 'nullable|boolean',
        ]);

        if (User::isDeveloperRoleName($data['role']) && !$this->canAssignDeveloperRole()) {
            return back()->withInput()->with('error', 'Anda tidak memiliki izin untuk menetapkan role Developer.');
        }
        // Menjadikan user Administrator hanya boleh oleh Developer. User yang SUDAH
        // Administrator boleh disimpan dengan role tetap Administrator (tidak menaikkan hak).
        if ($this->isAdministratorRoleName($data['role'])
            && !$user->hasRole('Administrator')
            && !$this->canAssignDeveloperRole()) {
            return back()->withInput()->with('error', 'Hanya Developer yang dapat menetapkan role Administrator.');
        }

        $isVendor = $request->boolean('is_vendor');
        unset($data['is_vendor']);

        // Penanda boleh switch perusahaan HANYA boleh diubah oleh Developer; selain itu preserve.
        if (auth()->user()->isDeveloper()) {
            $data['can_switch_company'] = $request->boolean('can_switch_company');
        } else {
            unset($data['can_switch_company']);
        }

        if ($request->filled('password')) {
            $request->validate(['password' => 'string|min:8|confirmed']);
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);
        $user->syncRoles([$data['role']]);
        $this->syncVendorFlag($user, $isVendor, strtolower($data['role']) === 'teknisi');
        return redirect()->route('users.index')->with('success', 'User berhasil diperbarui.');
    }

    /**
     * Halaman akses tambahan per-user: beri user permission di LUAR akses role-nya.
     * Permission yang sudah didapat dari role ditampilkan terkunci (inherited),
     * sedangkan permission tambahan (direct) dapat dicentang di sini.
     */
    public function accessEdit(User $user)
    {
        $this->abortIfDeveloperProtected($user);

        $menuPermissions = RoleController::menuPermissions();
        $inherited = $user->getPermissionsViaRoles()->pluck('name')->toArray();
        $direct    = $user->getDirectPermissions()->pluck('name')->toArray();

        $hideNominal = (bool) $user->hide_nominal;

        return view('users.access', compact('user', 'menuPermissions', 'inherited', 'direct', 'hideNominal'));
    }

    /**
     * Simpan permission tambahan (direct) milik user. Hanya menyimpan akses di LUAR
     * role: permission yang sudah diwariskan role di-strip agar direct murni "ekstra".
     */
    public function accessUpdate(Request $request, User $user)
    {
        $this->abortIfDeveloperProtected($user);

        $selected = array_values(array_intersect(
            $request->input('permissions', []),
            RoleController::allManagedPermissionNames()
        ));

        // Akses Edit selalu menyertakan akses Lihat (tak bisa edit tanpa membuka menunya).
        foreach ($selected as $permName) {
            if (str_ends_with($permName, '.edit')) {
                $base = substr($permName, 0, -strlen('.edit'));
                if (in_array($base, RoleController::allPermissionNames(), true) && !in_array($base, $selected, true)) {
                    $selected[] = $base;
                }
            }
        }

        // Pastikan semua permission ada di DB.
        foreach ($selected as $permName) {
            \App\Models\Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
        }

        // Buang permission yang sudah diwariskan dari role → direct hanya menyimpan EKSTRA.
        $inherited = $user->getPermissionsViaRoles()->pluck('name')->toArray();
        $selected  = array_values(array_diff($selected, $inherited));

        $user->syncPermissions($selected);

        // Akses khusus: sensor nominal (sembunyikan semua nilai Rupiah untuk user ini).
        $user->update(['hide_nominal' => $request->boolean('hide_nominal')]);

        // Bersihkan cache Spatie agar perubahan langsung berlaku.
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return redirect()->route('users.index')
            ->with('success', "Akses tambahan untuk {$user->name} berhasil diperbarui.");
    }

    /**
     * Reset PIN kunci layar milik user (admin): kosongkan lock_pin agar user
     * DIPAKSA membuat PIN baru saat login berikutnya. Dipakai saat user lupa PIN.
     * Admin tidak menentukan PIN baru (demi keamanan) — user yang set sendiri.
     */
    public function resetLockPin(User $user)
    {
        $this->abortIfDeveloperProtected($user);

        $user->forceFill([
            'lock_pin'        => null,
            'lock_pin_set_at' => null,
        ])->save();

        return back()->with('success', "PIN kunci layar {$user->name} telah direset. User akan diminta membuat PIN baru saat login.");
    }

    /**
     * Admin menetapkan PIN kunci layar untuk user (6 digit + konfirmasi).
     * Dipakai di halaman Akses user. Hanya untuk user admin (bukan portal).
     */
    public function setLockPin(Request $request, User $user)
    {
        $this->abortIfDeveloperProtected($user);

        $request->validateWithBag('setlockpin', [
            'pin'              => ['required', 'digits:6'],
            'pin_confirmation' => ['required', 'same:pin'],
        ], [
            'pin.required'          => 'PIN wajib diisi.',
            'pin.digits'            => 'PIN harus 6 digit angka.',
            'pin_confirmation.same' => 'Konfirmasi PIN tidak sama.',
        ]);

        $user->forceFill([
            'lock_pin'        => \Illuminate\Support\Facades\Hash::make($request->input('pin')),
            'lock_pin_set_at' => now(),
        ])->save();

        return back()->with('success', "PIN kunci layar {$user->name} berhasil disetel.");
    }

    public function destroy(User $user)
    {
        $this->abortIfDeveloperProtected($user);
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Tidak bisa hapus akun sendiri.');
        }
        $user->delete();
        return redirect()->route('users.index')->with('success', 'User dihapus.');
    }

    public function toggle(User $user)
    {
        $this->abortIfDeveloperProtected($user);
        $user->update(['is_active' => !$user->is_active]);
        return back()->with('success', 'Status user diperbarui.');
    }

    public function impersonate(Request $request, User $user)
    {
        $developer = $request->user();

        // Bahkan non-Developer yang somehow lolos canStartFrom tidak boleh impersonate Developer.
        if ($user->isDeveloper() && !$developer->isDeveloper()) {
            abort(403, 'Tidak boleh login sebagai user Developer.');
        }

        if (!$this->userImpersonation->canStartFrom($developer)) {
            abort(403);
        }

        if ($user->id === $developer->id) {
            return back()->with('error', 'Tidak bisa login sebagai akun sendiri.');
        }

        if (!$user->is_active) {
            return back()->with('error', 'User nonaktif tidak bisa digunakan untuk login sebagai user.');
        }

        $this->developerRoleContext->clear();
        $this->userImpersonation->start($developer, $user);
        $request->session()->regenerate();

        return redirect()->route('dashboard')
            ->with('success', "Sekarang masuk sebagai {$user->name}.");
    }

    private function availableRoles(bool $keepAdministrator = false)
    {
        $roles = Role::all();
        if (!$this->canAssignDeveloperRole()) {
            $roles = $roles->reject(fn($r) => User::isDeveloperRoleName($r->name));
            // Administrator hanya bisa dipilih oleh Developer.
            if (!$keepAdministrator) {
                $roles = $roles->reject(fn($r) => $this->isAdministratorRoleName($r->name));
            }
        }
        return $roles->values();
    }

    private function isAdministratorRoleName(?string $name): bool
    {
        return strcasecmp((string) $name, 'Administrator') === 0;
    }

    /**
     * Cek apakah current user boleh meng-assign role Developer ke user lain.
     *
     * Logika: user harus benar-benar Developer DAN tidak sedang acting sebagai
     * role lain (context switched). Saat Developer sedang acting sebagai
     * Administrator/CS/dll, capability dia di-batasi sesuai role tsb —
     * termasuk tidak boleh memberi Developer ke orang lain.
     */
    private function canAssignDeveloperRole(): bool
    {
        $user = auth()->user();
        if (!$user || !$user->isDeveloper()) return false;
        // Kalau sedang dalam mode "switch context" ke role lain → batasi
        return !$this->developerRoleContext->isActingAsRole($user);
    }

    /**
     * Lindungi user Developer dari modifikasi oleh non-Developer.
     *
     * Tanpa guard ini, admin non-Developer bisa:
     *  - Edit user Developer → form tidak menampilkan Developer di dropdown role
     *    → submit → role ter-sync ke role lain → Developer ter-downgrade.
     *  - Hapus / nonaktifkan / impersonate user Developer.
     *
     * Hanya Developer yang boleh mengelola sesama Developer.
     */
    private function abortIfDeveloperProtected(User $user): void
    {
        if ($user->isDeveloper() && !auth()->user()->isDeveloper()) {
            abort(403, 'Hanya Developer yang boleh mengelola user Developer.');
        }
    }

    public function leaveImpersonation(Request $request)
    {
        if (!$this->userImpersonation->isImpersonating()) {
            return redirect()->route('dashboard')
                ->with('warning', 'Mode login sebagai user tidak sedang aktif.');
        }

        $this->developerRoleContext->clear();
        $impersonator = $this->userImpersonation->stop();

        if (!$impersonator) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['login' => 'Akun Developer asal tidak ditemukan. Silakan login kembali.']);
        }

        $request->session()->regenerate();

        return redirect()->route('dashboard')
            ->with('success', "Kembali ke akun {$impersonator->name}.");
    }
}
