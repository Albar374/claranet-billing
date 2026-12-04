<?php

namespace App\AppModules;

use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Teruskan aksi tulis dari aplikasi ke route web ASLI sebagai sub-request internal,
 * sehingga validasi, service, log aktivitas, sinkron Mikrotik, notifikasi WA, dll.
 * berjalan persis seperti submit form web.
 *
 * Cara kerja:
 *  - Request internal dibuat ke URL route web (method spoofing `_method` untuk PUT/PATCH/DELETE),
 *    header `Accept: application/json` agar validasi gagal → 422 JSON.
 *  - Store sesi BARU khusus sub-request; user API dipasang di guard `web`; token CSRF sesi
 *    diisi dulu lalu dikirim sebagai `_token` → ValidateCsrfToken lolos dengan jalur normal
 *    (tanpa mengecualikan route). Semua middleware route (auth, CheckMenuAccess,
 *    SetCompanyContext, binding) tetap jalan lewat HTTP Kernel.
 *  - Setelah selesai: request container, router, guard, sesi, & koneksi DB dipulihkan,
 *    dan file sesi sementara dihapus.
 */
class WebProxy
{
    /**
     * $files: [input => UploadedFile | UploadedFile[]] — daftar file (field `multiple`) diteruskan apa adanya
     * sehingga controller web menerima `input[]` (`$request->file('input')` = array).
     *
     * @return array{status:int, ok:bool, message:?string, errors:array, redirect:?string, data:?array}
     */
    public static function call(User $user, string $route, array $params = [], array $input = [], array $files = [], string $method = 'POST', bool $json = true): array
    {
        // $json=false (AppModule::acceptJson): seperti submit form biasa → expectsJson() false,
        // error validasi di-flash ke sesi lalu dibaca result().
        return self::dispatch($user, $route, $params, $input, $files, $method,
            $json ? 'application/json' : 'text/html,application/xhtml+xml', $json,
            fn (Response $response, $store) => self::result($response, $store));
    }

    /**
     * Varian unduhan (Action::download): jalankan route web (biasanya GET ekspor PDF/Excel/backup) lalu
     * kembalikan RESPONS MENTAH yang sudah di-buffer (BinaryFileResponse/StreamedResponse dibaca selagi
     * konteks DB/perusahaan sub-request masih aktif).
     *
     * Header `Accept: * / *` + `X-Requested-With` → expectsJson() true (validasi/auth gagal = JSON, bukan
     * redirect) tetapi wantsJson() false (controller tidak memilih cabang JSON).
     *
     * @return array{file: ?Response, result: ?array} `file` = respons berkas siap dikirim (2xx, bukan HTML
     *   tanpa lampiran); selain itu `result` = hasil seragam seperti call() (redirect login/HTML → 403).
     */
    public static function raw(User $user, string $route, array $params = [], array $input = [], string $method = 'GET'): array
    {
        return self::dispatch($user, $route, $params, $input, [], $method, '*/*', true, function (Response $response, $store) {
            $status = $response->getStatusCode();
            $type = (string) $response->headers->get('Content-Type');
            $disp = (string) $response->headers->get('Content-Disposition');
            $isHtml = str_contains($type, 'text/html') && !str_contains(strtolower($disp), 'attachment');
            $isJson = str_contains($type, 'json') && $disp === '';

            if ($response->isRedirection() || $status >= 300 || $isJson) {
                $res = self::result($response, $store);
                if ($res['ok']) {
                    // Redirect "sukses" / JSON tanpa berkas: tidak ada file yang bisa diunduh.
                    $res['ok'] = false;
                    $res['status'] = 422;
                    $res['message'] = $response->isRedirection() && $res['message'] === 'Berhasil disimpan.'
                        ? 'Tidak ada berkas untuk diunduh.' : ($res['message'] ?: 'Tidak ada berkas untuk diunduh.');
                }
                return ['file' => null, 'result' => $res];
            }
            if ($isHtml) {
                // Halaman HTML (login/sesi habis atau halaman biasa) — bukan berkas.
                $login = preg_match('/name=["\']password["\']/i', (string) $response->getContent()) === 1;
                return ['file' => null, 'result' => [
                    'status' => $login ? 403 : 422, 'ok' => false, 'errors' => [], 'redirect' => null, 'data' => null,
                    'message' => $login ? 'Sesi web tidak valid untuk akun ini.' : 'Route tidak mengembalikan berkas.',
                ]];
            }

            $content = self::bufferContent($response);
            $out = new Response($content, $status);
            foreach (['Content-Type', 'Content-Disposition', 'Last-Modified'] as $h) {
                if ($response->headers->has($h)) $out->headers->set($h, $response->headers->get($h));
            }
            if (!$out->headers->has('Content-Type')) $out->headers->set('Content-Type', 'application/octet-stream');
            $out->headers->set('Content-Length', (string) strlen($content));

            return ['file' => $out, 'result' => null];
        });
    }

