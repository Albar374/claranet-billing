<?php

namespace App\Http\Middleware;

use App\Services\ActivityLogger;
use App\Services\CompanyContext;
use App\Services\IntegrasiGateway;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi mesin-ke-mesin untuk /api/integrasi (MyAsistant). Tanpa user login,
 * jadi BUKAN auth:sanctum:
 *
 *  1. Header `X-Service-Key` dicocokkan dengan setting terenkripsi
 *     `integrasi_service_key` memakai hash_equals (tahan timing attack).
 *  2. Konteks perusahaan awal ditetapkan EKSPLISIT dari header `X-Company: a|b`
 *     (default a). SetCompanyContext hanya ada di grup `web` dan bergantung pada
 *     user login, jadi tidak pernah berjalan di sini. Untuk tools/execute,
 *     controller lalu MENIMPA perusahaan sesuai pelanggan pengirim.
 *  3. Setiap pemanggilan dicatat ke system_logs. Penolakan kunci salah dicatat
 *     maksimal 10/menit agar tabel log tidak bisa dibanjiri.
 *
 * Rate limit dipasang terpisah lewat `throttle:integrasi` SEBELUM middleware ini
 * (lihat AppServiceProvider), sehingga tebakan kunci juga ikut dibatasi.
 */
class EnsureServiceKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $started = microtime(true);
        if (IntegrasiGateway::currentKey() === null) {
            return $this->deny($request, 503, 'Integrasi belum diaktifkan: kunci layanan belum dibuat.', $started);
        }
        if (!IntegrasiGateway::keyMatches($request->header('X-Service-Key'))) {
            return $this->deny($request, 401, 'Kunci layanan tidak valid.', $started,
                RateLimiter::attempt('integrasi-log-401', 10, fn () => true, 60));
        }

        if (!IntegrasiGateway::enabled()) {
            return $this->deny($request, 503, 'Integrasi MyAsistant sedang dinonaktifkan oleh admin.', $started);
        }

        $company = strtolower(trim((string) $request->header('X-Company', 'a')));
        if (!in_array($company, ['a', 'b'], true)) {
            return $this->deny($request, 422, "Header X-Company harus 'a' atau 'b'.", $started);
        }
        IntegrasiGateway::useCompany($company);
        $request->attributes->set('integrasi_company', $company);

        $response = $next($request);
        $this->record($request, $response->getStatusCode(), null, $started);
        return $response;
    }

    private function deny(Request $request, int $status, string $message, float $started, bool $log = true): Response
    {
        if ($log) $this->record($request, $status, $message, $started);
        return response()->json(['ok' => false, 'message' => $message], $status);
    }

    /**
     * Catat ke system_logs. Selalu ke DB A agar riwayat integrasi terkumpul di satu
     * tempat (kartu status Pengaturan membacanya dari sana), apa pun X-Company-nya.
     * Kunci yang dikirim TIDAK pernah dicatat; dari argumen alat hanya nama kuncinya.
     */
    private function record(Request $request, int $status, ?string $error, float $started): void
    {
        $tool   = $request->is('api/integrasi/tools/execute') ? (string) $request->input('name', '') : null;
        $action = trim(str_replace('api/integrasi', '', $request->path()), '/') ?: 'root';
        $args   = $request->input('arguments');

        $desc = 'MyAsistant ' . $request->method() . ' ' . $action
            . ($tool ? " (alat: {$tool})" : '')
            . ' → ' . $status . ($error ? " — {$error}" : '');

        $prev = DB::getDefaultConnection();
        DB::setDefaultConnection(CompanyContext::CONNECTION_A);
        try {
            ActivityLogger::log(IntegrasiGateway::LOG_TYPE, mb_substr('integrasi.' . str_replace('/', '.', $action), 0, 80), $desc, [
                'level'     => $status < 400 ? 'info' : 'warning',
                'user_name' => IntegrasiGateway::CALLER_NAME,
                'user_role' => 'mesin',
                'location'  => 'Integrasi mesin',
                'metadata'  => [
                    'status'        => $status,
                    'tool'          => $tool,
                    'company'       => $request->attributes->get('integrasi_company'),
                    'pengirim'      => $this->mask($request->attributes->get('integrasi_pengirim')),
                    'argument_keys' => is_array($args) ? array_keys($args) : null,
                    'duration_ms'   => (int) round((microtime(true) - $started) * 1000),
                ],
            ]);
        } finally {
            DB::setDefaultConnection($prev);
        }
    }

    /** Nomor pengirim disamarkan di log: 6281****0001. */
    private function mask(?string $wa): ?string
    {
        if (!$wa) return null;
        return strlen($wa) <= 8 ? str_repeat('*', strlen($wa)) : substr($wa, 0, 4) . str_repeat('*', strlen($wa) - 8) . substr($wa, -4);
    }
}
