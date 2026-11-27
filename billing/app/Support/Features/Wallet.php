<?php

namespace App\Support\Features;

use App\Models\Customer;
use App\Models\CustomerWallet;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Services\CompanyContext;
use App\Services\InvoiceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * SALDO / Deposit Pelanggan (prepaid wallet).
 *
 * API publik (dipakai fitur lain — guard dengan class_exists(\App\Support\Features\Wallet::class)):
 *   Wallet::credit(Customer $c, float $amount, string $type = 'credit', ?string $note = null, $ref = null): WalletTransaction
 *   Wallet::debit (Customer $c, float $amount, string $type = 'adjustment', ?string $note = null, $ref = null): WalletTransaction
 *   Wallet::balance(Customer $c): float
 *   Wallet::payInvoice(Invoice $inv): ?Payment          — bayar sisa tagihan dari saldo (pakai InvoiceService::pay)
 *   Wallet::handleGatewayNotification(...)             — hook callback gateway utk order TOPUP-*
 *
 * Semua operasi memakai koneksi DB milik pelanggan (multi-company mysql / mysql_b).
 * $type: topup | payment | refund | adjustment | compensation | credit | withdraw
 * $ref : string bebas ATAU Model (disimpan "ClassBasename:id"; Invoice → juga invoice_id).
 */
final class Wallet
{
    public const TOPUP_PREFIX = 'TOPUP-';
    /** Awalan catatan mutasi yang dibayar oleh auto-bayar (dipakai ringkasan admin "Bayar Otomatis"). */
    public const AUTO_NOTE_PREFIX = 'Bayar otomatis';

    private static ?array $saldoEnum = [];

    // ── Dasar ────────────────────────────────────────────────────────────────

    public static function enabled(): bool
    {
        return (bool) setting('wallet_enabled', '1');
    }

