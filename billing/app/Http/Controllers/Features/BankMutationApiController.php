<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Support\Features\BankMutation\BankMutation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * API aplikasi pelanggan (Sanctum) — kontrak C3: transfer bank dengan kode unik.
 *   GET /api/pelanggan/invoices/{id}/transfer
 *     → {success, enabled:true, invoice_id, amount, unique_code, accounts[{bank,number,name}], expires_at, note}
 *     fitur mati / belum ada rekening → {success:true, enabled:false}
 *     invoice bukan milik pelanggan → 404; sudah lunas/dibatalkan → 422 {success:false, enabled:true, message}
 * Route: routes/features/bank_mutation_api.php.
 */
class BankMutationApiController extends Controller
{
    public function show(Request $request, int $id)
    {
        $c = $request->user('customer');
        if (!$c instanceof Customer) return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        $conn = $c->getConnectionName() ?: DB::getDefaultConnection();

        if (!BankMutation::available($conn)) {
            return response()->json(['success' => true, 'enabled' => false]);
        }

        $invoice = Invoice::on($conn)->where('customer_id', $c->id)->find($id);
        if (!$invoice) {
            return response()->json(['success' => false, 'message' => 'Tagihan tidak ditemukan.'], 404);
        }

        $info = BankMutation::transferInfo($invoice);
        if (!$info) {
            return response()->json([
                'success' => false, 'enabled' => true,
                'message' => 'Tagihan ini sudah lunas atau tidak bisa dibayar lewat transfer bank.',
            ], 422);
        }

        return response()->json([
            'success'     => true,
            'enabled'     => true,
            'invoice_id'  => $info['invoice_id'],
            'amount'      => $info['amount'],
            'unique_code' => $info['unique_code'],
            'accounts'    => $info['accounts'],
            'expires_at'  => $info['expires_at'],
            'note'        => $info['note'],
        ]);
    }
}
