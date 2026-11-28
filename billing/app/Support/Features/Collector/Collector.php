<?php

namespace App\Support\Features\Collector;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StaffNotification;
use App\Models\User;
use App\Services\DeveloperRoleContextService;
use App\Services\InvoiceService;
use App\Services\WhatsappService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * KOLEKTOR LAPANGAN — penagihan tunai oleh staf kolektor.
 *
 * Cakupan kolektor: pelanggan yang ditugaskan langsung (collector_assignments.customer_id) ATAU pelanggan di
 * area yang ditugaskan (zone_id) yang tidak ditugaskan langsung ke kolektor lain. Kolektor hanya melihat /
 * menagih invoice belum lunas (unpaid/overdue/partial) milik pelanggan dalam cakupannya.
 *
 * Bayar tunai SELALU lewat InvoiceService::pay (method cash, notes "Kolektor: <nama>") → kunjungan "paid".
 * Uang tunai yang dipegang kolektor = kunjungan paid yang belum masuk setoran. Setoran (collector_deposits)
 * mengikat kunjungan tsb; kasir menerima dengan jumlah aktual → variance = diterima - tertagih.
 *
 * Saklar: setting collector_enabled (default '0'). Saat mati, semua aksi ditolak & menu kolektor disembunyikan.
 */
class Collector
{
    public const PAYABLE = ['unpaid', 'overdue', 'partial'];

    public const OUTCOMES = [
        'paid'    => 'Dibayar tunai',
        'not_met' => 'Tidak bertemu',
        'promise' => 'Janji bayar',
        'refused' => 'Menolak bayar',
        'other'   => 'Lainnya',
    ];

    /** Hasil kunjungan tanpa pembayaran (form "Catat Kunjungan"). */
    public const VISIT_OUTCOMES = ['not_met', 'promise', 'refused', 'other'];

    public const OUTCOME_TONE = [
        'paid'    => 'success',
        'not_met' => 'neutral',
        'promise' => 'warning',
        'refused' => 'danger',
        'other'   => 'neutral',
    ];

    /** @var array<string, bool> */
    private static array $ready = [];

