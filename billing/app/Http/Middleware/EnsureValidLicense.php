<?php

namespace App\Http\Middleware;

use App\Services\GithubLicenseService;
use Closure;
use Illuminate\Http\Request;

class EnsureValidLicense
{
    private const EXEMPT_ROUTE_NAMES = [
        'logout',
        'license.recover.form',
        'license.recover',
        'storage.file',
        'webhook.midtrans',
        'webhook.xendit',
        'webhook.doku',
    ];

    public function __construct(private GithubLicenseService $licenseService)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        if ($request->is('up')) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();
        if ($routeName && in_array($routeName, self::EXEMPT_ROUTE_NAMES, true)) {
            return $next($request);
        }

        $license = $this->licenseService->status();

        if (!$license['locked']) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Aplikasi dikunci karena lisensi GitHub tidak valid.',
                'license' => $license,
            ], 423);
        }

        return response()->view('license.locked', [
            'license' => $license,
        ], 423);
    }
}
