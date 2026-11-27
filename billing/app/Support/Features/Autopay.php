<?php

namespace App\Support\Features;

use App\Models\Customer;
use App\Models\CustomerWallet;
use App\Models\Invoice;
use App\Models\WalletTransaction;
use App\Services\CompanyContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * BAYAR OTOMATIS (auto-debit SALDO) — ringkasan & pengingat saldo kurang.
 *
 * Pembayaran otomatisnya sendiri tetap di Wallet::autopay (command wallet:autopay 07:00 +
 * saat invoice terbit + setelah top up). Kelas ini menambah:
 *   Autopay::summary(Customer)        — status, tagihan berikut (atau perkiraan), kekurangan saldo, riwayat
 *   Autopay::remindLowBalance()       — pengingat "saldo kurang" N hari sebelum jatuh tempo (command
 *                                       wallet:autopay-reminder), anti-dobel per invoice per hari-ke
 *   Autopay::adminStats()             — kartu ringkasan di halaman admin Saldo
 *
 * Setting:
 *   wallet_autopay_reminder_enabled  (default 1)     — master pengingat
 *   wallet_autopay_reminder_time     (default 09:00) — jam jadwal (routes/console.php)
 *   wallet_autopay_reminder_days     (default "3,1") — hari sebelum jatuh tempo (0 = hari H)
 */
final class Autopay
{
    public const PAY_DAY_INFO = 'Saldo dipotong otomatis saat tagihan terbit dan setiap pagi pukul 07.00';
    public const REMINDER_TABLE = 'wallet_autopay_reminders';
    public const UNPAID = ['unpaid', 'overdue', 'partial'];

    // ── Setting ──────────────────────────────────────────────────────────────

    public static function reminderEnabled(): bool
    {
        return (string) setting('wallet_autopay_reminder_enabled', '1') === '1';
    }

    public static function reminderTime(): string
    {
        $v = (string) setting('wallet_autopay_reminder_time', '09:00');
        return preg_match('/^\d{2}:\d{2}$/', $v) ? $v : '09:00';
    }

