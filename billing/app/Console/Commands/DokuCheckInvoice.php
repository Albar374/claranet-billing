<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Services\CompanyContext;
use App\Services\DokuService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Debug command: cek status DOKU untuk satu invoice spesifik.
 * Output detail: credential yang dipakai, HTTP code, response body, paid status.
 *
 * Usage:
 *   php artisan doku:check-invoice INV-2026-001
 */
class DokuCheckInvoice extends Command
{
    protected $signature   = 'doku:check-invoice {invoice_number : Nomor invoice yang mau dicek}';
    protected $description = 'Debug: cek status DOKU untuk satu invoice (tampilkan request, response, dan diagnosis)';

    public function handle(): int
    {
        $invoiceNumber = $this->argument('invoice_number');

        // Cari invoice di kedua DB
        $invoice = null;
        $foundConn = null;
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            $found = Invoice::on($conn)->where('invoice_number', $invoiceNumber)->first();
            if ($found) {
                $invoice = $found;
                $foundConn = $conn;
                break;
            }
        }

        if (!$invoice) {
            $this->error("Invoice {$invoiceNumber} tidak ditemukan di kedua DB.");
            return Command::FAILURE;
        }

        $this->info("Invoice ditemukan di connection: <fg=yellow>{$foundConn}</>");
        $this->newLine();
        $this->table(['Field', 'Value'], [
            ['ID',                 $invoice->id],
            ['Nomor',              $invoice->invoice_number],
            ['Status',             $invoice->status],
            ['Total',              'Rp ' . number_format($invoice->total_amount, 0, ',', '.')],
            ['Customer ID',        $invoice->customer_id],
            ['Payment Gateway',    $invoice->payment_gateway ?: '(kosong)'],
            ['Gateway Order ID',   $invoice->gateway_order_id ?: '(kosong)'],
            ['Gateway Payment URL', $invoice->gateway_payment_url ? 'ada' : '(kosong)'],
            ['Gateway Expires',    $invoice->gateway_expires_at ?: '(kosong)'],
            ['WA Notified',        $invoice->wa_notified_at ?: '(belum)'],
            ['Created At',         $invoice->created_at],
            ['Updated At',         $invoice->updated_at],
        ]);

        if (empty($invoice->gateway_order_id)) {
            $this->warn("Invoice ini belum punya gateway_order_id — DOKU order belum dibuat. Pelanggan harus klik 'Bayar via DOKU' dulu.");
            return Command::SUCCESS;
        }
        if (empty($invoice->payment_gateway)) {
            $this->warn("Field payment_gateway kosong (legacy data). Tetap dicek karena gateway_order_id ada.");
        }

        // Switch default DB ke connection invoice
        DB::setDefaultConnection($foundConn);
        config(['database.default' => $foundConn]);

        // Show DOKU config yang sedang dipakai
        $doku = app(DokuService::class);
        $doku->loadConfig();
        $clientId = (string) (new \ReflectionClass($doku))->getProperty('clientId')->getValue($doku);
        $baseUrl  = (string) (new \ReflectionClass($doku))->getProperty('baseUrl')->getValue($doku);

        $this->newLine();
        $this->info("DOKU credential aktif (berdasarkan connection {$foundConn}):");
        $this->table(['Field', 'Value'], [
            ['Base URL',   $baseUrl],
            ['Client ID',  $clientId ? substr($clientId, 0, 8) . '... (panjang: ' . strlen($clientId) . ')' : '(KOSONG)'],
            ['Source key', $foundConn === CompanyContext::CONNECTION_B
                ? 'doku_client_id_b (fallback ke doku_client_id kalau kosong)'
                : 'doku_client_id'],
        ]);

        if (!$doku->isEnabled()) {
            $this->error('DOKU tidak aktif atau credential kosong. Cek di Pengaturan → Payment Gateway.');
            return Command::FAILURE;
        }

        $this->newLine();
        $this->info("Memanggil DOKU API /orders/v1/status/{$invoice->gateway_order_id}...");

        $status = $doku->checkStatus($invoice);

        if (!$status) {
            $this->error("Response NULL — kemungkinan HTTP code bukan 200 atau credential ditolak.");
            $this->line("Cek log di: storage/logs/laravel.log (cari '[DokuCheckStatus]')");
            return Command::FAILURE;
        }

        $this->info('Response diterima:');
        $this->line(json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $this->newLine();
        $isPaid = $doku->isPaidStatus($status);
        if ($isPaid) {
            $this->info('✓ DOKU mengkonfirmasi invoice ini SUDAH LUNAS.');

            $extracted = $doku->extractTransactionData($status);
            $this->table(['Field', 'Value'], [
                ['Transaction ID', $extracted['txn_id']        ?: '(kosong)'],
                ['Amount',         $extracted['amount']        ?: '(kosong)'],
                ['Acquirer',       $extracted['acquirer']      ?: '(kosong)'],
                ['Channel',        $extracted['channel']       ?: '(kosong)'],
                ['Payer Name',     $extracted['payer_name']    ?: '(kosong)'],
                ['Payer Issuer',   $extracted['payer_issuer']  ?: '(kosong)'],
                ['Payer Account',  $extracted['payer_account'] ?: '(kosong)'],
            ]);

            if ($this->confirm('Apply status PAID ke invoice ini sekarang?', true)) {
                $notes    = $doku->formatPaymentNotes($extracted, '(manual check command)');
                $payerRef = trim(trim(($extracted['payer_name'] ?? '') . ' / ' . ($extracted['payer_account'] ?? ''), ' /'));
                $amount   = $extracted['amount'];

                app(\App\Services\InvoiceService::class)->pay(
                    $invoice,
                    $amount > 0 ? (float) $amount : (float) $invoice->total_amount,
                    'doku',
                    $notes,
                    $extracted['acquirer'] ?: '',
                    $extracted['txn_id']   ?: '',
                    $payerRef,
                    $status
                );
                $this->info('Invoice di-mark paid.');
            }
        } else {
            $this->warn('Status DOKU belum lunas. Status code: ' . ($status['transaction']['status'] ?? $status['order']['status'] ?? 'UNKNOWN'));
        }

        return Command::SUCCESS;
    }
}
