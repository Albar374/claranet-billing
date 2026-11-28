<?php

namespace App\Support\Features\BankMutation;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\InvoiceService;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Wallet;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * MUTASI BANK OTOMATIS.
 *
 * Alur:
 *  1. Kode unik: tiap invoice terbuka (unpaid/overdue/partial) mendapat kode 1..N (default 999) yang
 *     STABIL & tersimpan (invoice_transfer_codes). Nominal transfer = ceil(sisa tagihan) + kode.
 *     Invoice TIDAK diubah — kode hanya ditambahkan ke nominal transfer yang ditampilkan ke pelanggan.
 *     Kode berlaku `bank_mutation_window_days` hari (default 7); dilihat lagi setelah habis → diperpanjang
 *     (kode sama bila tak bentrok). Sisa tagihan berubah → kode dihitung ulang. Kode dijaga unik per nominal
 *     transfer di SEMUA perusahaan (rekening bank global).
 *  2. Mutasi masuk: webhook gaya Moota (HMAC-SHA256 body mentah, rahasia di Setting::getSecret), impor
 *     CSV / tempel teks, input manual. Debit (DB) TIDAK PERNAH diproses/disimpan. Idempoten via external_id
 *     (mutation_id Moota, atau hash isi bila tidak ada).
 *  3. Pencocokan: kredit yang nominalnya = transfer_amount kode invoice terbuka, kode terbit ≤ tanggal mutasi
 *     dan belum kedaluwarsa pada tanggal itu, dan sisa tagihan masih sama dengan saat kode terbit.
 *     Tepat 1 kandidat → InvoiceService::pay (method `transfer`, gateway `mutasi`, txn `MUTASI-<id>`).
 *     0 / >1 kandidat → antrian tinjau (cocokkan manual dari admin).
 *  4. Kelebihan (kode unik / lebih bayar): `bank_mutation_extra_handling` = ignore (default — dicatat di
 *     catatan pembayaran saja, tidak dikreditkan) | saldo (dikreditkan ke Saldo pelanggan via Wallet).
 *
 * Saklar: bank_mutation_enabled (default '0'). Mati → kode tidak ditampilkan, webhook ditolak, tidak ada
 * yang berubah pada alur pembayaran existing.
 */
final class BankMutation
{
    public const CONN = CompanyContext::CONNECTION_A;
    public const SECRET_KEY = 'bank_mutation_webhook_secret';
    public const OPEN_STATUSES = ['unpaid', 'overdue', 'partial'];
    public const TXN_PREFIX = 'MUTASI-';

    // ── Saklar & pengaturan ─────────────────────────────────────────────────

    public static function enabled(): bool
    {
        return (string) setting('bank_mutation_enabled', '0') === '1';
    }

    public static function autoMatch(): bool
    {
        return (string) setting('bank_mutation_auto_match', '1') !== '0';
    }

    public static function notifyEnabled(): bool
    {
        return (string) setting('bank_mutation_notify', '1') !== '0';
    }

    public static function windowDays(): int
    {
        return max(1, min(60, (int) setting('bank_mutation_window_days', 7)));
    }

    public static function maxCode(): int
    {
        return max(10, min(999, (int) setting('bank_mutation_code_max', 999)));
    }

    /** ignore | saldo */
    public static function extraHandling(): string
    {
        return (string) setting('bank_mutation_extra_handling', 'ignore') === 'saldo' ? 'saldo' : 'ignore';
    }

    public static function note(): string
    {
        $n = trim((string) setting('bank_mutation_note', ''));
        return $n !== '' ? $n : 'Transfer TEPAT sesuai nominal (termasuk kode unik di 3 digit terakhir) agar pembayaran terverifikasi otomatis. Kode unik tidak menambah tagihan Anda.';
    }

    public static function secret(): ?string
    {
        $s = Setting::getSecret(self::SECRET_KEY);
        return $s !== null && $s !== '' ? (string) $s : null;
    }

