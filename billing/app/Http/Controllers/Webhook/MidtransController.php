<?php
namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Http\Request;

class MidtransController extends Controller
{
    public function handle(Request $request)
    {
        // KEAMANAN: fail-closed. Tanpa server key, signature bisa dihitung siapa pun
        // (sha512 data + string kosong) → pembayaran palsu.
        $serverKey = (string) setting('midtrans_server_key', '');
        if ($serverKey === '') {
            \Illuminate\Support\Facades\Log::warning('[Midtrans webhook] Ditolak: server key belum dikonfigurasi', ['ip' => $request->ip()]);
            return response('Midtrans not configured', 403);
        }
        // Field wajib string (payload array → 500 "Array to string conversion").
        foreach (['order_id', 'status_code', 'gross_amount', 'signature_key'] as $f) {
            if (!is_scalar($request->input($f))) return response('Invalid payload', 400);
        }
        $signatureKey = hash('sha512', (string) $request->input('order_id') . (string) $request->input('status_code')
            . (string) $request->input('gross_amount') . $serverKey);

        if (!hash_equals($signatureKey, (string) $request->input('signature_key'))) {
            return response('Invalid signature', 403);
        }

        $invoice = Invoice::where('invoice_number', (string) $request->input('order_id'))->first();
        if (!$invoice) return response('Invoice not found', 404);

        if (in_array($request->transaction_status, ['capture', 'settlement'])) {
            $txnId = trim((string) $request->transaction_id);
            if ($txnId === '') return response()->json(['status' => 'invalid'], 422);

            // Idempoten: notifikasi Midtrans bisa dikirim ulang → jangan catat bayar 2×.
            $lock = \Illuminate\Support\Facades\Cache::lock('inv-midtrans-pay:' . $invoice->getConnectionName() . ':' . $invoice->id, 15);
            if (!$lock->get()) return response()->json(['status' => 'busy'], 409);
            try {
                $dupe = \App\Models\Payment::on($invoice->getConnectionName())
                    ->where('method', 'midtrans')->where('gateway_transaction_id', $txnId)->exists();
                if ($dupe || $invoice->fresh()->status === 'paid') {
                    return response()->json(['status' => 'duplicate']);
                }
                $remaining = max(0, (float) $invoice->total_amount - (float) $invoice->paid_amount);
                if ($remaining <= 0) return response()->json(['status' => 'duplicate']);

                app(InvoiceService::class)->pay(
                    $invoice,
                    $remaining,
                    'midtrans',
                    'Midtrans: ' . $txnId,
                    'midtrans',
                    $txnId
                );
                $invoice->update([
                    'gateway_transaction_id' => $txnId,
                    'gateway_status'         => $request->transaction_status,
                ]);
            } finally {
                $lock->release();
            }
        }

        return response()->json(['status' => 'ok']);
    }
}
