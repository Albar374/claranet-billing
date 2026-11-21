<?php

namespace App\Http\Middleware;

use App\Services\LicenseService;
use Closure;
use Illuminate\Http\Request;

class CheckApplicationLicense
{
    private const ALLOWED_ROUTES = [
        'update.index',
        'update.settings',
        'update.check',
        'logout',
        'settings.update',
    ];

    public function __construct(private LicenseService $licenseService)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $routeName = $request->route()?->getName();

        if ($routeName && in_array($routeName, self::ALLOWED_ROUTES, true)) {
            return $next($request);
        }

        $status = $this->licenseService->status();
        if ($status['valid'] ?? false) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $status['message'] ?? 'Lisensi aplikasi tidak valid.',
                'status'  => 'license_invalid',
            ], 423);
        }

        return redirect()
            ->route('update.index')
            ->with('error', $status['message'] ?? 'Lisensi aplikasi tidak valid. Silakan perbarui token GitHub lisensi.');
    }
}