    /**
     * Rekening tujuan transfer: [{bank, number, name}]. Kosong → pakai rekening lama di Pengaturan
     * (bank_name / bank_account / bank_account_name) bila diisi.
     *
     * @return array<int,array{bank:string,number:string,name:string}>
     */
    public static function accounts(): array
    {
        $list = json_decode((string) setting('bank_mutation_accounts', '[]'), true);
        $out = [];
        foreach (is_array($list) ? $list : [] as $a) {
            if (!is_array($a)) continue;
            $num = trim((string) ($a['number'] ?? ''));
            if ($num === '') continue;
            $out[] = ['bank' => trim((string) ($a['bank'] ?? '')), 'number' => $num, 'name' => trim((string) ($a['name'] ?? ''))];
        }
        if (!$out && trim((string) setting('bank_account', '')) !== '') {
            $out[] = [
                'bank'   => trim((string) setting('bank_name', '')),
                'number' => trim((string) setting('bank_account', '')),
                'name'   => trim((string) setting('bank_account_name', '')),
            ];
        }
        return $out;
    }

    public static function saveAccounts(array $rows): void
    {
        $clean = [];
        foreach ($rows as $r) {
            $num = trim((string) ($r['number'] ?? ''));
            if ($num === '') continue;
            $clean[] = [
                'bank'   => mb_substr(trim((string) ($r['bank'] ?? '')), 0, 50),
                'number' => mb_substr($num, 0, 40),
                'name'   => mb_substr(trim((string) ($r['name'] ?? '')), 0, 100),
            ];
        }
        Setting::set('bank_mutation_accounts', json_encode(array_slice($clean, 0, 10), JSON_UNESCAPED_UNICODE), 'Rekening transfer (Mutasi Bank)', 'text', 'bank_mutation');
    }

    /** Rekening mutasi dikenali? Daftar rekening kosong / mutasi tanpa nomor rekening → dianggap dikenal. */
    public static function accountKnown(?string $account): bool
    {
        $digits = preg_replace('/\D/', '', (string) $account);
        if ($digits === '') return true;
        $known = array_filter(array_map(fn ($a) => preg_replace('/\D/', '', $a['number']), self::accounts()));
        return !$known || in_array($digits, $known, true);
    }

    // ── Kesiapan ────────────────────────────────────────────────────────────

    /** @var array<string,bool> */
    private static array $tables = [];

    public static function hasTable(string $conn, string $table): bool
    {
        $k = $conn . '.' . $table;
        if (!array_key_exists($k, self::$tables)) {
            try {
                self::$tables[$k] = Schema::connection($conn)->hasTable($table);
            } catch (\Throwable) {
                return false;
            }
        }
        return self::$tables[$k];
    }

    public static function flushCache(): void
    {
        self::$tables = [];
    }

    /** Tabel mutasi (global) + tabel kode (koneksi invoice) tersedia. */
    public static function ready(?string $conn = null): bool
    {
        return self::hasTable(self::CONN, 'bank_mutations')
            && self::hasTable(self::CONN, 'bank_mutation_logs')
            && self::hasTable($conn ?? DB::getDefaultConnection(), 'invoice_transfer_codes');
    }

    /** Instruksi transfer kode unik boleh ditampilkan ke pelanggan. */
    public static function available(?string $conn = null): bool
    {
        return self::enabled() && self::ready($conn) && self::accounts() !== [];
    }

    /** @return string[] */
    public static function connections(): array
    {
        try {
            return app(CompanyContext::class)->allConnections();
        } catch (\Throwable) {
            return [self::CONN];
        }
    }

    public static function companyLabel(string $conn): string
    {
        if (CompanyContext::singleCompany()) return '';
        $id = $conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A;
        return (string) (CompanyContext::nameFor($id) ?? '');
    }

    // ── Kode unik ───────────────────────────────────────────────────────────

    public static function remaining(Invoice $invoice): float
    {
        return max(0, round((float) $invoice->total_amount - (float) $invoice->paid_amount, 2));
    }

    private static function sameAmount($a, $b): bool
    {
        return abs((float) $a - (float) $b) < 0.005;
    }

