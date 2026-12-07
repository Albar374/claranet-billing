<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Webhook payment gateway & logout tidak kirim/perlu CSRF — exclude dari validasi
        $middleware->validateCsrfTokens(except: [
            'webhook/*',
            'logout',
            'pelanggan-logout',
        ]);

        // Trust proxies — penting kalau ada reverse proxy/Cloudflare/Nginx di depan.
        // Tanpa ini, $request->ip() akan return IP proxy (mis. 172.16.x.x dari LiteSpeed)
        // bukan IP client asli → rate limiter & log jadi salah. Pakai '*' untuk trust
        // semua proxy (aman karena server cloud biasanya di belakang LB internal).
        // Bisa di-restrict via TRUSTED_PROXIES env (comma-separated) untuk production strict.
        $middleware->trustProxies(
            at: env('TRUSTED_PROXIES', '*'),
            headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_HOST
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_PORT
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO
                | \Illuminate\Http\Request::HEADER_X_FORWARDED_AWS_ELB
        );

        // Deteksi perusahaan dari user yang login & atur DB context per request.
        // WAJIB jalan SEBELUM SubstituteBindings agar route-model binding pakai DB yang benar
        // (mis. admin Perusahaan B edit/delete Mikrotik → device dicari di mysql_b, bukan mysql).
        $middleware->web([
            \App\Http\Middleware\SetCompanyContext::class,
            // Sensor Nominal: blok export/cetak/PDF dokumen keuangan utk user tersensor.
            \App\Http\Middleware\GuardNominalExport::class,
        ]);
        $middleware->priority([
            \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Auth\Middleware\Authenticate::class,
            \App\Http\Middleware\SetCompanyContext::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
            \Illuminate\Contracts\Session\Middleware\AuthenticatesSessions::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \Illuminate\Auth\Middleware\AuthenticateSession::class,
            \Illuminate\Auth\Middleware\Authorize::class,
        ]);

        $middleware->alias([
            'menu.access'       => \App\Http\Middleware\CheckMenuAccess::class,
            'portal'            => \App\Http\Middleware\CheckPortalAccess::class,
            'app.licensed'      => \App\Http\Middleware\CheckApplicationLicense::class,
            'customer.auth'     => \App\Http\Middleware\CustomerAuth::class,
            'portal.session'    => \App\Http\Middleware\CustomerPortalSessionExpiry::class,
            'no.cache'          => \App\Http\Middleware\PreventBackHistory::class,
            'api.company'       => \App\Http\Middleware\ApiCompanyContext::class,
            'service.key'       => \App\Http\Middleware\EnsureServiceKey::class,
            'staff.user'        => \App\Http\Middleware\EnsureStaffUser::class,
            'branch.guard'      => \App\Http\Middleware\BranchGuard::class, // MULTI CABANG
            'role'              => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission'        => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission'=> \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Tangani file upload terlalu besar → redirect back dengan pesan error (bukan halaman 419)
        $exceptions->render(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, $request) {
            return back()->withInput()->withErrors([
                'photo' => 'Ukuran file yang diupload terlalu besar. Maksimum total upload adalah 32MB per file.',
            ]);
        });

        // CSRF token mismatch (419 Page Expired). CATATAN PENTING: di Laravel 11/12,
        // Handler::prepareException() mengonversi TokenMismatchException → HttpException(419)
        // SEBELUM render-callback dijalankan, sehingga closure bertipe TokenMismatchException
        // TIDAK PERNAH terpanggil (dead code). Karena itu kita tangkap HttpException status 419.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, $request) {
            if ($e->getStatusCode() !== 419) {
                return null; // bukan CSRF — biarkan penanganan default
            }

            if ($request->routeIs('logout') || $request->is('logout')) {
                \Illuminate\Support\Facades\Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect('/login');
            }

            // Submit form login dengan token basi (halaman login dibiarkan terbuka lama lalu
            // sesi/token kedaluwarsa). Belum ada sesi login yg "berakhir" dari sudut user —
            // jadi jangan tampilkan error menakutkan. Segarkan token & minta login ulang dengan
            // pesan netral + pertahankan username supaya tidak perlu ketik ulang.
            if ($request->routeIs('login') || $request->is('login')) {
                $request->session()->regenerateToken();
                return redirect('/login')
                    ->withInput($request->except('password', 'captcha', 'cf-turnstile-response'))
                    ->with('info', 'Halaman login sudah diperbarui karena dibiarkan terlalu lama. Silakan masuk kembali.');
            }

            return redirect()->back()->withInput()->withErrors([
                'csrf' => 'Sesi Anda telah berakhir. Silakan muat ulang halaman dan coba lagi.',
            ]);
        });
    })->create();