    // ── Saklar & kesiapan ────────────────────────────────────────────────────
    public static function enabled(): bool
    {
        try {
            return (string) setting('collector_enabled', '0') === '1' && self::ready();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $s = Schema::connection($conn);
            $ok = $s->hasTable('collector_assignments') && $s->hasTable('collector_visits') && $s->hasTable('collector_deposits');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    public static function allowPartial(): bool
    {
        return (string) setting('collector_allow_partial', '0') === '1';
    }

    public static function onlyDue(): bool
    {
        return (string) setting('collector_only_due', '0') === '1';
    }

    public static function waReceipt(): bool
    {
        return (string) setting('collector_wa_receipt', '1') === '1';
    }

    public static function rp(float|int|string|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }

    // ── Cakupan pelanggan ────────────────────────────────────────────────────
    /** Batasi query `customers` ke pelanggan milik kolektor $userId. */
    public static function scopeCustomers($q, int $userId): void
    {
        $q->where(function ($w) use ($userId) {
            $w->whereIn('customers.id', fn ($s) => $s->select('customer_id')->from('collector_assignments')
                    ->where('user_id', $userId)->whereNotNull('customer_id'))
              ->orWhere(function ($z) use ($userId) {
                  $z->whereIn('customers.zone_id', fn ($s) => $s->select('zone_id')->from('collector_assignments')
                          ->where('user_id', $userId)->whereNotNull('zone_id'))
                    ->whereNotIn('customers.id', fn ($s) => $s->select('customer_id')->from('collector_assignments')
                          ->where('user_id', '!=', $userId)->whereNotNull('customer_id'));
              });
        });
    }

    public static function customers(int $userId): Builder
    {
        $q = Customer::query();
        self::scopeCustomers($q, $userId);
        return $q;
    }

    public static function isAssigned(int $userId, ?Customer $c): bool
    {
        if (!$c || !self::ready()) return false;
        $explicit = CollectorAssignment::where('customer_id', $c->id)->pluck('user_id')->map(fn ($v) => (int) $v);
        if ($explicit->isNotEmpty()) return $explicit->contains($userId);
        return $c->zone_id && CollectorAssignment::where('user_id', $userId)->where('zone_id', $c->zone_id)->exists();
    }

    /** Punya penugasan (area / pelanggan) di perusahaan aktif? */
    public static function hasAssignments(int $userId): bool
    {
        return self::ready() && CollectorAssignment::where('user_id', $userId)->exists();
    }

    /** Kolektor yang menangani pelanggan (penugasan langsung lebih dulu, lalu area). */
    public static function collectorIdsFor(Customer $c): array
    {
        if (!self::ready()) return [];
        $explicit = CollectorAssignment::where('customer_id', $c->id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        if ($explicit) return $explicit;
        return $c->zone_id ? CollectorAssignment::where('zone_id', $c->zone_id)->pluck('user_id')->map(fn ($v) => (int) $v)->all() : [];
    }

    // ── Daftar tagihan ───────────────────────────────────────────────────────
    /**
     * Invoice belum lunas milik pelanggan kolektor + kolom bantu urut/tampil:
     * zone_name, customer_address, last_outcome, last_promise_date.
     */
    public static function tasks(int $userId): Builder
    {
        $sz = safe_zone_ids();
        $q = Invoice::query()->select('invoices.*')
            ->with(['customer.zone'])
            ->whereIn('invoices.status', self::PAYABLE)
            ->whereHas('customer', function ($c) use ($userId, $sz) {
                self::scopeCustomers($c, $userId);
                if ($sz !== null) $c->whereIn('customers.zone_id', $sz);
            });
        if (self::onlyDue()) {
            $q->whereDate('invoices.due_date', '<=', now()->toDateString());
        }
        self::addTaskColumns($q);
        return $q;
    }

    public static function addTaskColumns(Builder $q): void
    {
        $q->selectSub(DB::table('customers as cz')->leftJoin('zones as zz', 'zz.id', '=', 'cz.zone_id')
                ->whereColumn('cz.id', 'invoices.customer_id')->selectRaw("COALESCE(zz.name, '')")->limit(1), 'zone_name')
          ->selectSub(DB::table('customers as ca')->whereColumn('ca.id', 'invoices.customer_id')
                ->selectRaw("COALESCE(NULLIF(ca.installation_address, ''), ca.address, '')")->limit(1), 'customer_address')
          ->selectSub(DB::table('collector_visits as cv')->whereColumn('cv.invoice_id', 'invoices.id')
                ->where('cv.outcome', '!=', 'paid')->orderByDesc('cv.id')->limit(1)->select('cv.outcome'), 'last_outcome')
          ->selectSub(DB::table('collector_visits as cp')->whereColumn('cp.invoice_id', 'invoices.id')
                ->where('cp.outcome', '!=', 'paid')->orderByDesc('cp.id')->limit(1)->select('cp.promise_date'), 'last_promise_date');
    }

    /**
     * Query dasar untuk agregat (COUNT/SUM) dari query tasks() yang sudah dicari/difilter: kolom & subselect
     * (beserta binding-nya), urutan, dan eager load dibuang agar aman untuk ONLY_FULL_GROUP_BY.
     */
    public static function aggregateBase(Builder $q): \Illuminate\Database\Query\Builder
    {
        $base = (clone $q)->toBase();
        $base->columns = null;
        $base->bindings['select'] = [];
        $base->orders = null;
        $base->bindings['order'] = [];
        $base->limit = null;
        $base->offset = null;
        return $base;
    }

    public static function remaining(Invoice $i): float
    {
        return max(0.0, round((float) $i->total_amount - (float) $i->paid_amount, 2));
    }

    public static function isOverdue(Invoice $i): bool
    {
        return $i->status === 'overdue' || ($i->due_date && $i->due_date->lt(now()->startOfDay()));
    }

    /** Ringkasan tunggakan kolektor: [count, total sisa]. */
    public static function outstanding(int $userId): array
    {
        $row = Invoice::query()->whereIn('invoices.status', self::PAYABLE)
            ->whereHas('customer', fn ($c) => self::scopeCustomers($c, $userId))
            ->when(self::onlyDue(), fn ($q) => $q->whereDate('invoices.due_date', '<=', now()->toDateString()))
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(invoices.total_amount - invoices.paid_amount), 0) as s')
            ->toBase()->first();
        return [(int) ($row->n ?? 0), (float) ($row->s ?? 0)];
    }

    // ── Catat bayar & kunjungan ──────────────────────────────────────────────
    /**
     * Bayar tunai oleh kolektor → InvoiceService::pay (cash) + kunjungan "paid" + kwitansi WA.
     * @throws CollectorException
     */
    public static function recordPayment(User $u, Invoice $invoice, float $amount, string $note = '', ?float $lat = null, ?float $lng = null): CollectorVisit
    {
        if (!self::enabled()) throw new CollectorException('Fitur Kolektor Lapangan sedang nonaktif.');
        $invoice->loadMissing('customer');
        if (!self::isAssigned((int) $u->id, $invoice->customer)) {
            throw new CollectorException('Pelanggan ini bukan tugas Anda.');
        }

        // Kunci sama dengan InvoiceController::pay agar tidak bentrok dengan input bayar dari web admin.
        $lock = Cache::lock('invoice-pay:' . $invoice->id, 10);
        if (!$lock->get()) {
            throw new CollectorException('Pembayaran sedang diproses. Tunggu sebentar lalu periksa riwayat pembayaran.');
        }

        try {
            $invoice->refresh();
            if (!in_array($invoice->status, self::PAYABLE, true)) {
                throw new CollectorException('Invoice ini sudah ' . ($invoice->status === 'paid' ? 'lunas' : 'tidak bisa ditagih') . ' — pembayaran tidak dicatat.');
            }
            $remaining = self::remaining($invoice);
            $amount = round($amount, 2);
            if ($amount <= 0) throw new CollectorException('Jumlah bayar harus lebih dari 0.');
            if ($amount > $remaining + 0.009) {
                throw new CollectorException('Jumlah melebihi sisa tagihan ' . self::rp($remaining) . '.');
            }
            if (!self::allowPartial() && $amount < $remaining - 0.009) {
                throw new CollectorException('Pembayaran sebagian tidak diizinkan — terima ' . self::rp($remaining) . ' (lunas).');
            }

            // Submit ganda (klik 2× / retry jaringan) dalam 15 detik → kembalikan catatan pertama.
            $dup = CollectorVisit::where('invoice_id', $invoice->id)->where('user_id', $u->id)->where('outcome', 'paid')
                ->where('amount', $amount)->where('created_at', '>=', now()->subSeconds(15))->first();
            if ($dup) return $dup;

            $note = trim(mb_substr($note, 0, 200));
            $notes = 'Kolektor: ' . $u->name . ($note !== '' ? ' — ' . $note : '');
            $payment = app(InvoiceService::class)->pay($invoice, $amount, 'cash', $notes);

            $visit = CollectorVisit::create([
                'user_id'     => $u->id,
                'customer_id' => $invoice->customer_id,
                'invoice_id'  => $invoice->id,
                'outcome'     => 'paid',
                'amount'      => $amount,
                'payment_id'  => $payment->id,
                'note'        => $note !== '' ? $note : null,
                'latitude'    => $lat,
                'longitude'   => $lng,
                'visited_at'  => now(),
            ]);
        } finally {
            $lock->release();
        }

        self::sendReceipt($invoice->fresh() ?? $invoice, $payment);
        Log::info("[Collector] user={$u->id} bayar tunai inv={$invoice->id} amount={$amount} payment={$payment->id}");

        return $visit;
    }

    /**
     * Hasil kunjungan tanpa bayar (tidak bertemu / janji bayar / menolak / lainnya).
     * @throws CollectorException
     */
    public static function recordVisit(User $u, Invoice $invoice, string $outcome, ?string $promiseDate = null, string $note = '', ?float $lat = null, ?float $lng = null): CollectorVisit
    {
        if (!self::enabled()) throw new CollectorException('Fitur Kolektor Lapangan sedang nonaktif.');
        if (!in_array($outcome, self::VISIT_OUTCOMES, true)) throw new CollectorException('Hasil kunjungan tidak dikenal.');
        $invoice->loadMissing('customer');
        if (!self::isAssigned((int) $u->id, $invoice->customer)) {
            throw new CollectorException('Pelanggan ini bukan tugas Anda.');
        }
        if (!in_array($invoice->status, self::PAYABLE, true)) {
            throw new CollectorException('Invoice ini sudah tidak perlu ditagih.');
        }

        $promise = null;
        if ($outcome === 'promise') {
            try {
                $promise = $promiseDate ? Carbon::parse($promiseDate)->startOfDay() : null;
            } catch (\Throwable) {
                $promise = null;
            }
            if (!$promise) throw new CollectorException('Tanggal janji bayar wajib diisi.');
            if ($promise->lt(now()->startOfDay())) throw new CollectorException('Tanggal janji bayar tidak boleh sebelum hari ini.');
        }
        $note = trim(mb_substr($note, 0, 255));
        if ($outcome === 'other' && $note === '') throw new CollectorException('Keterangan wajib diisi untuk hasil "Lainnya".');

        return CollectorVisit::create([
            'user_id'      => $u->id,
            'customer_id'  => $invoice->customer_id,
            'invoice_id'   => $invoice->id,
            'outcome'      => $outcome,
            'promise_date' => $promise?->toDateString(),
            'note'         => $note !== '' ? $note : null,
            'latitude'     => $lat,
            'longitude'    => $lng,
            'visited_at'   => now(),
        ]);
    }

    /**
     * Kwitansi WA ke pelanggan. InvoiceService::pay sudah mengirim konfirmasi bila
     * whatsapp_send_invoice aktif — di sini hanya dikirim bila itu MATI (hindari pesan ganda).
     */
    private static function sendReceipt(Invoice $invoice, Payment $payment): void
    {
        if (!self::waReceipt() || !setting('whatsapp_enabled') || setting('whatsapp_send_invoice')) return;
        try {
            app(WhatsappService::class)->sendPaymentConfirmation($invoice, $payment);
        } catch (\Throwable $e) {
            Log::warning('[Collector] kwitansi WA gagal: ' . $e->getMessage());
        }
    }

    // ── Setoran ──────────────────────────────────────────────────────────────
    /** Kunjungan "paid" yang belum disetor (pembayaran yang dibatalkan admin tidak dihitung). */
    public static function undeposited(int $userId): Builder
    {
        return CollectorVisit::query()
            ->where('collector_visits.user_id', $userId)
            ->where('collector_visits.outcome', 'paid')
            ->whereNull('collector_visits.deposit_id')
            ->whereNotNull('collector_visits.payment_id')
            ->whereExists(fn ($s) => $s->select(DB::raw(1))->from('payments')->whereColumn('payments.id', 'collector_visits.payment_id'));
    }

    /** [jumlah kunjungan, total rupiah] tunai yang dipegang kolektor (s/d $upTo bila diisi). */
    public static function heldCash(int $userId, ?Carbon $upTo = null): array
    {
        $q = self::undeposited($userId);
        if ($upTo) $q->where('collector_visits.visited_at', '<=', $upTo->copy()->endOfDay());
        $row = $q->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as s')->toBase()->first();
        return [(int) ($row->n ?? 0), round((float) ($row->s ?? 0), 2)];
    }

    /**
     * Ajukan setoran: semua tunai yang belum disetor s/d tanggal $date (default hari ini).
     * @throws CollectorException
     */
    public static function submitDeposit(User $u, float $declared, string $note = '', ?Carbon $date = null): CollectorDeposit
    {
        if (!self::enabled()) throw new CollectorException('Fitur Kolektor Lapangan sedang nonaktif.');
        $date = ($date ?? now())->copy()->startOfDay();
        if ($date->gt(now()->endOfDay())) throw new CollectorException('Tanggal setoran tidak boleh di masa depan.');
        $declared = round($declared, 2);
        if ($declared < 0) throw new CollectorException('Jumlah setoran tidak valid.');

        $lock = Cache::lock('collector-deposit:' . DB::getDefaultConnection() . ':' . $u->id, 10);
        if (!$lock->get()) throw new CollectorException('Setoran sedang diproses. Coba lagi sebentar.');

        try {
            $deposit = DB::transaction(function () use ($u, $declared, $note, $date) {
                $visits = self::undeposited((int) $u->id)
                    ->where('collector_visits.visited_at', '<=', $date->copy()->endOfDay())
                    ->lockForUpdate()->get(['collector_visits.id', 'collector_visits.amount']);
                if ($visits->isEmpty()) {
                    throw new CollectorException('Tidak ada uang tagihan tunai yang belum disetor.');
                }
                $expected = round((float) $visits->sum(fn ($v) => (float) $v->amount), 2);

                $d = CollectorDeposit::create([
                    'user_id'           => $u->id,
                    'deposit_date'      => $date->toDateString(),
                    'collections_count' => $visits->count(),
                    'expected_amount'   => $expected,
                    'declared_amount'   => $declared,
                    'status'            => 'pending',
                    'note'              => ($n = trim(mb_substr($note, 0, 255))) !== '' ? $n : null,
                ]);
                $d->update(['number' => 'STK-' . $date->format('Ymd') . '-' . str_pad((string) $d->id, 5, '0', STR_PAD_LEFT)]);
                CollectorVisit::whereIn('id', $visits->pluck('id'))->whereNull('deposit_id')->update(['deposit_id' => $d->id]);
                return $d;
            });
        } finally {
            $lock->release();
        }

        self::notifyReviewers($deposit, $u);
        Log::info("[Collector] user={$u->id} ajukan setoran {$deposit->number} expected={$deposit->expected_amount} declared={$deposit->declared_amount}");
        return $deposit;
    }

    /** Boleh meninjau setoran milik sendiri hanya Administrator / Developer. */
    private static function guardSelfReview(CollectorDeposit $d, User $reviewer): void
    {
        if ((int) $d->user_id !== (int) $reviewer->id) return;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($reviewer) || $reviewer->hasRole('Administrator')) return;
        throw new CollectorException('Setoran milik sendiri harus diterima kasir/admin lain.');
    }

    /** @throws CollectorException */
    public static function approveDeposit(CollectorDeposit $deposit, float $received, User $reviewer, string $note = ''): CollectorDeposit
    {
        self::guardSelfReview($deposit, $reviewer);
        $received = round($received, 2);
        if ($received < 0) throw new CollectorException('Jumlah diterima tidak valid.');

        return DB::transaction(function () use ($deposit, $received, $reviewer, $note) {
            $d = CollectorDeposit::whereKey($deposit->id)->lockForUpdate()->first();
            if (!$d || $d->status !== 'pending') throw new CollectorException('Setoran ini sudah diproses.');
            $d->update([
                'status'          => 'approved',
                'received_amount' => $received,
                'variance'        => round($received - (float) $d->expected_amount, 2),
                'review_note'     => ($n = trim(mb_substr($note, 0, 255))) !== '' ? $n : null,
                'reviewed_by'     => $reviewer->id,
                'reviewed_at'     => now(),
            ]);
            self::notifyCollector($d, 'Setoran diterima', 'Setoran ' . $d->number . ' diterima ' . self::rp($received)
                . ((float) $d->variance != 0.0 ? ' (selisih ' . self::rp($d->variance) . ').' : '.'));
            return $d;
        });
    }

    /** Tolak: kunjungan dilepas lagi (kembali "belum disetor") agar bisa diajukan ulang. @throws CollectorException */
    public static function rejectDeposit(CollectorDeposit $deposit, User $reviewer, string $note): CollectorDeposit
    {
        self::guardSelfReview($deposit, $reviewer);
        $note = trim(mb_substr($note, 0, 255));
        if ($note === '') throw new CollectorException('Alasan penolakan wajib diisi.');

        return DB::transaction(function () use ($deposit, $reviewer, $note) {
            $d = CollectorDeposit::whereKey($deposit->id)->lockForUpdate()->first();
            if (!$d || $d->status !== 'pending') throw new CollectorException('Setoran ini sudah diproses.');
            CollectorVisit::where('deposit_id', $d->id)->update(['deposit_id' => null]);
            $d->update(['status' => 'rejected', 'review_note' => $note, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);
            self::notifyCollector($d, 'Setoran ditolak', 'Setoran ' . $d->number . ' ditolak: ' . $note . '. Ajukan ulang setoran.');
            return $d;
        });
    }

    // ── Rekap ────────────────────────────────────────────────────────────────
    /**
     * Rekap per kolektor untuk rentang tanggal (kunjungan & setoran) + posisi saat ini (tunggakan, tunai dipegang).
     * @return array<int, array<string, mixed>>
     */
    public static function recap(Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        $visits = CollectorVisit::query()->whereBetween('visited_at', [$from, $to])
            ->selectRaw("user_id, COUNT(*) as visits,
                SUM(CASE WHEN outcome = 'paid' THEN 1 ELSE 0 END) as paid_count,
                COALESCE(SUM(CASE WHEN outcome = 'paid' THEN amount ELSE 0 END), 0) as paid_sum,
                SUM(CASE WHEN outcome = 'not_met' THEN 1 ELSE 0 END) as not_met,
                SUM(CASE WHEN outcome = 'promise' THEN 1 ELSE 0 END) as promise,
                SUM(CASE WHEN outcome = 'refused' THEN 1 ELSE 0 END) as refused")
            ->groupBy('user_id')->toBase()->get()->keyBy('user_id');

        $deposits = CollectorDeposit::query()->whereBetween('deposit_date', [$from->toDateString(), $to->toDateString()])
            ->where('status', 'approved')
            ->selectRaw('user_id, COUNT(*) as n, COALESCE(SUM(received_amount), 0) as received, COALESCE(SUM(variance), 0) as variance')
            ->groupBy('user_id')->toBase()->get()->keyBy('user_id');

        $pending = CollectorDeposit::query()->where('status', 'pending')
            ->selectRaw('user_id, COUNT(*) as n, COALESCE(SUM(expected_amount), 0) as amount')
            ->groupBy('user_id')->toBase()->get()->keyBy('user_id');

        $ids = collect()
            ->merge(CollectorAssignment::query()->distinct()->pluck('user_id'))
            ->merge($visits->keys())->merge($deposits->keys())->merge($pending->keys())
            ->map(fn ($v) => (int) $v)->unique()->values();
        $users = User::whereIn('id', $ids)->get(['id', 'name'])->keyBy('id');

        $rows = [];
        foreach ($ids as $uid) {
            $v = $visits->get($uid);
            $d = $deposits->get($uid);
            $p = $pending->get($uid);
            [$outN, $outS] = self::outstanding($uid);
            [$heldN, $heldS] = self::heldCash($uid);
            $rows[] = [
                'user_id'          => $uid,
                'name'             => $users->get($uid)?->name ?? ('User #' . $uid),
                'customers'        => self::customers($uid)->count(),
                'outstanding_n'    => $outN,
                'outstanding_sum'  => $outS,
                'visits'           => (int) ($v->visits ?? 0),
                'paid_count'       => (int) ($v->paid_count ?? 0),
                'paid_sum'         => (float) ($v->paid_sum ?? 0),
                'not_met'          => (int) ($v->not_met ?? 0),
                'promise'          => (int) ($v->promise ?? 0),
                'refused'          => (int) ($v->refused ?? 0),
                'held_n'           => $heldN,
                'held_sum'         => $heldS,
                'pending_sum'      => (float) ($p->amount ?? 0),
                'deposited_sum'    => (float) ($d->received ?? 0),
                'variance_sum'     => (float) ($d->variance ?? 0),
            ];
        }
        usort($rows, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        return $rows;
    }

    // ── Pengguna ─────────────────────────────────────────────────────────────
    /** Staf yang bisa jadi kolektor: punya izin collector.tasks (lewat role/langsung) atau sudah ditugaskan. */
    public static function collectorUsers(): Collection
    {
        try {
            $assigned = self::ready() ? CollectorAssignment::query()->distinct()->pluck('user_id')->all() : [];
            return User::query()
                ->where(function ($w) use ($assigned) {
                    $w->whereHas('roles.permissions', fn ($p) => $p->where('name', 'collector.tasks'))
                      ->orWhereHas('permissions', fn ($p) => $p->where('name', 'collector.tasks'))
                      ->orWhereIn('id', $assigned ?: [0]);
                })
                ->orderBy('name')->get(['id', 'name', 'email']);
        } catch (\Throwable) {
            return collect();
        }
    }

    // ── Notifikasi staf ──────────────────────────────────────────────────────
    private static function notifyReviewers(CollectorDeposit $d, User $collector): void
    {
        try {
            $ids = User::query()->where(function ($w) {
                $w->whereHas('roles', fn ($r) => $r->where('name', 'Administrator'))
                  ->orWhereHas('roles.permissions', fn ($p) => $p->where('name', 'collector.index.edit'));
            })->pluck('id');
            $url = \Illuminate\Support\Facades\Route::has('collector.deposits') ? route('collector.deposits', ['status' => 'pending']) : null;
            foreach ($ids as $uid) {
                if ((int) $uid === (int) $collector->id) continue;
                StaffNotification::create([
                    'user_id' => $uid, 'type' => 'collector_deposit', 'title' => 'Setoran Kolektor Baru',
                    'body'    => $collector->name . ' menyetor ' . self::rp($d->declared_amount) . ' (' . $d->collections_count
                        . ' tagihan, tertagih ' . self::rp($d->expected_amount) . ').',
                    'url'     => $url,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('[Collector] notifikasi setoran gagal: ' . $e->getMessage());
        }
    }

    private static function notifyCollector(CollectorDeposit $d, string $title, string $body): void
    {
        try {
            StaffNotification::create([
                'user_id' => $d->user_id, 'type' => 'collector_deposit', 'title' => $title, 'body' => $body,
                'url'     => \Illuminate\Support\Facades\Route::has('collector.tasks.deposits') ? route('collector.tasks.deposits') : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[Collector] notifikasi kolektor gagal: ' . $e->getMessage());
        }
    }
}
