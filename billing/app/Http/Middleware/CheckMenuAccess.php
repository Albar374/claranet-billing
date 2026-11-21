<?php
namespace App\Http\Middleware;

use App\Http\Controllers\RoleController;
use App\Services\DeveloperRoleContextService;
use App\Services\LicenseService;
use Closure;
use Illuminate\Http\Request;

class CheckMenuAccess
{
    // Routes always accessible regardless of permissions
    private const ALWAYS_ALLOWED = [
        'dashboard',
        'profile', 'profile.update', 'profile.password', 'profile.avatar', 'profile.avatar.delete',
        'developer.role-context.store', 'developer.role-context.destroy',
        'developer.impersonation.leave',
        // Switch perusahaan A/B — self-gated (canSwitchCompany) di CompanySwitchController.
        'company.switch',
        // Endpoint polling background yang dipanggil layout admin di SETIAP halaman (30 detik).
        // Hanya mengembalikan 2 angka hitungan + trigger markOverdue; aman utk semua admin login.
        'api.billing-sync',
    ];

    /**
     * Peta alias route→permission untuk route yang namanya TIDAK sepadan dengan
     * permission induknya, sehingga resolver segmen (getRequiredPermission) gagal
     * memetakannya dan route jadi "fail-open" (bisa diakses semua staf admin).
     *
     * Key = prefix nama route (match persis ATAU diikuti "."), Value = permission yang wajib dimiliki.
     * Semua target WAJIB permission yang benar-benar terdaftar (RoleController::menuPermissions()).
     */
    private const PERMISSION_ALIASES = [
        'kemitraan.reseller'             => 'kemitraan.resellers',          // kemitraan.reseller.* (CRUD, saldo, withdrawal, kwitansi)
        'customers_reseller'             => 'kemitraan.customers',          // customers_reseller.* (detail/edit/hapus pelanggan reseller)
        'kemitraan.customer'             => 'kemitraan.customers',          // kemitraan.customer.* (buat/detail via reseller)
        'kemitraan.search-customers'     => 'kemitraan.customers',
        // Catatan: regionals, kemitraan.revenue-report, kemitraan.free-customer-report kini
        // jadi permission menu tingkat-pertama (lihat RoleController::menuPermissions), tak perlu alias.
        'sales.requests'                 => 'installation-requests.index',  // request pelanggan dari sales → pipeline pemasangan
        'ai-assistant'                   => 'ai-settings.index',            // AI Assistant chat (run_sql/OLT CLI) = area yg sama dgn config AI
        'waba'                           => 'whatsapp.index',               // WhatsApp Business API integrasi
        'absensi.documents'              => 'absensi.employees.index',      // dokumen karyawan (unggah/unduh/hapus) = menu Karyawan
    ];

    public function __construct(
        private DeveloperRoleContextService $developerRoleContext,
    ) {
    }

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user) return $next($request);

        // Role portal murni (Reseller/Teknisi/Gudang tanpa role lain) tidak boleh akses
        // halaman admin — redirect ke portal masing-masing. Profil tetap boleh diakses.
        // Logika ini konsisten dengan LoginController::login().
        if ($user->isPortalOnly()) {
            $routeName = $request->route()?->getName();
            $shared    = ['profile', 'profile.update', 'profile.password', 'profile.avatar', 'profile.avatar.delete'];
            if (!in_array($routeName, $shared, true)) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Akses portal.'], 403);
                }
                return redirect($user->portalRedirectPath());
            }
        }

        // Developer bypasses all permission checks
        if ($this->developerRoleContext->canUseDeveloperBypass($user)) return $next($request);

        // Administrator has full admin access (same as Developer) but cannot impersonate or switch role context
        if ($user->hasRole('Administrator')) return $next($request);

        $routeName = $request->route()?->getName();
        if (!$routeName) return $next($request);

        // Always allow these routes
        if (in_array($routeName, self::ALWAYS_ALLOWED)) return $next($request);

        // If license is invalid, always allow access to update/license recovery page.
        if (str_starts_with($routeName, 'update.')) {
            $licenseStatus = app(LicenseService::class)->status();
            if (!($licenseStatus['valid'] ?? false)) {
                return $next($request);
            }
        }

        $required = $this->getRequiredPermission($routeName);

        // No specific permission needed for this route
        if ($required === null) return $next($request);

        if (!$this->developerRoleContext->canAccessPermission($user, $required)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Akses ditolak.'], 403);
            }
            return redirect()->route('dashboard')
                ->with('error', 'Anda tidak memiliki akses ke halaman tersebut.');
        }

        // Gating akses EDIT: aksi tulis standar (create/store/edit/update/destroy) wajib
        // punya permission "{menu}.edit". Role dengan akses "Lihat" saja ditolak menulis.
        $editRequired = $this->getRequiredEditPermission($routeName, $required);
        if ($editRequired !== null
            && !$this->developerRoleContext->canAccessPermission($user, $editRequired)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Anda hanya memiliki akses lihat.'], 403);
            }
            return redirect()->back()
                ->with('error', 'Anda hanya memiliki akses lihat pada menu ini.');
        }

        return $next($request);
    }

    /**
     * Permission Edit yang diwajibkan untuk route ini, atau null bila bukan aksi tulis
     * standar / menu tidak mendukung Edit. Sengaja konservatif (hanya verb resource
     * baku) agar endpoint baca ber-metode POST (filter/export/pencarian) tidak ikut terblokir.
     */
    private function getRequiredEditPermission(string $routeName, string $readPermission): ?string
    {
        $last = last(explode('.', $routeName));
        if (!in_array($last, ['create', 'store', 'edit', 'update', 'destroy'], true)) {
            return null;
        }

        $editPerm = RoleController::editPermissionName($readPermission);
        if (!in_array($editPerm, RoleController::allEditPermissionNames(), true)) {
            return null;
        }

        return $editPerm;
    }

    /**
     * Determine the required permission for a given route name.
     * Strategy: try progressively shorter sub-paths until a nav permission matches.
     *
     * Examples:
     *   customers.show       → customers.index
     *   settings.zones.edit  → settings.zones
     *   settings.logo.upload → settings.index
     *   inventory.sn.delete  → inventory.index
     *   inventory.damaged    → inventory.damaged  (exact match)
     */
    private function getRequiredPermission(string $routeName): ?string
    {
        $navPerms = RoleController::allPermissionNames();

        // 1. Exact match
        if (in_array($routeName, $navPerms)) return $routeName;

        // 1b. Alias eksplisit — tutup route yang namanya tak sepadan dgn permission induknya
        //     (dicek SEBELUM penyingkatan segmen agar tidak jatuh ke null / fail-open).
        foreach (self::PERMISSION_ALIASES as $prefix => $permission) {
            if ($routeName === $prefix || str_starts_with($routeName, $prefix . '.')) {
                return $permission;
            }
        }

        // 2. Try progressively shorter sub-paths + .index
        $parts = explode('.', $routeName);
        while (count($parts) > 1) {
            array_pop($parts);
            $exact = implode('.', $parts);

            // Exact sub-path match (e.g. settings.zones)
            if (in_array($exact, $navPerms)) return $exact;

            // Sub-path + .index (e.g. customers.index)
            $indexed = $exact . '.index';
            if (in_array($indexed, $navPerms)) return $indexed;
        }

        // 3. Single segment + .index (e.g. "customers" → "customers.index")
        $indexed = $parts[0] . '.index';
        if (in_array($indexed, $navPerms)) return $indexed;

        // 4. Exact single segment (e.g. "dashboard")
        if (in_array($parts[0], $navPerms)) return $parts[0];

        return null;
    }
}
