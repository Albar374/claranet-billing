<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\Contract;
use App\Support\Features\Investor\InvestorService;
use App\Support\Features\Investor\InvestorStatement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Halaman PUBLIK laporan bagi hasil (tanpa login, token 40 karakter milik investor, hanya bila link aktif & fitur
 * aktif). Hanya laporan investor itu sendiri yang berstatus disetujui/dibayar. Rincian pelanggan dibatasi nama +
 * area (tanpa nomor HP, alamat, ID pelanggan, nomor invoice).
 */
class InvestorPublicController extends Controller
{
    private const VISIBLE = ['approved', 'paid'];

    private function notFound()
    {
        return response()->view('features.investor.public.not-found', [], 404)->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function show(string $token)
    {
        $investor = InvestorService::findByToken($token);
        if (!$investor || !InvestorService::enabled()) return $this->notFound();

        $contracts = $investor->contracts()->with('areas')->orderBy('name')->get();
        $paybacks = [];
        foreach ($contracts as $k) $paybacks[$k->id] = InvestorService::payback($k);

        $statements = InvestorStatement::where('investor_id', $investor->id)->whereIn('status', self::VISIBLE)
            ->with('contract:id,name')->orderByDesc('period')->orderBy('contract_id')->limit(36)->get();

        $openId = (int) request()->query('laporan', 0);
        $open = $openId > 0 ? $statements->firstWhere('id', $openId) : $statements->first();
        $lines = $open
            ? $open->lines()->orderBy('customer_name')->orderBy('ref_date')
                ->limit(1000)->get(['customer_name', 'area_name', 'ref_date', 'base_amount', 'share_amount'])
            : collect();

        return response()->view('features.investor.public.show', [
            'investor'    => $investor,
            'contracts'   => $contracts,
            'paybacks'    => $paybacks,
            'statements'  => $statements,
            'open'        => $open,
            'lines'       => $lines,
            'token'       => $token,
            'companyName' => Contract::companyName(DB::getDefaultConnection()),
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function pdf(string $token, int $statement)
    {
        $investor = InvestorService::findByToken($token);
        if (!$investor || !InvestorService::enabled()) return $this->notFound();
        $s = InvestorStatement::where('investor_id', $investor->id)->whereIn('status', self::VISIBLE)->find($statement);
        if (!$s) return $this->notFound();
        try {
            return InvestorService::pdf($s, true)->download(InvestorService::pdfFileName($s));
        } catch (\Throwable $e) {
            Log::error('[Investor] PDF publik gagal: ' . $e->getMessage());
            abort(500, 'PDF laporan gagal dibuat.');
        }
    }
}
