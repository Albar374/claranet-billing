<?php

namespace App\Support\Features\PartnerApi;

use App\Services\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi API mitra: `Authorization: Bearer <kunci>`. BUKAN auth:sanctum (kunci bukan user).
 *  1. Fitur mati → 503.
 *  2. Kunci dicari (sha256) di DB semua perusahaan; perusahaan = DB tempat kunci ditemukan → default koneksi
 *     di-switch ke sana (data yang terlihat hanya perusahaan itu).
 *  3. Kunci nonaktif / kedaluwarsa → 401; IP di luar allowlist → 403.
 *  4. Batas permintaan per kunci per menit (rate_limit kunci, 0 = setting partner_api_rate_limit) → 429 + Retry-After.
 *     Percobaan kunci salah dibatasi 30/menit per IP.
 *  5. Setiap permintaan terautentikasi dicatat ke partner_api_logs (metode, path, status, ms, IP).
 * Dipakai langsung dengan nama kelas di routes/features/partner_api.php (tanpa alias).
 */
class PartnerApiMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $started = microtime(true);

        if (!PartnerApi::enabled()) {
            return self::error(503, 'API mitra sedang dinonaktifkan.');
        }

        $ipKey = 'partner-api-fail|' . $request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 30)) {
            return self::error(429, 'Terlalu banyak percobaan kunci tidak valid. Coba lagi nanti.', ['Retry-After' => RateLimiter::availableIn($ipKey)]);
        }

        $bearer = (string) $request->bearerToken();
        $found = $bearer !== '' ? PartnerApi::findKey($bearer) : null;
        if (!$found) {
            RateLimiter::hit($ipKey, 60);
            return self::error(401, $bearer === '' ? 'Header Authorization: Bearer <kunci> wajib diisi.' : 'Kunci API tidak valid.');
        }
        /** @var ApiKey $key */
        [$key, $conn] = $found;
        $path = '/' . ltrim($request->path(), '/');

        if (!$key->is_active || $key->isExpired()) {
            RateLimiter::hit($ipKey, 60);
            $res = self::error(401, $key->is_active ? 'Kunci API sudah kedaluwarsa.' : 'Kunci API dinonaktifkan.');
            PartnerApi::log($conn, (int) $key->id, $request->method(), $path, 401, self::ms($started), $request->ip());
            return $res;
        }
        if (!$key->ipAllowed($request->ip())) {
            $res = self::error(403, 'IP ' . $request->ip() . ' tidak ada di daftar IP yang diizinkan untuk kunci ini.');
            PartnerApi::log($conn, (int) $key->id, $request->method(), $path, 403, self::ms($started), $request->ip());
            return $res;
        }

        $limit = $key->effectiveRateLimit();
        $rlKey = 'partner-api|' . $conn . '|' . $key->id;
        if (RateLimiter::tooManyAttempts($rlKey, $limit)) {
            $retry = RateLimiter::availableIn($rlKey);
            PartnerApi::log($conn, (int) $key->id, $request->method(), $path, 429, self::ms($started), $request->ip());
            return self::error(429, 'Batas permintaan terlampaui (' . $limit . '/menit).', [
                'Retry-After' => $retry, 'X-RateLimit-Limit' => $limit, 'X-RateLimit-Remaining' => 0,
            ]);
        }
        RateLimiter::hit($rlKey, 60);
        $remaining = max(0, $limit - RateLimiter::attempts($rlKey));

        // Konteks perusahaan = DB pemilik kunci.
        $origDefault = DB::getDefaultConnection();
        $origConfig = config('database.default');
        $ctx = app(CompanyContext::class);
        $origCompany = $ctx->id();
        DB::setDefaultConnection($conn);
        config(['database.default' => $conn]);
        $ctx->set($conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A);

        $request->attributes->set('partner_key', $key);
        $request->attributes->set('partner_conn', $conn);

        try {
            $response = $next($request);
        } finally {
            DB::setDefaultConnection($origDefault);
            config(['database.default' => $origConfig]);
            $ctx->set($origCompany);
        }

        $response->headers->set('X-RateLimit-Limit', (string) $limit);
        $response->headers->set('X-RateLimit-Remaining', (string) $remaining);
        PartnerApi::log($conn, (int) $key->id, $request->method(), $path, $response->getStatusCode(), self::ms($started), $request->ip());

        // Tandai terakhir dipakai (maks. sekali per menit agar tidak menulis tiap permintaan).
        if (!$key->last_used_at || $key->last_used_at->lt(now()->subMinute()) || $key->last_used_ip !== $request->ip()) {
            try {
                DB::connection($conn)->table('partner_api_keys')->where('id', $key->id)
                    ->update(['last_used_at' => now(), 'last_used_ip' => mb_substr((string) $request->ip(), 0, 45)]);
            } catch (\Throwable) {
                // abaikan
            }
        }
        return $response;
    }

    private static function ms(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }

    public static function error(int $status, string $message, array $headers = []): Response
    {
        return response()->json(['success' => false, 'message' => $message], $status, $headers);
    }
}
