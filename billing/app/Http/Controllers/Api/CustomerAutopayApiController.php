<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\Features\Autopay;
use App\Support\Features\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * API aplikasi pelanggan: Bayar Otomatis (auto-debit saldo).
 *   GET  /api/pelanggan/saldo/auto-bayar  — status, saldo, tagihan berikut (atau perkiraan), kekurangan, riwayat
 *   POST /api/pelanggan/saldo/auto-bayar  — {"enabled": true|false}
 * Route: routes/features/autopay_api.php. Data dibatasi ke pelanggan pemilik token; koneksi DB =
 * koneksi model pelanggan (pola CustomerAppApiController). Fitur saldo mati → GET enabled=false, POST 404.
 */
class CustomerAutopayApiController extends Controller
{
    private function me(Request $request): ?Customer
    {
        $c = $request->user('customer');
        return $c instanceof Customer ? $c : null;
    }

    private function conn(Customer $c): string
    {
        return $c->getConnectionName() ?: DB::getDefaultConnection();
    }

    private function walletOn(Customer $c): bool
    {
        try {
            return Wallet::enabled() && Wallet::ready($this->conn($c));
        } catch (\Throwable) {
            return false;
        }
    }

    private function unauthenticated(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
    }

    public function show(Request $request)
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();

        if (!$this->walletOn($c)) {
            return response()->json([
                'success' => true, 'enabled' => false, 'auto_pay' => false, 'balance' => 0,
                'next_invoice' => null, 'shortfall' => 0, 'pay_day_info' => Autopay::PAY_DAY_INFO, 'history' => [],
            ]);
        }

        return response()->json(['success' => true] + Autopay::summary($c));
    }

    public function update(Request $request)
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();
        if (!$this->walletOn($c)) {
            return response()->json(['success' => false, 'enabled' => false, 'message' => 'Fitur saldo belum tersedia.'], 404);
        }

        $data = $request->validate(['enabled' => 'required|boolean']);
        $on = filter_var($data['enabled'], FILTER_VALIDATE_BOOLEAN);
        Wallet::setAutoPay($c, $on);

        $summary = Autopay::summary($c);
        return response()->json([
            'success'  => true,
            'message'  => $on
                ? 'Bayar otomatis aktif: tagihan dibayar otomatis dari saldo bila saldo cukup.'
                : 'Bayar otomatis dinonaktifkan.',
            'auto_pay' => $summary['auto_pay'],
            'summary'  => $summary,
        ]);
    }
}