    /**
     * Kode unik invoice (dibuat / diperpanjang / dihitung ulang bila perlu). null bila invoice tidak
     * terbuka, sisa 0, tabel belum ada, atau semua kode bentrok.
     */
    public static function codeFor(Invoice $invoice): ?TransferCode
    {
        $conn = $invoice->getConnectionName() ?: DB::getDefaultConnection();
        if (!self::hasTable($conn, 'invoice_transfer_codes')) return null;
        if (!in_array($invoice->status, self::OPEN_STATUSES, true)) return null;
        $remaining = self::remaining($invoice);
        if ($remaining <= 0) return null;

        $existing = TransferCode::on($conn)->where('invoice_id', $invoice->id)->first();
        if ($existing && self::sameAmount($existing->base_amount, $remaining) && $existing->expires_at && $existing->expires_at->isFuture()) {
            return $existing;
        }

        $lock = Cache::lock('bank-mutation-code-alloc', 10);
        $locked = false;
        try {
            try { $locked = (bool) $lock->block(5); } catch (\Throwable) { $locked = false; }

            $base = (int) ceil(round($remaining, 2));
            $code = self::allocate($base, $conn, (int) $invoice->id, $existing?->code);
            if ($code === null) {
                Log::warning("[BankMutation] Semua kode unik bentrok untuk nominal {$base} (invoice {$invoice->invoice_number}).");
                return null;
            }
            $attrs = [
                'code'            => $code,
                'base_amount'     => $remaining,
                'transfer_amount' => $base + $code,
                'issued_at'       => now(),
                'expires_at'      => now()->addDays(self::windowDays()),
            ];
            if ($existing) {
                $existing->update($attrs);
                return $existing;
            }
            try {
                return TransferCode::on($conn)->create(['invoice_id' => $invoice->id] + $attrs);
            } catch (\Illuminate\Database\QueryException) {
                return TransferCode::on($conn)->where('invoice_id', $invoice->id)->first();
            }
        } finally {
            if ($locked) $lock->release();
        }
    }

    /** Pilih kode yang belum dipakai kode aktif lain dgn nominal transfer sama (semua perusahaan). */
    private static function allocate(int $base, string $conn, int $invoiceId, ?int $preferred): ?int
    {
        $max = self::maxCode();
        $taken = [];
        foreach (self::connections() as $c) {
            if (!self::hasTable($c, 'invoice_transfer_codes')) continue;
            $q = DB::connection($c)->table('invoice_transfer_codes as t')
                ->join('invoices as i', 'i.id', '=', 't.invoice_id')
                ->whereBetween('t.transfer_amount', [$base + 1, $base + $max])
                ->where('t.expires_at', '>', now())
                ->whereIn('i.status', self::OPEN_STATUSES);
            if ($c === $conn) $q->where('t.invoice_id', '!=', $invoiceId);
            foreach ($q->pluck('t.transfer_amount') as $amt) {
                $taken[(int) round((float) $amt) - $base] = true;
            }
        }
        if ($preferred !== null && $preferred >= 1 && $preferred <= $max && !isset($taken[$preferred])) return $preferred;

        $seed = ($invoiceId % $max) + 1;
        for ($i = 0; $i < $max; $i++) {
            $code = (($seed - 1 + $i) % $max) + 1;
            if (!isset($taken[$code])) return $code;
        }
        return null;
    }

    /**
     * Data instruksi transfer (portal / aplikasi / admin). null bila fitur mati / invoice tidak terbuka.
     *
     * @return array{invoice_id:int,amount:int,base_amount:float,unique_code:int,accounts:array,expires_at:?string,expires:?Carbon,note:string}|null
     */
    public static function transferInfo(Invoice $invoice): ?array
    {
        try {
            $conn = $invoice->getConnectionName() ?: DB::getDefaultConnection();
            if (!self::available($conn)) return null;
            $code = self::codeFor($invoice);
            if (!$code) return null;
            return [
                'invoice_id'  => (int) $invoice->id,
                'amount'      => (int) round((float) $code->transfer_amount),
                'base_amount' => (float) $code->base_amount,
                'unique_code' => (int) $code->code,
                'accounts'    => self::accounts(),
                'expires_at'  => $code->expires_at?->toIso8601String(),
                'expires'     => $code->expires_at,
                'note'        => self::note(),
            ];
        } catch (\Throwable $e) {
            Log::warning('[BankMutation] transferInfo gagal: ' . $e->getMessage());
            return null;
        }
    }

