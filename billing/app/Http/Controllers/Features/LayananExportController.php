<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerBoost;
use App\Models\HotspotVoucher;
use App\Models\HotspotVoucherSale;
use App\Models\Invoice;
use App\Models\PackageChangeRequest;
use App\Models\PromoRedemption;
use App\Models\SubscriptionHold;
use App\Support\Features\Boost;
use App\Support\Features\Fup\Fup;
use App\Support\Features\Fup\Models\CustomerFupState;
use App\Support\Features\Fup\Models\CustomerFupTopup;
use App\Support\Features\Fup\Models\FupRule;
use App\Support\Features\Fup\Models\FupUsage;
use App\Support\Features\Loyalty\Loyalty;
use App\Support\Features\Loyalty\LoyaltyRedemption;
use App\Support\Features\Loyalty\LoyaltyReward;
use App\Support\Features\Promo;
use App\Support\Features\Upgrade\PackageChange;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Ekspor Excel modul Layanan Pelanggan (FUP, Poin Loyalitas, Speed Boost, Voucher Hotspot, Kode Promo,
 * Ubah Paket & Cuti). Filter = filter halaman masing-masing (query string halaman diteruskan tombol ekspor).
 * Izin: nama route *.export / *.export-x → menu.access memetakan ke permission lihat halaman induk;
 * GuardNominalExport menolak user yang nominalnya disensor. Data = perusahaan aktif (koneksi default),
 * kecuali Promo yang memang global (tabel promo_* di koneksi 'mysql', kolom conn per perusahaan) — sama seperti halamannya.
 */
class LayananExportController extends Controller
{
    /** Batas baris per file ekspor. */
    public const MAX_ROWS = 50000;
    private const CHUNK = 1000;

