<?php

namespace App\Http\Middleware;

use App\Services\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deteksi perusahaan dari API request, set default DB SEBELUM auth:sanctum berjalan.
 *
 * Strategi (urutan prioritas):
 *   1. Header `X-Company: a|b` — kalau client (Android) kirim eksplisit
 *   2. Bearer token name suffix — token disimpan dengan name `mobile-a` atau `mobile-b`,
 *      kita decode token, lookup row `personal_access_tokens` di KEDUA DB, dan ambil
 *      nama token untuk tentukan company
 *   3. Default → mysql (Perusahaan A)
 *
 * Middleware ini WAJIB jalan SEBELUM `auth:sanctum` di route group.
 */
class ApiCompanyContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $company = $this->resolveCompany($request);

        if ($company === CompanyContext::COMPANY_B) {
            DB::setDefaultConnection(CompanyContext::CONNECTION_B);
            config(['database.default' => CompanyContext::CONNECTION_B]);
            app(CompanyContext::class)->set(CompanyContext::COMPANY_B);
        } else {
            // Pastikan default kembali ke mysql kalau sebelumnya pernah di-switch
            DB::setDefaultConnection(CompanyContext::CONNECTION_A);
            config(['database.default' => CompanyContext::CONNECTION_A]);
            app(CompanyContext::class)->set(CompanyContext::COMPANY_A);
        }

        return $next($request);
    }

    private function resolveCompany(Request $request): int
    {
        // KEAMANAN: bila request membawa bearer token, perusahaan WAJIB ditentukan oleh DB
        // tempat token itu tersimpan — header X-Company DIABAIKAN. Dulu header diprioritaskan
        // sehingga pelanggan A bisa kirim `X-Company: b` lalu membaca data pelanggan B ber-id
        // sama (IDOR lintas perusahaan).
        $bearer = $request->bearerToken();
        if ($bearer) {
            if (!str_contains($bearer, '|')) return CompanyContext::COMPANY_A;
            [, $token] = explode('|', $bearer, 2);
            $hash = hash('sha256', $token);

            // Urutan SAMA dgn PersonalAccessToken::findToken (A dulu, lalu B) agar
            // perusahaan konteks = perusahaan pemilik token yang di-autentikasi.
            foreach ([
                [CompanyContext::CONNECTION_A, CompanyContext::COMPANY_A],
                [CompanyContext::CONNECTION_B, CompanyContext::COMPANY_B],
            ] as [$conn, $cid]) {
                try {
                    $row = DB::connection($conn)->table('personal_access_tokens')
                        ->where('token', $hash)
                        ->first(['name']);
                    if ($row) {
                        // DB tempat token ditemukan = perusahaan (nama token tidak dipercaya).
                        return $cid;
                    }
                } catch (\Throwable) {
                    // koneksi tidak tersedia → coba berikutnya
                }
            }
            // Token tak ditemukan → biarkan auth:sanctum menolak; jangan pakai header.
            return CompanyContext::COMPANY_A;
        }

        // Tanpa token (login / OTP / info publik): header eksplisit dari Android boleh dipakai.
        $headerCompany = strtolower((string) $request->header('X-Company', ''));
        if ($headerCompany === 'b') return CompanyContext::COMPANY_B;

        return CompanyContext::COMPANY_A;
    }
}