    // ── Mutasi masuk ────────────────────────────────────────────────────────

    public static function verifySignature(string $rawBody, ?string $signature): bool
    {
        $secret = self::secret();
        $sig = strtolower(trim((string) $signature));
        if ($secret === null || $sig === '') return false;
        if (str_starts_with($sig, 'sha256=')) $sig = substr($sig, 7);
        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $sig);
    }

    /**
     * Simpan & cocokkan mutasi. Debit dilewati (tidak disimpan). Duplikat (external_id sama) dilewati.
     *
     * @param array<int,array> $items baris mentah (webhook / parseText)
     * @return array{received:int,credit:int,debit_skipped:int,duplicate:int,invalid:int,matched:int,review:int,unmatched:int,ids:int[]}
     */
    public static function ingest(array $items, string $source = 'webhook', ?User $user = null, ?string $defaultType = null): array
    {
        $sum = ['received' => count($items), 'credit' => 0, 'debit_skipped' => 0, 'duplicate' => 0, 'invalid' => 0,
            'matched' => 0, 'review' => 0, 'unmatched' => 0, 'ids' => []];

        foreach ($items as $raw) {
            $n = is_array($raw) ? MutationParser::normalize($raw, $defaultType) : null;
            if ($n === null || $n['amount'] <= 0) { $sum['invalid']++; continue; }
            if ($n['type'] !== 'CR') { $sum['debit_skipped']++; continue; }

            if (Mutation::where('external_id', $n['external_id'])->exists()) { $sum['duplicate']++; continue; }
            try {
                $m = Mutation::create([
                    'external_id'   => $n['external_id'],
                    'source'        => $source,
                    'bank'          => $n['bank'],
                    'account'       => $n['account'],
                    'type'          => 'CR',
                    'amount'        => $n['amount'],
                    'description'   => $n['description'],
                    'mutation_date' => $n['date'],
                    'status'        => 'unmatched',
                    'raw'           => json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR),
                ]);
            } catch (\Illuminate\Database\QueryException) {
                $sum['duplicate']++; // balapan: webhook dikirim ulang bersamaan
                continue;
            }
            $sum['credit']++;
            $sum['ids'][] = $m->id;
            self::log($m, 'ingest', 'Mutasi masuk ' . self::rp($m->amount) . " ({$source})", ['external_id' => $m->external_id], $user);

            $status = self::match($m);
            if (isset($sum[$status])) $sum[$status]++;
        }
        return $sum;
    }

    /**
     * Cari kandidat & cocokkan otomatis bila tepat satu. Mengembalikan status akhir mutasi.
     */
    public static function match(Mutation $m): string
    {
        if ($m->type !== 'CR' || in_array($m->status, ['matched', 'ignored'], true)) return $m->status;

        $date = $m->mutation_date ?? $m->created_at ?? now();
        $candidates = self::findCandidates((float) $m->amount, Carbon::parse($date));
        $m->candidates = $candidates;

        if (!self::accountKnown($m->account)) {
            $m->status = 'review';
            $m->note = 'Rekening tujuan tidak terdaftar di pengaturan Mutasi Bank.';
            $m->save();
            return 'review';
        }

        if (count($candidates) === 1 && self::autoMatch()) {
            $c = $candidates[0];
            try {
                self::applyPayment($m, $c['conn'], (int) $c['invoice_id'], null, 'auto');
                return 'matched';
            } catch (\Throwable $e) {
                $m->refresh();
                if ($m->status === 'matched') return 'matched';
                $m->candidates = $candidates;
                $m->status = 'review';
                $m->note = Str::limit('Gagal cocok otomatis: ' . $e->getMessage(), 250, '');
                $m->save();
                Log::warning("[BankMutation] auto-match mutasi #{$m->id} gagal: " . $e->getMessage());
                return 'review';
            }
        }

        if (count($candidates) > 1) {
            $m->status = 'review';
            $m->note = count($candidates) . ' invoice dengan nominal transfer sama — pilih manual.';
        } elseif (count($candidates) === 1) {
            $m->status = 'review';
            $m->note = 'Cocok otomatis dinonaktifkan — konfirmasi manual.';
        } else {
            $m->status = 'unmatched';
            $m->note = 'Tidak ada invoice dengan nominal transfer ' . self::rp($m->amount) . ' dalam jendela ' . self::windowDays() . ' hari.';
        }
        $m->save();
        return $m->status;
    }

    /**
     * Invoice terbuka (semua perusahaan) yang kode uniknya cocok dengan nominal & tanggal mutasi.
     *
     * @return array<int,array{conn:string,company:string,invoice_id:int,invoice_number:string,customer_id:int,customer_name:?string,remaining:float,code:int}>
     */
    public static function findCandidates(float $amount, Carbon $date): array
    {
        $out = [];
        foreach (self::connections() as $c) {
            if (!self::hasTable($c, 'invoice_transfer_codes')) continue;
            try {
                $rows = DB::connection($c)->table('invoice_transfer_codes as t')
                    ->join('invoices as i', 'i.id', '=', 't.invoice_id')
                    ->leftJoin('customers as cu', 'cu.id', '=', 'i.customer_id')
                    ->where('t.transfer_amount', round($amount, 2))
                    ->whereIn('i.status', self::OPEN_STATUSES)
                    ->where('t.issued_at', '<=', $date->copy()->endOfDay())
                    ->where('t.expires_at', '>=', $date->copy()->startOfDay())
                    ->orderBy('i.id')
                    ->limit(20)
                    ->get(['i.id', 'i.invoice_number', 'i.customer_id', 'i.total_amount', 'i.paid_amount', 't.code', 't.base_amount', 'cu.name as customer_name']);
            } catch (\Throwable $e) {
                Log::warning("[BankMutation] cari kandidat di {$c} gagal: " . $e->getMessage());
                continue;
            }
            foreach ($rows as $r) {
                $remaining = max(0, round((float) $r->total_amount - (float) $r->paid_amount, 2));
                if ($remaining <= 0 || !self::sameAmount($remaining, $r->base_amount)) continue; // kode basi
                $out[] = [
                    'conn'           => $c,
                    'company'        => self::companyLabel($c),
                    'invoice_id'     => (int) $r->id,
                    'invoice_number' => (string) $r->invoice_number,
                    'customer_id'    => (int) $r->customer_id,
                    'customer_name'  => $r->customer_name,
                    'remaining'      => $remaining,
                    'code'           => (int) $r->code,
                ];
            }
        }
        return $out;
    }

    /**
     * Catat mutasi sebagai pembayaran invoice lewat InvoiceService::pay (method transfer, gateway mutasi).
     * Nominal masuk ke invoice = min(nominal mutasi, sisa tagihan); kelebihan ditangani sesuai pengaturan
     * (atau $extraHandling untuk pencocokan manual).
     *
     * @throws BankMutationException
     */
    public static function applyPayment(Mutation $m, string $conn, int $invoiceId, ?User $user, string $matchType = 'manual', ?string $extraHandling = null): Payment
    {
        if (!in_array($conn, self::connections(), true)) throw new BankMutationException('Perusahaan invoice tidak dikenal.');
        if ($m->type !== 'CR') throw new BankMutationException('Mutasi debit tidak bisa dicocokkan.');

        $lock = Cache::lock('bank-mutation-pay:' . $m->id, 30);
        if (!$lock->get()) throw new BankMutationException('Mutasi sedang diproses, coba lagi.');

        $original = DB::getDefaultConnection();
        try {
            $m->refresh();
            if ($m->status === 'matched') throw new BankMutationException('Mutasi sudah dicocokkan ke ' . ($m->invoice_number ?: 'invoice lain') . '.');
            if ($m->status === 'ignored' && $matchType === 'auto') throw new BankMutationException('Mutasi diabaikan.');

            $txn = self::TXN_PREFIX . $m->id;
            $handling = $extraHandling === 'saldo' || $extraHandling === 'ignore' ? $extraHandling : self::extraHandling();

            // InvoiceService::pay membuat Payment di koneksi DEFAULT → samakan dulu (pola Wallet::payInvoice).
            DB::setDefaultConnection($conn);
            [$payment, $invoice, $paid, $extra] = DB::connection($conn)->transaction(function () use ($m, $conn, $invoiceId, $txn, $matchType, $user, $handling) {
                $inv = Invoice::on($conn)->lockForUpdate()->find($invoiceId);
                if (!$inv) throw new BankMutationException('Invoice tidak ditemukan.');
                if (!in_array($inv->status, self::OPEN_STATUSES, true)) {
                    throw new BankMutationException("Invoice {$inv->invoice_number} sudah lunas / dibatalkan.");
                }
                if (Payment::on($conn)->where('gateway_transaction_id', $txn)->exists()) {
                    throw new BankMutationException('Mutasi ini sudah tercatat sebagai pembayaran.');
                }
                $remaining = self::remaining($inv);
                if ($remaining <= 0) throw new BankMutationException("Invoice {$inv->invoice_number} tidak punya sisa tagihan.");

                $amount = (float) $m->amount;
                $paid = round(min($amount, $remaining), 2);
                $extra = round($amount - $paid, 2);
                $code = TransferCode::on($conn)->where('invoice_id', $inv->id)->value('code');

                $paidAt = $m->mutation_date && $m->mutation_date->lte(now()) ? Carbon::parse($m->mutation_date) : now();
                $payment = app(InvoiceService::class)->pay(
                    $inv, $paid, 'transfer',
                    self::paymentNotes($m, $paid, $extra, $code !== null ? (int) $code : null, $matchType, $user, $handling),
                    'mutasi', $txn,
                    Str::limit(trim(($m->bank ? $m->bank . ' ' : '') . ($m->account ?? '')), 190, ''),
                    null, $paidAt
                );
                return [$payment, $inv, $paid, $extra];
            });
        } catch (\Throwable $e) {
            DB::setDefaultConnection($original);
            $lock->release();
            throw $e;
        }
        DB::setDefaultConnection($original);

        try {
            $credited = false;
            if ($extra > 0 && $handling === 'saldo' && Wallet::ready($conn)) {
                try {
                    $customer = Customer::on($conn)->find($invoice->customer_id);
                    if ($customer) {
                        Wallet::credit($customer, $extra, 'credit',
                            "Kelebihan transfer {$invoice->invoice_number} (kode unik / lebih bayar) — mutasi #{$m->id}",
                            $invoice, $user?->id);
                        $credited = true;
                    }
                } catch (\Throwable $e) {
                    Log::warning("[BankMutation] kredit saldo kelebihan mutasi #{$m->id} gagal: " . $e->getMessage());
                }
            }

            $customerName = Customer::on($conn)->where('id', $invoice->customer_id)->value('name');
            $m->forceFill([
                'status'             => 'matched',
                'match_type'         => $matchType,
                'invoice_connection' => $conn,
                'invoice_id'         => $invoice->id,
                'invoice_number'     => $invoice->invoice_number,
                'customer_id'        => $invoice->customer_id,
                'customer_name'      => $customerName ? Str::limit((string) $customerName, 145, '') : null,
                'payment_id'         => $payment->id,
                'paid_amount'        => $paid,
                'extra_amount'       => $extra,
                'extra_handling'     => $extra > 0 ? ($credited ? 'saldo' : 'ignore') : null,
                'matched_by'         => $user?->id,
                'matched_at'         => now(),
                'note'               => null,
            ])->save();

            self::log($m, $matchType === 'auto' ? 'auto_match' : 'manual_match',
                "Dicocokkan ke {$invoice->invoice_number} ({$payment->payment_number}) " . self::rp($paid)
                . ($extra > 0 ? ' · kelebihan ' . self::rp($extra) . ($credited ? ' dikreditkan ke saldo' : ' diabaikan') : ''),
                ['conn' => $conn, 'invoice_id' => $invoice->id, 'payment_id' => $payment->id], $user);

            if (self::notifyEnabled()) {
                $url = null;
                try { $url = route('pelanggan.invoices'); } catch (\Throwable) {}
                CustomerNotifier::send(
                    (int) $invoice->customer_id, 'payment_matched', 'Transfer diterima',
                    'Transfer ' . self::rp($m->amount) . " untuk tagihan {$invoice->invoice_number} sudah kami terima dan tercatat otomatis. Terima kasih.",
                    $url, ['screen' => 'invoice', 'id' => (int) $invoice->id], true, $conn,
                    ['invoice_number' => $invoice->invoice_number]
                );
            }
        } finally {
            $lock->release();
        }

        return $payment;
    }

    private static function paymentNotes(Mutation $m, float $paid, float $extra, ?int $code, string $matchType, ?User $user, string $handling): string
    {
        $parts = ['Transfer bank — Mutasi Bank #' . $m->id . ' (' . ($matchType === 'auto' ? 'cocok otomatis' : 'cocok manual' . ($user ? ' oleh ' . $user->name : '')) . ').'];
        $line = 'Dana masuk ' . self::rp($m->amount) . ' = tagihan ' . self::rp($paid);
        if ($extra > 0) {
            $line .= ' + ' . ($code !== null && self::sameAmount($extra, $code) ? 'kode unik ' . $code : 'kelebihan ' . self::rp($extra))
                . ($handling === 'saldo' ? ' (dikreditkan ke saldo)' : ' (diabaikan)');
        }
        $parts[] = $line . '.';
        $acc = trim(($m->bank ? $m->bank . ' ' : '') . ($m->account ?? ''));
        if ($acc !== '') $parts[] = 'Rek: ' . $acc . '.';
        if ($m->description) $parts[] = 'Ket: ' . Str::limit((string) $m->description, 150) . '.';
        return implode(' ', $parts);
    }

    // ── Aksi admin ──────────────────────────────────────────────────────────

    public static function ignore(Mutation $m, ?User $user, string $reason = ''): void
    {
        if ($m->status === 'matched') throw new BankMutationException('Mutasi yang sudah cocok tidak bisa diabaikan.');
        $m->forceFill(['status' => 'ignored', 'note' => Str::limit($reason !== '' ? $reason : 'Diabaikan admin.', 250, ''), 'matched_by' => $user?->id])->save();
        self::log($m, 'ignore', 'Mutasi diabaikan' . ($reason !== '' ? ": {$reason}" : ''), [], $user);
    }

    /** Kembalikan mutasi diabaikan ke antrian & cari ulang kandidat. */
    public static function rematch(Mutation $m, ?User $user): string
    {
        if ($m->status === 'matched') return 'matched';
        if ($m->status === 'ignored') $m->forceFill(['status' => 'unmatched'])->save();
        $status = self::match($m);
        self::log($m, 'rematch', 'Cocokkan ulang → ' . (Mutation::STATUS_LABELS[$status] ?? $status), [], $user);
        return $status;
    }

    /** Cari invoice terbuka (koneksi tertentu) untuk pencocokan manual. */
    public static function searchInvoices(string $q, string $conn): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) return [];
        return Invoice::on($conn)->with('customer:id,name,customer_id')
            ->whereIn('status', self::OPEN_STATUSES)
            ->where(fn ($w) => $w->where('invoice_number', 'like', "%{$q}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$q}%")->orWhere('customer_id', 'like', "%{$q}%")))
            ->orderByDesc('id')->limit(15)->get()
            ->map(fn (Invoice $i) => [
                'id'        => $i->id,
                'number'    => $i->invoice_number,
                'customer'  => $i->customer?->name,
                'remaining' => self::remaining($i),
                'label'     => "{$i->invoice_number} — " . ($i->customer?->name ?? '-') . ' — sisa ' . self::rp(self::remaining($i)),
            ])->all();
    }

    // ── Audit & util ────────────────────────────────────────────────────────

    public static function log(?Mutation $m, string $action, string $message, array $data = [], ?User $user = null): void
    {
        try {
            if (!self::hasTable(self::CONN, 'bank_mutation_logs')) return;
            MutationLog::create([
                'bank_mutation_id' => $m?->id,
                'action'           => $action,
                'user_id'          => $user?->id,
                'user_name'        => $user?->name ? Str::limit((string) $user->name, 115, '') : null,
                'message'          => Str::limit($message, 495, ''),
                'data'             => $data ?: null,
                'created_at'       => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('[BankMutation] gagal tulis log: ' . $e->getMessage());
        }
    }

    public static function rp(float|int|string|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }
}
