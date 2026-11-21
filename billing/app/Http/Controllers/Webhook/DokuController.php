<?php
namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DokuController extends Controller
{
    public function handle(Request $request)
    {
        // ── Verifikasi signature DOKU (FAIL-CLOSED, multi-company) ─────────────
        $sigHeader = (string) $request->header('Signature', '');
        $reqId     = (string) $request->header('Request-Id', '');
        $reqTs     = (string) $request->header('Request-Timestamp', '');
        $headerCid = (string) $request->header('Client-Id', '');

        if ($sigHeader === '' || $reqId === '' || $reqTs === '' || $headerCid === '') {
            Log::warning('[DokuWebhook] Missing signature headers', [
                'has_signature' => $sigHeader !== '',
                'has_request_id' => $reqId !== '',
                'has_timestamp' => $reqTs !== '',
                'has_client_id' => $headerCid !== '',
            ]);
            return response('Missing signature headers', 401);
        }

        // Match Client-Id dari header dengan credentials A atau B.
        $cidA = (string) setting('doku_client_id', '');
        $cidB = (string) setting('doku_client_id_b', '');
        $skA  = (string) setting('doku_secret_key', '');
        $skB  = (string) setting('doku_secret_key_b', '');

        $matchedCompany = null;
        $clientId = '';
        $secretKey = '';
        if ($cidA !== '' && hash_equals($cidA, $headerCid)) {
            $matchedCompany = 'A';
            $clientId  = $cidA;
            $secretKey = $skA;
        } elseif ($cidB !== '' && hash_equals($cidB, $headerCid)) {
            $matchedCompany = 'B';
            $clientId  = $cidB;
            $secretKey = $skB;
        }

        if ($matchedCompany === null) {
            Log::warning('[DokuWebhook] Client-Id header tidak match credential A/B', [
                'header_cid' => $headerCid,
                'cid_a_set'  => $cidA !== '',
                'cid_b_set'  => $cidB !== '',
            ]);
            return response('Invalid client', 401);
        }
        if ($secretKey === '') {
            Log::error("[DokuWebhook] Company {$matchedCompany} secret_key kosong — webhook tidak bisa diverifikasi");
            return response()->json(['status' => 'error', 'message' => 'Webhook not configured'], 503);
        }

        // Anti-replay: Request-Timestamp wajib dalam window ±10 menit
        try {
            $tsCarbon = \Carbon\Carbon::parse($reqTs);
            $skew     = abs(now()->diffInSeconds($tsCarbon, false));
            $maxSkew  = (int) setting('doku_webhook_max_skew_seconds', 600);
            if ($skew > $maxSkew) {
                Log::warning('[DokuWebhook] Timestamp out of window (replay protection)', [
                    'request_timestamp' => $reqTs,
                    'skew_seconds'      => $skew,
                    'max_allowed'       => $maxSkew,
                ]);
                return response('Timestamp out of window', 401);
            }
        } catch (\Throwable $e) {
            Log::warning('[DokuWebhook] Invalid Request-Timestamp format', ['value' => $reqTs]);
            return response('Invalid timestamp', 401);
        }

        $rawBody = $request->getContent();
        $digest  = base64_encode(hash('sha256', $rawBody, true));

        // DOKU Jokul Notification signature spec wajib include Request-Target
        // (HTTP path tujuan webhook). Tanpa baris ini, HMAC pasti mismatch.
        $requestTarget = '/' . ltrim($request->path(), '/');

        $component = implode("\n", [
            'Client-Id:'         . $clientId,
            'Request-Id:'        . $reqId,
            'Request-Timestamp:' . $reqTs,
            'Request-Target:'    . $requestTarget,
            'Digest:'            . $digest,
        ]);

        $expected = 'HMACSHA256=' . base64_encode(
            hash_hmac('sha256', $component, $secretKey, true)
        );

        if (!hash_equals($expected, $sigHeader)) {
            Log::warning('[DokuWebhook] Invalid signature', [
                'company'        => $matchedCompany,
                'header_cid'     => $headerCid,
                'request_id'     => $reqId,
                'request_target' => $requestTarget,
                'digest'         => $digest,
                'expected'       => $expected,
                'received'       => $sigHeader,
                'body_len'       => strlen($rawBody),
            ]);
            return response('Invalid signature', 401);
        }

        Log::info("[DokuWebhook] Signature OK from company {$matchedCompany}");

        // Catat timestamp webhook terakhir diterima (untuk health-check endpoint).
        \Illuminate\Support\Facades\Cache::put('doku_webhook_last_received', [
            'at'             => now()->toIso8601String(),
            'company'        => $matchedCompany,
            'invoice_number' => $request->input('order.invoice_number'),
        ], 86400 * 7);

        $data   = $request->all();
        $status = $data['transaction']['status'] ?? '';

        Log::info('[DokuWebhook] Received', [
            'status'              => $status,
            'invoice_number'      => $data['order']['invoice_number'] ?? '',
            'original_request_id' => $data['transaction']['original_request_id'] ?? '',
            'authorize_id'        => $data['authorize_id'] ?? '',
            'amount'              => $data['order']['amount'] ?? 0,
        ]);

        if ($status !== 'SUCCESS') {
            return response()->json(['status' => 'ignored']);
        }

        $rawOrderId = $data['order']['invoice_number'] ?? '';
        if (empty($rawOrderId)) {
            Log::warning('[DokuWebhook] Missing invoice_number in payload');
            return response()->json(['status' => 'invalid'], 400);
        }

        // DOKU tidak mengirim transaction.id — gunakan original_request_id atau authorize_id
        $transactionId = $data['transaction']['original_request_id']
            ?? $data['authorize_id']
            ?? '';
        // Amount ada di order.amount, bukan transaction.amount
        $amount = (float) ($data['order']['amount'] ?? $data['transaction']['amount'] ?? 0);

        try {
            // ── SALDO: order top up (TOPUP-*) bukan invoice → kreditkan saldo pelanggan ──
            if (class_exists(\App\Support\Features\Wallet::class) && \App\Support\Features\Wallet::isTopupOrder($rawOrderId)) {
                $ex = app(\App\Services\DokuService::class)->extractTransactionData($data);
                return response()->json(\App\Support\Features\Wallet::handleGatewayNotification(
                    $rawOrderId, $amount, (string) $transactionId, (string) ($ex['channel'] ?? '')
                ), 200);
            }
            // Cari invoice DULU (di luar transaction) supaya kita tahu DB mana yang
            // perlu di-lock. findInvoice() otomatis switch default DB ke koneksi
            // tempat invoice ditemukan. SETELAH itu, baru bungkus transaction di
            // koneksi yang benar (jadi Payment, dll. ter-commit/rollback dengan benar).
            $invoice = $this->findInvoice($rawOrderId);

            if (!$invoice) {
                Log::warning('[DokuWebhook] Invoice not found', ['order_id' => $rawOrderId]);
                return response()->json(['status' => 'not_found'], 200);
            }

            if ($invoice->status === 'paid') {
                Log::info('[DokuWebhook] Already paid', ['invoice' => $invoice->invoice_number]);
                return response()->json(['status' => 'already_paid'], 200);
            }

            // Cegah duplikat: cek apakah transaction_id sudah pernah diproses
            // di DB MANAPUN (mysql + mysql_b).
            if ($transactionId) {
                foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $c) {
                    try {
                        if (Payment::on($c)->where('gateway_transaction_id', $transactionId)->exists()) {
                            Log::info('[DokuWebhook] Duplicate transaction', ['txn' => $transactionId, 'conn' => $c]);
                            return response()->json(['status' => 'duplicate'], 200);
                        }
                    } catch (\Throwable) {}
                }
            }

            // Sekarang lakukan pay() dalam transaction di koneksi yang sama
            // dengan invoice (sudah di-switch oleh findInvoice).
            $connName = $invoice->getConnectionName();
            DB::connection($connName)->transaction(function () use ($invoice, $amount, $data, $transactionId, $rawOrderId) {
                $payAmount = $amount > 0 ? $amount : (float) $invoice->total_amount;

                // Extract data lengkap (channel, payer name, issuer) untuk notes detail
                $doku      = app(\App\Services\DokuService::class);
                $extracted = $doku->extractTransactionData($data);
                $notes     = $doku->formatPaymentNotes($extracted, '(webhook)');
                $payerRef  = trim(trim(($extracted['payer_name'] ?? '') . ' / ' . ($extracted['payer_account'] ?? ''), ' /'));

                app(InvoiceService::class)->pay(
                    $invoice,
                    $payAmount,
                    'doku',
                    $notes,
                    $extracted['acquirer'] ?? '',
                    $transactionId,
                    $payerRef,
                    $data
                );

                // Bersihkan data gateway setelah lunas
                $updates = ['gateway_transaction_id' => $transactionId ?: null];
                if (array_key_exists('gateway_payment_url', $invoice->getAttributes())) {
                    $updates['gateway_payment_url'] = null;
                }
                if (array_key_exists('gateway_expires_at', $invoice->getAttributes())) {
                    $updates['gateway_expires_at'] = null;
                }
                $invoice->update($updates);

                Log::info('[DokuWebhook] Paid OK', [
                    'invoice'    => $invoice->invoice_number,
                    'order'      => $rawOrderId,
                    'amount'     => $payAmount,
                    'txn'        => $transactionId,
                    'connection' => $invoice->getConnectionName(),
                ]);
            });

            return response()->json(['status' => 'ok']);
        } catch (\Throwable $e) {
            Log::error('[DokuWebhook] Error', [
                'error' => $e->getMessage(),
                'file'  => $e->getFile() . ':' . $e->getLine(),
            ]);
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Cari invoice berdasarkan DOKU order ID di KEDUA DB (Perusahaan A + B).
     *
     * Webhook DOKU adalah request publik tanpa user login → default DB = mysql.
     * Invoice pelanggan Perusahaan B ada di mysql_b. Tanpa cek lintas DB, webhook
     * akan selalu balas "Invoice not found" untuk pelanggan B → status invoice
     * tidak pernah berubah jadi paid.
     *
     * Saat invoice ditemukan di mysql_b, default connection di-switch ke mysql_b
     * supaya InvoiceService::pay() (yang dipanggil setelahnya) bisa create
     * Payment row di DB yang benar.
     */
    private function findInvoice(string $rawOrderId): ?Invoice
    {
        $base = preg_replace('/-R\d+$/', '', $rawOrderId);

        foreach ([
            \App\Services\CompanyContext::CONNECTION_A,
            \App\Services\CompanyContext::CONNECTION_B,
        ] as $conn) {
            try {
                // 1. Exact match gateway_order_id (format baru: INV-... atau INV-...-R{n})
                try {
                    $invoice = Invoice::on($conn)
                        ->where('gateway_order_id', $rawOrderId)
                        ->lockForUpdate()
                        ->first();
                    if ($invoice) {
                        $this->switchDefaultConnection($conn);
                        return $invoice;
                    }
                } catch (\Throwable) {
                    // kolom gateway_order_id mungkin belum ada di DB
                }

                // 2. Exact match invoice_number
                $invoice = Invoice::on($conn)
                    ->where('invoice_number', $rawOrderId)
                    ->lockForUpdate()
                    ->first();
                if ($invoice) {
                    $this->switchDefaultConnection($conn);
                    return $invoice;
                }

                // 3. Strip suffix retry -R{n} lalu cari invoice_number
                if ($base !== $rawOrderId) {
                    $invoice = Invoice::on($conn)
                        ->where('invoice_number', $base)
                        ->lockForUpdate()
                        ->first();
                    if ($invoice) {
                        $this->switchDefaultConnection($conn);
                        return $invoice;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("[DokuWebhook] Error querying {$conn}: " . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Switch default DB ke koneksi tempat invoice ditemukan, supaya layanan
     * berikutnya (Payment, Customer, dll.) menulis ke DB yang konsisten.
     */
    private function switchDefaultConnection(string $conn): void
    {
        DB::setDefaultConnection($conn);
        config(['database.default' => $conn]);
        if ($conn === \App\Services\CompanyContext::CONNECTION_B) {
            app(\App\Services\CompanyContext::class)->set(\App\Services\CompanyContext::COMPANY_B);
        } else {
            app(\App\Services\CompanyContext::class)->set(\App\Services\CompanyContext::COMPANY_A);
        }
    }

    /**
     * Health-check endpoint untuk verify webhook reachable & configuration.
     * GET /webhook/doku/health
     *
     * Response: webhook URL, status configuration credentials A & B, last received timestamp.
     * Public endpoint (no auth) — aman karena tidak expose secret apapun.
     */
    public function health()
    {
        $cidA = (string) setting('doku_client_id', '');
        $skA  = (string) setting('doku_secret_key', '');
        $cidB = (string) setting('doku_client_id_b', '');
        $skB  = (string) setting('doku_secret_key_b', '');

        $lastReceived = \Illuminate\Support\Facades\Cache::get('doku_webhook_last_received');

        return response()->json([
            'webhook_url'  => route('webhook.doku'),
            'method'       => 'POST',
            'company_a' => [
                'client_id_configured'  => $cidA !== '',
                'client_id_preview'     => $cidA !== '' ? substr($cidA, 0, 8) . '...' : null,
                'secret_key_configured' => $skA !== '',
            ],
            'company_b' => [
                'client_id_configured'  => $cidB !== '',
                'client_id_preview'     => $cidB !== '' ? substr($cidB, 0, 8) . '...' : null,
                'secret_key_configured' => $skB !== '',
            ],
            'last_received_at' => $lastReceived,
            'now'              => now()->toIso8601String(),
            'tips'              => [
                'Pastikan webhook URL terdaftar di Dashboard DOKU → Settings → Notification URL.',
                'Untuk kedua company (A & B), URL webhook sama, tapi credential DOKU di dashboard masing-masing.',
                'Tail log: tail -f storage/logs/laravel.log | grep DokuWebhook',
            ],
        ]);
    }
}
