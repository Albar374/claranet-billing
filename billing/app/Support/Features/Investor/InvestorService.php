<?php

namespace App\Support\Features\Investor;

use App\Models\Customer;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\NetworkRouter;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\Pop;
use App\Models\Regional;
use App\Models\StaffNotification;
use App\Models\User;
use App\Models\Zone;
use App\Services\CompanyContext;
use App\Services\WhatsappService;
use App\Support\Features\Contract;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * BAGI HASIL INVESTOR — investor membiayai area jaringan dan menerima persentase pendapatan pelanggan di area tsb.
 *
 * Cakupan kontrak (investor_contract_scopes): ODP, ODC (→ semua ODP-nya), POP (→ router → OLT → ODC → ODP, plus
 * pelanggan yang langsung tercatat di OLT tsb), Area/zona (customers.zone_id), Regional (customers.regional_id).
 * Pelanggan dihitung berdasar lokasinya SAAT laporan dibuat.
 *
 * Dasar perhitungan per kontrak:
 *  - paid   : pembayaran (payments) yang diterima di bulan periode (COALESCE(paid_at, created_at)) atas invoice
 *             pelanggan dalam cakupan. Pembayaran yang dibatalkan (InvoiceService::cancelPayment) sudah terhapus.
 *  - billed : invoice dengan period_start di bulan periode, status ≠ cancelled, total > 0.
 *  exclude_tax: PPN dikeluarkan dari dasar (invoice.tax_amount, atau PPN inklusif dari invoice.tax_percent —
 *  diisi hanya untuk pelanggan tax_enabled).
 *  bagi hasil = dasar × share_percent; bersih = max(0, bagi hasil − monthly_cost); bila stop_at_payback, bersih
 *  dibatasi sisa modal (modal − total laporan disetujui/dibayar) dan kontrak menjadi "completed" saat total
 *  dibayar ≥ modal.
 *
 * Laporan unik per (kontrak, periode) — investor:statement idempoten. Draft boleh dihitung ulang; approved/paid
 * terkunci. Saklar: setting investor_enabled (default '0').
 */
final class InvestorService
{
    public const SCOPE_TYPES = [
        'odp'      => 'ODP',
        'odc'      => 'ODC',
        'pop'      => 'POP',
        'zone'     => 'Area',
        'regional' => 'Regional',
    ];

    public const DISK = 'local';

    public const DEFAULT_WA_MESSAGE = "Halo {nama_investor},\n\nBerikut ringkasan bagi hasil *{kontrak}* periode *{periode}*:\n"
        . "• Dasar pendapatan: {dasar}\n• Bagi hasil ({persen}%): {bagi_hasil}\n• Potongan biaya: {potongan}\n"
        . "• *Diterima: {bersih}*\n• Status: {status}\n• Progres balik modal: {progres}\n\n{link}\n\nTerima kasih — {nama_isp}";

    /** @var array<string, bool> */
    private static array $ready = [];

