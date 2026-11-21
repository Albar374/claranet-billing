<?php
namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class XenditController extends Controller
{
    public function handle(Request $request)
    {
        // KEAMANAN: fail-closed. Dulu token dibaca dari config yang tidak ada (null) sehingga
        // request TANPA header lolos (null !== null = false) → siapa pun bisa menandai lunas.
        $token  = (string) (setting('xendit_webhook_token') ?: config('services.xendit.webhook_token', ''));
        $header = (string) $request->header('x-callback-token', '');
        if ($token === '' || $header === '' || !hash_equals($token, $header)) {
            Log::warning('[Xendit webhook] Ditolak: token tidak valid / belum dikonfigurasi', ['ip' => $request->ip()]);
            return response('Unauthorized', 401);
        }

        $data = $request->all();
        if (($data['status'] ?? '') !== 'PAID') {
            return response()->json(['status' => 'ignored']);
        }

        $txnId  = trim((string) ($data['id'] ?? ''));
        $amount = (float) ($data['amount'] ?? 0);
        if ($txnId === '' || $amount <= 0) {
            return response()->json(['status' => 'invalid'], 422);
        }

        $invoice = Invoice::where('invoice_number', $data['external_id'] ?? '')->first();
        if (!$invoice) return response('Not found', 404);

        // Idempoten: satu transaksi Xendit hanya dicatat sekali (webhook bisa dikirim ulang).
        $lock = Cache::lock('inv-xendit-pay:' . $invoice->getConnectionName() . ':' . $invoice->id, 15);
        if (!$lock->get()) {
            return response()->json(['status' => 'busy'], 409); // Xendit akan retry
        }
        try {
            $dupe = Payment::on($invoice->getConnectionName())
                ->where('method', 'xendit')->where('gateway_transaction_id', $txnId)->exists();
            if ($dupe || $invoice->fresh()->status === 'paid') {
                return response()->json(['status' => 'duplicate']);
            }

            app(InvoiceService::class)->pay(
                $invoice,
                $amount,
                'xendit',
                'Xendit: ' . $txnId,
                'xendit',
                $txnId
            );

            $invoice->update([
                'gateway_transaction_id' => $txnId,
                'gateway_status'         => 'PAID',
            ]);
        } finally {
            $lock->release();
        }

        return response()->json(['status' => 'ok']);
    }
}