    /** @return int[] hari sebelum jatuh tempo, unik, urut turun (mis. [3, 1]). */
    public static function reminderDays(?string $raw = null): array
    {
        $raw ??= (string) setting('wallet_autopay_reminder_days', '3,1');
        $days = [];
        foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $p) {
            if ($p === '' || !ctype_digit($p)) continue;
            $d = (int) $p;
            if ($d >= 0 && $d <= 30) $days[$d] = $d;
        }
        rsort($days);
        return array_values($days);
    }

    // ── Ringkasan pelanggan (API aplikasi & portal) ──────────────────────────

    /**
     * @return array{enabled:bool,auto_pay:bool,balance:int,next_invoice:?array,shortfall:int,pay_day_info:string,history:array}
     */
    public static function summary(Customer $customer): array
    {
        $wallet  = Wallet::account($customer);
        $balance = (float) $wallet->balance;
        $next    = self::nextInvoice($customer) ?? self::estimateNext($customer);
        $short   = $next ? max(0, (int) ceil(round((float) $next['amount'] - $balance, 2))) : 0;

        return [
            'enabled'      => true,
            'auto_pay'     => (bool) $wallet->auto_pay,
            'balance'      => (int) round($balance),
            'next_invoice' => $next,
            'shortfall'    => $short,
            'pay_day_info' => self::PAY_DAY_INFO,
            'history'      => self::history($customer),
        ];
    }

    /** Tagihan belum lunas tertua (urutan sama dengan Wallet::autopay). */
    public static function nextInvoice(Customer $customer): ?array
    {
        $conn = self::conn($customer);
        $inv = Invoice::on($conn)->where('customer_id', $customer->id)
            ->whereIn('status', self::UNPAID)
            ->orderBy('due_date')->orderBy('id')->get()
            ->first(fn (Invoice $i) => Wallet::remaining($i) > 0);
        if (!$inv) return null;

        return [
            'id'        => (int) $inv->id,
            'number'    => (string) $inv->invoice_number,
            'amount'    => (int) round(Wallet::remaining($inv)),
            'due_date'  => $inv->due_date?->toDateString(),
            'status'    => (string) $inv->status,
            'estimated' => false,
        ];
    }

    /**
     * Perkiraan tagihan bulanan berikut dari harga paket (+ addon, biaya admin, diskon aktif) bila
     * tidak ada tagihan belum lunas. Hanya pelanggan aktif berpaket. Tidak pernah melempar.
     */
    public static function estimateNext(Customer $customer): ?array
    {
        try {
            if ((string) $customer->status !== 'active' || !$customer->package_id) return null;
            $conn = self::conn($customer);
            $db = DB::connection($conn);

            $price = (float) ($db->table('packages')->where('id', $customer->package_id)->value('price') ?? 0);
            if ($customer->reseller_id && Schema::connection($conn)->hasTable('reseller_packages')) {
                $rp = $db->table('reseller_packages')->where('reseller_id', $customer->reseller_id)
                    ->where('package_id', $customer->package_id)->whereNotNull('price')->value('price');
                if ($rp !== null) $price = (float) $rp;
            }
            $addonIds = array_filter((array) ($customer->addon_ids ?? []), 'is_numeric');
            $addons = $addonIds && Schema::connection($conn)->hasTable('addons')
                ? (float) $db->table('addons')->whereIn('id', $addonIds)->sum('price') : 0.0;
            $subtotal = $price + $addons;
            if ($subtotal <= 0) return null;

            // Periode berikut: bulan setelah invoice terakhir; minimal bulan berjalan, dan
            // bila jatuh tempo bulan berjalan sudah lewat → bulan depan.
            $last = Invoice::on($conn)->where('customer_id', $customer->id)
                ->where('status', '!=', 'cancelled')->max('period_start');
            $start = $last ? Carbon::parse($last)->startOfMonth()->addMonthNoOverflow() : today()->startOfMonth()->addMonthNoOverflow();
            if ($start->lt(today()->startOfMonth())) $start = today()->startOfMonth();
            $due = self::dueFor($customer, $start);
            if ($due->lt(today())) {
                $start = $start->copy()->addMonthNoOverflow();
                $due = self::dueFor($customer, $start);
            }

            $adminFee = (bool) (int) setting('default_use_admin_fee', '1') ? (float) setting('admin_fee', 5000) : 0.0;
            $disc = 0.0;
            try {
                $disc = (float) ($customer->resolveDiscount($start->copy(), $subtotal)['amount'] ?? 0);
            } catch (\Throwable) {}
            $amount = max(0, $subtotal + $adminFee - $disc);
            if ($amount <= 0) return null;

            return [
                'id'        => null,
                'number'    => null,
                'amount'    => (int) round($amount),
                'due_date'  => $due->toDateString(),
                'status'    => 'estimated',
                'estimated' => true,
            ];
        } catch (\Throwable $e) {
            Log::info('[Autopay] estimasi tagihan cust=' . $customer->id . ': ' . $e->getMessage());
            return null;
        }
    }

    private static function dueFor(Customer $customer, Carbon $periodStart): Carbon
    {
        $days = (int) ($customer->invoice_due_days ?? 0);
        if ($days <= 0) $days = max(1, (int) setting('invoice_due_days', 5));
        return $periodStart->copy()->addDays($days - 1);
    }

    /** 5 tagihan terakhir yang dibayar dengan saldo. */
    public static function history(Customer $customer, int $limit = 5): array
    {
        $conn = self::conn($customer);
        $rows = WalletTransaction::on($conn)->where('customer_id', $customer->id)->where('type', 'payment')
            ->latest('id')->limit($limit)->get();
        $numbers = Invoice::on($conn)->whereIn('id', $rows->pluck('invoice_id')->filter()->unique()->all())
            ->pluck('invoice_number', 'id');

        return $rows->map(fn (WalletTransaction $t) => [
            'invoice_number' => (string) ($numbers[$t->invoice_id] ?? trim(explode(' / ', (string) $t->reference)[0])),
            'amount'         => (int) round(abs((float) $t->amount)),
            'paid_at'        => $t->created_at?->format(\DateTimeInterface::ATOM),
            'auto'           => str_starts_with((string) $t->note, Wallet::AUTO_NOTE_PREFIX),
        ])->values()->all();
    }

    // ── Pengingat saldo kurang ───────────────────────────────────────────────

    /**
     * Kirim pengingat ke pelanggan auto_pay=1 yang punya tagihan belum lunas jatuh tempo tepat
     * N hari lagi (N dari wallet_autopay_reminder_days) dan saldonya tidak cukup. Saldo dibandingkan
     * dengan sisa tagihan ini + tagihan lain yang lebih dulu (Wallet::autopay membayar tertua dulu).
     *
     * @return array{checked:int,sent:int,enough:int,duplicate:int,items:array}
     */
    public static function remindLowBalance(bool $dryRun = false, ?callable $log = null): array
    {
        $stats = ['checked' => 0, 'sent' => 0, 'enough' => 0, 'duplicate' => 0, 'items' => []];
        $days = self::reminderDays();
        if (!$days) return $stats;

        $dates = [];
        foreach ($days as $d) $dates[today()->addDays($d)->toDateString()] = $d;

        $url = null;
        try { $url = route('pelanggan.saldo.index'); } catch (\Throwable) {}

        foreach (self::connections() as $conn) {
            $invoices = Invoice::on($conn)->with('customer')
                ->whereIn('status', self::UNPAID)
                ->whereIn('due_date', array_keys($dates))
                ->whereIn('customer_id', CustomerWallet::on($conn)->where('auto_pay', true)->select('customer_id'))
                ->orderBy('due_date')->orderBy('id')->get();

            foreach ($invoices as $inv) {
                $customer = $inv->customer;
                $need = Wallet::remaining($inv);
                if (!$customer || $need <= 0) continue;
                $stats['checked']++;
                $dKey = $inv->due_date?->toDateString();
                $d = $dates[$dKey] ?? null;
                if ($d === null) continue;

                // Tagihan lain yang dibayar lebih dulu oleh auto-bayar (jatuh tempo lebih awal).
                $prior = Invoice::on($conn)->where('customer_id', $inv->customer_id)
                    ->whereIn('status', self::UNPAID)->where('id', '!=', $inv->id)
                    ->where(fn ($q) => $q->where('due_date', '<', $dKey)
                        ->orWhere(fn ($qq) => $qq->where('due_date', $dKey)->where('id', '<', $inv->id)))
                    ->get()->sum(fn (Invoice $i) => Wallet::remaining($i));
                $required = round($need + (float) $prior, 2);
                $balance  = Wallet::balance($customer);
                if ($balance + 0.001 >= $required) {
                    $stats['enough']++;
                    continue;
                }
                $short = round($required - $balance, 2);
                $row = ['conn' => $conn, 'invoice' => $inv->invoice_number, 'customer' => $customer->name, 'days' => $d,
                    'amount' => $need, 'balance' => $balance, 'shortfall' => $short];

                if ($dryRun) {
                    if (self::alreadyReminded($conn, (int) $inv->id, $d)) { $stats['duplicate']++; continue; }
                    $row['result'] = 'akan diingatkan (dry-run)';
                    $stats['items'][] = $row;
                    $stats['sent']++;
                    $log && $log("[{$conn}] DRY {$inv->invoice_number} H-{$d} kurang " . Wallet::rp($short));
                    continue;
                }
                if (!self::claim($conn, $inv, $d, $balance, $short)) {
                    $stats['duplicate']++;
                    continue;
                }

                $tgl  = $inv->due_date->format('d/m/Y');
                $body = 'Tagihan ' . Wallet::rp($need) . " jatuh tempo {$tgl}. Saldo " . Wallet::rp($balance)
                    . ', kurang ' . Wallet::rp($short) . '. Isi saldo agar terbayar otomatis.';
                $wa = "Halo {$customer->name},\n\nTagihan *{$inv->invoice_number}* sebesar *" . Wallet::rp($need) . "* jatuh tempo *{$tgl}*."
                    . "\nSaldo Anda *" . Wallet::rp($balance) . '*, kurang *' . Wallet::rp($short) . '* untuk bayar otomatis.'
                    . "\n\nIsi saldo agar tagihan terbayar otomatis" . ($url ? ":\n{$url}" : '.');
                try {
                    Wallet::notifyCustomer($customer, $wa, 'Saldo kurang untuk bayar otomatis', $body, true,
                        'autopay_low_balance', ['screen' => 'wallet', 'id' => null]);
                    $row['result'] = 'diingatkan';
                    $stats['sent']++;
                    $log && $log("[{$conn}] SENT {$inv->invoice_number} H-{$d} kurang " . Wallet::rp($short));
                } catch (\Throwable $e) {
                    $row['result'] = 'gagal: ' . $e->getMessage();
                    Log::warning('[Autopay] pengingat ' . $inv->invoice_number . ': ' . $e->getMessage());
                }
                $stats['items'][] = $row;
            }
        }
        return $stats;
    }

    /** Koneksi perusahaan yang siap (pola Wallet::autopay). */
    private static function connections(): array
    {
        $out = [];
        foreach (array_unique([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B]) as $conn) {
            try {
                if (!config("database.connections.{$conn}")) continue;
                DB::connection($conn)->getPdo();
                if (!Wallet::ready($conn)) continue;
            } catch (\Throwable) {
                continue;
            }
            $out[] = $conn;
        }
        return $out;
    }

    private static function hasLogTable(string $conn): bool
    {
        try {
            return Schema::connection($conn)->hasTable(self::REMINDER_TABLE);
        } catch (\Throwable) {
            return false;
        }
    }

    private static function cacheKey(string $conn, int $invoiceId, int $days): string
    {
        return "autopay-remind:{$conn}:{$invoiceId}:{$days}";
    }

    public static function alreadyReminded(string $conn, int $invoiceId, int $days): bool
    {
        if (self::hasLogTable($conn)) {
            return DB::connection($conn)->table(self::REMINDER_TABLE)
                ->where('invoice_id', $invoiceId)->where('days_before', $days)->exists();
        }
        return Cache::has(self::cacheKey($conn, $invoiceId, $days));
    }

    /** Tandai invoice+hari-ke sudah diingatkan; false bila sudah ada (anti-dobel, aman balapan). */
    private static function claim(string $conn, Invoice $inv, int $days, float $balance, float $short): bool
    {
        if (!self::hasLogTable($conn)) {
            return Cache::add(self::cacheKey($conn, (int) $inv->id, $days), 1, now()->addDays(45));
        }
        $db = DB::connection($conn);
        if ($db->table(self::REMINDER_TABLE)->where('invoice_id', $inv->id)->where('days_before', $days)->exists()) return false;
        try {
            $db->table(self::REMINDER_TABLE)->insert([
                'customer_id' => $inv->customer_id,
                'invoice_id'  => $inv->id,
                'days_before' => $days,
                'due_date'    => $inv->due_date?->toDateString(),
                'balance'     => $balance,
                'shortfall'   => $short,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
            return true;
        } catch (\Illuminate\Database\QueryException) {
            return false; // unique (invoice_id, days_before) — proses lain sudah mengirim
        }
    }

    // ── Ringkasan admin ──────────────────────────────────────────────────────

    /**
     * Kartu "Bayar Otomatis" halaman admin Saldo (koneksi default = perusahaan aktif).
     * @return array{active:int,paid_count:int,paid_amount:float,failed_count:int,failed_amount:float,low_count:int,low:array}
     */
    public static function adminStats(?string $conn = null): array
    {
        $conn ??= DB::getDefaultConnection();
        $out = ['active' => 0, 'paid_count' => 0, 'paid_amount' => 0.0, 'failed_count' => 0, 'failed_amount' => 0.0, 'low_count' => 0, 'low' => []];
        if (!Wallet::ready($conn)) return $out;
        $db = DB::connection($conn);

        $out['active'] = CustomerWallet::on($conn)->where('auto_pay', true)->count();

        $paid = WalletTransaction::on($conn)->where('type', 'payment')
            ->where('note', 'like', Wallet::AUTO_NOTE_PREFIX . '%')
            ->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(amount), 0) as total')->first();
        $out['paid_count']  = (int) ($paid->cnt ?? 0);
        $out['paid_amount'] = abs((float) ($paid->total ?? 0));

        // Gagal karena saldo kurang: tagihan pelanggan auto-bayar yang lewat jatuh tempo & belum lunas.
        $failed = $db->table('invoices as i')
            ->join('customer_wallets as w', 'w.customer_id', '=', 'i.customer_id')
            ->where('w.auto_pay', true)->whereIn('i.status', self::UNPAID)
            ->where('i.due_date', '<', today()->toDateString())
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(i.total_amount - i.paid_amount), 0) as total')->first();
        $out['failed_count']  = (int) ($failed->cnt ?? 0);
        $out['failed_amount'] = (float) ($failed->total ?? 0);

        // Pelanggan auto-bayar yang saldonya kurang untuk seluruh tagihan belum lunas.
        $low = $db->table('customer_wallets as w')
            ->join('invoices as i', 'i.customer_id', '=', 'w.customer_id')
            ->join('customers as c', 'c.id', '=', 'w.customer_id')
            ->where('w.auto_pay', true)->whereIn('i.status', self::UNPAID)
            ->groupBy('w.customer_id', 'w.balance', 'c.name', 'c.customer_id')
            ->havingRaw('SUM(i.total_amount - i.paid_amount) > w.balance')
            ->selectRaw('w.customer_id, w.balance, c.name, c.customer_id as code, SUM(i.total_amount - i.paid_amount) as due_total, MIN(i.due_date) as next_due');
        $out['low_count'] = (int) $db->query()->fromSub($low, 't')->count();
        $out['low'] = (clone $low)->orderBy('next_due')->limit(10)->get()->map(fn ($r) => [
            'customer_id' => (int) $r->customer_id,
            'name'        => (string) $r->name,
            'code'        => (string) $r->code,
            'balance'     => (float) $r->balance,
            'due_total'   => (float) $r->due_total,
            'shortfall'   => max(0, round((float) $r->due_total - (float) $r->balance, 2)),
            'next_due'    => $r->next_due ? Carbon::parse($r->next_due)->format('d/m/Y') : null,
        ])->all();

        return $out;
    }

    private static function conn(Customer $customer): string
    {
        return $customer->getConnectionName() ?: DB::getDefaultConnection();
    }
}