    /** Isi respons sebagai string (file biner dibaca & dihapus bila deleteFileAfterSend; stream di-buffer). */
    private static function bufferContent(Response $response): string
    {
        if ($response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
            $path = $response->getFile()->getPathname();
            $content = (string) @file_get_contents($path);
            $delete = (fn () => $this->deleteFileAfterSend ?? false)->call($response);
            if ($delete && is_file($path)) @unlink($path);
            return $content;
        }
        if ($response instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
            $level = ob_get_level();
            ob_start();
            try {
                $response->sendContent();
            } finally {
                $content = '';
                while (ob_get_level() > $level) $content = ob_get_clean() . $content;
            }
            return $content;
        }
        return (string) $response->getContent();
    }

    /** Inti sub-request (dipakai call() & raw()); $finish(Response, store sesi) dijalankan sebelum state dipulihkan. */
    private static function dispatch(User $user, string $route, array $params, array $input, array $files, string $method, string $accept, bool $ajax, \Closure $finish): mixed
    {
        $json    = $ajax;
        $app     = app();
        $method  = strtoupper($method);
        $orig    = $app->bound('request') ? $app['request'] : null;
        $auth    = $app['auth'];
        $router  = $app['router'];
        $ctx     = $app->make(CompanyContext::class);

        // ── Snapshot state request API ──────────────────────────────────────
        $prevGuard   = $auth->getDefaultDriver();
        $prevConn    = DB::getDefaultConnection();
        $prevConfig  = config('database.default');
        $prevCompany = $ctx->id();
        [$prevRoute, $prevRouterReq] = (fn () => [$this->current, $this->currentRequest])->call($router);

        $token = Str::random(40);
        $data  = $input + ['_token' => $token];
        $http  = $method === 'GET' ? 'GET' : 'POST';
        if (in_array($method, ['PUT', 'PATCH', 'DELETE'], true)) {
            $data['_method'] = $method;
        }
        // Staf bersama (tanpa company_id) yang sedang di perusahaan B: bawa flag c=b seperti form web.
        if ($prevCompany === CompanyContext::COMPANY_B && !$user->company_id && !$user->canSwitchCompany()) {
            $data['c'] ??= 'b';
        }

        $base   = $orig ? $orig->getSchemeAndHttpHost() : rtrim(config('app.url'), '/');
        $server = [
            'HTTP_ACCEPT'           => $accept,
            'HTTP_X_CSRF_TOKEN'     => $token,
            'HTTP_USER_AGENT'       => $orig?->userAgent() ?? staff_app_name(),
            'REMOTE_ADDR'           => $orig?->ip() ?? '127.0.0.1',
            'HTTP_REFERER'          => $base . '/',
        ];
        if ($json) {
            $server['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        }
        $sub = Request::create($base . route($route, $params, false), $http, $data, [], $files, $server);

        $store = null;
        try {
            // Sesi & guard baru: tidak memakai/menimpa state request API.
            $app['session']->forgetDrivers();
            $app->forgetInstance('session.store');
            // Redirector singleton menyimpan store sesi saat dibuat — buat ulang agar flash
            // (`back()->with('success')`) masuk ke sesi sub-request ini.
            $app->forgetInstance('redirect');
            Facade::clearResolvedInstance('redirect');
            $auth->forgetGuards();
            $auth->shouldUse('web');

            $store = $app['session.store'];
            $store->put('_token', $token);
            if ($user->canSwitchCompany() && in_array($prevCompany, [CompanyContext::COMPANY_A, CompanyContext::COMPANY_B], true)) {
                $store->put('active_company', $prevCompany);
            }
            $auth->guard('web')->setUser($user);

            $response = $app->make(HttpKernel::class)->handle($sub);

            return $finish($response, $store);
        } finally {
            if ($store) {
                try {
                    $store->getHandler()->destroy($store->getId());
                } catch (\Throwable) {
                    // handler sesi tidak mendukung destroy — abaikan
                }
            }
            if ($orig) {
                $app->instance('request', $orig);
            } else {
                $app->forgetInstance('request');
            }
            Facade::clearResolvedInstance('request');
            (function () use ($prevRoute, $prevRouterReq) {
                $this->current = $prevRoute;
                $this->currentRequest = $prevRouterReq;
            })->call($router);

            $app['session']->forgetDrivers();
            $app->forgetInstance('session.store');
            $app->forgetInstance('redirect');
            Facade::clearResolvedInstance('redirect');
            $auth->forgetGuards();
            $auth->shouldUse($prevGuard);
            $auth->guard($prevGuard)->setUser($user);

            DB::setDefaultConnection($prevConn);
            config(['database.default' => $prevConfig]);
            $ctx->set($prevCompany);
        }
    }

    /** Respons web → hasil seragam. */
    private static function result(Response $response, $store): array
    {
        $status = $response->getStatusCode();
        $out = ['status' => $status, 'ok' => false, 'message' => null, 'errors' => [], 'redirect' => null, 'data' => null];

        $flash = fn (string $k) => ($v = $store->get($k)) !== null && is_scalar($v) ? (string) $v : null;

        if ($response->isRedirection()) {
            $out['redirect'] = $response->headers->get('Location');
            $bag = $store->get('errors');
            $errors = $bag instanceof ViewErrorBag ? $bag->getBag('default')->messages() : (is_array($bag) ? $bag : []);
            // dup_errors (LeadController/SalesPortal: daftar teks "data sudah terdaftar").
            $dup = $store->get('dup_errors');
            $dup = is_array($dup) ? array_values(array_filter(array_map(fn ($v) => is_scalar($v) ? (string) $v : null, $dup))) : (is_string($dup) && $dup !== '' ? [$dup] : []);
            if ($errors) {
                $out['status'] = 422;
                $out['errors'] = $errors;
                $out['message'] = $flash('error') ?? collect($errors)->flatten()->first() ?? 'Data tidak valid.';
            } elseif ($err = $flash('error')) {
                $out['status'] = 422;
                $out['message'] = $err;
            } elseif ($dup) {
                $out['status'] = 422;
                $out['errors'] = ['duplicate' => $dup];
                $out['message'] = 'Data sudah terdaftar: ' . implode('; ', $dup);
            } elseif (($warn = $flash('warning')) && $flash('success') === null) {
                // `warning` TANPA `success` = gagal (mis. UserController::leaveImpersonation);
                // warning + success (WA gagal setelah simpan) tetap sukses.
                $out['status'] = 422;
                $out['message'] = $warn;
            } elseif (self::isLoginRedirect($out['redirect'])) {
                $out['status'] = 403;
                $out['message'] = 'Sesi web tidak valid untuk akun ini.';
            } else {
                $out['status'] = 200;
                $out['ok'] = true;
                $out['message'] = $flash('success') ?? $flash('import_success') ?? $flash('success_password') ?? $flash('success_lockpin')
                    ?? $flash('status') ?? $flash('message') ?? $flash('info') ?? 'Berhasil disimpan.';
            }
            return $out;
        }

        $json = $response instanceof JsonResponse
            ? $response->getData(true)
            : (str_contains((string) $response->headers->get('Content-Type'), 'json') ? json_decode((string) $response->getContent(), true) : null);

        if ($status >= 200 && $status < 300) {
            $out['ok'] = true;
            $out['data'] = is_array($json) ? $json : null;
            $msg = is_array($json) ? ($json['message'] ?? null) : null;
            $out['message'] = (is_string($msg) ? $msg : null) ?? $flash('success') ?? 'Berhasil disimpan.';
            // {success:false} / {ok:false} (GenieACS, tes koneksi RADIUS) = gagal walau HTTP 200.
            if (is_array($json) && (($json['success'] ?? true) === false || ($json['ok'] ?? true) === false)) {
                $out['ok'] = false;
                $out['status'] = 422;
            }
            return $out;
        }

        $out['message'] = is_array($json) && is_string($json['message'] ?? null) && $json['message'] !== ''
            ? $json['message']
            : match (true) {
                $status === 403 => 'Akses ditolak.',
                $status === 404 => 'Data tidak ditemukan.',
                $status === 419 => 'Sesi kedaluwarsa.',
                $status >= 500  => 'Terjadi kesalahan server.',
                default         => 'Permintaan gagal.',
            };
        if ($status === 422) {
            $out['errors'] = is_array($json['errors'] ?? null) ? $json['errors'] : [];
        }
        if ($status >= 500 && !config('app.debug')) {
            $out['message'] = 'Terjadi kesalahan server.';
        }

        return $out;
    }

    private static function isLoginRedirect(?string $url): bool
    {
        $path = parse_url((string) $url, PHP_URL_PATH);
        return in_array($path, ['/login', '/pelanggan/login'], true);
    }

    /** Id dari URL redirect bila cocok dengan salah satu route (mis. show/edit modul). */
    public static function idFromRedirect(?string $url, array $routeNames): ?string
    {
        $routeNames = array_filter($routeNames);
        if (!$url || !$routeNames) return null;
        try {
            $route = app('router')->getRoutes()->match(Request::create($url, 'GET'));
        } catch (\Throwable) {
            return null;
        }
        if (!in_array($route->getName(), $routeNames, true)) return null;
        $p = $route->parameters();
        $first = reset($p);

        return $first === false ? null : (string) (is_object($first) && method_exists($first, 'getRouteKey') ? $first->getRouteKey() : $first);
    }
}
