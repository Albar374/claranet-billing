<?php

namespace App\Http\Middleware;

use App\Services\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deteksi perusahaan dari user yang login dan atur DB default request ini.
 *
 * - company_id = 1 atau null → tidak ada perubahan (tetap 'mysql')
 * - company_id = 2           → ganti default ke 'mysql_b'
 *
 * Middleware ini dipasang di group 'web' sehingga berjalan di semua request
 * yang menggunakan session auth. Per-request state sehingga aman di PHP-FPM.
 */
class SetCompanyContext
{
    public function __construct(private CompanyContext $ctx) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();

        if ($user) {
            $companyId = (int) $user->company_id ?: null;
            // Jika company_id = 0 (dari cast int), anggap null (shared)
            if ($companyId === 0) $companyId = null;

            // Admin yang DITUNJUK (can_switch_company) bisa berpindah A/B via tombol navbar.
            // Pilihan disimpan di session 'active_company' dan BERPRIORITAS atas company_id
            // bawaan. Gate server-side di CompanySwitchController; di sini hanya honor bila
            // user memang eligible (mencegah session basi/menyusup dipakai user tak berhak).
            if ($user->canSwitchCompany()) {
                $active = (int) session('active_company');
                if (in_array($active, [CompanyContext::COMPANY_A, CompanyContext::COMPANY_B], true)) {
                    $companyId = $active;
                }
            }

            // Shared staff dapat mengakses resource perusahaan B via ?c=b (query) atau
            // hidden input "c=b" (POST body). Tanpa fallback ke input, form yang submit
            // POST tanpa query string akan kehilangan konteks → route-model binding gagal.
            if ($companyId === null) {
                $cFlag = $request->query('c') ?? $request->input('c');
                if ($cFlag === 'b') {
                    $companyId = CompanyContext::COMPANY_B;
                }
            }

            $this->ctx->set($companyId);

            // Alihkan default DB connection jika perusahaan B
            if ($this->ctx->isCompanyB()) {
                config(['database.default' => CompanyContext::CONNECTION_B]);
                \DB::setDefaultConnection(CompanyContext::CONNECTION_B);
            }
        }

        return $next($request);
    }
}
