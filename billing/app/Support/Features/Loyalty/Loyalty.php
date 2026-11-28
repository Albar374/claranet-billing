<?php

namespace App\Support\Features\Loyalty;

use App\Models\Customer;
use App\Models\CustomerWallet;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PromoReferral;
use App\Models\Setting;
use App\Models\SpeedBoost;
use App\Services\CompanyContext;
use App\Support\Features\Boost;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Promo;
use App\Support\Features\Wallet;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * POIN LOYALITAS — memperluas sistem poin yang SUDAH ADA, bukan ledger baru:
 *   ledger  = tabel customer_points (points +/-, source, notes, invoice_id) + kolom baru ref/expires_at/remaining
 *   saldo   = customers.total_points (cache saldo poin yang sudah dipakai kartu "Poin Loyalitas" di detail pelanggan)
 *   bawaan  = InvoiceService::pay tetap memberi 1 poin per kelipatan setting points_per_amount (source 'payment'),
 *             cancelPayment tetap menghapus baris itu. Modul ini TIDAK mengubah perilaku tersebut.
 *
 * Aturan tambahan (semua bisa diatur, saklar utama loyalty_enabled default '0'):
 *   ontime    — invoice bulanan lunas paling lambat tanggal jatuh tempo (loyalty_points_ontime)
 *   autopay   — invoice dibayar dari saldo oleh pelanggan ber-bayar-otomatis (loyalty_points_autopay)
 *   referral  — referal Promo berstatus rewarded → pengajak (loyalty_points_referral)
 *   tenure    — tiap kelipatan N bulan berlangganan (loyalty_tenure_every_months, loyalty_points_tenure)
 * Kedaluwarsa: poin hangus di akhir bulan ke-N sejak diperoleh (loyalty_expiry_months, 0 = tidak hangus); penukaran
 * memakai poin yang paling cepat hangus dulu (FIFO via customer_points.remaining).
 *
 * Hadiah (loyalty_rewards): saldo (Wallet::credit type 'loyalty'), voucher Speed Boost (Boost::purchase harga 0),
 * potongan tagihan (Promo::addCredit → dipotong ke invoice belum lunas / invoice berikutnya). Pengiriman hadiah gagal
 * → poin dikembalikan (source 'refund').
 *
 * Idempoten: setiap mutasi punya ref unik per pelanggan (unique customer_id+ref). Hook pembayaran (onInvoicePaid)
 * berjalan setelah commit & tidak pernah melempar.
 * Notifikasi pelanggan: poin_earned → target {"screen":"poin","id":null}.
 */
final class Loyalty
{
    public const SOURCES = ['portal', 'app', 'admin'];

    public const DEFAULTS = [
        'loyalty_enabled'            => '0',
        'loyalty_points_ontime'      => '10',
        'loyalty_points_autopay'     => '5',
        'loyalty_points_referral'    => '50',
        'loyalty_points_tenure'      => '25',
        'loyalty_tenure_every_months'=> '12',
        'loyalty_expiry_months'      => '12',
        'loyalty_include_reseller'   => '0',
        'loyalty_notify_wa'          => '0',
    ];

    public const SOURCE_LABELS = [
        'payment'        => 'Pembayaran tagihan',
        'ontime'         => 'Bayar tepat waktu',
        'autopay'        => 'Bayar otomatis',
        'referral'       => 'Referal berhasil',
        'tenure'         => 'Masa berlangganan',
        'redeem'         => 'Tukar hadiah',
        'refund'         => 'Pengembalian poin',
        'expire'         => 'Poin hangus',
        'adjustment'     => 'Koreksi admin',
        'reversal'       => 'Pembatalan pembayaran',
        'ontime_batal'   => 'Bayar tepat waktu (dibatalkan)',
        'autopay_batal'  => 'Bayar otomatis (dibatalkan)',
    ];

    /** @var array<string,bool> hanya hasil true yang di-cache */
    private static array $ready = [];

    // ── Saklar & kesiapan ───────────────────────────────────────────────────

    public static function setting(string $key): string
    {
        try {
            return (string) Setting::get($key, self::DEFAULTS[$key] ?? null);
        } catch (\Throwable) {
            return (string) (self::DEFAULTS[$key] ?? '');
        }
    }

    public static function int(string $key): int
    {
        return max(0, (int) self::setting($key));
    }