    // ── Saklar & kesiapan ────────────────────────────────────────────────────
    public static function enabled(): bool
    {
        try {
            return (string) setting('investor_enabled', '0') === '1' && self::ready();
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
            $ok = $s->hasTable('investors') && $s->hasTable('investor_contracts') && $s->hasTable('investor_contract_scopes')
                && $s->hasTable('investor_statements') && $s->hasTable('investor_statement_lines');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    public static function notifyStaff(): bool
    {
        return (string) setting('investor_notify_staff', '1') === '1';
    }

    public static function rp(float|int|string|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }

    // ── Periode ──────────────────────────────────────────────────────────────
    /** Validasi "YYYY-MM". */
    public static function normalizePeriod(?string $period): string
    {
        $period = trim((string) $period);
        if (!preg_match('/^(\d{4})-(\d{2})$/', $period, $m) || (int) $m[2] < 1 || (int) $m[2] > 12 || (int) $m[1] < 2000) {
            throw new InvestorException('Periode tidak valid (format YYYY-MM).');
        }
        return $period;
    }

    public static function previousPeriod(?Carbon $now = null): string
    {
        return ($now ?? now())->copy()->startOfMonth()->subMonthNoOverflow()->format('Y-m');
    }

    /** @return array{0: Carbon, 1: Carbon} awal & akhir bulan periode. */
    public static function periodRange(string $period): array
    {
        $start = Carbon::createFromFormat('Y-m-d', self::normalizePeriod($period) . '-01')->startOfDay();
        return [$start, $start->copy()->endOfMonth()];
    }

    public static function periodLabel(string $period): string
    {
        try {
            return Carbon::createFromFormat('Y-m-d', $period . '-01')->locale('id')->isoFormat('MMMM YYYY');
        } catch (\Throwable) {
            return $period;
        }
    }

    // ── Cakupan area ─────────────────────────────────────────────────────────
    /** Model per jenis cakupan. */
    private static function scopeModels(): array
    {
        return ['odp' => Odp::class, 'odc' => Odc::class, 'pop' => Pop::class, 'zone' => Zone::class, 'regional' => Regional::class];
    }

    /** Pilihan form: [type => [id => name]] (jenis yang tabelnya belum ada dilewati). */
    public static function scopeOptions(): array
    {
        $out = [];
        foreach (self::scopeModels() as $type => $cls) {
            try {
                $out[$type] = $cls::query()->orderBy('name')->pluck('name', 'id')->all();
            } catch (\Throwable) {
                $out[$type] = [];
            }
        }
        return $out;
    }

    /**
     * Input form ['odp' => [1,2], 'zone' => [3]] → baris valid [scope_type, scope_id, scope_name].
     * @return array<int, array{scope_type:string, scope_id:int, scope_name:string}>
     */
    public static function resolveScopes(array $input): array
    {
        $out = [];
        foreach (self::scopeModels() as $type => $cls) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($input[$type] ?? [])))));
            if (!$ids) continue;
            try {
                foreach ($cls::query()->whereIn('id', $ids)->get(['id', 'name']) as $row) {
                    $out[] = ['scope_type' => $type, 'scope_id' => (int) $row->id, 'scope_name' => mb_substr((string) $row->name, 0, 150)];
                }
            } catch (\Throwable) {
                // tabel jenis ini tidak tersedia
            }
        }
        return $out;
    }

    public static function syncScopes(InvestorContract $k, array $rows): void
    {
        InvestorContractScope::where('contract_id', $k->id)->delete();
        foreach ($rows as $r) {
            InvestorContractScope::create(['contract_id' => $k->id] + $r);
        }
        $k->unsetRelation('areas');
    }

    /**
     * Pecah cakupan ke set id yang dicocokkan ke kolom pelanggan.
     * @return array{zone:int[], regional:int[], odp:int[], olt:int[]}
     */
    public static function expandScopes(iterable $scopes): array
    {
        $zone = $regional = $odp = $odc = $pop = [];
        foreach ($scopes as $s) {
            $id = (int) ($s->scope_id ?? $s['scope_id'] ?? 0);
            $type = (string) ($s->scope_type ?? $s['scope_type'] ?? '');
            if ($id <= 0) continue;
            match ($type) {
                'zone' => $zone[] = $id, 'regional' => $regional[] = $id, 'odp' => $odp[] = $id,
                'odc' => $odc[] = $id, 'pop' => $pop[] = $id, default => null,
            };
        }
        $olt = [];
        if ($pop) {
            $routerIds = NetworkRouter::query()->whereIn('pop_id', $pop)->pluck('id')->all();
            if ($routerIds) $olt = OltDevice::query()->whereIn('router_id', $routerIds)->pluck('id')->map(fn ($v) => (int) $v)->all();
            if ($olt) $odc = array_merge($odc, Odc::query()->whereIn('olt_device_id', $olt)->pluck('id')->map(fn ($v) => (int) $v)->all());
        }
        $odc = array_values(array_unique($odc));
        if ($odc) $odp = array_merge($odp, Odp::query()->whereIn('odc_id', $odc)->pluck('id')->map(fn ($v) => (int) $v)->all());

        return [
            'zone'     => array_values(array_unique($zone)),
            'regional' => array_values(array_unique($regional)),
            'odp'      => array_values(array_unique($odp)),
            'olt'      => array_values(array_unique($olt)),
        ];
    }

    /**
     * Pelanggan dalam cakupan kontrak: [customer_id => ['name' => .., 'area' => ..]] (area = ODP, lalu zona).
     * @return array<int, array{name:string, area:string}>
     */
    public static function customerMap(InvestorContract $k): array
    {
        $k->loadMissing('areas');
        $x = self::expandScopes($k->areas);
        $hasRegional = Schema::hasColumn('customers', 'regional_id');
        if (!$x['zone'] && !$x['odp'] && !$x['olt'] && (!$x['regional'] || !$hasRegional)) return [];

        $rows = DB::table('customers as c')
            ->leftJoin('odps as o', 'o.id', '=', 'c.odp_id')
            ->leftJoin('zones as z', 'z.id', '=', 'c.zone_id')
            ->where(function ($w) use ($x, $hasRegional) {
                if ($x['zone']) $w->orWhereIn('c.zone_id', $x['zone']);
                if ($x['odp']) $w->orWhereIn('c.odp_id', $x['odp']);
                if ($x['olt']) $w->orWhereIn('c.olt_device_id', $x['olt']);
                if ($x['regional'] && $hasRegional) $w->orWhereIn('c.regional_id', $x['regional']);
            })
            ->orderBy('c.name')
            ->get(['c.id', 'c.name', 'o.name as odp_name', 'z.name as zone_name']);

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->id] = [
                'name' => mb_substr((string) $r->name, 0, 150),
                'area' => mb_substr((string) ($r->odp_name ?: ($r->zone_name ?: '-')), 0, 150),
            ];
        }
        return $out;
    }

    // ── Perhitungan ──────────────────────────────────────────────────────────
    /** Porsi PPN dari $amount (bagian dari invoice dengan total/tax_amount/tax_percent tsb). */
    public static function taxPortion(float $amount, float $invoiceTotal, float $invoiceTax, float $taxPercent): float
    {
        if ($amount <= 0) return 0.0;
        if ($invoiceTax > 0 && $invoiceTotal > 0) {
            return round($amount * min(1.0, $invoiceTax / $invoiceTotal), 2);
        }
        if ($taxPercent > 0) {
            return round($amount - ($amount * 100 / (100 + $taxPercent)), 2);
        }
        return 0.0;
    }

    /**
     * Hitung rincian & total satu kontrak untuk satu periode (tanpa menyimpan).
     * @return array{lines: array<int, array>, totals: array<string, float|int>}
     */
    public static function compute(InvestorContract $k, string $period): array
    {
        [$start, $end] = self::periodRange($period);
        $customers = self::customerMap($k);
        $pct = (float) $k->share_percent;
        $lines = [];

        foreach (array_chunk(array_keys($customers), 500) as $ids) {
            if ($k->basis === 'billed') {
                $rows = DB::table('invoices as i')
                    ->whereIn('i.customer_id', $ids)
                    ->whereBetween('i.period_start', [$start->toDateString(), $end->toDateString()])
                    ->where('i.status', '!=', 'cancelled')
                    ->where('i.total_amount', '>', 0)
                    ->orderBy('i.period_start')->orderBy('i.id')
                    ->get(['i.id as invoice_id', 'i.invoice_number', 'i.customer_id', 'i.period_start as ref_date',
                        'i.total_amount as amount', 'i.total_amount', 'i.tax_amount', 'i.tax_percent']);
            } else {
                $rows = DB::table('payments as p')
                    ->join('invoices as i', 'i.id', '=', 'p.invoice_id')
                    ->whereIn('i.customer_id', $ids)
                    ->whereRaw('COALESCE(p.paid_at, p.created_at) BETWEEN ? AND ?', [$start->toDateTimeString(), $end->toDateTimeString()])
                    ->where('p.amount', '>', 0)
                    ->orderBy('p.id')
                    ->get(['p.id as payment_id', 'p.amount', DB::raw('COALESCE(p.paid_at, p.created_at) as ref_date'),
                        'i.id as invoice_id', 'i.invoice_number', 'i.customer_id', 'i.total_amount', 'i.tax_amount', 'i.tax_percent']);
            }

            foreach ($rows as $r) {
                $amount = round((float) $r->amount, 2);
                $tax = $k->exclude_tax ? self::taxPortion($amount, (float) $r->total_amount, (float) ($r->tax_amount ?? 0), (float) ($r->tax_percent ?? 0)) : 0.0;
                $base = round($amount - $tax, 2);
                $cid = (int) $r->customer_id;
                $lines[] = [
                    'customer_id'    => $cid,
                    'customer_name'  => $customers[$cid]['name'] ?? null,
                    'area_name'      => $customers[$cid]['area'] ?? null,
                    'invoice_id'     => (int) $r->invoice_id,
                    'invoice_number' => $r->invoice_number ? mb_substr((string) $r->invoice_number, 0, 60) : null,
                    'payment_id'     => isset($r->payment_id) ? (int) $r->payment_id : null,
                    'ref_date'       => $r->ref_date ? Carbon::parse($r->ref_date)->toDateString() : null,
                    'amount'         => $amount,
                    'tax_amount'     => $tax,
                    'base_amount'    => $base,
                    'share_amount'   => round($base * $pct / 100, 2),
                ];
            }
        }

        $gross = round(array_sum(array_column($lines, 'amount')), 2);
        $taxT = round(array_sum(array_column($lines, 'tax_amount')), 2);
        $base = round(array_sum(array_column($lines, 'base_amount')), 2);
        $share = round($base * $pct / 100, 2);
        $cost = round(max(0.0, (float) $k->monthly_cost), 2);

        return [
            'lines'  => $lines,
            'totals' => [
                'customers_count' => count(array_unique(array_column($lines, 'customer_id'))),
                'items_count'     => count($lines),
                'gross_amount'    => $gross,
                'tax_amount'      => $taxT,
                'base_amount'     => $base,
                'share_amount'    => $share,
                'cost_amount'     => $cost,
                'net_amount'      => round(max(0.0, $share - $cost), 2),
            ],
        ];
    }

    /** Kontrak aktif & tanggalnya mencakup periode. */
    public static function isEligible(InvestorContract $k, string $period): bool
    {
        if ($k->status !== 'active') return false;
        [$start, $end] = self::periodRange($period);
        if ($k->start_date && $k->start_date->gt($end)) return false;
        if ($k->end_date && $k->end_date->lt($start)) return false;
        return true;
    }

    public static function statementNumber(InvestorContract $k, string $period): string
    {
        return 'BH-' . str_replace('-', '', $period) . '-' . str_pad((string) $k->id, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Buat laporan kontrak untuk periode. Sudah ada → null (lewati), kecuali $regenerate dan masih draft
     * (dihitung ulang). Laporan approved/paid tidak bisa dihitung ulang.
     */
    public static function generate(InvestorContract $k, string $period, ?int $userId = null, bool $regenerate = false): ?InvestorStatement
    {
        $period = self::normalizePeriod($period);
        [$start, $end] = self::periodRange($period);

        return DB::transaction(function () use ($k, $period, $start, $end, $userId, $regenerate) {
            /** @var InvestorContract|null $contract */
            $contract = InvestorContract::whereKey($k->getKey())->lockForUpdate()->first();
            if (!$contract) throw new InvestorException('Kontrak tidak ditemukan.');

            $existing = InvestorStatement::where('contract_id', $contract->id)->where('period', $period)->lockForUpdate()->first();
            if ($existing) {
                if (!$regenerate) return null;
                if (!$existing->isDraft()) {
                    throw new InvestorException('Laporan ' . $existing->number . ' sudah ' . strtolower($existing->statusLabel()) . ' — tidak bisa dihitung ulang.');
                }
            } elseif (!self::isEligible($contract, $period)) {
                throw new InvestorException('Kontrak ' . $contract->name . ' tidak aktif pada periode ' . self::periodLabel($period) . '.');
            }

            $calc = self::compute($contract, $period);
            $t = $calc['totals'];
            $capped = false;
            if ($contract->stop_at_payback && (float) $contract->capital_amount > 0) {
                $remaining = max(0.0, round((float) $contract->capital_amount - self::committedTotal($contract, $existing?->id), 2));
                if ($t['net_amount'] > $remaining) {
                    $t['net_amount'] = $remaining;
                    $capped = true;
                }
            }

            $s = $existing ?? new InvestorStatement([
                'number'      => self::statementNumber($contract, $period),
                'investor_id' => $contract->investor_id,
                'contract_id' => $contract->id,
                'period'      => $period,
                'status'      => 'draft',
            ]);
            $s->fill($t + [
                'investor_id'   => $contract->investor_id,
                'period_start'  => $start->toDateString(),
                'period_end'    => $end->toDateString(),
                'basis'         => $contract->basis,
                'share_percent' => $contract->share_percent,
                'capped'        => $capped,
                'generated_at'  => now(),
                'generated_by'  => $userId,
            ]);
            $s->save();

            InvestorStatementLine::where('statement_id', $s->id)->delete();
            $now = now();
            foreach (array_chunk($calc['lines'], 500) as $chunk) {
                InvestorStatementLine::insert(array_map(fn ($l) => $l + ['statement_id' => $s->id, 'created_at' => $now, 'updated_at' => $now], $chunk));
            }

            return $s;
        });
    }

    /**
     * Buat laporan untuk semua kontrak aktif pada periode (koneksi DB aktif). Laporan yang sudah ada dilewati.
     * @return array{created:int, skipped:int, failed:int, ids:int[]}
     */
    public static function generatePeriod(string $period, ?int $userId = null, ?callable $log = null): array
    {
        $period = self::normalizePeriod($period);
        $r = ['created' => 0, 'skipped' => 0, 'failed' => 0, 'ids' => []];
        foreach (InvestorContract::where('status', 'active')->orderBy('id')->get() as $k) {
            if (!self::isEligible($k, $period)) { $r['skipped']++; continue; }
            try {
                $s = self::generate($k, $period, $userId);
                if ($s) {
                    $r['created']++;
                    $r['ids'][] = (int) $s->id;
                    if ($log) $log("{$s->number} {$k->name}: bersih " . self::rp($s->net_amount));
                } else {
                    $r['skipped']++;
                }
            } catch (\Throwable $e) {
                $r['failed']++;
                Log::warning("[Investor] laporan kontrak #{$k->id} {$period} gagal: " . $e->getMessage());
                if ($log) $log("Kontrak #{$k->id} gagal: " . $e->getMessage());
            }
        }
        if ($r['created'] > 0) self::notifyApprovers($period, $r['created']);
        return $r;
    }

    // ── Balik modal ──────────────────────────────────────────────────────────
    /** Total bersih laporan approved + paid (opsional kecuali satu laporan). */
    public static function committedTotal(InvestorContract $k, ?int $exceptId = null): float
    {
        return round((float) InvestorStatement::where('contract_id', $k->id)->whereIn('status', ['approved', 'paid'])
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->sum('net_amount'), 2);
    }

    public static function paidTotal(InvestorContract $k): float
    {
        return round((float) InvestorStatement::where('contract_id', $k->id)->where('status', 'paid')->sum('net_amount'), 2);
    }

    /** @return array{capital: float, paid: float, remaining: float, percent: float} */
    public static function payback(InvestorContract $k): array
    {
        $capital = (float) $k->capital_amount;
        $paid = self::paidTotal($k);
        return [
            'capital'   => $capital,
            'paid'      => $paid,
            'remaining' => max(0.0, round($capital - $paid, 2)),
            'percent'   => $capital > 0 ? round($paid / $capital * 100, 1) : 0.0,
        ];
    }

    // ── Alur status ──────────────────────────────────────────────────────────
    public static function approve(InvestorStatement $s, ?int $userId): InvestorStatement
    {
        return DB::transaction(function () use ($s, $userId) {
            $row = InvestorStatement::whereKey($s->getKey())->lockForUpdate()->first();
            if (!$row || $row->status !== 'draft') throw new InvestorException('Hanya laporan draft yang bisa disetujui.');
            $row->forceFill(['status' => 'approved', 'approved_by' => $userId, 'approved_at' => now()])->save();
            return $row;
        });
    }

    /** Batalkan persetujuan (approved → draft) agar bisa dihitung ulang. */
    public static function revert(InvestorStatement $s): InvestorStatement
    {
        return DB::transaction(function () use ($s) {
            $row = InvestorStatement::whereKey($s->getKey())->lockForUpdate()->first();
            if (!$row || $row->status !== 'approved') throw new InvestorException('Hanya laporan yang disetujui (belum dibayar) yang bisa dikembalikan ke draft.');
            $row->forceFill(['status' => 'draft', 'approved_by' => null, 'approved_at' => null])->save();
            return $row;
        });
    }

    /**
     * Tandai dibayar. $data: paid_at (Y-m-d), payout_method, payout_reference?, notes?, finance_account_id?,
     * finance_category_id? — bila akun diisi, dicatat sebagai pengeluaran di Transaksi Kas (finance_transactions).
     */
    public static function markPaid(InvestorStatement $s, array $data, ?UploadedFile $proof, ?int $userId): InvestorStatement
    {
        $conn = $s->getConnectionName() ?: DB::getDefaultConnection();
        $proofPath = null;
        if ($proof) {
            $ext = strtolower($proof->guessExtension() ?: $proof->getClientOriginalExtension() ?: 'bin');
            $proofPath = $proof->storeAs("investor/{$conn}/{$s->id}", 'bukti-' . now()->format('YmdHis') . '-' . Str::random(6) . '.' . $ext, self::DISK);
            if (!$proofPath) throw new InvestorException('Bukti pembayaran gagal disimpan.');
        }

        try {
            return DB::transaction(function () use ($s, $data, $proofPath, $userId) {
                $row = InvestorStatement::whereKey($s->getKey())->lockForUpdate()->first();
                if (!$row || $row->status !== 'approved') throw new InvestorException('Hanya laporan yang sudah disetujui yang bisa ditandai dibayar.');

                $paidAt = Carbon::parse($data['paid_at'] ?? now())->toDateString();
                $trxId = null;
                $accountId = (int) ($data['finance_account_id'] ?? 0);
                if ($accountId > 0 && (float) $row->net_amount > 0 && Schema::hasTable('finance_transactions')) {
                    if (!FinanceAccount::whereKey($accountId)->exists()) throw new InvestorException('Akun kas/bank tidak ditemukan.');
                    $catId = (int) ($data['finance_category_id'] ?? 0);
                    if ($catId > 0 && !FinanceCategory::whereKey($catId)->where('type', 'expense')->exists()) $catId = 0;
                    $row->loadMissing('investor', 'contract');
                    $trx = FinanceTransaction::create([
                        'trx_number'  => FinanceTransaction::generateNumber(),
                        'type'        => 'expense',
                        'account_id'  => $accountId,
                        'category_id' => $catId ?: null,
                        'amount'      => $row->net_amount,
                        'trx_date'    => $paidAt,
                        'description' => mb_substr('Bagi hasil investor ' . ($row->investor?->name ?? '') . ' — '
                            . ($row->contract?->name ?? '') . ' ' . $row->periodLabel(), 0, 250),
                        'reference'   => $row->number,
                        'created_by'  => $userId,
                    ]);
                    $trxId = $trx->id;
                }

                $row->forceFill([
                    'status'                 => 'paid',
                    'paid_at'                => $paidAt,
                    'paid_by'                => $userId,
                    'payout_method'          => $data['payout_method'] ?? 'transfer',
                    'payout_reference'       => isset($data['payout_reference']) ? mb_substr((string) $data['payout_reference'], 0, 120) : null,
                    'proof_path'             => $proofPath ?? $row->proof_path,
                    'finance_transaction_id' => $trxId ?? $row->finance_transaction_id,
                    'notes'                  => array_key_exists('notes', $data) && $data['notes'] !== null ? (string) $data['notes'] : $row->notes,
                ])->save();

                // Balik modal tercapai → kontrak selesai (tidak dibuatkan laporan lagi).
                $contract = InvestorContract::whereKey($row->contract_id)->lockForUpdate()->first();
                if ($contract && $contract->stop_at_payback && (float) $contract->capital_amount > 0
                    && self::paidTotal($contract) >= (float) $contract->capital_amount && $contract->status === 'active') {
                    $contract->forceFill(['status' => 'completed'])->save();
                }

                return $row;
            });
        } catch (\Throwable $e) {
            if ($proofPath) {
                try { Storage::disk(self::DISK)->delete($proofPath); } catch (\Throwable) {}
            }
            throw $e;
        }
    }

    // ── Link berbagi (tanpa login) ───────────────────────────────────────────
    public static function shareToken(Investor $i, bool $regenerate = false): string
    {
        if (!$regenerate && $i->share_token) return (string) $i->share_token;
        do {
            $token = Str::random(40);
        } while (Investor::where('share_token', $token)->exists());
        $i->forceFill(['share_token' => $token])->save();
        return $token;
    }

    public static function shareUrl(Investor $i): ?string
    {
        if (!$i->share_enabled || !$i->share_token || !Route::has('investor.share')) return null;
        return route('investor.share', ['token' => $i->share_token]);
    }

    /**
     * Cari investor dari token di semua DB perusahaan (pola Contract::findByToken). Hanya bila link aktif.
     * Saat ketemu di DB lain, koneksi default diganti agar relasi konsisten.
     */
    public static function findByToken(string $token): ?Investor
    {
        if (!preg_match('/^[A-Za-z0-9]{40}$/', $token)) return null;
        foreach (app(CompanyContext::class)->allConnections() as $conn) {
            try {
                if (!self::ready($conn)) continue;
                $i = Investor::on($conn)->where('share_token', $token)->where('share_enabled', true)->first();
                if (!$i) continue;
                if ($conn !== DB::getDefaultConnection()) {
                    DB::setDefaultConnection($conn);
                    config(['database.default' => $conn]);
                    app(CompanyContext::class)->set($conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A);
                }
                return $i;
            } catch (\Throwable) {
                // koneksi tidak tersedia → coba berikutnya
            }
        }
        return null;
    }

    // ── WhatsApp ─────────────────────────────────────────────────────────────
    public static function waMessage(InvestorStatement $s): string
    {
        $s->loadMissing('investor', 'contract');
        $tpl = trim((string) setting('investor_wa_message', ''));
        $tpl = $tpl !== '' ? $tpl : self::DEFAULT_WA_MESSAGE;
        $pb = $s->contract ? self::payback($s->contract) : null;
        $url = $s->investor ? self::shareUrl($s->investor) : null;
        $vars = [
            'nama_investor' => (string) ($s->investor?->name ?? ''),
            'kontrak'       => (string) ($s->contract?->name ?? ''),
            'periode'       => $s->periodLabel(),
            'dasar'         => self::rp($s->base_amount),
            'persen'        => rtrim(rtrim(number_format((float) $s->share_percent, 2, ',', ''), '0'), ','),
            'bagi_hasil'    => self::rp($s->share_amount),
            'potongan'      => self::rp($s->cost_amount),
            'bersih'        => self::rp($s->net_amount),
            'status'        => $s->statusLabel() . ($s->status === 'paid' && $s->paid_at ? ' ' . $s->paid_at->format('d/m/Y') : ''),
            'progres'       => $pb && $pb['capital'] > 0 ? $pb['percent'] . '% dari modal ' . self::rp($pb['capital']) : '-',
            'link'          => $url ? 'Detail laporan: ' . $url : '',
            'nama_isp'      => Contract::companyName(DB::getDefaultConnection()),
        ];
        foreach ($vars as $k => $v) $tpl = str_replace('{' . $k . '}', $v, $tpl);
        return trim(preg_replace("/\n{3,}/", "\n\n", $tpl));
    }

    /** Kirim ringkasan laporan ke WA investor (hanya laporan disetujui/dibayar). */
    public static function sendWa(InvestorStatement $s): bool
    {
        $s->loadMissing('investor');
        if ($s->isDraft()) throw new InvestorException('Laporan draft belum boleh dikirim ke investor — setujui dulu.');
        $phone = Customer::normalizePhoneNumber((string) ($s->investor?->phone ?? ''));
        if ($phone === '') throw new InvestorException('Nomor WA investor belum diisi.');
        if (!setting('whatsapp_enabled')) throw new InvestorException('WhatsApp nonaktif (Pengaturan WhatsApp).');
        try {
            $ok = app(WhatsappService::class)->send($phone, self::waMessage($s), null, 'investor_statement');
        } catch (\Throwable $e) {
            Log::warning("[Investor] WA laporan #{$s->id} gagal: " . $e->getMessage());
            $ok = false;
        }
        if ($ok) $s->forceFill(['wa_sent_at' => now()])->save();
        return $ok;
    }

    // ── PDF ──────────────────────────────────────────────────────────────────
    public static function pdfFileName(InvestorStatement $s): string
    {
        return 'Bagi-Hasil-' . str_replace(['/', '\\', ' '], '-', (string) $s->number) . '.pdf';
    }

    /**
     * Render PDF laporan. $public = true → rincian hanya nama pelanggan & area (tanpa nomor invoice).
     * @return \Barryvdh\DomPDF\PDF
     */
    public static function pdf(InvestorStatement $s, bool $public = false)
    {
        $s->loadMissing(['investor', 'contract.areas', 'lines' => fn ($q) => $q->orderBy('customer_name')->orderBy('ref_date')]);
        return Pdf::loadView('features.investor.pdf', [
            'statement'   => $s,
            'payback'     => $s->contract ? self::payback($s->contract) : null,
            'companyName' => Contract::companyName(DB::getDefaultConnection()),
            'companyAddr' => Contract::companyAddress(),
            'logoSrc'     => Contract::logoDataUri(),
            'public'      => $public,
        ])->setPaper('a4', 'portrait');
    }

    // ── Notifikasi staf ──────────────────────────────────────────────────────
    /** Beri tahu penyetuju (Administrator + izin investor.payout) bahwa laporan draft baru siap ditinjau. */
    public static function notifyApprovers(string $period, int $count): void
    {
        if (!self::notifyStaff() || $count <= 0) return;
        try {
            $ids = User::query()->where(function ($w) {
                $w->whereHas('roles', fn ($r) => $r->where('name', 'Administrator'))
                  ->orWhereHas('roles.permissions', fn ($p) => $p->where('name', 'investor.payout'))
                  ->orWhereHas('permissions', fn ($p) => $p->where('name', 'investor.payout'));
            })->pluck('id');
            $url = Route::has('investor.index') ? route('investor.index', ['period' => $period, 'status' => 'draft']) : null;
            foreach ($ids as $uid) {
                StaffNotification::create([
                    'user_id' => $uid, 'type' => 'investor_statement', 'title' => 'Laporan Bagi Hasil Investor',
                    'body'    => "{$count} laporan bagi hasil periode " . self::periodLabel($period) . ' siap ditinjau & disetujui.',
                    'url'     => $url,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('[Investor] notifikasi staf gagal: ' . $e->getMessage());
        }
    }
}
