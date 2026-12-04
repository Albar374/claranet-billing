<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Sensor Nominal (per user / per role): sensor di browser tidak bisa menjangkau file
 * Excel/PDF/cetak/kwitansi yang dibuat server. Untuk user yang nominalnya disembunyikan,
 * route dokumen keuangan itu ditolak di sini.
 */
class GuardNominalExport
{
    /** Pola nama route dokumen yang memuat nominal. */
    private const BLOCK = '/(^|\.)(export|export-[a-z]+|excel|pdf|print|kwitansi|download)(\.|$)|export|kwitansi/';

    /** Prefix route yang dikecualikan (tanpa nominal / bukan dokumen). */
    private const ALLOW_PREFIX = ['onu.', 'monitoring.pppoe.', 'teknisi.', 'reseller.installation.'];

    /* Juga menolak export lewat query (?export=csv), mis. saldo.mutasi. */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $name = $request->route()?->getName();

        if ($user && $name && method_exists($user, 'hidesNominal')
            && !str_ends_with($name, '.upload')
            && (preg_match(self::BLOCK, $name) || ($request->query->has('export') && !str_starts_with($name, 'absensi.')))
            && !collect(self::ALLOW_PREFIX)->contains(fn ($p) => str_starts_with($name, $p))
            && $user->hidesNominal()) {
            $msg = 'Akses dokumen berisi nominal (export/cetak/PDF) dinonaktifkan untuk akun Anda.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg], 403);
            }
            return redirect()->back(fallback: '/')->with('error', $msg);
        }

        return $next($request);
    }
}