    public static function enabled(): bool
    {
        return self::setting('loyalty_enabled') === '1';
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $s = Schema::connection($conn);
            $ok = $s->hasTable('loyalty_rewards') && $s->hasTable('loyalty_redemptions')
                && $s->hasColumn('customer_points', 'ref') && $s->hasColumn('customers', 'total_points');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    public static function available(?string $conn = null): bool
    {
        return self::enabled() && self::ready($conn);
    }

    public static function conn(Customer $c): string
    {
        return $c->getConnectionName() ?: DB::getDefaultConnection();
    }

    /** Pelanggan mitra (reseller) hanya ikut bila loyalty_include_reseller = 1. */
    public static function eligible(Customer $c): bool
    {
        if (!$c->exists) return false;
        if (!empty($c->reseller_id) && self::setting('loyalty_include_reseller') !== '1') return false;
        return true;
    }

    /** @return string[] koneksi perusahaan yang hidup & sudah dimigrasi */
    public static function connections(): array
    {
        $out = [];
        foreach (array_unique([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B]) as $conn) {
            try {
                if (!config("database.connections.{$conn}")) continue;
                DB::connection($conn)->getPdo();
                if (!self::ready($conn)) continue;
            } catch (\Throwable) {
                continue;
            }
            $out[] = $conn;
        }
        return $out;
    }

    public static function rp(float|int|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }

    public static function fmt(int $points): string
    {
        return number_format($points, 0, ',', '.');
    }

    // ── Baca ────────────────────────────────────────────────────────────────

    public static function balance(Customer $c): int
    {
        try {
            return max(0, (int) DB::connection(self::conn($c))->table('customers')->where('id', $c->id)->value('total_points'));
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Batch poin terdekat yang akan hangus: ['points' => int, 'at' => Carbon] atau null. */
    public static function expiring(Customer $c): ?array
    {
        $conn = self::conn($c);
        if (!self::ready($conn)) return null;
        $q = DB::connection($conn)->table('customer_points')->where('customer_id', $c->id)
            ->where('remaining', '>', 0)->whereNotNull('expires_at')->where('expires_at', '>', now());
        $at = (clone $q)->min('expires_at');
        if (!$at) return null;
        $pts = (int) (clone $q)->where('expires_at', $at)->sum('remaining');
        $pts = min($pts, self::balance($c));
        return $pts > 0 ? ['points' => $pts, 'at' => Carbon::parse($at)] : null;
    }

    public static function history(Customer $c, int $limit = 30): Collection
    {
        return DB::connection(self::conn($c))->table('customer_points')->where('customer_id', $c->id)
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limit)
            ->get(['id', 'points', 'source', 'notes', 'created_at', 'expires_at']);
    }

    public static function sourceLabel(?string $source): string
    {
        return self::SOURCE_LABELS[(string) $source] ?? ucfirst((string) $source);
    }

    public static function historyArray(Customer $c, int $limit = 30): array
    {
        return self::history($c, $limit)->map(fn ($r) => [
            'date'        => Carbon::parse($r->created_at)->toIso8601String(),
            'points'      => (int) $r->points,
            'description' => (string) ($r->notes ?: self::sourceLabel($r->source)),
        ])->values()->all();
    }

    /** @return string[] aturan perolehan yang berlaku (untuk portal & API). */
    public static function rules(): array
    {
        $r = [];
        $per = (int) setting('points_per_amount', 10000);
        $per = $per > 0 ? $per : 10000;
        $r[] = 'Setiap kelipatan ' . self::rp($per) . ' pembayaran lunas +1 poin';
        if ($p = self::int('loyalty_points_ontime'))   $r[] = 'Bayar tepat waktu +' . self::fmt($p) . ' poin';
        if ($p = self::int('loyalty_points_autopay'))  $r[] = 'Bayar otomatis dari saldo +' . self::fmt($p) . ' poin';
        if ($p = self::int('loyalty_points_referral')) $r[] = 'Ajak teman berlangganan (referal berhasil) +' . self::fmt($p) . ' poin';
        $every = self::int('loyalty_tenure_every_months');
        if (($p = self::int('loyalty_points_tenure')) && $every > 0) {
            $r[] = 'Setiap ' . $every . ' bulan berlangganan +' . self::fmt($p) . ' poin';
        }
        $exp = self::int('loyalty_expiry_months');
        $r[] = $exp > 0 ? "Poin berlaku {$exp} bulan (hangus di akhir bulan ke-{$exp} sejak diperoleh)" : 'Poin tidak memiliki masa berlaku';
        return $r;
    }

    /** Hadiah aktif yang fiturnya tersedia di perusahaan ini. */
    public static function rewards(?string $conn = null): Collection
    {
        $conn ??= DB::getDefaultConnection();
        if (!self::ready($conn)) return collect();
        return LoyaltyReward::on($conn)->with('speedBoost')->active()
            ->orderBy('sort')->orderBy('points')->orderBy('id')->get()
            ->filter(fn (LoyaltyReward $r) => self::typeUnavailableReason($conn, $r) === null)->values();
    }

    public static function rewardDescription(LoyaltyReward $r): string
    {
        if ($r->description) return (string) $r->description;
        return match ($r->type) {
            'saldo'            => 'Saldo ' . self::rp($r->value) . ' masuk ke akun Anda',
            'invoice_discount' => 'Potongan ' . self::rp($r->value) . ' untuk tagihan Anda',
            'boost'            => $r->speedBoost
                ? 'Speed Boost ' . $r->speedBoost->name . ' (' . Boost::speedLabel($r->speedBoost) . ') selama ' . Boost::durationLabel((int) $r->speedBoost->duration_hours)
                : 'Voucher Speed Boost',
            default            => (string) $r->name,
        };
    }

    /** Nilai rupiah hadiah (boost = harga produk Speed Boost). */
    public static function rewardValue(LoyaltyReward $r): int
    {
        if ($r->type === 'boost') return (int) round((float) ($r->speedBoost?->price ?? 0));
        return (int) $r->value;
    }

    public static function rewardArray(LoyaltyReward $r): array
    {
        return [
            'id'          => (int) $r->id,
            'name'        => (string) $r->name,
            'points'      => (int) $r->points,
            'type'        => (string) $r->type,
            'value'       => self::rewardValue($r),
            'description' => self::rewardDescription($r),
        ];
    }

    /** Ringkasan untuk API C2 & portal. */
    public static function summary(Customer $c): array
    {
        $conn = self::conn($c);
        $exp = self::expiring($c);
        return [
            'success'  => true,
            'enabled'  => true,
            'balance'  => self::balance($c),
            'expiring' => $exp ? ['points' => $exp['points'], 'at' => $exp['at']->toIso8601String()] : null,
            'history'  => self::historyArray($c),
            'rewards'  => self::rewards($conn)->map(fn (LoyaltyReward $r) => self::rewardArray($r))->values()->all(),
            'rules'    => self::rules(),
        ];
    }

    // ── Mutasi dasar ────────────────────────────────────────────────────────

    private static function expiryFor(): ?Carbon
    {
        $m = self::int('loyalty_expiry_months');
        return $m > 0 ? now()->startOfMonth()->addMonths($m)->endOfMonth() : null;
    }

    private static function insertRow(string $conn, int $customerId, array $row): int
    {
        return (int) DB::connection($conn)->table('customer_points')->insertGetId(array_merge([
            'customer_id' => $customerId,
            'invoice_id'  => null,
            'amount'      => null,
            'notes'       => null,
            'created_by'  => null,
            'ref'         => null,
            'expires_at'  => null,
            'remaining'   => null,
            'created_at'  => now(),
            'updated_at'  => now(),
        ], $row));
    }

    private static function staffId(): ?int
    {
        try {
            $u = auth()->user();
            return $u instanceof \App\Models\User ? (int) $u->id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Tambah poin (idempoten per $ref). Return id baris baru, atau null bila $ref sudah tercatat / poin <= 0.
     */
    public static function award(Customer $c, int $points, string $source, string $note, string $ref, ?int $invoiceId = null, ?int $userId = null, bool $notify = false): ?int
    {
        if ($points <= 0 || $ref === '') return null;
        $conn = self::conn($c);
        $ref = Str::limit($ref, 100, '');
        try {
            $id = DB::connection($conn)->transaction(function () use ($conn, $c, $points, $source, $note, $ref, $invoiceId, $userId) {
                $db = DB::connection($conn);
                $db->table('customers')->where('id', $c->id)->lockForUpdate()->value('id');
                if ($db->table('customer_points')->where('customer_id', $c->id)->where('ref', $ref)->exists()) return null;
                $id = self::insertRow($conn, (int) $c->id, [
                    'invoice_id' => $invoiceId,
                    'points'     => $points,
                    'source'     => $source,
                    'notes'      => Str::limit($note, 495, ''),
                    'created_by' => $userId,
                    'ref'        => $ref,
                    'expires_at' => self::expiryFor(),
                    'remaining'  => $points,
                ]);
                $db->table('customers')->where('id', $c->id)->increment('total_points', $points);
                return $id;
            });
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000') return null; // ref ganda (balapan) → sudah tercatat
            throw $e;
        }
        if ($id && $notify) self::notifyEarned($c, $points, $note);
        return $id;
    }

    /**
     * Kurangi poin di dalam transaksi aktif (baris pelanggan SUDAH dikunci pemanggil).
     * Memakai poin yang paling cepat hangus dulu.
     */
    private static function debitLocked(string $conn, Customer $c, int $points, string $source, string $note, string $ref, ?int $userId): void
    {
        $db = DB::connection($conn);
        self::insertRow($conn, (int) $c->id, [
            'points'     => -$points,
            'source'     => $source,
            'notes'      => Str::limit($note, 495, ''),
            'created_by' => $userId,
            'ref'        => Str::limit($ref, 100, ''),
        ]);
        $db->table('customers')->where('id', $c->id)->decrement('total_points', $points);

        $left = $points;
        $rows = $db->table('customer_points')->where('customer_id', $c->id)->where('remaining', '>', 0)
            ->orderByRaw('expires_at IS NULL')->orderBy('expires_at')->orderBy('id')
            ->lockForUpdate()->get(['id', 'remaining']);
        foreach ($rows as $r) {
            if ($left <= 0) break;
            $use = min($left, (int) $r->remaining);
            $db->table('customer_points')->where('id', $r->id)->update(['remaining' => (int) $r->remaining - $use, 'updated_at' => now()]);
            $left -= $use;
        }
        // Sisa $left > 0 = diambil dari poin lama yang tidak dilacak (tanpa masa berlaku).
    }

    private static function lockBalance(string $conn, Customer $c): int
    {
        return max(0, (int) DB::connection($conn)->table('customers')->where('id', $c->id)->lockForUpdate()->value('total_points'));
    }

    /** Kurangi poin (melempar LoyaltyException "Poin kurang X" bila tidak cukup). Return saldo baru. */
    public static function spend(Customer $c, int $points, string $source, string $note, string $ref, ?int $userId = null): int
    {
        if ($points <= 0) throw new LoyaltyException('Jumlah poin harus lebih dari 0.');
        $conn = self::conn($c);
        return DB::connection($conn)->transaction(function () use ($conn, $c, $points, $source, $note, $ref, $userId) {
            $bal = self::lockBalance($conn, $c);
            if ($bal < $points) throw LoyaltyException::shortfall($points - $bal);
            self::debitLocked($conn, $c, $points, $source, $note, $ref, $userId);
            return $bal - $points;
        });
    }

    /** Koreksi manual admin (+/-). Return saldo baru. */
    public static function adjust(Customer $c, int $delta, string $note, ?int $userId = null): int
    {
        if ($delta === 0) throw new LoyaltyException('Jumlah poin tidak boleh 0.');
        $note = trim($note) !== '' ? trim($note) : 'Koreksi admin';
        $ref = 'adjust:' . Str::uuid();
        if ($delta > 0) {
            self::award($c, $delta, 'adjustment', $note, $ref, null, $userId, true);
            return self::balance($c);
        }
        return self::spend($c, -$delta, 'adjustment', $note, $ref, $userId);
    }

    // ── Hook pembayaran (InvoiceService) ────────────────────────────────────

    /**
     * Dipanggil InvoiceService::pay saat invoice LUNAS. Berjalan setelah commit transaksi pembayaran
     * (bila ada), tidak pernah melempar, idempoten per invoice.
     */
    public static function onInvoicePaid(Invoice $invoice, ?Payment $payment = null): void
    {
        try {
            if (!self::enabled()) return;
            $conn = $invoice->getConnectionName() ?: DB::getDefaultConnection();
            if (!self::ready($conn)) return;
            $invoiceId = (int) $invoice->id;
            $gateway = $payment ? (string) ($payment->gateway ?? '') : '';
            $paidAt = $payment?->paid_at ? Carbon::parse($payment->paid_at) : null;
            $run = function () use ($conn, $invoiceId, $gateway, $paidAt) {
                try {
                    self::awardForInvoice($conn, $invoiceId, $gateway, $paidAt);
                } catch (\Throwable $e) {
                    Log::warning("[Loyalty] poin pembayaran invoice={$invoiceId} gagal: " . $e->getMessage());
                }
            };
            try {
                DB::connection($conn)->afterCommit($run);
            } catch (\RuntimeException) {
                $run(); // transactions manager tidak tersedia
            }
        } catch (\Throwable $e) {
            Log::warning('[Loyalty] onInvoicePaid gagal: ' . $e->getMessage());
        }
    }

    /** Berikan poin aturan pembayaran untuk satu invoice lunas. Return total poin yang diberikan. */
    public static function awardForInvoice(string $conn, int $invoiceId, string $gateway = '', ?Carbon $paidAt = null): int
    {
        if (!self::available($conn)) return 0;
        $inv = Invoice::on($conn)->find($invoiceId);
        if (!$inv || $inv->status !== 'paid' || (float) $inv->total_amount <= 0 || !$inv->customer_id) return 0;
        $c = Customer::on($conn)->find($inv->customer_id);
        if (!$c || !self::eligible($c)) return 0;
        $db = DB::connection($conn);
        $total = 0;

        // Poin bawaan (kelipatan pembayaran) dari InvoiceService → beri masa berlaku & lacak sisa (FIFO).
        $legacy = $db->table('customer_points')->where('customer_id', $c->id)->where('invoice_id', $inv->id)
            ->where('source', 'payment')->whereNull('ref')->where('points', '>', 0)->get(['id', 'points']);
        foreach ($legacy as $row) {
            try {
                $db->table('customer_points')->where('id', $row->id)->whereNull('ref')->update([
                    'ref' => 'payment:' . $row->id, 'expires_at' => self::expiryFor(), 'remaining' => (int) $row->points, 'updated_at' => now(),
                ]);
                $total += (int) $row->points;
            } catch (\Throwable) {}
        }

        $label = $inv->invoice_number ?: ('#' . $inv->id);
        $paidAt ??= $inv->paid_at ? Carbon::parse($inv->paid_at) : now();

        // Tepat waktu: invoice bulanan (bukan manual) lunas paling lambat tanggal jatuh tempo.
        $ontime = self::int('loyalty_points_ontime');
        if ($ontime > 0 && !$inv->is_manual && $inv->due_date
            && $paidAt->toDateString() <= Carbon::parse($inv->due_date)->toDateString()) {
            if (self::award($c, $ontime, 'ontime', "Bayar tepat waktu {$label}", 'ontime:' . $inv->id, (int) $inv->id)) $total += $ontime;
        }

        // Bayar otomatis: dibayar dari saldo & pelanggan mengaktifkan bayar otomatis.
        $auto = self::int('loyalty_points_autopay');
        if ($auto > 0 && $gateway === 'saldo' && self::autopayOn($c)) {
            if (self::award($c, $auto, 'autopay', "Bayar otomatis {$label}", 'autopay:' . $inv->id, (int) $inv->id)) $total += $auto;
        }

        if ($total > 0) {
            self::notifyEarned($c, $total, "Tagihan {$label} lunas");
        }
        return $total;
    }

    private static function autopayOn(Customer $c): bool
    {
        try {
            $conn = self::conn($c);
            if (!Wallet::ready($conn)) return false;
            return (bool) CustomerWallet::on($conn)->where('customer_id', $c->id)->value('auto_pay');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Dipanggil InvoiceService::cancelPayment: tarik kembali poin tepat-waktu/bayar-otomatis invoice ini
     * (poin bawaan sudah dihapus oleh cancelPayment). Tidak pernah melempar. Return poin yang ditarik.
     */
    public static function onPaymentCancelled(Invoice $invoice): int
    {
        try {
            $conn = $invoice->getConnectionName() ?: DB::getDefaultConnection();
            if (!self::ready($conn)) return 0;
            $db = DB::connection($conn);
            $rows = $db->table('customer_points')->where('invoice_id', $invoice->id)
                ->whereIn('source', ['ontime', 'autopay'])->where('points', '>', 0)->get(['id', 'customer_id']);
            $taken = 0;
            foreach ($rows as $row) {
                $taken += (int) $db->transaction(function () use ($db, $conn, $row) {
                    $r = $db->table('customer_points')->where('id', $row->id)->lockForUpdate()->first();
                    if (!$r || !in_array($r->source, ['ontime', 'autopay'], true)) return 0;
                    $bal = max(0, (int) $db->table('customers')->where('id', $r->customer_id)->lockForUpdate()->value('total_points'));
                    $dec = min((int) $r->points, $bal);
                    if ($dec > 0) {
                        self::insertRow($conn, (int) $r->customer_id, [
                            'invoice_id' => $r->invoice_id, 'points' => -$dec, 'source' => 'reversal',
                            'notes' => 'Pembayaran dibatalkan: ' . ($r->notes ?: self::sourceLabel($r->source)),
                            'ref' => Str::limit('reverse:' . $r->id, 100, ''), 'created_by' => self::staffId(),
                        ]);
                        $db->table('customers')->where('id', $r->customer_id)->decrement('total_points', $dec);
                    }
                    // Ganti ref supaya pembayaran ulang bisa mendapat poin lagi.
                    $db->table('customer_points')->where('id', $r->id)->update([
                        'source' => $r->source . '_batal', 'ref' => Str::limit($r->ref . ':batal' . $r->id, 100, ''),
                        'remaining' => 0, 'updated_at' => now(),
                    ]);
                    return $dec;
                });
            }
            return $taken;
        } catch (\Throwable $e) {
            Log::warning('[Loyalty] onPaymentCancelled gagal: ' . $e->getMessage());
            return 0;
        }
    }

    // ── Penukaran ───────────────────────────────────────────────────────────

    /** Alasan jenis hadiah tidak tersedia di perusahaan (null = tersedia). Tidak per pelanggan. */
    public static function typeUnavailableReason(string $conn, LoyaltyReward $r): ?string
    {
        try {
            return match ($r->type) {
                'saldo' => (Wallet::enabled() && Wallet::ready($conn) && $r->value > 0) ? null : 'Hadiah saldo sedang tidak tersedia.',
                'boost' => (Boost::enabled() && Boost::ready($conn) && $r->speed_boost_id) ? null : 'Voucher Speed Boost sedang tidak tersedia.',
                'invoice_discount' => (Promo::ready() && $r->value > 0) ? null : 'Hadiah potongan tagihan sedang tidak tersedia.',
                default => 'Jenis hadiah tidak dikenal.',
            };
        } catch (\Throwable) {
            return 'Hadiah sedang tidak tersedia.';
        }
    }

    /**
     * Tukar poin dengan hadiah. Return ['message', 'balance', 'redemption'].
     * Melempar LoyaltyException (pesan aman untuk pelanggan; poin kurang → shortfall > 0).
     */
    public static function redeem(Customer $c, int $rewardId, string $source = 'portal', ?int $userId = null): array
    {
        $conn = self::conn($c);
        $source = in_array($source, self::SOURCES, true) ? $source : 'portal';
        if (!self::available($conn)) throw new LoyaltyException('Fitur Poin Loyalitas sedang tidak aktif.');
        if (!self::eligible($c)) throw new LoyaltyException('Akun Anda belum dapat mengikuti program poin.');
        $r = LoyaltyReward::on($conn)->with('speedBoost')->active()->find($rewardId);
        if (!$r) throw new LoyaltyException('Hadiah tidak tersedia.');
        if ($reason = self::typeUnavailableReason($conn, $r)) throw new LoyaltyException($reason);

        $sb = null;
        if ($r->type === 'boost') {
            $sb = SpeedBoost::on($conn)->find($r->speed_boost_id);
            if (!$sb) throw new LoyaltyException('Produk Speed Boost hadiah ini tidak ditemukan.');
            if ($why = Boost::canBuy($c, $sb, 0.0)) throw new LoyaltyException($why);
        }

        $lock = Cache::lock("loyalty-redeem:{$conn}:{$c->id}", 60);
        if (!$lock->get()) throw new LoyaltyException('Penukaran sebelumnya masih diproses.');
        try {
            $red = DB::connection($conn)->transaction(function () use ($conn, $c, $r, $source, $userId) {
                $bal = self::lockBalance($conn, $c);
                if ($bal < $r->points) throw LoyaltyException::shortfall((int) $r->points - $bal);
                $red = LoyaltyRedemption::on($conn)->create([
                    'customer_id' => $c->id, 'reward_id' => $r->id, 'reward_name' => $r->name, 'type' => $r->type,
                    'points' => $r->points, 'value' => self::rewardValue($r), 'status' => 'pending',
                    'source' => $source, 'created_by' => $userId,
                ]);
                self::debitLocked($conn, $c, (int) $r->points, 'redeem', 'Tukar hadiah: ' . $r->name, 'redeem:' . $red->id, $userId);
                return $red;
            });

            try {
                [$resultRef, $message] = self::deliver($c, $r, $red, $sb, $source, $userId);
                $red->update(['status' => 'done', 'result_ref' => $resultRef]);
            } catch (\Throwable $e) {
                $err = $e->getMessage();
                try {
                    self::award($c, (int) $r->points, 'refund', 'Pengembalian poin: penukaran ' . $r->name . ' gagal', 'refund:' . $red->id, null, $userId);
                } catch (\Throwable $e2) {
                    $err .= ' | REFUND POIN GAGAL: ' . $e2->getMessage();
                    Log::error("[Loyalty] refund poin gagal redemption={$red->id}: " . $e2->getMessage());
                }
                $red->update(['status' => 'failed', 'error' => mb_substr($err, 0, 495)]);
                Log::warning("[Loyalty] penukaran gagal redemption={$red->id} cust={$c->id}: {$err}");
                throw new LoyaltyException('Penukaran gagal: ' . $e->getMessage() . ' Poin Anda sudah dikembalikan.');
            }
        } finally {
            $lock->release();
        }

        return ['message' => $message, 'balance' => self::balance($c), 'redemption' => $red->fresh()];
    }

    /** @return array{0:string,1:string} [result_ref, pesan sukses] */
    private static function deliver(Customer $c, LoyaltyReward $r, LoyaltyRedemption $red, ?SpeedBoost $sb, string $source, ?int $userId): array
    {
        switch ($r->type) {
            case 'saldo':
                $tx = Wallet::credit($c, (float) $r->value, 'loyalty', 'Tukar poin: ' . $r->name, 'LoyaltyRedemption:' . $red->id, $userId);
                return ['WalletTransaction:' . $tx->id, 'Saldo ' . self::rp($r->value) . ' sudah ditambahkan ke akun Anda.'];

            case 'boost':
                $cb = Boost::purchase($c, $sb, $source, $userId, 0.0);
                if ($cb->status !== 'active') {
                    throw new \RuntimeException('Speed Boost gagal diterapkan.');
                }
                return ['CustomerBoost:' . $cb->id, 'Speed Boost ' . $sb->name . ' aktif' . ($cb->ends_at ? ' sampai ' . $cb->ends_at->format('d/m/Y H:i') : '') . '.'];

            case 'invoice_discount':
                $credit = Promo::addCredit($c, (float) $r->value, 'Tukar poin: ' . $r->name, 'loyalty', (int) $red->id);
                $applied = 0.0;
                try { $applied = Promo::applyCredits($c); } catch (\Throwable $e) { Log::warning('[Loyalty] applyCredits: ' . $e->getMessage()); }
                return ['PromoCredit:' . $credit->id, 'Potongan ' . self::rp($r->value)
                    . ($applied > 0 ? ' sudah dipotongkan ke tagihan Anda yang belum lunas.' : ' akan dipotongkan otomatis ke tagihan Anda berikutnya.')];
        }
        throw new \RuntimeException('Jenis hadiah tidak dikenal.');
    }

    // ── Terjadwal (command loyalty:process) ─────────────────────────────────

    /** Hanguskan poin yang lewat masa berlaku (semua perusahaan). */
    public static function expireDue(?callable $log = null): array
    {
        $stats = ['rows' => 0, 'points' => 0];
        foreach (self::connections() as $conn) {
            $db = DB::connection($conn);
            $ids = $db->table('customer_points')->where('remaining', '>', 0)->whereNotNull('expires_at')
                ->where('expires_at', '<=', now())->orderBy('id')->limit(5000)->pluck('id');
            foreach ($ids as $id) {
                try {
                    $dec = $db->transaction(function () use ($db, $conn, $id) {
                        $r = $db->table('customer_points')->where('id', $id)->lockForUpdate()->first();
                        if (!$r || (int) $r->remaining <= 0) return null;
                        $bal = max(0, (int) $db->table('customers')->where('id', $r->customer_id)->lockForUpdate()->value('total_points'));
                        $dec = min((int) $r->remaining, $bal);
                        if ($dec > 0) {
                            self::insertRow($conn, (int) $r->customer_id, [
                                'points' => -$dec, 'source' => 'expire',
                                'notes'  => 'Poin hangus (diperoleh ' . Carbon::parse($r->created_at)->format('d/m/Y') . ')',
                                'ref'    => 'expire:' . $r->id,
                            ]);
                            $db->table('customers')->where('id', $r->customer_id)->decrement('total_points', $dec);
                        }
                        $db->table('customer_points')->where('id', $r->id)->update(['remaining' => 0, 'updated_at' => now()]);
                        return $dec;
                    });
                    if ($dec !== null) {
                        $stats['rows']++;
                        $stats['points'] += (int) $dec;
                    }
                } catch (\Throwable $e) {
                    Log::warning("[Loyalty] expire row={$id} [{$conn}]: " . $e->getMessage());
                }
            }
            $log && $ids->isNotEmpty() && $log("[{$conn}] hangus: {$stats['rows']} baris, {$stats['points']} poin");
        }
        return $stats;
    }

    /** Waktu fitur diaktifkan (dicatat admin) — cegah pemberian mundur saat pertama dinyalakan. */
    private static function since(): Carbon
    {
        $floor = now()->subDays(31);
        try {
            $at = (string) Setting::get('loyalty_enabled_at', '');
            if ($at !== '') {
                $t = Carbon::parse($at);
                if ($t->gt($floor)) return $t;
            }
        } catch (\Throwable) {}
        return $floor;
    }

    /** Poin masa berlangganan: tonggak tiap N bulan sejak join_date (hanya tonggak ≤ 31 hari terakhir). */
    public static function awardTenure(?callable $log = null): int
    {
        $pts = self::int('loyalty_points_tenure');
        $every = self::int('loyalty_tenure_every_months');
        if ($pts <= 0 || $every <= 0) return 0;
        $since = self::since()->startOfDay();
        $today = today();
        $given = 0;
        foreach (self::connections() as $conn) {
            Customer::on($conn)->where('status', 'active')->whereNotNull('join_date')
                ->whereDate('join_date', '<=', $today->copy()->subMonthsNoOverflow($every))
                ->when(self::setting('loyalty_include_reseller') !== '1', fn ($q) => $q->whereNull('reseller_id'))
                ->select(['id', 'name', 'join_date', 'reseller_id', 'whatsapp'])
                ->chunkById(500, function ($rows) use ($pts, $every, $since, $today, &$given) {
                    foreach ($rows as $c) {
                        try {
                            $join = Carbon::parse($c->join_date)->startOfDay();
                            $months = (int) floor(abs($join->diffInMonths($today)));
                            $milestone = intdiv($months, $every) * $every;
                            if ($milestone < $every) continue;
                            $at = $join->copy()->addMonthsNoOverflow($milestone);
                            if ($at->lt($since) || $at->gt($today)) continue;
                            if (self::award($c, $pts, 'tenure', "Terima kasih {$milestone} bulan berlangganan", 'tenure:' . $milestone, null, null, true)) $given++;
                        } catch (\Throwable $e) {
                            Log::warning("[Loyalty] tenure cust={$c->id}: " . $e->getMessage());
                        }
                    }
                });
        }
        $log && $log("Poin masa berlangganan: {$given} pelanggan");
        return $given;
    }

    /** Poin referal: referal Promo yang sudah rewarded (sejak fitur aktif / 31 hari terakhir) → pengajak. */
    public static function awardReferrals(?callable $log = null): int
    {
        $pts = self::int('loyalty_points_referral');
        if ($pts <= 0) return 0;
        try {
            if (!Promo::ready()) return 0;
        } catch (\Throwable) {
            return 0;
        }
        $given = 0;
        $since = self::since();
        foreach (self::connections() as $conn) {
            $refs = PromoReferral::where('conn', $conn)->where('status', 'rewarded')
                ->where('rewarded_at', '>=', $since)->orderBy('id')->get();
            foreach ($refs as $ref) {
                try {
                    $c = Customer::on($conn)->find($ref->referrer_customer_id);
                    if (!$c || !self::eligible($c)) continue;
                    $who = Customer::on($conn)->whereKey($ref->referee_customer_id)->value('name');
                    $first = trim(Str::before((string) $who, ' '));
                    if (self::award($c, $pts, 'referral', 'Referal berhasil' . ($first !== '' ? ": {$first} bergabung" : ''), 'referral:' . $ref->id, null, null, true)) $given++;
                } catch (\Throwable $e) {
                    Log::warning("[Loyalty] referral ref={$ref->id}: " . $e->getMessage());
                }
            }
        }
        $log && $log("Poin referal: {$given} pengajak");
        return $given;
    }

    // ── Notifikasi ──────────────────────────────────────────────────────────

    public static function portalUrl(): ?string
    {
        try {
            return Route::has('pelanggan.loyalty') ? route('pelanggan.loyalty') : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Notifikasi "poin bertambah" (aplikasi/portal + WA opsional). Tidak pernah melempar. */
    public static function notifyEarned(Customer $c, int $points, string $reason): void
    {
        try {
            $conn = self::conn($c);
            $bal = self::balance($c);
            CustomerNotifier::send(
                (int) $c->id, 'poin_earned', '+' . self::fmt($points) . ' poin loyalitas',
                "{$reason}. Kamu mendapat +" . self::fmt($points) . ' poin. Total poin: ' . self::fmt($bal) . '.',
                self::portalUrl(), ['screen' => 'poin', 'id' => null], true, $conn
            );
            if (self::setting('loyalty_notify_wa') === '1' && !empty($c->whatsapp)) {
                app(\App\Services\WhatsappService::class)->send((string) $c->whatsapp,
                    "Halo {$c->name},\n\n{$reason}. Anda mendapat *+" . self::fmt($points) . " poin loyalitas*.\nTotal poin Anda: *" . self::fmt($bal) . "*.\n\nTukarkan poin dengan hadiah di aplikasi / portal pelanggan.",
                    null, 'loyalty');
            }
        } catch (\Throwable $e) {
            Log::info('[Loyalty] notifikasi gagal: ' . $e->getMessage());
        }
    }
}
