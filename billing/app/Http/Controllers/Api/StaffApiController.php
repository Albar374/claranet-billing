<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Http\Controllers\Controller;
use App\Http\Controllers\RoleController;
use App\Models\User;
use App\Services\AbsensiService;
use App\Services\HrAccess;
use App\Services\HrCorrectionService;
use App\Services\ActivityLogger;
use App\Services\DeveloperRoleContextService;
use App\Support\WebMenu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Aplikasi Android staf (MySkynet): login akun billing + daftar fitur yang boleh
 * dipakai user (portal teknisi, absensi saya, HR management). Pelanggan memakai
 * aplikasi & API terpisah (/api/pelanggan).
 */
class StaffApiController extends Controller
{
    use CompressesImageUpload;

    public const TOKEN_NAME = 'staff-app';
    public const SSO_CACHE  = 'staff_app_sso:';

    // ── Auth ─────────────────────────────────────────────────────────────────
    public function login(Request $request)
    {
        $data = $request->validate([
            'login'    => 'required|string|max:255',
            'password' => 'required|string|max:255',
            'device'   => 'nullable|string|max:100',
        ]);

        // Sama seperti login web: maks 5 percobaan per 2 menit per IP + login.
        $key = 'staff_login_' . sha1($request->ip() . '|' . strtolower($data['login']));
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'login' => 'Terlalu banyak percobaan login. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.',
            ]);
        }

        $field = str_contains($data['login'], '@') ? 'email' : 'username';
        $user  = User::where($field, $data['login'])->first();
        if (!$user || !$user->is_active || !Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 120);
            ActivityLogger::logLoginFailed($data['login'], 'Aplikasi staf: kredensial salah');
            \App\Support\Features\Security\LoginAudit::recordStaffApp($user, false, $request, $data['login']); // KEAMANAN LOGIN: riwayat (no-op bila mati)
            throw ValidationException::withMessages(['login' => 'Username/email atau password salah.']);
        }
        RateLimiter::clear($key);
        // KEAMANAN LOGIN: akun yang sedang terkunci (gagal login berulang) juga ditolak di aplikasi staf (no-op bila fitur kunci mati).
        if ($lock = \App\Support\Features\Security\Lockout::activeLock($user)) {
            return response()->json(['message' => 'Akun terkunci sementara karena terlalu banyak percobaan login. Coba lagi dalam ' . \App\Support\Features\Security\Lockout::minutesLeft($lock) . ' menit.'], 423);
        }

        $features = self::features($user);
        if (!in_array(true, $features, true)) {
            return response()->json(['message' => 'Akun Anda tidak memiliki akses ke aplikasi staf.'], 403);
        }

        // Satu sesi aplikasi per akun: login baru menutup sesi aplikasi lama.
        $user->tokens()->where('name', self::TOKEN_NAME)->delete();
        $token = $user->createToken(self::TOKEN_NAME)->plainTextToken;

        $user->update(['last_login' => now(), 'last_login_ip' => $request->ip()]);
        ActivityLogger::logLogin($user, 'Login aplikasi staf' . (!empty($data['device']) ? " ({$data['device']})" : ''));
        \App\Support\Features\Security\LoginAudit::recordStaffApp($user, true, $request, $data['login']); // KEAMANAN LOGIN: riwayat + peringatan perangkat baru (no-op bila mati)

        return response()->json(['token' => $token] + $this->mePayload($user));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Logout berhasil.']);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        abort_unless($user->is_active, 403, 'Akun Anda dinonaktifkan.');

        return response()->json($this->mePayload($user));
    }

    private function mePayload(User $user): array
    {
        $features = self::features($user);
        $employee = $features['absensi'] ? AbsensiService::profileFor($user) : null;
        // Slip Gaji (aplikasi): cukup punya profil karyawan — slip lama tetap bisa dilihat walau
        // profil kini dibebaskan absen. Tidak ikut features() agar tidak membuka akses login aplikasi.
        $features['payslip'] = Schema::hasTable('hr_payslips') && ($employee ?? HrAccess::employeeOf($user)) !== null;
        // Kasbon (aplikasi): karyawan terdaftar & tabel kasbon sudah dimigrasi.
        $features['kasbon'] = Schema::hasTable('hr_loans') && ($employee ?? HrAccess::employeeOf($user)) !== null;
        // Saldo cuti & Data Kepegawaian (aplikasi): karyawan terdaftar & tabel Data HR sudah dimigrasi.
        $features['leave_balance'] = Schema::hasTable('hr_leave_balances') && ($employee ?? HrAccess::employeeOf($user)) !== null;
        $features['employment'] = Schema::hasTable('hr_employee_contracts') && ($employee ?? HrAccess::employeeOf($user)) !== null;
        // CCTV (aplikasi): config cctv aktif & punya salah satu permission CCTV.
        $features['cctv'] = StaffCctvApiController::allowed($user);

        return [
            'user' => [
                'id'       => $user->id,
                'name'     => $user->name,
                'username' => $user->username,
                'email'    => $user->email,
                'phone'    => $user->phone,
                'roles'    => $user->getRoleNames()->values(),
                'avatar'   => $user->avatar ? storage_url($user->avatar) : null,
                'employee_code' => $employee?->employee_code,
                'title'    => $employee?->position?->name ?? $employee?->title,
                'department' => $employee?->department?->name,
                'coordinator_level' => $employee?->coordinator_level,
            ],
            'features' => $features,
            'hr' => $features['hr'] ? [
                'leaves'       => self::canMenu($user, 'absensi.leaves.index'),
                'leaves_edit'  => self::canEdit($user, 'absensi.leaves.index'),
                'employees'    => self::canMenu($user, 'absensi.employees.index'),
                'records'      => self::canMenu($user, 'absensi.records.index'),
            ] : null,
            'server_time' => now()->toIso8601String(),
        ];
    }

    // ── Menu billing (web) di aplikasi ───────────────────────────────────────
    /** Menu sidebar web milik user — isi & penyaringan role sama persis dengan web. */
    public function menu(Request $request)
    {
        return response()->json(WebMenu::forApp($request->user()));
    }

    /**
     * Tiket sekali-pakai (2 menit) agar WebView aplikasi bisa membuka halaman web billing
     * tanpa login ulang: aplikasi membuka url hasil ini → /app/sso/{token} → sesi web.
     */
    public function webSession(Request $request)
    {
        $data = $request->validate(['path' => 'nullable|string|max:2000']);
        $user = $request->user();

        $token = Str::random(64);
        Cache::put(self::SSO_CACHE . $token, [
            'user_id' => $user->id,
            'path'    => self::safePath($data['path'] ?? null),
        ], now()->addMinutes(2));

        // `path` dipakai aplikasi dengan alamat servernya sendiri (bisa beda dari APP_URL, mis. IP LAN).
        // Login web lewat tiket ini tidak melewati halaman /login (Turnstile/captcha).
        return response()->json(['url' => url('/app/sso/' . $token), 'path' => '/app/sso/' . $token, 'expires_in' => 120]);
    }

    /** Path relatif aman untuk redirect (tolak URL luar / protocol-relative). */
    public static function safePath(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')
            || str_contains($path, '\\') || preg_match('/[\x00-\x1F\x7F]/', $path)) {
            return null;
        }

        return $path;
    }

    /** Ganti password akun sendiri dari aplikasi (aturan sama dengan Profil web). */
    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password'         => 'required|string|min:8|max:255|confirmed',
        ], [
            'password.min'       => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak sama.',
        ]);

        $user = $request->user();
        $key  = 'staff_pwd_' . $user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'current_password' => 'Terlalu banyak percobaan. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.',
            ]);
        }
        if (!Hash::check($data['current_password'], $user->password)) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['current_password' => 'Password saat ini tidak sesuai.']);
        }
        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'Password baru harus berbeda dari password saat ini.']);
        }
        RateLimiter::clear($key);

        $user->update(['password' => Hash::make($data['password'])]);

        // Sama seperti Profil web: keluarkan sesi lain — token lain & semua sesi web
        // (termasuk browser). Sesi aplikasi yang dipakai sekarang tetap aktif.
        $current = $request->user()->currentAccessToken();
        $user->tokens()->when($current?->id, fn ($q, $id) => $q->where('id', '!=', $id))->delete();
        if (config('session.driver') === 'database') {
            try {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            } catch (\Throwable) {
                // tabel sesi tidak tersedia — lewati
            }
        }
        ActivityLogger::log('auth', 'change_password', 'Ganti password lewat aplikasi staf');

        return response()->json(['message' => 'Password berhasil diubah. Sesi di perangkat lain telah dikeluarkan.']);
    }

    /** Ganti foto profil (sama dengan Profil web: kolom users.avatar, disk public/avatars). */
    public function updateAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:png,jpg,jpeg,webp|max:5120',
        ], [
            'avatar.required' => 'Pilih foto terlebih dahulu.',
            'avatar.image'    => 'File harus berupa gambar.',
            'avatar.mimes'    => 'Format foto harus JPG, PNG, atau WEBP.',
            'avatar.max'      => 'Ukuran foto maksimal 5 MB.',
        ]);

        $user = $request->user();
        $old  = $user->avatar;
        $path = $this->storeUpload($request->file('avatar'), 'avatars', 'public', 640, 82);
        $user->update(['avatar' => $path]);
        if ($old && $old !== $path && Storage::disk('public')->exists($old)) {
            Storage::disk('public')->delete($old);
        }
        ActivityLogger::log('profile', 'update_avatar', 'Ganti foto profil lewat aplikasi staf');

        return response()->json(['message' => 'Foto profil diperbarui.'] + $this->mePayload($user->fresh()));
    }

    /** Hapus foto profil (kembali ke inisial). */
    public function deleteAvatar(Request $request)
    {
        $user = $request->user();
        if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
            Storage::disk('public')->delete($user->avatar);
        }
        $user->update(['avatar' => null]);
        ActivityLogger::log('profile', 'delete_avatar', 'Hapus foto profil lewat aplikasi staf');

        return response()->json(['message' => 'Foto profil dihapus.'] + $this->mePayload($user->fresh()));
    }

    // ── Hak akses ────────────────────────────────────────────────────────────
    /** Fitur aplikasi yang boleh dipakai user. */
    public static function features(User $user): array
    {
        $user->loadMissing('roles');
        $isTeknisi = $user->isDeveloper() || $user->portalType() === 'teknisi'
            || $user->roles->contains(fn ($r) => strcasecmp($r->name, 'teknisi') === 0);

        $absensi = false;
        if (AbsensiService::isEligible($user)) {
            $absensi = AbsensiService::profileFor($user)->is_active;
        }

        return [
            'teknisi' => $isTeknisi,
            'absensi' => $absensi,
            'hr'      => self::canMenu($user, 'absensi.index') || self::canMenu($user, 'absensi.leaves.index'),
            // Menyetujui koreksi / reimbursement (koordinator, HR, finance, super).
            'approval' => HrAccess::isSuper($user) || HrAccess::isCoordinator(HrAccess::employeeOf($user))
                || HrCorrectionService::canReview($user) || HrAccess::isFinance($user) || HrAccess::isHr($user),
            // Menu billing web (sesuai role) — semua akun billing yang punya menu boleh masuk aplikasi.
            'menu' => !empty(WebMenu::forApp($user)['sections']),
        ];
    }

    /** Sama dengan CheckMenuAccess: developer & Administrator bebas, portal-only tidak ke menu admin. */
    public static function canMenu(User $user, string $permission): bool
    {
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($user) || $user->hasRole('Administrator')) {
            return true;
        }
        if ($user->isPortalOnly()) {
            return false;
        }

        return $ctx->canAccessPermission($user, $permission);
    }

    /** Akses tulis ("{menu}.edit") bila menu tsb mendukung pembedaan Lihat/Edit. */
    public static function canEdit(User $user, string $permission): bool
    {
        if (!self::canMenu($user, $permission)) {
            return false;
        }
        $ctx  = app(DeveloperRoleContextService::class);
        $edit = RoleController::editPermissionName($permission);
        if ($ctx->canUseDeveloperBypass($user) || $user->hasRole('Administrator')
            || !in_array($edit, RoleController::allEditPermissionNames(), true)) {
            return true;
        }

        return $ctx->canAccessPermission($user, $edit);
    }
}
