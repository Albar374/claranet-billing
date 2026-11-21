<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class DokuService
{
    private string $clientId;
    private string $secretKey;
    private string $merchantId;
    private string $terminalId;
    private string $baseUrl;
    private string $targetPath = '/checkout/v1/payment';

    public function __construct()
    {
        $this->loadConfig();
    }

    /**
     * Load DOKU credentials berdasarkan DEFAULT CONNECTION saat ini.
     * - mysql (Perusahaan A) → key biasa (doku_client_id, ...)
     * - mysql_b (Perusahaan B) → key dengan suffix _b (doku_client_id_b, ...).
     *   Fallback ke key biasa kalau key _b kosong.
     *
     * Dipanggil otomatis di constructor + tiap operasi penting agar dynamic
     * saat default connection berubah mid-request (mis. di scheduler loop multi-DB).
     */
    public function loadConfig(): void
    {
        $isCompanyB = \DB::getDefaultConnection() === CompanyContext::CONNECTION_B;
        $suffix     = $isCompanyB ? '_b' : '';

        // Helper: ambil setting key dengan suffix, fallback ke key biasa kalau kosong
        $get = function (string $key) use ($suffix) {
            $val = (string) setting($key . $suffix, '');
            return $val !== '' ? $val : (string) setting($key, '');
        };

        $this->clientId   = $get('doku_client_id');
        $this->secretKey  = $get('doku_secret_key');
        $this->merchantId = $get('doku_merchant_id');
        $this->terminalId = $get('doku_terminal_id') ?: 'A01';
        $mode             = setting('doku_mode' . $suffix, '') ?: setting('doku_mode', 'sandbox');
        $this->baseUrl    = $mode === 'production'
            ? 'https://api.doku.com'
            : 'https://api-sandbox.doku.com';
    }

    public function isEnabled(): bool
    {
        // Reload config kalau default connection berubah sejak constructor.
        $this->loadConfig();
        return (bool) setting('doku_enabled', false)
            && !empty($this->clientId)
            && !empty($this->secretKey);
    }

    public function checkStatus(Invoice $invoice): ?array
    {
        $this->loadConfig();

        // Saat order DOKU expire, sistem buat order baru dengan suffix -R1, -R2, dst.
        // Pelanggan mungkin bayar di order ID retry SEBELUMNYA (bukan yang paling baru).
        // Strategi: coba semua varian order_id sampai ketemu yg paid.
        $candidates = $this->buildOrderIdCandidates($invoice);

        $lastResult = null;
        foreach ($candidates as $orderRef) {
            $result = $this->queryStatusByOrderId($orderRef, $invoice);
            if ($result === null) continue;

            $lastResult = $result;

            // Kalau varian ini sudah paid, langsung pakai
            if ($this->isPaidStatus($result)) {
                // Update gateway_order_id ke varian yg paid (untuk audit)
                if ($invoice->gateway_order_id !== $orderRef) {
                    $invoice->updateQuietly(['gateway_order_id' => $orderRef]);
                }
                return $result;
            }
        }

        // Fallback: kalau tidak ada yg paid, return hasil terakhir (untuk show status pending)
        return $lastResult;
    }

    /**
     * Bangun list order_id candidates untuk DOKU API.
     *
     * Strategi efisien (dari blind R1-R10 → hanya order_id yang benar-benar pernah dibuat):
     *  1. gateway_order_id_history ada → pakai isinya (paling akurat)
     *  2. history kosong, gateway_order_id ada → AUTO-HEAL: derive history dari pola order_id terakhir,
     *     simpan ke kolom history supaya scan berikutnya langsung pakai (no rederive)
     *  3. history kosong & gateway_order_id kosong → scan invoice_number saja (1 call)
     */
    private function buildOrderIdCandidates(Invoice $invoice): array
    {
        $base = $invoice->invoice_number;

        // 1. History tersedia → langsung pakai
        $history = is_array($invoice->gateway_order_id_history) ? $invoice->gateway_order_id_history : [];
        if (!empty($history)) {
            return array_values(array_unique($history));
        }

        // 2. Auto-heal: derive dari gateway_order_id (legacy invoice yang belum punya history)
        $existing = $invoice->gateway_order_id;
        if (!empty($existing)) {
            $derived = $this->deriveHistoryFromOrderId($base, $existing);
            // Persist hasil derive agar scan berikutnya skip step ini
            $invoice->updateQuietly(['gateway_order_id_history' => $derived]);
            return $derived;
        }

        // 3. Belum pernah generate payment → coba base saja
        return [$base];
    }

    /**
     * Rekonstruksi history dari satu nilai gateway_order_id saat ini.
     * Pola:
     *  - "INV-001"      → ["INV-001"]
     *  - "INV-001-R3"   → ["INV-001", "INV-001-R1", "INV-001-R2", "INV-001-R3"]
     *  - format tak dikenal → [base, gateway_order_id]
     */
    private function deriveHistoryFromOrderId(string $base, string $existing): array
    {
        if ($existing === $base) {
            return [$base];
        }
        if (preg_match('/^' . preg_quote($base, '/') . '-R(\d+)$/', $existing, $m)) {
            $n = (int) $m[1];
            $list = [$base];
            for ($i = 1; $i <= $n; $i++) {
                $list[] = $base . '-R' . $i;
            }
            return $list;
        }
        // Format lama (timestamp etc.) — minimal coba base + existing
        return array_values(array_unique([$base, $existing]));
    }

    /**
     * Query DOKU API /orders/v1/status/{order_id}. Return decoded JSON atau null kalau gagal.
     *
     * Rate-limit protection:
     *  - Delay 150ms antar call (max ~6 req/sec, di bawah threshold DOKU ~10 req/sec)
     *  - Retry on HTTP 429 (Too Many Requests) max 2x dengan jeda 1 detik.
     */
    private function queryStatusByOrderId(string $orderRef, Invoice $invoice): ?array
    {
        // Throttle antar call DOKU — bisa diatur dari Pengaturan → Payment Gateway.
        // Default 150ms = ~6.6 req/sec. Naikkan kalau sering kena 429 (200-300ms).
        $throttleMs = (int) setting('doku_sync_throttle_ms', 150);
        $throttleMs = max(50, min($throttleMs, 2000)); // clamp 50-2000ms
        usleep($throttleMs * 1000);

        $maxRetry = 2;
        for ($attempt = 0; $attempt <= $maxRetry; $attempt++) {
            $requestId        = Str::uuid()->toString();
            $requestTimestamp = gmdate('Y-m-d\TH:i:s\Z');
            $targetPath       = '/orders/v1/status/' . $orderRef;

            $componentToSign = implode("\n", [
                'Client-Id:'         . $this->clientId,
                'Request-Id:'        . $requestId,
                'Request-Timestamp:' . $requestTimestamp,
                'Request-Target:'    . $targetPath,
            ]);

            $hmac      = base64_encode(hash_hmac('sha256', $componentToSign, $this->secretKey, true));
            $signature = 'HMACSHA256=' . $hmac;

            $ch = curl_init($this->baseUrl . $targetPath);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Client-Id: '         . $this->clientId,
                    'Request-Id: '        . $requestId,
                    'Request-Timestamp: ' . $requestTimestamp,
                    'Signature: '         . $signature,
                ],
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);

            $responseBody = curl_exec($ch);
            $httpCode     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError    = curl_error($ch);
            curl_close($ch);

            \Illuminate\Support\Facades\Log::info('[DokuCheckStatus]', [
                'invoice'   => $invoice->invoice_number,
                'order_ref' => $orderRef,
                'http_code' => $httpCode,
                'attempt'   => $attempt + 1,
                'curl_error'=> $curlError ?: null,
                // Trim response untuk hindari spam log
                'response'  => is_string($responseBody) ? mb_substr($responseBody, 0, 1000) : null,
            ]);

            if ($curlError) return null;

            // HTTP 429 → rate limited, retry setelah jeda eksponensial
            if ($httpCode === 429 && $attempt < $maxRetry) {
                sleep(1 + $attempt); // 1s, lalu 2s
                continue;
            }

            if ($httpCode !== 200) return null;

            return json_decode($responseBody, true) ?: null;
        }

        return null;
    }

    /**
     * Masa berlaku link pembayaran DOKU dalam menit. Bisa diubah dari
     * Pengaturan → Payment Gateway → "Masa berlaku link pembayaran DOKU".
     * Default 60 menit. Min 5 menit, max 10080 menit (7 hari).
     */
    public function expiryMinutes(): int
    {
        $m = (int) setting('doku_payment_expiry_minutes', 60);
        return max(5, min($m, 10080));
    }

    /**
     * Cek apakah invoice masih punya URL pembayaran aktif untuk method & bank yg sama.
     * Jika ya, kembalikan URL tersebut (hindari buat order baru = hindari double invoice).
     */
    public function getActivePaymentUrl(Invoice $invoice, string $method, ?string $bankCode = null): ?string
    {
        if (!$invoice->gateway_payment_url) return null;
        if (!$invoice->gateway_expires_at)  return null;
        // Sisakan buffer 3 menit agar URL tidak kadaluarsa tepat saat dibuka
        if ($invoice->gateway_expires_at->lt(now()->addMinutes(3))) return null;
        // Validasi metode masih sama
        $storedMethod = $invoice->payment_method ?? '';
        $methodMatch  = match($method) {
            'va'       => str_starts_with($storedMethod, 'va_') && $invoice->gateway_bank_code === $bankCode,
            'qris'     => $storedMethod === 'qris',
            'checkout' => $storedMethod === 'checkout',
            default    => false,
        };
        return $methodMatch ? $invoice->gateway_payment_url : null;
    }

    /**
     * Cek apakah aman buat link DOKU baru untuk invoice ini.
     * Mencegah customer punya 2+ link aktif sekaligus (root cause double payment).
     *
     * Hasil:
     *  - allowed=true  → boleh buat link baru (caller lanjut ke createPayment normal)
     *  - allowed=false + reuse_response → link existing masih aktif, kembalikan link itu
     *  - allowed=false + reason='invoice_already_paid'      → invoice sudah lunas
     *  - allowed=false + reason='paid_at_doku_pending_sync' → terbayar di DOKU, autosync belum jalan
     *
     * Bisa di-disable lewat setting `doku_prevent_double_link` (default aktif).
     */
    public function canCreateNewLink(Invoice $invoice): array
    {
        $this->loadConfig();

        // Feature toggle — admin bisa matikan dari Pengaturan kalau perlu emergency
        if (!setting('doku_prevent_double_link', '1')) {
            return ['allowed' => true, 'reason' => 'feature_disabled'];
        }

        // Belum pernah generate link apapun → aman buat link pertama
        if (empty($invoice->gateway_payment_url) || empty($invoice->gateway_order_id)) {
            return ['allowed' => true, 'reason' => 'no_existing_link'];
        }

        // Invoice sudah lunas — tidak boleh buat link baru sama sekali
        if ($invoice->status === 'paid') {
            return ['allowed' => false, 'reason' => 'invoice_already_paid'];
        }

        // Link lokal sudah expired → boleh buat baru (link di DOKU pasti juga sudah mati)
        if ($invoice->gateway_expires_at && $invoice->gateway_expires_at->lt(now())) {
            return ['allowed' => true, 'reason' => 'local_expired'];
        }

        // Tidak ada expiry tersimpan (data legacy) → biarkan buat baru supaya tidak stuck
        if (!$invoice->gateway_expires_at) {
            return ['allowed' => true, 'reason' => 'no_local_expiry'];
        }

        // Link masih hidup secara lokal — VERIFY ke DOKU untuk pastikan
        $status = $this->queryStatusByOrderId($invoice->gateway_order_id, $invoice);

        if (!$status) {
            // DOKU unreachable → fallback aman: biarkan buat baru
            \Illuminate\Support\Facades\Log::warning(
                '[DokuService] canCreateNewLink: query DOKU gagal, izinkan create baru',
                ['invoice' => $invoice->invoice_number, 'order_id' => $invoice->gateway_order_id]
            );
            return ['allowed' => true, 'reason' => 'doku_unreachable'];
        }

        // PAID di DOKU → invoice akan auto-sync dalam 1-2 menit, jangan buat link baru
        if ($this->isPaidStatus($status)) {
            \Illuminate\Support\Facades\Log::warning(
                '[DokuService] canCreateNewLink: PAID detected di DOKU, blok create baru',
                ['invoice' => $invoice->invoice_number, 'order_id' => $invoice->gateway_order_id]
            );
            return ['allowed' => false, 'reason' => 'paid_at_doku_pending_sync'];
        }

        $orderStatus = strtoupper($status['order']['status'] ?? '');
        $txStatus    = strtoupper($status['transaction']['status'] ?? '');

        // Masih PENDING/GENERATED di DOKU → reuse link existing
        $isStillActive = in_array($orderStatus, ['ORDER_GENERATED', 'ORDER_PENDING'], true)
                      || in_array($txStatus, ['PENDING', 'GENERATED'], true);

        if ($isStillActive) {
            \Illuminate\Support\Facades\Log::info(
                '[DokuService] canCreateNewLink: reuse link aktif (cegah double payment)',
                [
                    'invoice'    => $invoice->invoice_number,
                    'order_id'   => $invoice->gateway_order_id,
                    'expires_at' => optional($invoice->gateway_expires_at)->toIso8601String(),
                ]
            );

            // Bentuk response menyerupai createPayment, biar caller pakai langsung
            return [
                'allowed'        => false,
                'reason'         => 'reuse_existing_active_link',
                'reuse_response' => [
                    'response' => [
                        'payment' => [
                            'url'      => $invoice->gateway_payment_url,
                            'token_id' => $invoice->gateway_transaction_id,
                        ],
                        'order' => [
                            'session_id' => $invoice->gateway_transaction_id,
                        ],
                    ],
                    '_reused' => true,
                ],
            ];
        }

        // EXPIRED/CANCELED di DOKU walau lokal masih hidup → boleh buat baru
        return ['allowed' => true, 'reason' => 'expired_at_doku:' . ($orderStatus ?: $txStatus)];
    }

    public function createPayment(Invoice $invoice, array $paymentMethodTypes = [], ?string $overrideCallbackUrl = null, ?string $overrideCallbackResultUrl = null): array
    {
        $this->loadConfig();

        // ── PREVENTION DOUBLE PAYMENT ───────────────────────────────────────────
        // Cegah buat link DOKU baru (mis. -R2) kalau link sebelumnya masih hidup.
        // Tanpa ini, customer bisa punya beberapa link aktif sekaligus → bayar 2x.
        $check = $this->canCreateNewLink($invoice);
        if (!$check['allowed']) {
            // Link existing masih ACTIVE di DOKU → kembalikan link itu, jangan buat baru
            if (isset($check['reuse_response'])) {
                return $check['reuse_response'];
            }
            // Sudah lunas / sudah terbayar di DOKU → block dengan pesan informatif
            if ($check['reason'] === 'invoice_already_paid') {
                throw new \RuntimeException('Invoice ini sudah lunas. Tidak bisa membuat link pembayaran baru.');
            }
            if ($check['reason'] === 'paid_at_doku_pending_sync') {
                throw new \RuntimeException(
                    'Pembayaran sudah diterima oleh DOKU untuk order ' . $invoice->gateway_order_id . '. '
                    . 'Status invoice akan otomatis ter-update dalam 1-2 menit. Silakan refresh halaman.'
                );
            }
            throw new \RuntimeException('Tidak dapat membuat link pembayaran baru: ' . $check['reason']);
        }

        $notifyUrl      = route('webhook.doku');
        $callbackUrl    = $overrideCallbackUrl ?? ($invoice->public_token
            ? route('invoices.public', $invoice->public_token)
            : route('invoices.show', $invoice));
        $callbackResult = $overrideCallbackResultUrl ?? ($invoice->public_token
            ? route('invoices.public.doku-callback', $invoice->public_token)
            : route('invoices.doku-callback', $invoice));

        $maxAttempts = 3;

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            // Generate DOKU order ID:
            // - Pertama kali  : gunakan invoice_number langsung  (contoh: INV-202604-00001)
            // - Retry ke-2, 3 : tambahkan suffix -R{n}           (contoh: INV-202604-00001-R2)
            $dokuInvoiceNumber = $this->nextDokuOrderId($invoice);

            $requestId        = Str::uuid()->toString();
            $requestTimestamp = gmdate('Y-m-d\TH:i:s\Z');

            $body = [
                'order' => [
                    'amount'              => (int) $invoice->total_amount,
                    'invoice_number'      => $dokuInvoiceNumber,
                    'currency'            => 'IDR',
                    'callback_url'        => $callbackUrl,
                    'callback_url_cancel' => $callbackUrl,
                    'callback_url_result' => $callbackResult,
                    'language'            => 'ID',
                ],
                'payment' => array_filter([
                    'payment_due_date'    => $this->expiryMinutes(),
                    'payment_method_types'=> !empty($paymentMethodTypes) ? $paymentMethodTypes : null,
                ]),
                'customer' => array_filter([
                    'name'  => $invoice->customer->name ?? '',
                    'email' => $invoice->customer->email ?? '',
                    'phone' => $this->sanitizePhone($invoice->customer->phone ?? '') ?: null,
                ]),
                'additional_info' => [
                    'override_notification_url' => $notifyUrl,
                ],
            ];

            $bodyJson  = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $signature = $this->generateSignature($requestId, $requestTimestamp, $bodyJson);

            $headers = [
                'Content-Type'      => 'application/json',
                'Client-Id'         => $this->clientId,
                'Request-Id'        => $requestId,
                'Request-Timestamp' => $requestTimestamp,
                'Signature'         => $signature,
            ];

            try {
                $response = $this->post($this->baseUrl . $this->targetPath, $bodyJson, $headers);

                // Simpan referensi order DOKU agar checkStatus() bisa gunakan invoice_number yg benar
                // + append ke history (untuk efficient sync — scan hanya order yg pernah dibuat)
                $history = is_array($invoice->gateway_order_id_history) ? $invoice->gateway_order_id_history : [];

                // AUTO-HEAL: kalau history kosong tapi gateway_order_id existing ada (legacy invoice
                // yang sudah retry sebelum kolom history exist), derive history dari pola lama dulu
                // supaya jejak attempt sebelumnya (R1, R2, ...) tidak hilang saat append order baru.
                if (empty($history) && !empty($invoice->gateway_order_id) && $invoice->gateway_order_id !== $dokuInvoiceNumber) {
                    $history = $this->deriveHistoryFromOrderId($invoice->invoice_number, $invoice->gateway_order_id);
                }

                if (!in_array($dokuInvoiceNumber, $history, true)) {
                    $history[] = $dokuInvoiceNumber;
                }
                $invoice->updateQuietly([
                    'gateway_order_id'         => $dokuInvoiceNumber,
                    'gateway_order_id_history' => $history,
                ]);

                return $response;

            } catch (\RuntimeException $e) {
                if ($attempt < $maxAttempts - 1 && $this->isAlreadyUsedError($e->getMessage())) {
                    // Tandai order ID ini sebagai "sudah dipakai" di DOKU
                    // agar nextDokuOrderId() menghasilkan suffix berikutnya (-R2, -R3, dst.)
                    $invoice->gateway_order_id = $dokuInvoiceNumber;
                    \Illuminate\Support\Facades\Log::warning('[DokuService] INVOICE ALREADY USED, retrying', [
                        'invoice'   => $invoice->invoice_number,
                        'used_id'   => $dokuInvoiceNumber,
                        'attempt'   => $attempt + 1,
                    ]);
                    continue;
                }

                throw $e;
            }
        }

        // Seharusnya tidak tercapai, tapi PHP butuh return statement
        throw new \RuntimeException('Gagal membuat pembayaran DOKU setelah ' . $maxAttempts . ' percobaan.');
    }

    /**
     * Tentukan DOKU order ID untuk invoice ini.
     *
     * Aturan:
     *  - Belum pernah buat order → gunakan invoice_number langsung
     *  - Sebelumnya pakai invoice_number (attempt 1) → next = invoice_number-R2
     *  - Sebelumnya invoice_number-R{n}              → next = invoice_number-R{n+1}
     *  - Format lama (timestamp) / tidak dikenal      → reset ke invoice_number-R2
     */
    private function nextDokuOrderId(Invoice $invoice): string
    {
        $existing = $invoice->gateway_order_id;
        $base     = $invoice->invoice_number;

        if (empty($existing)) {
            // Pertama kali — gunakan invoice_number bersih
            return $base;
        }

        if ($existing === $base) {
            // Attempt ke-2 setelah URL pertama kadaluarsa
            return $base . '-R2';
        }

        // Cek pola retry sebelumnya (INV-...-R2, -R3, dst)
        if (preg_match('/^' . preg_quote($base, '/') . '-R(\d+)$/', $existing, $m)) {
            return $base . '-R' . ((int) $m[1] + 1);
        }

        // Format lama (timestamp) atau tidak dikenal — mulai ulang dari R2
        return $base . '-R2';
    }

    private function generateSignature(string $requestId, string $timestamp, string $bodyJson): string
    {
        // Digest = Base64(SHA-256(requestBody))
        $digest = base64_encode(hash('sha256', $bodyJson, true));

        // Component to sign
        $componentToSign = implode("\n", [
            'Client-Id:'         . $this->clientId,
            'Request-Id:'        . $requestId,
            'Request-Timestamp:' . $timestamp,
            'Request-Target:'    . $this->targetPath,
            'Digest:'            . $digest,
        ]);

        // HMACSHA256=Base64(HMAC-SHA256(componentToSign, secretKey))
        $hmac = base64_encode(hash_hmac('sha256', $componentToSign, $this->secretKey, true));

        return 'HMACSHA256=' . $hmac;
    }

    /**
     * Buat Virtual Account melalui DOKU Checkout dengan filter bank tertentu.
     * Mengembalikan array berisi payment_url.
     */
    public function createVirtualAccount(Invoice $invoice, string $bankCode): array
    {
        // Map kode bank ke tipe metode pembayaran DOKU
        $bankTypeMap = [
            'BCA'     => 'VIRTUAL_ACCOUNT_BCA',
            'BNI'     => 'VIRTUAL_ACCOUNT_BNI',
            'BRI'     => 'VIRTUAL_ACCOUNT_BRI',
            'MANDIRI' => 'VIRTUAL_ACCOUNT_MANDIRI',
            'CIMB'    => 'VIRTUAL_ACCOUNT_CIMB',
            'BSI'     => 'VIRTUAL_ACCOUNT_BSI',
            'PERMATA' => 'VIRTUAL_ACCOUNT_PERMATA',
        ];

        $paymentType = $bankTypeMap[strtoupper($bankCode)] ?? 'VIRTUAL_ACCOUNT_BCA';

        $result = $this->createPayment($invoice, [$paymentType]);

        $paymentUrl = $result['response']['payment']['url']
            ?? $result['payment']['url']
            ?? null;

        if (!$paymentUrl) {
            throw new \RuntimeException('URL pembayaran DOKU tidak ditemukan.');
        }

        $updates = [
            'payment_method'      => 'va_' . strtolower($bankCode),
            'payment_gateway'     => 'doku',
            'gateway_payment_url' => $paymentUrl,
            'gateway_bank_code'   => strtoupper($bankCode),
        ];
        // Hanya reset expiry kalau link baru. Reuse pertahankan expiry asli supaya
        // fast-path WA link redirect tahu link memang masih hidup di DOKU.
        if (empty($result['_reused'])) {
            $updates['gateway_expires_at'] = now()->addMinutes($this->expiryMinutes());
        }
        $invoice->update($updates);

        return ['payment_url' => $paymentUrl, 'bank_code' => $bankCode];
    }

    /**
     * Buat pembayaran QRIS melalui DOKU Checkout dengan filter QRIS.
     */
    public function createQris(Invoice $invoice): array
    {
        $result = $this->createPayment($invoice, ['QRIS']);

        $paymentUrl = $result['response']['payment']['url']
            ?? $result['payment']['url']
            ?? null;

        if (!$paymentUrl) {
            throw new \RuntimeException('URL pembayaran QRIS DOKU tidak ditemukan.');
        }

        $updates = [
            'payment_method'      => 'qris',
            'payment_gateway'     => 'doku',
            'gateway_payment_url' => $paymentUrl,
            'gateway_bank_code'   => null,
        ];
        if (empty($result['_reused'])) {
            $updates['gateway_expires_at'] = now()->addMinutes($this->expiryMinutes());
        }
        $invoice->update($updates);

        return ['payment_url' => $paymentUrl];
    }

    // ── SNAP QRIS ─────────────────────────────────────────────────────────────

    /**
     * Get SNAP B2B access token (symmetric — HMAC_SHA512, no RSA key needed).
     * Cached for 14 minutes (token valid ~15 min).
     */
    public function getSnapB2bToken(): string
    {
        $cacheKey = 'doku_snap_b2b_token_' . md5($this->clientId);

        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        $timestamp = $this->snapTimestamp();
        // Signature: Base64(HMAC_SHA512(secretKey, clientId + "|" + timestamp))
        $stringToSign = $this->clientId . '|' . $timestamp;
        $signature    = base64_encode(hash_hmac('sha512', $stringToSign, $this->secretKey, true));

        $body    = json_encode(['grantType' => 'client_credentials', 'additionalInfo' => new \stdClass()]);
        $url     = $this->baseUrl . '/auth/v1/access-token/b2b';   // symmetric B2B token endpoint
        $headers = [
            'Content-Type'  => 'application/json',
            'X-CLIENT-KEY'  => $this->clientId,
            'X-TIMESTAMP'   => $timestamp,
            'X-SIGNATURE'   => $signature,
        ];

        $response = $this->postSnap($url, $body, $headers);
        $token    = $response['accessToken'] ?? null;

        if (!$token) {
            // Hapus cache agar percobaan berikutnya tidak memakai token lama yang tidak valid
            Cache::forget($cacheKey);
            throw new \RuntimeException('Gagal mendapatkan SNAP B2B token: ' . ($response['responseMessage'] ?? json_encode($response)));
        }

        $expiresIn = (int) ($response['expiresIn'] ?? 900);
        Cache::put($cacheKey, $token, now()->addSeconds($expiresIn - 60));

        return $token;
    }

    /**
     * Generate QRIS via DOKU SNAP API.
     * Returns ['qr_content' => '...', 'reference_no' => '...', 'partner_reference_no' => '...']
     */
    public function generateSnapQris(Invoice $invoice): array
    {
        if (!$this->merchantId || !$this->terminalId) {
            throw new \RuntimeException('Merchant ID dan Terminal ID DOKU belum dikonfigurasi untuk QRIS.');
        }

        $accessToken       = $this->getSnapB2bToken();
        $timestamp         = $this->snapTimestamp();
        $externalId        = $this->snapExternalId();
        $partnerRef        = $invoice->invoice_number;
        $validityPeriod    = now()->addMinutes(15)->format('Y-m-d\TH:i:sP');

        $endpoint = '/snap-adapter/b2b/v1.0/qr/qr-mpm-generate';
        $body = json_encode([
            'partnerReferenceNo' => $partnerRef,
            'amount'             => ['value' => number_format($invoice->total_amount, 2, '.', ''), 'currency' => 'IDR'],
            'merchantId'         => $this->merchantId,
            'terminalId'         => $this->terminalId,
            'validityPeriod'     => $validityPeriod,
            'additionalInfo'     => ['postalCode' => '00000', 'feeType' => '1'],
        ], JSON_UNESCAPED_SLASHES);

        $signature = $this->snapRequestSignature('POST', $endpoint, $accessToken, $body, $timestamp);

        $headers = [
            'Content-Type'   => 'application/json',
            'X-PARTNER-ID'   => $this->clientId,
            'X-TIMESTAMP'    => $timestamp,
            'X-EXTERNAL-ID'  => $externalId,
            'X-SIGNATURE'    => $signature,
            'Authorization'  => 'Bearer ' . $accessToken,
            'CHANNEL-ID'     => 'H2H',
        ];

        $response = $this->postSnap($this->baseUrl . $endpoint, $body, $headers);

        if (empty($response['qrContent'])) {
            throw new \RuntimeException('QRIS tidak berhasil digenerate: ' . ($response['responseMessage'] ?? json_encode($response)));
        }

        $invoice->update([
            'payment_method'      => 'qris',
            'payment_gateway'     => 'doku',
            'gateway_reference'   => $response['referenceNo'] ?? $partnerRef,
        ]);

        return [
            'qr_content'           => $response['qrContent'],
            'reference_no'         => $response['referenceNo'] ?? $partnerRef,
            'partner_reference_no' => $response['partnerReferenceNo'] ?? $partnerRef,
            'validity_period'      => $validityPeriod,
            'amount'               => (int) $invoice->total_amount,
        ];
    }

    /**
     * Query QRIS payment status.
     * Returns ['paid' => bool, 'status_code' => '00', 'paid_time' => '...']
     */
    public function querySnapQris(string $partnerReferenceNo, string $referenceNo): array
    {
        $accessToken = $this->getSnapB2bToken();
        $timestamp   = $this->snapTimestamp();
        $externalId  = $this->snapExternalId();

        $endpoint = '/snap-adapter/b2b/v1.0/qr/qr-mpm-query';
        $body = json_encode([
            'originalReferenceNo'        => $referenceNo,
            'originalPartnerReferenceNo' => $partnerReferenceNo,
            'merchantId'                 => $this->merchantId,
            'serviceCode'                => '47',
        ], JSON_UNESCAPED_SLASHES);

        $signature = $this->snapRequestSignature('POST', $endpoint, $accessToken, $body, $timestamp);

        $headers = [
            'Content-Type'   => 'application/json',
            'X-PARTNER-ID'   => $this->clientId,
            'X-TIMESTAMP'    => $timestamp,
            'X-EXTERNAL-ID'  => $externalId,
            'X-SIGNATURE'    => $signature,
            'Authorization'  => 'Bearer ' . $accessToken,
            'CHANNEL-ID'     => 'H2H',
        ];

        $response = $this->postSnap($this->baseUrl . $endpoint, $body, $headers);

        $status = $response['latestTransactionStatus'] ?? null;
        return [
            'paid'        => $status === '00',
            'status_code' => $status,
            'paid_time'   => $response['paidTime'] ?? null,
            'raw'         => $response,
        ];
    }

    /** SNAP timestamp in WIB (Asia/Jakarta) */
    private function snapTimestamp(): string
    {
        return now()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
    }

    /** Unique numeric external ID (max 32 digits) */
    private function snapExternalId(): string
    {
        return substr(str_replace('.', '', (string) microtime(true)) . mt_rand(100, 999), 0, 32);
    }

    /**
     * SNAP request signature: HMAC_SHA512(secretKey, stringToSign)
     * stringToSign = METHOD:endpoint:accessToken:lowercase(hex(sha256(body))):timestamp
     */
    private function snapRequestSignature(string $method, string $endpoint, string $token, string $body, string $timestamp): string
    {
        $bodyHash     = strtolower(bin2hex(hash('sha256', $body, true)));
        $stringToSign = $method . ':' . $endpoint . ':' . $token . ':' . $bodyHash . ':' . $timestamp;
        return base64_encode(hash_hmac('sha512', $stringToSign, $this->secretKey, true));
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * HTTP POST khusus DOKU SNAP API.
     * SNAP selalu mengembalikan HTTP 200; status sukses/gagal ada di responseCode.
     * responseCode "2xxxxxx" = sukses, lainnya = gagal.
     */
    private function postSnap(string $url, string $body, array $headers): array
    {
        \Illuminate\Support\Facades\Log::info('[DokuSnap] Request', [
            'url'  => $url,
            'body' => $body,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => array_map(
                fn($k, $v) => "$k: $v",
                array_keys($headers),
                array_values($headers)
            ),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $responseBody = curl_exec($ch);
        $httpCode     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError    = curl_error($ch);
        curl_close($ch);

        \Illuminate\Support\Facades\Log::info('[DokuSnap] Response', [
            'url'      => $url,
            'httpCode' => $httpCode,
            'body'     => $responseBody,
            'error'    => $curlError ?: null,
        ]);

        if ($curlError) {
            throw new \RuntimeException('DOKU SNAP cURL error: ' . $curlError);
        }

        $decoded = json_decode($responseBody, true) ?? [];

        // HTTP error (4xx/5xx) — SNAP biasanya tetap 200, tapi jaga-jaga
        if ($httpCode >= 400) {
            $msg = $decoded['responseMessage'] ?? $decoded['message'] ?? $responseBody;
            throw new \RuntimeException("DOKU SNAP HTTP $httpCode: $msg");
        }

        // SNAP responseCode: "2xxxxxxx" = sukses
        $responseCode = $decoded['responseCode'] ?? '';
        if ($responseCode !== '' && !str_starts_with($responseCode, '2')) {
            throw new \RuntimeException('DOKU SNAP error [' . $responseCode . ']: ' . ($decoded['responseMessage'] ?? $responseCode));
        }

        return $decoded;
    }

    private function post(string $url, string $body, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => array_map(
                fn($k, $v) => "$k: $v",
                array_keys($headers),
                array_values($headers)
            ),
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $responseBody = curl_exec($ch);
        $httpCode     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error        = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \RuntimeException('DOKU cURL error: ' . $error);
        }

        $decoded = json_decode($responseBody, true);

        if ($httpCode !== 200) {
            // DOKU mengembalikan error dalam beberapa format:
            //   {"error_messages": ["..."]}          ← format lama
            //   {"message": ["INVOICE ALREADY USED"]} ← format baru (array)
            //   {"message": "some string"}             ← kadang string
            $messages = $decoded['error_messages']
                ?? (isset($decoded['message']) ? (array) $decoded['message'] : null)
                ?? [$responseBody];
            throw new \RuntimeException('DOKU error: ' . implode(', ', $messages));
        }

        return $decoded;
    }

    /**
     * Cek apakah response checkStatus() menunjukkan pembayaran sudah berhasil.
     * Kondisi lunas: transaction.status = SUCCESS  ATAU  order.status = ORDER_PAID
     */
    public function isPaidStatus(array $status): bool
    {
        $txnStatus   = strtoupper($status['transaction']['status'] ?? '');
        $orderStatus = strtoupper($status['order']['status'] ?? '');

        return $txnStatus === 'SUCCESS' || $orderStatus === 'ORDER_PAID';
    }

    /**
     * Ekstrak data transaksi dari response checkStatus() atau webhook payload.
     * Mengembalikan ['txn_id', 'amount', 'acquirer', 'channel', 'payer_name',
     * 'payer_issuer', 'payer_account', 'raw'].
     *
     * DOKU tidak mengembalikan transaction.id — gunakan original_request_id (atau
     * authorize_id untuk kartu kredit) sebagai idempotency key.
     * Amount ada di order.amount, bukan transaction.amount.
     *
     * Untuk QRIS, info pembayar (nama, bank) ada di qris_payment.*. Untuk VA/O2O,
     * info pembayar bisa di virtual_account_info, online_to_offline_info, dll.
     */
    public function extractTransactionData(array $status): array
    {
        $txnId = $status['transaction']['original_request_id']
            ?? $status['authorize_id']
            ?? $status['transaction']['id']
            ?? '';

        // Amount utama di order.amount
        $amount = (float) ($status['order']['amount']
            ?? $status['transaction']['amount']
            ?? 0);

        $acquirer = $status['acquirer']['id']
            ?? $status['acquirer']['name']
            ?? '';

        $channel = $status['channel']['id'] ?? '';

        // Info pembayar — coba beberapa source tergantung channel
        $payerName   = '';
        $payerIssuer = '';
        $payerAccount = '';

        if (!empty($status['qris_payment'])) {
            $payerName    = trim($status['qris_payment']['payer_account_name']    ?? '');
            $payerIssuer  = trim($status['qris_payment']['payer_account_issuer']  ?? '');
            $payerAccount = trim($status['qris_payment']['payer_account_id']      ?? '');
        }
        if (!empty($status['virtual_account_info'])) {
            $payerName    = $payerName    ?: trim($status['virtual_account_info']['account_name']   ?? '');
            $payerAccount = $payerAccount ?: trim($status['virtual_account_info']['virtual_account_number'] ?? '');
        }
        if (!empty($status['online_to_offline_info'])) {
            $payerAccount = $payerAccount ?: trim($status['online_to_offline_info']['payment_code'] ?? '');
        }

        return [
            'txn_id'        => !empty($txnId) ? $txnId : null,
            'amount'        => $amount,
            'acquirer'      => $acquirer,
            'channel'       => $channel,
            'payer_name'    => $payerName,
            'payer_issuer'  => $payerIssuer,
            'payer_account' => $payerAccount,
            'raw'           => $status,
        ];
    }

    /**
     * Bangun string notes user-friendly dari hasil extractTransactionData().
     * Lebih informatif daripada hanya "DOKU Checkout: DOKU".
     *
     * Contoh output:
     *  - "DOKU QRIS - IRMA RESTI YUNITA (Bank BNI)"
     *  - "DOKU - Alfamart"
     *  - "DOKU VA BCA"
     *  - "DOKU Checkout" (fallback)
     *
     * Suffix opsional untuk audit trail: " (webhook)", " (auto sync)", dll.
     */
    public function formatPaymentNotes(array $extracted, string $suffix = ''): string
    {
        $channel  = strtoupper((string) ($extracted['channel']  ?? ''));
        $acquirer = strtoupper((string) ($extracted['acquirer'] ?? ''));
        $payer    = trim((string) ($extracted['payer_name']    ?? ''));
        $issuer   = trim((string) ($extracted['payer_issuer']  ?? ''));

        // Map channel ke label user-friendly
        $channelLabel = match (true) {
            $channel === 'QRIS'                                   => 'QRIS',
            str_contains($channel, 'ONLINE_TO_OFFLINE_ALFA')      => 'Alfamart',
            str_contains($channel, 'ONLINE_TO_OFFLINE_INDOMARET') => 'Indomaret',
            str_contains($channel, 'ONLINE_TO_OFFLINE')           => 'Tunai Mitra',
            str_starts_with($channel, 'VIRTUAL_ACCOUNT')          => 'VA ' . trim(str_replace(['VIRTUAL_ACCOUNT_', '_'], ['', ' '], $channel)),
            str_starts_with($channel, 'EMONEY')                   => 'E-Money ' . trim(str_replace(['EMONEY_', '_'], ['', ' '], $channel)),
            str_starts_with($channel, 'CREDIT_CARD')              => 'Kartu Kredit',
            $channel !== ''                                        => ucwords(strtolower(str_replace('_', ' ', $channel))),
            $acquirer !== '' && $acquirer !== 'DOKU'              => ucwords(strtolower($acquirer)),
            default                                                => 'Checkout',
        };

        $note = 'DOKU ' . $channelLabel;

        if ($payer !== '') {
            $payerInfo = $payer;
            if ($issuer !== '') {
                $payerInfo .= ' (' . $issuer . ')';
            }
            $note .= ' - ' . $payerInfo;
        }

        if ($suffix !== '') {
            $note .= ' ' . $suffix;
        }

        return $note;
    }

    /**
     * Cek apakah pesan error DOKU adalah "invoice already used".
     * DOKU mengembalikan: {"message":["INVOICE ALREADY USED"]}
     */
    private function isAlreadyUsedError(string $message): bool
    {
        return stripos($message, 'INVOICE ALREADY USED') !== false
            || stripos($message, 'already used') !== false;
    }

    private function sanitizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }
        return (strlen($digits) >= 5 && strlen($digits) <= 16) ? $digits : '';
    }
}