    private function prepare(): void
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);
    }

    /**
     * Iterasi query per halaman (forPage) tanpa memuat semuanya sekaligus; berhenti di MAX_ROWS.
     * $map menerima Collection satu halaman dan mengembalikan array baris. Return true bila terpotong.
     */
    private function gather($query, callable $map, array &$rows): bool
    {
        for ($page = 1; ; $page++) {
            $items = (clone $query)->forPage($page, self::CHUNK)->get();
            if ($items->isEmpty()) return false;
            foreach ($map($items) as $row) {
                if (count($rows) >= self::MAX_ROWS) return true;
                $rows[] = $row;
            }
            if ($items->count() < self::CHUNK) return false;
        }
    }

    private function download(string $title, array $headings, array $rows, bool $truncated, string $name)
    {
        if ($truncated) {
            $rows[] = array_merge(['… dibatasi ' . number_format(self::MAX_ROWS, 0, ',', '.') . ' baris — persempit filter untuk data selengkapnya.'], array_fill(0, max(0, count($headings) - 1), ''));
        }
        return Excel::download(new RowsExport($title, $headings, $rows), $name . '-' . now()->format('Ymd-His') . '.xlsx');
    }

    private static function gb(int|float|null $bytes): float
    {
        return round(((float) $bytes) / Fup::GB, 2);
    }

    private function dateParam(Request $request, string $key): ?string
    {
        $v = trim((string) $request->query($key, ''));
        if ($v === '') return null;
        try {
            return Carbon::parse($v)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    // ── FUP ─────────────────────────────────────────────────────────────────

    /** Pemakaian kuota per pelanggan per periode (filter halaman: search, filter; + opsional periode=YYYY-MM). */
    public function fupUsages(Request $request)
    {
        if (!Fup::ready()) return back()->with('error', 'Tabel FUP belum ada. Jalankan php artisan migrate.');
        $this->prepare();

        $q = FupUsage::query()->with(['customer:id,name,customer_id,package_id,status,service_status', 'customer.package:id,name']);
        $periode = (string) $request->query('periode', '');
        if (preg_match('/^(\d{4})-(\d{2})$/', $periode, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            $start = Carbon::create((int) $m[1], (int) $m[2], 1)->startOfMonth();
            $q->whereBetween('period_start', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]);
        } else {
            $periode = '';
            $q->where('period_end', '>', now()->toDateString());
        }
        if ($s = trim((string) $request->query('search'))) {
            $q->whereHas('customer', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$s}%")->orWhere('customer_id', 'like', "%{$s}%")));
        }
        if ((string) $request->query('filter') === 'throttled') {
            $ids = CustomerFupState::where('applied', 'throttle')->pluck('customer_id')->all();
            $q->whereIn('customer_id', $ids ?: [0]);
        }
        $q->orderByDesc('counted_bytes')->orderBy('id');

        $rules = FupRule::all()->keyBy('package_id');
        $rows = [];
        $truncated = $this->gather($q, function ($items) use ($rules) {
            $ids = $items->pluck('customer_id')->unique()->values()->all();
            $states = CustomerFupState::whereIn('customer_id', $ids)->get()->keyBy('customer_id');
            $extra = [];
            foreach (CustomerFupTopup::whereIn('customer_id', $ids)
                ->select('customer_id', 'period_start', DB::raw('SUM(gb) as gb'))
                ->groupBy('customer_id', 'period_start')->get() as $t) {
                $extra[$t->customer_id . '|' . Carbon::parse($t->getRawOriginal('period_start'))->toDateString()] = (float) $t->gb;
            }
            $out = [];
            foreach ($items as $u) {
                $c = $u->customer;
                $rule = $c ? $rules->get($c->package_id) : null;
                $quota = ($rule && $rule->is_active && $rule->hasQuota()) ? (float) $rule->quota_gb : null;
                $add = $extra[$u->customer_id . '|' . $u->period_start?->toDateString()] ?? 0.0;
                $limit = $quota !== null ? $quota + $add : null;
                $used = self::gb($u->counted_bytes);
                $st = $states->get($u->customer_id);
                $out[] = [
                    $c?->customer_id ?? ('#' . $u->customer_id), $c?->name, $c?->package?->name,
                    $u->period_start?->toDateString(), $u->period_end?->copy()->subDay()->toDateString(),
                    $quota, round($add, 2), $limit, $used, self::gb($u->night_bytes),
                    $limit ? round($used / $limit * 100, 1) : null,
                    match ($st?->applied) { 'throttle' => 'Throttle', 'night' => 'Malam', default => 'Paket' },
                    $u->warned_at, $u->throttled_at, $st?->error,
                ];
            }
            return $out;
        }, $rows);

        return $this->download('Pemakaian FUP', [
            'ID Pelanggan', 'Nama', 'Paket', 'Periode Mulai', 'Periode Selesai', 'Kuota Paket (GB)', 'Tambahan Kuota (GB)',
            'Batas Total (GB)', 'Terhitung (GB)', 'Malam Tidak Dihitung (GB)', 'Pemakaian (%)', 'Kecepatan Saat Ini',
            'Peringatan Terkirim', 'Notifikasi Habis Terkirim', 'Catatan Error',
        ], $rows, $truncated, 'pemakaian-fup' . ($periode !== '' ? '-' . $periode : ''));
    }

    /** Riwayat tambahan kuota (pembelian portal/aplikasi + pemberian admin). Filter: from, to, search. */
    public function fupTopups(Request $request)
    {
        if (!Fup::ready()) return back()->with('error', 'Tabel FUP belum ada. Jalankan php artisan migrate.');
        $this->prepare();

        $q = CustomerFupTopup::query()->with(['customer:id,name,customer_id', 'creator:id,name']);
        if ($from = $this->dateParam($request, 'from')) $q->whereDate('created_at', '>=', $from);
        if ($to = $this->dateParam($request, 'to')) $q->whereDate('created_at', '<=', $to);
        if ($s = trim((string) $request->query('search'))) {
            $q->whereHas('customer', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$s}%")->orWhere('customer_id', 'like', "%{$s}%")));
        }
        $q->orderByDesc('id');

        $rows = [];
        $truncated = $this->gather($q, fn ($items) => $items->map(fn (CustomerFupTopup $t) => [
            $t->created_at, $t->customer?->customer_id ?? ('#' . $t->customer_id), $t->customer?->name,
            $t->name, (float) $t->gb, $t->period_start?->toDateString(), $t->expires_at,
            (float) $t->price, $t->sourceLabel(), $t->creator?->name, $t->note,
        ])->all(), $rows);

        return $this->download('Riwayat Tambahan Kuota', [
            'Waktu', 'ID Pelanggan', 'Nama', 'Produk', 'Kuota (GB)', 'Periode Tagihan', 'Berlaku s/d',
            'Harga', 'Sumber', 'Oleh', 'Catatan',
        ], $rows, $truncated, 'riwayat-tambahan-kuota');
    }

    // ── Poin Loyalitas ──────────────────────────────────────────────────────

    /** Ledger poin (filter halaman: source, search). */
    public function loyaltyLedger(Request $request)
    {
        if (!Loyalty::ready()) return back()->with('error', 'Tabel Poin Loyalitas belum ada. Jalankan php artisan migrate.');
        $this->prepare();

        $source = (string) $request->query('source', '');
        $search = trim((string) $request->query('search', ''));
        $q = DB::table('customer_points as p')
            ->leftJoin('customers as c', 'c.id', '=', 'p.customer_id')
            ->select('p.id', 'p.customer_id', 'p.points', 'p.source', 'p.notes', 'p.ref', 'p.created_at', 'p.expires_at', 'p.remaining',
                'c.name as customer_name', 'c.customer_id as customer_code')
            ->when($source !== '', fn ($w) => $w->where('p.source', $source))
            ->when($search !== '', fn ($w) => $w->where(fn ($x) => $x->where('c.name', 'like', "%{$search}%")
                ->orWhere('c.customer_id', 'like', "%{$search}%")->orWhere('c.whatsapp', 'like', "%{$search}%")))
            ->orderByDesc('p.id');

        $rows = [];
        $truncated = $this->gather($q, fn ($items) => $items->map(fn ($p) => [
            $p->created_at, $p->customer_code ?? ('#' . $p->customer_id), $p->customer_name,
            Loyalty::sourceLabel($p->source), (int) $p->points, $p->remaining !== null ? (int) $p->remaining : null,
            $p->expires_at, $p->ref, $p->notes,
        ])->all(), $rows);

        return $this->download('Ledger Poin', [
            'Waktu', 'ID Pelanggan', 'Nama', 'Sumber', 'Poin', 'Sisa Poin Baris', 'Hangus Pada', 'Ref', 'Catatan',
        ], $rows, $truncated, 'ledger-poin');
    }

    /** Saldo poin per pelanggan (saldo ≠ 0) + poin yang akan hangus ≤ 30 hari. Filter: search. */
    public function loyaltyBalances(Request $request)
    {
        if (!Loyalty::ready()) return back()->with('error', 'Tabel Poin Loyalitas belum ada. Jalankan php artisan migrate.');
        $this->prepare();

        $search = trim((string) $request->query('search', ''));
        $q = DB::table('customers as c')
            ->leftJoin('packages as k', 'k.id', '=', 'c.package_id')
            ->select('c.id', 'c.customer_id', 'c.name', 'c.status', 'c.total_points', 'k.name as package_name')
            ->where('c.total_points', '!=', 0)
            ->when($search !== '', fn ($w) => $w->where(fn ($x) => $x->where('c.name', 'like', "%{$search}%")
                ->orWhere('c.customer_id', 'like', "%{$search}%")->orWhere('c.whatsapp', 'like', "%{$search}%")))
            ->orderByDesc('c.total_points')->orderBy('c.id');

        $rows = [];
        $truncated = $this->gather($q, function ($items) {
            $ids = $items->pluck('id')->all();
            $exp = DB::table('customer_points')->whereIn('customer_id', $ids)
                ->where('remaining', '>', 0)->whereNotNull('expires_at')->where('expires_at', '>', now())
                ->selectRaw('customer_id, SUM(CASE WHEN expires_at <= ? THEN remaining ELSE 0 END) as soon, MIN(expires_at) as next_at',
                    [now()->addDays(30)->toDateTimeString()])
                ->groupBy('customer_id')->get()->keyBy('customer_id');
            return $items->map(fn ($c) => [
                $c->customer_id, $c->name, $c->package_name, $c->status, (int) $c->total_points,
                (int) ($exp[$c->id]->soon ?? 0), $exp[$c->id]->next_at ?? null,
            ])->all();
        }, $rows);

        return $this->download('Saldo Poin', [
            'ID Pelanggan', 'Nama', 'Paket', 'Status', 'Saldo Poin', 'Hangus ≤ 30 Hari', 'Hangus Terdekat',
        ], $rows, $truncated, 'saldo-poin');
    }

    /** Riwayat penukaran hadiah. Filter: from, to, status. */
    public function loyaltyRedemptions(Request $request)
    {
        if (!Loyalty::ready()) return back()->with('error', 'Tabel Poin Loyalitas belum ada. Jalankan php artisan migrate.');
        $this->prepare();

        $q = LoyaltyRedemption::query()->with(['customer:id,name,customer_id', 'creator:id,name']);
        if ($from = $this->dateParam($request, 'from')) $q->whereDate('created_at', '>=', $from);
        if ($to = $this->dateParam($request, 'to')) $q->whereDate('created_at', '<=', $to);
        if (array_key_exists($st = (string) $request->query('status', ''), LoyaltyRedemption::STATUSES)) $q->where('status', $st);
        $q->orderByDesc('id');

        $rows = [];
        $truncated = $this->gather($q, fn ($items) => $items->map(fn (LoyaltyRedemption $x) => [
            $x->created_at, $x->customer?->customer_id ?? ('#' . $x->customer_id), $x->customer?->name,
            $x->reward_name, LoyaltyReward::TYPES[$x->type] ?? $x->type, (int) $x->points, (int) $x->value,
            ucfirst((string) $x->source), $x->creator?->name, $x->statusLabel(), $x->result_ref, $x->error,
        ])->all(), $rows);

        return $this->download('Penukaran Poin', [
            'Waktu', 'ID Pelanggan', 'Nama', 'Hadiah', 'Tipe', 'Poin', 'Nilai (Rp)', 'Sumber', 'Oleh', 'Status', 'Referensi', 'Error',
        ], $rows, $truncated, 'penukaran-poin');
    }

    // ── Speed Boost ─────────────────────────────────────────────────────────

    /** Riwayat boost (filter halaman: status [bawaan active], search). */
    public function boosts(Request $request)
    {
        if (!Boost::ready()) return back()->with('error', 'Tabel Speed Boost belum ada. Jalankan php artisan migrate.');
        $this->prepare();

        $status = (string) $request->query('status', 'active');
        $q = CustomerBoost::query()->with(['customer:id,name,customer_id', 'boost:id,name,rate_limit_up,rate_limit_down,mikrotik_profile', 'creator:id,name']);
        if (array_key_exists($status, CustomerBoost::STATUSES)) $q->where('status', $status);
        if ($s = trim((string) $request->query('search'))) {
            $q->whereIn('customer_id', Customer::where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                ->orWhere('customer_id', 'like', "%{$s}%")->orWhere('whatsapp', 'like', "%{$s}%"))->pluck('id'));
        }
        $q->orderByDesc('id');

        $rows = [];
        $truncated = $this->gather($q, fn ($items) => $items->map(fn (CustomerBoost $cb) => [
            $cb->id, $cb->created_at, $cb->customer?->customer_id ?? ('#' . $cb->customer_id), $cb->customer?->name,
            $cb->boost?->name, $cb->boost ? ($cb->boost->rateLimit() ?: $cb->boost->mikrotik_profile) : null,
            $cb->starts_at, $cb->ends_at, (float) $cb->price, CustomerBoost::SOURCES[$cb->source] ?? $cb->source,
            $cb->creator?->name, $cb->statusLabel(), $cb->reverted_at, $cb->error,
        ])->all(), $rows);

        return $this->download('Riwayat Speed Boost', [
            'No.', 'Dibuat', 'ID Pelanggan', 'Nama', 'Produk', 'Kecepatan', 'Mulai', 'Berakhir', 'Harga', 'Sumber', 'Oleh',
            'Status', 'Dikembalikan Pada', 'Error',
        ], $rows, $truncated, 'speed-boost');
    }

    // ── Voucher Hotspot ─────────────────────────────────────────────────────

    /** Daftar kode voucher + status (filter halaman Kode Voucher: q, status, profile_id, reseller_id). */
    public function voucherCodes(Request $request)
    {
        $this->prepare();
        $q = HotspotVoucher::query()->with(['profile:id,name', 'batch:id,code', 'reseller:id,name'])
            ->when($request->filled('q'), fn ($w) => $w->where('username', 'like', '%' . trim((string) $request->query('q')) . '%'))
            ->when($request->filled('status'), fn ($w) => $w->where('status', $request->query('status')))
            ->when($request->filled('profile_id'), fn ($w) => $w->where('profile_id', $request->integer('profile_id')))
            ->when($request->filled('reseller_id'), fn ($w) => $w->where('reseller_id', $request->integer('reseller_id')))
            ->orderByDesc('id');

        $rows = [];
        $truncated = $this->gather($q, fn ($items) => $items->map(fn (HotspotVoucher $v) => [
            $v->username, $v->password, $v->profile?->name, $v->batch?->code, $v->reseller?->name,
            $v->statusLabel()[0], (bool) $v->pushed, (float) $v->price, (float) $v->mitra_price,
            $v->sold_at, $v->first_used_at, $v->expires_at, round(((int) $v->uptime_seconds) / 3600, 2),
            round(((int) $v->bytes_used) / 1048576, 2), $v->last_mac,
        ])->all(), $rows);

        return $this->download('Kode Voucher', [
            'Username', 'Password', 'Profil', 'Batch', 'Mitra', 'Status', 'Di Router', 'Harga', 'Harga Mitra',
            'Terjual', 'Login Pertama', 'Berlaku s/d', 'Uptime (jam)', 'Pemakaian (MB)', 'MAC Terakhir',
        ], $rows, $truncated, 'kode-voucher');
    }

    /** Penjualan voucher (filter halaman Penjualan: channel, payment_status, reseller_id, from, to). */
    public function voucherSales(Request $request)
    {
        $this->prepare();
        $q = HotspotVoucherSale::query()->with(['profile:id,name', 'reseller:id,name', 'seller:id,name'])
            ->when($request->filled('channel'), fn ($w) => $w->where('channel', $request->query('channel')))
            ->when($request->filled('payment_status'), fn ($w) => $w->where('payment_status', $request->query('payment_status')))
            ->when($request->filled('reseller_id'), fn ($w) => $w->where('reseller_id', $request->integer('reseller_id')))
            ->when($this->dateParam($request, 'from'), fn ($w, $d) => $w->whereDate('created_at', '>=', $d))
            ->when($this->dateParam($request, 'to'), fn ($w, $d) => $w->whereDate('created_at', '<=', $d))
            ->orderByDesc('id');

        $rows = [];
        $truncated = $this->gather($q, fn ($items) => $items->map(fn (HotspotVoucherSale $s) => [
            $s->sale_number, $s->created_at, HotspotVoucherSale::CHANNELS[$s->channel] ?? $s->channel, $s->profile?->name,
            $s->reseller?->name, $s->buyer_name, $s->buyer_phone, (int) $s->qty, (float) $s->unit_price, (float) $s->total,
            $s->isPaid() ? 'Lunas' : 'Belum lunas', $s->payment_method, $s->paid_at, $s->seller?->name, $s->notes,
        ])->all(), $rows);

        return $this->download('Penjualan Voucher', [
            'No.', 'Tanggal', 'Kanal', 'Profil', 'Mitra', 'Pembeli', 'HP Pembeli', 'Qty', 'Harga Satuan', 'Total',
            'Status Bayar', 'Metode', 'Dibayar Pada', 'Penjual', 'Catatan',
        ], $rows, $truncated, 'penjualan-voucher');
    }

    // ── Kode Promo ──────────────────────────────────────────────────────────

    /** Riwayat pemakaian promo (filter halaman Pemakaian: kind, coupon). */
    public function promoUsages(Request $request)
    {
        if (!Promo::ready()) return back()->with('error', 'Tabel promo belum ada. Jalankan php artisan migrate.');
        $this->prepare();

        $q = PromoRedemption::query()->with('coupon:id,code');
        if ($k = $request->query('kind')) $q->where('kind', $k);
        if ($c = $request->query('coupon')) $q->where('coupon_id', (int) $c);
        $q->orderByDesc('id');

        $kinds = ['coupon' => 'Kupon', 'referral_referee' => 'Diskon diajak', 'referral_reward' => 'Reward pengajak'];
        $methods = ['invoice' => 'Potong invoice', 'customer_discount' => 'Diskon pelanggan', 'credit' => 'Kredit tagihan', 'points' => 'Poin', 'wallet' => 'Saldo'];
        $statuses = ['applied' => 'Diterapkan', 'cancelled' => 'Dibatalkan'];

        $rows = [];
        $truncated = $this->gather($q, function ($items) use ($kinds, $methods, $statuses) {
            $cust = []; $inv = [];
            foreach ($items->groupBy(fn ($r) => $r->conn ?: 'mysql') as $conn => $group) {
                try {
                    foreach (Customer::on($conn)->whereIn('id', $group->pluck('customer_id')->filter()->unique()->all())->get(['id', 'customer_id', 'name']) as $c) {
                        $cust[$conn . ':' . $c->id] = $c;
                    }
                    foreach (Invoice::on($conn)->whereIn('id', $group->pluck('invoice_id')->filter()->unique()->all())->get(['id', 'invoice_number']) as $i) {
                        $inv[$conn . ':' . $i->id] = $i;
                    }
                } catch (\Throwable) {
                }
            }
            return $items->map(function (PromoRedemption $r) use ($cust, $inv, $kinds, $methods, $statuses) {
                $conn = $r->conn ?: 'mysql';
                $c = $cust[$conn . ':' . $r->customer_id] ?? null;
                return [
                    $r->created_at, $kinds[$r->kind] ?? $r->kind, $r->code,
                    $c?->customer_id ?? ($r->customer_id ? '#' . $r->customer_id : null), $c?->name,
                    $methods[$r->method] ?? $r->method, ($inv[$conn . ':' . $r->invoice_id] ?? null)?->invoice_number,
                    (float) $r->amount, $r->method === 'points' ? 'poin' : 'Rp', (int) $r->months,
                    $statuses[$r->status] ?? $r->status, $r->note,
                ];
            })->all();
        }, $rows);

        return $this->download('Pemakaian Promo', [
            'Tanggal', 'Jenis', 'Kode', 'ID Pelanggan', 'Nama', 'Penerapan', 'No. Invoice', 'Nilai', 'Satuan', 'Bulan', 'Status', 'Catatan',
        ], $rows, $truncated, 'pemakaian-promo');
    }

    // ── Ubah Paket & Cuti ───────────────────────────────────────────────────

    /** Pengajuan ubah paket (tab=paket) / cuti berlangganan (tab=cuti); filter halaman: status, owner, q. */
    public function packageChanges(Request $request)
    {
        if (!PackageChange::tablesReady()) return back()->with('error', 'Tabel fitur Ubah Paket belum dimigrasi.');
        $this->prepare();

        $tab    = $request->query('tab') === 'cuti' ? 'cuti' : 'paket';
        $status = (string) $request->query('status', 'pending');
        $owner  = (string) $request->query('owner', 'isp');
        $search = trim((string) $request->query('q', ''));
        $scope = function ($q) use ($owner, $search) {
            if ($owner === 'isp') $q->whereNull('reseller_id');
            elseif ($owner === 'mitra') $q->whereNotNull('reseller_id');
            if ($search !== '') {
                $q->whereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('customer_id', 'like', "%{$search}%"));
            }
        };
        $rows = [];

        if ($tab === 'paket') {
            $q = PackageChangeRequest::with(['customer:id,name,customer_id', 'fromPackage:id,name', 'toPackage:id,name', 'invoice:id,invoice_number', 'reseller:id,name', 'processor:id,name'])
                ->where($scope)
                ->when($status !== '' && $status !== 'all', fn ($q) => $q->where('status', $status))
                ->orderByDesc('created_at')->orderByDesc('id');
            $truncated = $this->gather($q, fn ($items) => $items->map(fn (PackageChangeRequest $r) => [
                $r->created_at, $r->customer?->customer_id ?? ('#' . $r->customer_id), $r->customer?->name, $r->reseller?->name,
                $r->fromPackage?->name, $r->toPackage?->name, $r->directionLabel(), (float) $r->old_price, (float) $r->new_price,
                $r->period_start?->toDateString(), $r->period_end?->toDateString(), (int) $r->remaining_days, (float) $r->prorata_amount,
                $r->invoice?->invoice_number, $r->statusLabel(), $r->source, $r->customer_note, $r->admin_note,
                $r->processor?->name, $r->processed_at,
            ])->all(), $rows);

            return $this->download('Ubah Paket', [
                'Diajukan', 'ID Pelanggan', 'Nama', 'Mitra', 'Dari Paket', 'Ke Paket', 'Jenis', 'Harga Lama', 'Harga Baru',
                'Periode Mulai', 'Periode Selesai', 'Sisa Hari', 'Prorata', 'No. Invoice Selisih', 'Status', 'Sumber',
                'Catatan Pelanggan', 'Catatan Admin', 'Diproses Oleh', 'Diproses Pada',
            ], $rows, $truncated, 'ubah-paket');
        }

        $q = SubscriptionHold::with(['customer:id,name,customer_id', 'reseller:id,name', 'processor:id,name'])
            ->where($scope)
            ->when($status !== '' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc('created_at')->orderByDesc('id');
        $truncated = $this->gather($q, fn ($items) => $items->map(fn (SubscriptionHold $h) => [
            $h->created_at, $h->customer?->customer_id ?? ('#' . $h->customer_id), $h->customer?->name, $h->reseller?->name,
            (int) $h->months, $h->start_date?->toDateString(), $h->end_date?->toDateString(), $h->statusLabel(), $h->source,
            $h->reason, $h->admin_note, $h->processor?->name, $h->processed_at, $h->started_at, $h->resumed_at,
        ])->all(), $rows);

        return $this->download('Cuti Berlangganan', [
            'Diajukan', 'ID Pelanggan', 'Nama', 'Mitra', 'Lama (bulan)', 'Mulai Cuti', 'Aktif Kembali', 'Status', 'Sumber',
            'Alasan', 'Catatan Admin', 'Diproses Oleh', 'Diproses Pada', 'Cuti Dimulai', 'Layanan Dilanjutkan',
        ], $rows, $truncated, 'cuti-berlangganan');
    }
}