    public static function ready(?string $conn = null): bool
    {
        try {
            return Schema::connection($conn ?? DB::getDefaultConnection())->hasTable('customer_wallets');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function account(Customer $customer): CustomerWallet
    {
        $conn = $customer->getConnectionName() ?: DB::getDefaultConnection();
        $w = CustomerWallet::on($conn)->where('customer_id', $customer->id)->first();
        if ($w) return $w;
        try {
            return CustomerWallet::on($conn)->create(['customer_id' => $customer->id, 'balance' => 0, 'auto_pay' => (bool) setting('wallet_autopay_default', '0')]);
        } catch (\Illuminate\Database\QueryException) {
            // race: baris dibuat request lain (unique customer_id)
            return CustomerWallet::on($conn)->where('customer_id', $customer->id)->firstOrFail();
        }
    }

    public static function balance(Customer $customer): float
    {
        $conn = $customer->getConnectionName() ?: DB::getDefaultConnection();
        return (float) (CustomerWallet::on($conn)->where('customer_id', $customer->id)->value('balance') ?? 0);
    }

    public static function setAutoPay(Customer $customer, bool $on): void
    {
        self::account($customer)->update(['auto_pay' => $on]);
    }

    /** Tambah saldo. Dipakai juga oleh fitur STATUS (kompensasi) & UPGRADE (kredit downgrade). */
    public static function credit(Customer $customer, float $amount, string $type = 'credit', ?string $note = null, $ref = null, ?int $createdBy = null, ?string $proofPath = null): WalletTransaction
    {
        if ($amount <= 0) throw new \InvalidArgumentException('Nominal saldo harus lebih dari 0.');
        return self::mutate($customer, round($amount, 2), $type, $note, $ref, $createdBy, $proofPath);
    }

    /** Kurangi saldo. Melempar RuntimeException bila saldo tidak cukup. */
    public static function debit(Customer $customer, float $amount, string $type = 'adjustment', ?string $note = null, $ref = null, ?int $createdBy = null, ?string $proofPath = null): WalletTransaction
    {
        if ($amount <= 0) throw new \InvalidArgumentException('Nominal saldo harus lebih dari 0.');
        return self::mutate($customer, -round($amount, 2), $type, $note, $ref, $createdBy, $proofPath);
    }

    private static function mutate(Customer $customer, float $signed, string $type, ?string $note, $ref, ?int $createdBy, ?string $proofPath): WalletTransaction
    {
        $conn = $customer->getConnectionName() ?: DB::getDefaultConnection();
        self::account($customer); // pastikan baris ada sebelum lock

        [$reference, $invoiceId] = self::normalizeRef($ref);
        // Hanya id STAF (users). Di API pelanggan, auth()->user() adalah Customer (bukan
        // Authenticatable) sehingga auth()->id() melempar BadMethodCallException.
        $createdBy ??= (($__u = auth()->user()) instanceof \App\Models\User ? $__u->id : null);

        return DB::connection($conn)->transaction(function () use ($conn, $customer, $signed, $type, $note, $reference, $invoiceId, $createdBy, $proofPath) {
            $w = CustomerWallet::on($conn)->where('customer_id', $customer->id)->lockForUpdate()->firstOrFail();
            $new = round((float) $w->balance + $signed, 2);
            if ($new < 0) {
                throw new \RuntimeException('Saldo tidak cukup (saldo Rp ' . number_format((float) $w->balance, 0, ',', '.') . ').');
            }
            $w->balance = $new;
            $w->save();

            return WalletTransaction::on($conn)->create([
                'customer_id'   => $customer->id,
                'type'          => $type,
                'amount'        => $signed,
                'balance_after' => $new,
                'invoice_id'    => $invoiceId,
                'reference'     => $reference,
                'note'          => $note !== null ? Str::limit($note, 495, '') : null,
                'proof_path'    => $proofPath,
                'created_by'    => $createdBy,
            ]);
        });
    }

    private static function normalizeRef($ref): array
    {
        if ($ref instanceof Invoice) return [$ref->invoice_number ?: ('Invoice:' . $ref->id), $ref->id];
        if ($ref instanceof Model)   return [class_basename($ref) . ':' . $ref->getKey(), null];
        if ($ref === null || $ref === '') return [null, null];
        return [Str::limit((string) $ref, 118, ''), null];
    }

    // ── Bayar invoice dari saldo ──────────────────────────────────────────────

    /** Sisa tagihan invoice. */
    public static function remaining(Invoice $invoice): float
    {
        return max(0, round((float) $invoice->total_amount - (float) $invoice->paid_amount, 2));
    }

    /**
     * Bayar SISA tagihan invoice dari saldo (harus cukup). Memakai InvoiceService::pay
     * agar efek bawaan (status lunas, poin, buka isolir, WA konfirmasi, notifikasi) tetap jalan.
     * Return null bila tidak ada yang perlu dibayar.
     */
    public static function payInvoice(Invoice $invoice, bool $notify = true): ?Payment
    {
        $conn = $invoice->getConnectionName() ?: DB::getDefaultConnection();
        $invoice = Invoice::on($conn)->with('customer')->findOrFail($invoice->id);
        if (in_array($invoice->status, ['paid', 'cancelled'], true)) return null;
        $amount = self::remaining($invoice);
        if ($amount <= 0) return null;
        $customer = $invoice->customer;
        if (!$customer) throw new \RuntimeException('Pelanggan invoice tidak ditemukan.');

        $original = DB::getDefaultConnection();
        $lock = \Illuminate\Support\Facades\Cache::lock('wallet-pay-inv:' . $conn . ':' . $invoice->id, 20);
        if (!$lock->get()) throw new \RuntimeException('Invoice sedang diproses, coba lagi.');
        try {
            // InvoiceService::pay membuat Payment di koneksi DEFAULT → samakan dulu.
            DB::setDefaultConnection($conn);
            $payment = DB::connection($conn)->transaction(function () use ($invoice, $customer, $amount, $conn) {
                $fresh = Invoice::on($conn)->lockForUpdate()->findOrFail($invoice->id);
                if (in_array($fresh->status, ['paid', 'cancelled'], true) || self::remaining($fresh) <= 0) return null;

                $tx = self::debit($customer, $amount, 'payment', 'Bayar tagihan ' . $fresh->invoice_number, $fresh);
                $method = self::saldoMethodAvailable($conn) ? 'saldo' : 'cash';
                $payment = app(InvoiceService::class)->pay(
                    $fresh, $amount, $method,
                    'Dibayar dari Saldo (mutasi #' . $tx->id . ')',
                    'saldo', 'WALLET-' . $tx->id
                );
                $tx->update(['reference' => $fresh->invoice_number . ' / ' . $payment->payment_number]);
                return $payment;
            });
        } finally {
            DB::setDefaultConnection($original);
            $lock->release();
        }

        if ($payment && $notify) {
            $bal = self::balance($customer);
            self::notifyCustomer($customer,
                "Halo {$customer->name},\n\nTagihan *{$invoice->invoice_number}* sebesar *" . self::rp($amount) . "* telah dibayar otomatis dari saldo Anda.\nSisa saldo: *" . self::rp($bal) . "*\n\nTerima kasih.",
                'Tagihan dibayar dari saldo',
                "Tagihan {$invoice->invoice_number} (" . self::rp($amount) . ') dibayar dari saldo. Sisa saldo ' . self::rp($bal) . '.',
                // InvoiceService::pay sudah kirim WA konfirmasi bayar bila whatsapp_send_invoice aktif → hindari WA ganda.
                !setting('whatsapp_send_invoice'),
                'wallet_payment', ['screen' => 'invoice', 'id' => (int) $invoice->id]
            );
        }
        return $payment;
    }

    public static function saldoMethodAvailable(string $conn): bool
    {
        if (array_key_exists($conn, self::$saldoEnum)) return self::$saldoEnum[$conn];
        try {
            $col = DB::connection($conn)->selectOne("SHOW COLUMNS FROM `payments` LIKE 'method'");
            $type = strtolower((string) ($col->Type ?? $col->type ?? ''));
            return self::$saldoEnum[$conn] = (!str_starts_with($type, 'enum(') || str_contains($type, "'saldo'"));
        } catch (\Throwable) {
            return self::$saldoEnum[$conn] = false;
        }
    }

    /**
     * Auto-bayar: pelanggan dengan auto_pay=1 & saldo > 0 → bayar invoice unpaid/overdue/partial
     * (tertua dulu) selama saldo cukup untuk SISA tagihan. $only = batasi ke invoice tertentu.
     *
     * @return array{checked:int,paid:int,amount:float,skipped:int,items:array}
     */
    public static function autopay(bool $dryRun = false, ?callable $log = null, ?array $onlyInvoiceIds = null): array
    {
        $stats = ['checked' => 0, 'paid' => 0, 'amount' => 0.0, 'skipped' => 0, 'items' => []];
        $original = DB::getDefaultConnection();
        $conns = [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];
        if ($onlyInvoiceIds !== null) $conns = [$original]; // hook invoice-terbit: koneksi aktif saja

        foreach (array_unique($conns) as $conn) {
            try {
                if (!config("database.connections.{$conn}")) continue;
                DB::connection($conn)->getPdo();
                if (!self::ready($conn)) continue;
            } catch (\Throwable) {
                continue;
            }

            $wallets = CustomerWallet::on($conn)->where('auto_pay', true)->where('balance', '>', 0)
                ->when($onlyInvoiceIds !== null, fn ($q) => $q->whereIn('customer_id',
                    Invoice::on($conn)->whereIn('id', $onlyInvoiceIds)->pluck('customer_id')))
                ->get();

            foreach ($wallets as $w) {
                $balance = (float) $w->balance;
                $invoices = Invoice::on($conn)->with('customer')
                    ->where('customer_id', $w->customer_id)
                    ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                    ->when($onlyInvoiceIds !== null, fn ($q) => $q->whereIn('id', $onlyInvoiceIds))
                    ->orderBy('due_date')->orderBy('id')->get();

                foreach ($invoices as $inv) {
                    $stats['checked']++;
                    $need = self::remaining($inv);
                    if ($need <= 0) continue;
                    $row = ['conn' => $conn, 'invoice' => $inv->invoice_number, 'customer' => $inv->customer?->name, 'amount' => $need, 'balance' => $balance];
                    if ($need > $balance + 0.001) {
                        $stats['skipped']++;
                        $row['result'] = 'saldo kurang';
                        $stats['items'][] = $row;
                        $log && $log("[{$conn}] SKIP {$inv->invoice_number} butuh " . self::rp($need) . ' saldo ' . self::rp($balance));
                        continue;
                    }
                    if ($dryRun) {
                        $balance -= $need;
                        $stats['paid']++; $stats['amount'] += $need;
                        $row['result'] = 'akan dibayar (dry-run)';
                        $stats['items'][] = $row;
                        $log && $log("[{$conn}] DRY {$inv->invoice_number} " . self::rp($need) . " ({$inv->customer?->name})");
                        continue;
                    }
                    try {
                        $p = self::payInvoice($inv);
                        if ($p) {
                            self::markAutoPaid($p, $inv);
                            $balance -= $need;
                            $stats['paid']++; $stats['amount'] += $need;
                            $row['result'] = 'dibayar ' . $p->payment_number;
                            $log && $log("[{$conn}] PAID {$inv->invoice_number} " . self::rp($need));
                        } else {
                            $row['result'] = 'tidak perlu';
                        }
                    } catch (\Throwable $e) {
                        $stats['skipped']++;
                        $row['result'] = 'gagal: ' . $e->getMessage();
                        Log::warning('[Wallet autopay] ' . $inv->invoice_number . ': ' . $e->getMessage());
                        $log && $log("[{$conn}] ERROR {$inv->invoice_number}: " . $e->getMessage());
                    }
                    $stats['items'][] = $row;
                }
            }
        }
        DB::setDefaultConnection($original);
        return $stats;
    }

    /** Tandai mutasi saldo hasil auto-bayar (catatan "Bayar otomatis tagihan …"). Tidak pernah melempar. */
    private static function markAutoPaid(Payment $payment, Invoice $invoice): void
    {
        try {
            $ref = (string) ($payment->gateway_transaction_id ?? '');
            if (!str_starts_with($ref, 'WALLET-')) return;
            $conn = $invoice->getConnectionName() ?: DB::getDefaultConnection();
            WalletTransaction::on($conn)->whereKey((int) substr($ref, 7))
                ->update(['note' => self::AUTO_NOTE_PREFIX . ' tagihan ' . $invoice->invoice_number]);
        } catch (\Throwable) {
        }
    }

    /** Ringkasan bayar otomatis pelanggan (lihat Autopay::summary). */
    public static function autopaySummary(Customer $customer): array
    {
        return Autopay::summary($customer);
    }

    // ── Top up via payment gateway (DOKU Checkout) ───────────────────────────

    public static function minTopup(): int { return max(1000, (int) setting('wallet_min_topup', 10000)); }
    public static function maxTopup(): int { return max(self::minTopup(), (int) setting('wallet_max_topup', 5000000)); }

    public static function gatewayAvailable(): bool
    {
        try {
            return app(\App\Services\DokuService::class)->isEnabled();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Buat transaksi top up + link pembayaran DOKU. Order id: TOPUP-{customerId}-{yymmddHis}{rand}.
     * Webhook DOKU harus memanggil Wallet::handleGatewayNotification (lihat INTEGRATE).
     */
    public static function createTopup(Customer $customer, float $amount, ?string $returnUrl = null): WalletTopup
    {
        $amount = (float) round($amount);
        if ($amount < self::minTopup() || $amount > self::maxTopup()) {
            throw new \RuntimeException('Nominal top up harus antara ' . self::rp(self::minTopup()) . ' dan ' . self::rp(self::maxTopup()) . '.');
        }
        $conn = $customer->getConnectionName() ?: DB::getDefaultConnection();
        $orderId = self::TOPUP_PREFIX . $customer->id . '-' . now()->format('ymdHis') . strtoupper(Str::random(3));

        $topup = WalletTopup::on($conn)->create([
            'customer_id' => $customer->id,
            'order_id'    => $orderId,
            'amount'      => $amount,
            'gateway'     => 'doku',
            'status'      => 'pending',
        ]);

        $doku = app(\App\Services\DokuService::class);
        // Invoice "bayangan" (TIDAK disimpan) supaya bisa memakai DokuService::createPayment apa adanya.
        $shadow = self::shadowInvoice($topup, $customer);
        $returnUrl ??= route('pelanggan.saldo.index');
        $resp = $doku->createPayment($shadow, [], $returnUrl, $returnUrl);
        $url = $resp['response']['payment']['url'] ?? null;
        if (!$url) {
            $topup->update(['status' => 'failed']);
            throw new \RuntimeException('Link pembayaran tidak diterima dari gateway.');
        }
        $topup->update([
            'payment_url' => $url,
            'expires_at'  => now()->addMinutes($doku->expiryMinutes()),
        ]);
        return $topup;
    }

    private static function shadowInvoice(WalletTopup $topup, Customer $customer): Invoice
    {
        $inv = new Invoice();
        $inv->setConnection($topup->getConnectionName());
        $inv->forceFill([
            'invoice_number'           => $topup->order_id,
            'customer_id'              => $customer->id,
            'total_amount'             => $topup->amount,
            'paid_amount'              => 0,
            'status'                   => 'unpaid',
            'gateway_order_id'         => $topup->order_id,
            'gateway_order_id_history' => [$topup->order_id],
        ]);
        $inv->setRelation('customer', $customer);
        return $inv;
    }

    public static function isTopupOrder(?string $orderId): bool
    {
        return is_string($orderId) && str_starts_with($orderId, self::TOPUP_PREFIX);
    }

    /**
     * HOOK callback gateway. Return null kalau order BUKAN top up (callback lanjut proses invoice
     * seperti biasa); selain itu return array status utk dijadikan response JSON.
     * Idempoten (lock + status topup).
     */
    public static function handleGatewayNotification(string $orderId, float $amount, string $txnId = '', string $channel = '', bool $success = true): ?array
    {
        if (!self::isTopupOrder($orderId)) return null;

        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            try {
                if (!config("database.connections.{$conn}") || !self::ready($conn)) continue;
                $topup = WalletTopup::on($conn)->where('order_id', $orderId)->first();
            } catch (\Throwable) {
                continue;
            }
            if (!$topup) continue;
            if (!$success) return ['status' => 'ignored'];
            return self::settleTopup($topup, $amount, $txnId, $channel);
        }
        Log::warning('[Wallet] topup order tidak ditemukan', ['order_id' => $orderId]);
        return ['status' => 'not_found'];
    }

    public static function settleTopup(WalletTopup $topup, float $amount = 0, string $txnId = '', string $channel = ''): array
    {
        $conn = $topup->getConnectionName();
        $lock = \Illuminate\Support\Facades\Cache::lock('wallet-topup:' . $conn . ':' . $topup->id, 20);
        if (!$lock->get()) return ['status' => 'busy'];
        try {
            $customer = null;
            $res = DB::connection($conn)->transaction(function () use ($conn, $topup, $amount, $txnId, $channel, &$customer) {
                $t = WalletTopup::on($conn)->lockForUpdate()->findOrFail($topup->id);
                if ($t->status === 'paid') return ['status' => 'duplicate'];
                $customer = Customer::on($conn)->find($t->customer_id);
                if (!$customer) return ['status' => 'customer_not_found'];

                // Jumlah yang dikreditkan = nominal top up (abaikan nominal callback yang bisa termasuk fee).
                $credit = (float) $t->amount;
                if ($amount > 0 && $amount + 0.01 < $credit) $credit = $amount; // bayar kurang → kredit sesuai bayar

                $tx = self::credit($customer, $credit, 'topup', 'Top up via ' . strtoupper($t->gateway) . ($channel ? ' (' . $channel . ')' : ''), $t->order_id, null);
                $t->update([
                    'status'                 => 'paid',
                    'paid_at'                => now(),
                    'gateway_transaction_id' => $txnId ?: $t->gateway_transaction_id,
                    'channel'                => $channel ?: $t->channel,
                    'wallet_transaction_id'  => $tx->id,
                ]);
                return ['status' => 'ok', 'credited' => $credit];
            });
        } finally {
            $lock->release();
        }

        if (($res['status'] ?? '') === 'ok' && $customer) {
            $bal = self::balance($customer);
            self::notifyCustomer($customer,
                "Halo {$customer->name},\n\nTop up saldo sebesar *" . self::rp($res['credited']) . "* berhasil.\nSaldo Anda sekarang: *" . self::rp($bal) . '*',
                'Top up saldo berhasil',
                'Top up ' . self::rp($res['credited']) . ' berhasil. Saldo ' . self::rp($bal) . '.',
                true, 'wallet_topup', ['screen' => 'wallet', 'id' => (int) $topup->id]
            );
            // Auto-bayar langsung tagihan yang menunggak bila diaktifkan.
            try {
                if (CustomerWallet::on($conn)->where('customer_id', $customer->id)->value('auto_pay')) {
                    $ids = Invoice::on($conn)->where('customer_id', $customer->id)
                        ->whereIn('status', ['unpaid', 'overdue', 'partial'])->pluck('id')->all();
                    if ($ids) {
                        $orig = DB::getDefaultConnection();
                        DB::setDefaultConnection($conn);
                        try { self::autopay(false, null, $ids); } finally { DB::setDefaultConnection($orig); }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('[Wallet] autopay setelah topup gagal: ' . $e->getMessage());
            }
        }
        return $res;
    }

    /** Cek status top up pending ke DOKU (dipakai tombol "Cek status" & command). */
    public static function syncTopup(WalletTopup $topup): string
    {
        if ($topup->status !== 'pending') return $topup->status;
        $customer = Customer::on($topup->getConnectionName())->find($topup->customer_id);
        if (!$customer) return $topup->status;
        try {
            $doku = app(\App\Services\DokuService::class);
            $status = $doku->checkStatus(self::shadowInvoice($topup, $customer));
            if ($status && $doku->isPaidStatus($status)) {
                $ex = $doku->extractTransactionData($status);
                self::settleTopup($topup, (float) ($ex['amount'] ?? 0), (string) ($ex['txn_id'] ?? ''), (string) ($ex['channel'] ?? ''));
                return 'paid';
            }
        } catch (\Throwable $e) {
            Log::info('[Wallet] syncTopup ' . $topup->order_id . ': ' . $e->getMessage());
        }
        if ($topup->expires_at && $topup->expires_at->lt(now()->subHours(24))) {
            $topup->update(['status' => 'expired']);
            return 'expired';
        }
        return 'pending';
    }

    // ── Notifikasi ───────────────────────────────────────────────────────────

    /**
     * $type: wallet_topup (top up berhasil) | wallet_payment (tagihan dibayar dari saldo) | wallet (lainnya).
     * $target: layar aplikasi, mis. ['screen' => 'invoice', 'id' => 12]; kosong → layar saldo.
     */
    public static function notifyCustomer(Customer $customer, string $waMessage, string $title, string $body, bool $sendWa = true, string $type = 'wallet', array $target = []): void
    {
        $conn = $customer->getConnectionName() ?: DB::getDefaultConnection();
        $url = null;
        try { $url = route('pelanggan.saldo.index'); } catch (\Throwable) {}
        // Lonceng portal + feed aplikasi + push FCM lewat CustomerNotifier.
        CustomerNotifier::send((int) $customer->id, $type, $title, $body, $url,
            $target ?: ['screen' => 'wallet', 'id' => null], true, $conn);

        if (!$sendWa || !setting('whatsapp_enabled') || !setting('wallet_notify_wa', '1')) return;
        $phone = (string) ($customer->whatsapp ?: ($customer->phone ?? ''));
        if ($phone === '') return;
        $send = function () use ($phone, $waMessage) {
            try {
                app(\App\Services\WhatsappService::class)->send($phone, $waMessage, null, 'wallet');
            } catch (\Throwable $e) {
                Log::warning('[Wallet] WA gagal: ' . $e->getMessage());
            }
        };
        $db = DB::connection($conn);
        $db->transactionLevel() > 0 ? $db->afterCommit($send) : $send();
    }

    public static function rp(float|int|string|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }
}
