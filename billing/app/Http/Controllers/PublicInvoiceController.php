<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\CompanyContext;
use App\Services\DokuService;
use App\Services\InvoiceService;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QRGdImagePNG;
use Illuminate\Support\Facades\DB;

class PublicInvoiceController extends Controller
{
    /**
     * Cari invoice by public_token di KEDUA DB (mysql + mysql_b).
     * Saat ketemu di mysql_b, default connection di-switch ke mysql_b sehingga
     * relasi (customer, payments, dll) dan operasi tulis (update gateway,
     * Payment::create) konsisten di DB yang benar.
     *
     * Return null kalau benar-benar tidak ada di kedua DB.
     */
    private function findByToken(string $token, array $with = []): ?Invoice
    {
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            try {
                $q = Invoice::on($conn);
                if ($with) $q->with($with);
                $invoice = $q->where('public_token', $token)->first();
                if ($invoice) {
                    if ($conn === CompanyContext::CONNECTION_B) {
                        DB::setDefaultConnection(CompanyContext::CONNECTION_B);
                        config(['database.default' => CompanyContext::CONNECTION_B]);
                        app(CompanyContext::class)->set(CompanyContext::COMPANY_B);
                    }
                    return $invoice;
                }
            } catch (\Throwable) {
                // koneksi tidak tersedia → coba berikutnya
            }
        }
        return null;
    }

    /** Render halaman ramah saat token tidak valid (gantikan 404 default). */
    private function notFoundPage(string $token): \Symfony\Component\HttpFoundation\Response
    {
        return response()->view('invoices.public-not-found', compact('token'), 404);
    }

    public function show(string $token)
    {
        $invoice = $this->findByToken($token, ['customer', 'package', 'items', 'payments']);
        if (!$invoice) return $this->notFoundPage($token);

        return view('invoices.public', compact('invoice'));
    }

    public function pay(string $token)
    {
        $invoice = $this->findByToken($token, ['customer']);
        if (!$invoice) return $this->notFoundPage($token);

        if (!in_array($invoice->status, ['unpaid', 'partial', 'overdue'])) {
            return redirect()->route('invoices.public', $token)
                ->with('info', 'Invoice ini sudah lunas atau dibatalkan.');
        }

        $doku = app(DokuService::class);

        if (!$doku->isEnabled()) {
            return redirect()->route('invoices.public', $token)
                ->with('error', 'Payment gateway belum dikonfigurasi. Silakan hubungi admin.');
        }

        // Fast path: link existing masih hidup (expiry > now + buffer 2 menit) → redirect langsung.
        // Tanpa cek expiry, customer dari WA bisa diarahkan ke link DOKU yang sudah mati.
        if ($invoice->gateway_payment_url
            && $invoice->payment_method === 'doku'
            && $invoice->gateway_expires_at
            && $invoice->gateway_expires_at->gt(now()->addMinutes(2))) {
            return redirect($invoice->gateway_payment_url);
        }

        // Slow path: link tidak ada / kadaluarsa. createPayment() sekarang punya
        // canCreateNewLink() prevention — kalau link existing ternyata masih aktif di DOKU,
        // dia akan reuse (tidak buat -R baru). Kalau expired di DOKU → buat retry baru.
        try {
            $response   = $doku->createPayment($invoice);
            $paymentUrl = $response['response']['payment']['url'] ?? null;
            $tokenId    = $response['response']['payment']['token_id'] ?? null;
            $sessionId  = $response['response']['order']['session_id'] ?? null;

            if (!$paymentUrl) {
                throw new \RuntimeException('URL pembayaran tidak ditemukan.');
            }

            $updates = [
                'payment_method'         => 'doku',
                'gateway_payment_url'    => $paymentUrl,
                'gateway_transaction_id' => $tokenId ?? $sessionId,
            ];
            // Hanya set ulang expiry kalau link baru (bukan reuse). Reuse pertahankan expiry lama.
            if (empty($response['_reused'])) {
                $updates['gateway_expires_at'] = now()->addMinutes($doku->expiryMinutes());
            }
            $invoice->update($updates);

            return redirect($paymentUrl);

        } catch (\Throwable $e) {
            return redirect()->route('invoices.public', $token)
                ->with('error', 'Gagal memproses pembayaran: ' . $e->getMessage());
        }
    }

    public function payWithDoku(string $token)
    {
        $invoice = $this->findByToken($token, ['customer']);
        if (!$invoice) return $this->notFoundPage($token);

        if (!in_array($invoice->status, ['unpaid', 'partial', 'overdue'])) {
            return redirect()->route('invoices.public', $token)
                ->with('error', 'Invoice ini sudah lunas atau dibatalkan.');
        }

        $doku = app(DokuService::class);

        if (!$doku->isEnabled()) {
            return redirect()->route('invoices.public', $token)
                ->with('error', 'DOKU payment gateway belum dikonfigurasi.');
        }

        // Fast path: link existing masih hidup → redirect langsung. Cek expiry penting
        // supaya tidak redirect customer ke link DOKU yang sudah mati.
        if ($invoice->gateway_payment_url
            && $invoice->payment_method === 'doku'
            && $invoice->gateway_expires_at
            && $invoice->gateway_expires_at->gt(now()->addMinutes(2))) {
            return redirect($invoice->gateway_payment_url);
        }

        try {
            $response   = $doku->createPayment($invoice);
            $paymentUrl = $response['response']['payment']['url'] ?? null;
            $tokenId    = $response['response']['payment']['token_id'] ?? null;
            $sessionId  = $response['response']['order']['session_id'] ?? null;

            if (!$paymentUrl) {
                throw new \RuntimeException('URL pembayaran tidak ditemukan dalam respons DOKU.');
            }

            $updates = [
                'payment_method'         => 'doku',
                'gateway_payment_url'    => $paymentUrl,
                'gateway_transaction_id' => $tokenId ?? $sessionId,
            ];
            // Hanya set ulang expiry kalau link baru (bukan reuse). Reuse pertahankan expiry lama.
            if (empty($response['_reused'])) {
                $updates['gateway_expires_at'] = now()->addMinutes($doku->expiryMinutes());
            }
            $invoice->update($updates);

            return redirect($paymentUrl);

        } catch (\Throwable $e) {
            return redirect()->route('invoices.public', $token)
                ->with('error', 'Gagal membuat pembayaran DOKU: ' . $e->getMessage());
        }
    }

    public function paySnap(string $token, \Illuminate\Http\Request $request)
    {
        $invoice = $this->findByToken($token, ['customer']);
        if (!$invoice) return $this->notFoundPage($token);

        if (!in_array($invoice->status, ['unpaid', 'partial', 'overdue'])) {
            return redirect()->route('invoices.public', $token)
                ->with('error', 'Invoice ini sudah lunas atau dibatalkan.');
        }

        $doku = app(DokuService::class);
        if (!$doku->isEnabled()) {
            return redirect()->route('invoices.public', $token)
                ->with('error', 'DOKU payment gateway belum dikonfigurasi.');
        }

        $method   = $request->input('method', 'va');
        $bankCode = strtoupper($request->input('bank_code', 'BCA'));

        try {
            if ($method === 'va') {
                $result     = $doku->createVirtualAccount($invoice, $bankCode);
                $paymentUrl = $result['payment_url'];
                return redirect($paymentUrl);

            } elseif ($method === 'qris') {
                $result     = $doku->createQris($invoice);
                $paymentUrl = $result['payment_url'];
                return redirect($paymentUrl);

            } else {
                return redirect()->route('invoices.public', $token)
                    ->with('error', 'Metode pembayaran tidak valid.');
            }
        } catch (\Throwable $e) {
            return redirect()->route('invoices.public', $token)
                ->with('error', 'Gagal memproses pembayaran: ' . $e->getMessage());
        }
    }

    public function download(string $token)
    {
        $invoice = $this->findByToken($token, ['customer', 'package', 'items', 'payments']);
        if (!$invoice) return $this->notFoundPage($token);

        $docTitle = $invoice->status === 'paid' ? 'Kwitansi' : 'Invoice';

        try {
            $qrCode = (new QRCode(new QROptions([
                'outputType'    => QRGdImagePNG::class,
                'outputBase64'  => true,
                'scale'         => 4,
                'quietzoneSize' => 2,
            ])))->render($invoice->publicUrl());
        } catch (\Throwable $e) {
            $qrCode = null;
        }

        $pdf = Pdf::loadView('invoices.pdf', compact('invoice', 'qrCode'))->setPaper('a4', 'portrait');

        return $pdf->download("{$docTitle}-{$invoice->invoice_number}.pdf");
    }

    public function dokuCallback(string $token)
    {
        $invoice = $this->findByToken($token, ['customer']);
        if (!$invoice) return $this->notFoundPage($token);
        $redirectUrl = route('invoices.public', $token);

        if ($invoice->status === 'paid') {
            return redirect($redirectUrl)->with('success', 'Invoice sudah lunas.');
        }

        $doku = app(DokuService::class);
        try {
            $result = $doku->checkStatus($invoice);
            $status = $result['transaction']['status'] ?? $result['response']['transaction']['status'] ?? null;

            if ($status === 'SUCCESS') {
                $extracted     = $doku->extractTransactionData($result);
                $amount        = $extracted['amount'] ?: (float) $invoice->total_amount;
                $transactionId = $extracted['txn_id'] ?? '';
                $acquirer      = $extracted['acquirer'] ?? '';

                if ($transactionId && !$invoice->payments()->where('gateway_transaction_id', $transactionId)->exists()) {
                    $notes    = $doku->formatPaymentNotes($extracted, '(public callback)');
                    $payerRef = trim(trim(($extracted['payer_name'] ?? '') . ' / ' . ($extracted['payer_account'] ?? ''), ' /'));
                    app(InvoiceService::class)->pay($invoice, $amount, 'doku', $notes, $acquirer, $transactionId, $payerRef, $result);
                }
                $invoice->update(['gateway_transaction_id' => $transactionId]);

                return redirect($redirectUrl)->with('success', 'Pembayaran berhasil! Terima kasih.');
            }

            return redirect($redirectUrl)->with('info', 'Pembayaran sedang diproses. Silakan tunggu beberapa saat.');

        } catch (\Throwable $e) {
            return redirect($redirectUrl)->with('info', 'Pembayaran sedang diverifikasi. Silakan refresh halaman ini.');
        }
    }
}
