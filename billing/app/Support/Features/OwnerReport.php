<?php

namespace App\Support\Features;

use App\Mail\OwnerReportMail;
use App\Models\Customer;
use App\Models\Incident;
use App\Models\OwnerReport as OwnerReportModel;
use App\Models\WhatsappGateway;
use App\Services\CompanyContext;
use App\Services\WhatsappService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * LAPORAN OWNER OTOMATIS — ringkasan mingguan/bulanan (pendapatan, tagihan & koleksi, tunggakan & aging,
 * pelanggan baru/berhenti/isolir, tiket, insiden, kondisi jaringan) → PDF → WhatsApp owner (teks ringkas +
 * link PDF bertanda tangan 14 hari) dan/atau email (lampiran PDF).
 *
 * Saklar master: setting owner_report_enabled (default '0'). Pengaturan global (tabel settings, mysql),
 * laporan per perusahaan (tabel owner_reports di koneksi default — command report:owner mengulang A & B).
 * Cakupan angka = pelanggan ISP (customers.reseller_id NULL), sama dengan ringkasan harian owner.
 *
 * API publik:
 *   OwnerReport::enabled(): bool
 *   OwnerReport::ready(?string $conn = null): bool
 *   OwnerReport::settings(): array
 *   OwnerReport::range(string $period, ?Carbon $end = null): array    — [start, end, prevStart, prevEnd]
 *   OwnerReport::build(string $period, ?Carbon $end = null): array    — data laporan (lihat kontrak view)
 *   OwnerReport::generate(string $period, bool $send = false, ?int $userId = null, ?Carbon $end = null): OwnerReportModel
 *   OwnerReport::send(OwnerReportModel $r): OwnerReportModel
 *   OwnerReport::ensurePdf(OwnerReportModel $r): string
 *   OwnerReport::signedUrl(OwnerReportModel $r): string
 *   OwnerReport::hydrate(array $summary): array                       — summary JSON → $data (Carbon)
 *   OwnerReport::waReady(): bool / OwnerReport::mailReady(): bool
 *
 * $end pada build()/generate(): null = periode TERAKHIR yang sudah lengkap (minggu Senin–Minggu / bulan kalender);
 * bila diisi = periode (minggu/bulan) yang memuat tanggal tersebut.
 */
final class OwnerReport
{
    public const DISK = 'local';
    public const PERIODS = ['weekly', 'monthly'];
    public const LINK_DAYS = 14;
    public const LIST_LIMIT = 10;

    public const DEFAULTS = [
        'owner_report_enabled'         => '0',
        'owner_report_weekly_enabled'  => '1',
        'owner_report_weekly_day'      => '1',
        'owner_report_monthly_enabled' => '1',
        'owner_report_monthly_day'     => '1',
        'owner_report_send_time'       => '07:00',
        'owner_report_wa_numbers'      => '',
        'owner_report_emails'          => '',
        'owner_report_send_wa'         => '1',
        'owner_report_send_email'      => '0',
    ];

    private const UNPAID = ['unpaid', 'overdue', 'partial'];
    private const PAID = ['paid', 'verified'];
    private const TICKET_DONE = ['resolved', 'closed', 'cancelled'];

    // ── Saklar & pengaturan ──────────────────────────────────────────────────

    public static function enabled(): bool
    {
        return self::flag('owner_report_enabled');
    }

    /** @var array<string,bool> */
    private static array $readyConns = [];

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$readyConns[$conn])) return true;
        try {
            return self::$readyConns[$conn] = Schema::connection($conn)->hasTable('owner_reports');
        } catch (\Throwable) {
            return false;
        }
    }

    private static function raw(string $key): string
    {
        return (string) setting($key, self::DEFAULTS[$key] ?? '');
    }

    private static function flag(string $key): bool
    {
        return in_array(strtolower(trim(self::raw($key))), ['1', 'true', 'on', 'yes'], true);
    }

    /** Pengaturan dalam bentuk siap pakai (dipakai halaman admin sebagai $settings). */
    public static function settings(): array
    {
        $time = self::raw('owner_report_send_time');
        return [
            'enabled'         => self::flag('owner_report_enabled'),
            'weekly_enabled'  => self::flag('owner_report_weekly_enabled'),
            'weekly_day'      => max(1, min(7, (int) self::raw('owner_report_weekly_day') ?: 1)),
            'monthly_enabled' => self::flag('owner_report_monthly_enabled'),
            'monthly_day'     => max(1, min(28, (int) self::raw('owner_report_monthly_day') ?: 1)),
            'send_time'       => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : '07:00',
            'wa_numbers'      => self::raw('owner_report_wa_numbers'),
            'emails'          => self::raw('owner_report_emails'),
            'send_wa'         => self::flag('owner_report_send_wa'),
            'send_email'      => self::flag('owner_report_send_email'),
        ];
    }

    /** Daftar nomor WA (dinormalisasi 62xxx) dari string pisah koma/baris/titik koma; spasi, titik & strip di dalam nomor diabaikan. */
    public static function parseNumbers(?string $raw): array
    {
        $out = [];
        foreach (preg_split('/[,;\r\n]+/', (string) $raw) ?: [] as $p) {
            $p = preg_replace('/[\s.\-()]+/', '', $p);
            $n = Customer::normalizePhoneNumber($p);
            if ($n !== '' && strlen($n) >= 10 && strlen($n) <= 15) $out[$n] = $n;
        }
        return array_values($out);
    }

    /** Daftar email valid dari string pisah koma/baris/spasi/titik koma. */
    public static function parseEmails(?string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', (string) $raw) ?: [] as $e) {
            $e = strtolower(trim($e));
            if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) $out[$e] = $e;
        }
        return array_values($out);
    }

    public static function waReady(): bool
    {
        try {
            if (!in_array(strtolower(trim((string) setting('whatsapp_enabled', '0'))), ['1', 'true', 'on'], true)) return false;
            return WhatsappGateway::getDefault() !== null;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function mailReady(): bool
    {
        $m = (string) config('mail.default', '');
        return $m !== '' && !in_array($m, ['log', 'array'], true);
    }

    // ── Periode & format ─────────────────────────────────────────────────────

    public static function normalizePeriod(?string $period): string
    {
        return in_array($period, self::PERIODS, true) ? $period : 'weekly';
    }

    /** @return array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon} [start, end, prevStart, prevEnd] */
    public static function range(string $period, ?Carbon $end = null): array
    {
        $period = self::normalizePeriod($period);
        $ref = $end ? $end->copy() : now();

        if ($period === 'monthly') {
            $start = $end ? $ref->copy()->startOfMonth() : $ref->copy()->startOfMonth()->subMonthNoOverflow();
            $stop = $start->copy()->endOfMonth();
            $prevStart = $start->copy()->subMonthNoOverflow()->startOfMonth();
            $prevEnd = $prevStart->copy()->endOfMonth();
        } else {
            $start = $ref->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
            if (!$end) $start->subWeek();
            $stop = $start->copy()->addDays(6)->endOfDay();
            $prevStart = $start->copy()->subWeek();
            $prevEnd = $prevStart->copy()->addDays(6)->endOfDay();
        }
        return [$start, $stop, $prevStart, $prevEnd];
    }

    /** "16–22 November 2026" · "28 Oktober – 3 November 2026" · "November 2026". */
    public static function periodLabel(string $period, $start, $end): string
    {
        $s = Carbon::parse($start)->locale('id');
        $e = Carbon::parse($end)->locale('id');
        if ($period === 'monthly') return $s->isoFormat('MMMM YYYY');
        if ($s->isSameMonth($e)) return $s->format('j') . '–' . $e->isoFormat('D MMMM YYYY');
        if ($s->year === $e->year) return $s->isoFormat('D MMMM') . ' – ' . $e->isoFormat('D MMMM YYYY');
        return $s->isoFormat('D MMMM YYYY') . ' – ' . $e->isoFormat('D MMMM YYYY');
    }

    public static function rp($amount): string
    {
        return 'Rp ' . number_format((float) $amount, 0, ',', '.');
    }

    private static function pct(?float $v): string
    {
        return $v === null ? '-' : rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',') . '%';
    }

    private static function prevWord(string $period): string
    {
        return $period === 'monthly' ? 'bulan lalu' : 'minggu lalu';
    }

    public static function companyName(?string $conn = null): string
    {
        return Contract::companyName($conn ?? DB::getDefaultConnection());
    }

    /** Path file logo lokal absolut (untuk dompdf), null bila tidak ada / SVG. */
    public static function logoPath(): ?string
    {
        try {
            $path = (string) brand_logo_path();
            if ($path === '') return null;
            $file = str_starts_with($path, 'img/') ? public_path($path) : Storage::disk('public')->path($path);
            if (!$file || !is_file($file)) return null;
            $mime = function_exists('mime_content_type') ? (string) mime_content_type($file) : 'image/png';
            if (!str_starts_with($mime, 'image/') || $mime === 'image/svg+xml') return null;
            return $file;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function methodLabel(string $m): string
    {
        return match (strtolower($m)) {
            'cash', 'tunai'     => 'Tunai',
            'transfer', 'bank'  => 'Transfer',
            'gateway', 'online' => 'Payment Gateway',
            'qris'              => 'QRIS',
            'wallet', 'saldo'   => 'Saldo',
            'lainnya', ''       => 'Lainnya',
            default             => ucwords(str_replace(['_', '-'], ' ', $m)),
        };
    }

    private static function ticketTypeLabel(?string $t): string
    {
        return match ((string) $t) {
            'gangguan'   => 'Gangguan',
            'pemasangan' => 'Pemasangan',
            'survei'     => 'Survei',
            ''           => 'Lainnya',
            default      => ucwords(str_replace(['_', '-'], ' ', (string) $t)),
        };
    }

    private static function hasColumn(string $conn, string $table, string $col): bool
    {
        try {
            return Schema::connection($conn)->hasColumn($table, $col);
        } catch (\Throwable) {
            return false;
        }
    }

    private static function hasTable(string $conn, string $table): bool
    {
        try {
            return Schema::connection($conn)->hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }

    // ── Data laporan ─────────────────────────────────────────────────────────

    /** Data laporan untuk perusahaan aktif (koneksi default). Lihat kontrak bentuk di docblock kelas / view PDF. */
    public static function build(string $period, ?Carbon $end = null): array
    {
        $period = self::normalizePeriod($period);
        $conn = DB::getDefaultConnection();
        [$start, $stop, $prevStart, $prevEnd] = self::range($period, $end);

        $data = [
            'company_name' => self::companyName($conn),
            'logo_path'    => self::logoPath(),
            'period'       => $period,
            'period_label' => self::periodLabel($period, $start, $stop),
            'prev_label'   => self::periodLabel($period, $prevStart, $prevEnd),
            'start'        => $start,
            'end'          => $stop,
            'generated_at' => now(),
            'revenue'      => self::revenue($conn, $start, $stop, $prevStart, $prevEnd),
            'invoices'     => self::invoices($conn, $start, $stop),
            'arrears'      => self::arrears($conn),
            'customers'    => self::customers($conn, $start, $stop),
            'tickets'      => self::tickets($conn, $start, $stop),
            'incidents'    => self::incidents($conn, $start, $stop),
            'network'      => self::network(),
            'churn'        => self::churn($conn), // RETENSI: null bila fitur nonaktif
        ];
        $data['highlights'] = self::highlights($data);
        return $data;
    }

    /** Pembayaran pelanggan ISP dalam rentang (paid_at). */
    private static function payments(string $conn, Carbon $from, Carbon $to)
    {
        return DB::connection($conn)->table('payments as p')
            ->join('customers as c', 'c.id', '=', 'p.customer_id')
            ->whereNull('c.reseller_id')
            ->whereNotNull('p.paid_at')
            ->whereBetween('p.paid_at', [$from->toDateTimeString(), $to->toDateTimeString()]);
    }

    private static function revenue(string $conn, Carbon $s, Carbon $e, Carbon $ps, Carbon $pe): array
    {
        $out = ['total' => 0, 'prev' => 0, 'change_pct' => null, 'by_method' => [], 'daily' => []];
        try {
            if (!self::hasTable($conn, 'payments')) return $out;
            $total = (int) round((float) self::payments($conn, $s, $e)->sum('p.amount'));
            $prev = (int) round((float) self::payments($conn, $ps, $pe)->sum('p.amount'));

            $methods = [];
            $rows = self::payments($conn, $s, $e)
                ->selectRaw("COALESCE(NULLIF(p.method, ''), 'lainnya') as m, SUM(p.amount) as t")
                ->groupBy('m')->get();
            foreach ($rows as $r) {
                $label = self::methodLabel((string) $r->m);
                $methods[$label] = ($methods[$label] ?? 0) + (float) $r->t;
            }
            arsort($methods);

            $daily = self::payments($conn, $s, $e)
                ->selectRaw('DATE(p.paid_at) as d, SUM(p.amount) as t')
                ->groupByRaw('DATE(p.paid_at)')
                ->pluck('t', 'd');
            $days = [];
            for ($d = $s->copy()->startOfDay(); $d->lte($e); $d->addDay()) {
                $k = $d->format('Y-m-d');
                $days[] = ['date' => $k, 'amount' => (int) round((float) ($daily[$k] ?? 0))];
            }

            $out = [
                'total'      => $total,
                'prev'       => $prev,
                'change_pct' => $prev > 0 ? round(($total - $prev) / $prev * 100, 1) : null,
                'by_method'  => array_map(fn ($l, $a) => ['label' => $l, 'amount' => (int) round($a)], array_keys($methods), $methods),
                'daily'      => $days,
            ];
        } catch (\Throwable $ex) {
            Log::warning("[OwnerReport] revenue [{$conn}]: " . $ex->getMessage());
        }
        return $out;
    }

    private static function invoices(string $conn, Carbon $s, Carbon $e): array
    {
        $out = ['issued_count' => 0, 'issued_amount' => 0, 'paid_count' => 0, 'paid_amount' => 0, 'collection_rate' => null];
        try {
            if (!self::hasTable($conn, 'invoices')) return $out;
            $paid = "'" . implode("','", self::PAID) . "'";
            $r = DB::connection($conn)->table('invoices as i')
                ->join('customers as c', 'c.id', '=', 'i.customer_id')
                ->whereNull('c.reseller_id')
                ->whereNotIn('i.status', ['cancelled', 'temporarily_off'])
                ->whereBetween('i.invoice_date', [$s->toDateString(), $e->toDateString()])
                ->selectRaw("COUNT(*) AS n, COALESCE(SUM(i.total_amount), 0) AS amt,
                    COALESCE(SUM(CASE WHEN i.status IN ({$paid}) THEN 1 ELSE 0 END), 0) AS pn,
                    COALESCE(SUM(CASE WHEN i.status IN ({$paid}) THEN i.total_amount WHEN i.paid_amount > i.total_amount THEN i.total_amount ELSE i.paid_amount END), 0) AS pa")
                ->first();
            $amt = (float) ($r->amt ?? 0);
            $pa = (float) ($r->pa ?? 0);
            $out = [
                'issued_count'    => (int) ($r->n ?? 0),
                'issued_amount'   => (int) round($amt),
                'paid_count'      => (int) ($r->pn ?? 0),
                'paid_amount'     => (int) round($pa),
                'collection_rate' => $amt > 0 ? round($pa / $amt * 100, 1) : null,
            ];
        } catch (\Throwable $ex) {
            Log::warning("[OwnerReport] invoices [{$conn}]: " . $ex->getMessage());
        }
        return $out;
    }

    /** Tunggakan saat laporan dibuat (sisa invoice unpaid/overdue/partial), aging dari jatuh tempo. */
    private static function arrears(string $conn): array
    {
        $buckets = [
            ['label' => '0–30 hari', 'max' => 30],
            ['label' => '31–60 hari', 'max' => 60],
            ['label' => '61–90 hari', 'max' => 90],
            ['label' => '> 90 hari', 'max' => PHP_INT_MAX],
        ];
        $aging = array_map(fn ($b) => ['label' => $b['label'], 'count' => 0, 'amount' => 0], $buckets);
        $out = ['total_amount' => 0, 'customer_count' => 0, 'aging' => $aging, 'top' => [], 'as_of' => now()];
        try {
            if (!self::hasTable($conn, 'invoices')) return $out;
            $today = now()->startOfDay();
            $rows = DB::connection($conn)->table('invoices as i')
                ->join('customers as c', 'c.id', '=', 'i.customer_id')
                ->whereNull('c.reseller_id')
                ->whereIn('i.status', self::UNPAID)
                ->whereColumn('i.total_amount', '>', 'i.paid_amount')
                ->select('i.customer_id', 'i.total_amount', 'i.paid_amount', 'i.due_date', 'i.invoice_date', 'c.name', 'c.customer_id as code')
                ->get();

            $amounts = array_fill(0, count($buckets), 0.0);
            $counts = array_fill(0, count($buckets), 0);
            $per = [];
            $total = 0.0;
            foreach ($rows as $r) {
                $sisa = max(0.0, (float) $r->total_amount - (float) $r->paid_amount);
                if ($sisa <= 0) continue;
                $ref = $r->due_date ?: $r->invoice_date;
                $age = 0;
                if ($ref) {
                    try {
                        $age = (int) floor(Carbon::parse($ref)->startOfDay()->diffInDays($today, false));
                    } catch (\Throwable) {
                        $age = 0;
                    }
                }
                foreach ($buckets as $i => $b) {
                    if ($age <= $b['max']) {
                        $amounts[$i] += $sisa;
                        $counts[$i]++;
                        break;
                    }
                }
                $total += $sisa;
                $cid = (int) $r->customer_id;
                $per[$cid] ??= ['name' => (string) $r->name, 'code' => (string) ($r->code ?? ''), 'amount' => 0.0, 'invoices' => 0];
                $per[$cid]['amount'] += $sisa;
                $per[$cid]['invoices']++;
            }
            foreach ($aging as $i => &$a) {
                $a['count'] = $counts[$i];
                $a['amount'] = (int) round($amounts[$i]);
            }
            unset($a);
            usort($per, fn ($a, $b) => $b['amount'] <=> $a['amount']);
            $top = array_map(fn ($p) => [
                'name' => $p['name'], 'code' => $p['code'], 'amount' => (int) round($p['amount']), 'invoices' => $p['invoices'],
            ], array_slice($per, 0, self::LIST_LIMIT));

            $out = [
                'total_amount'   => (int) round($total),
                'customer_count' => count($per),
                'aging'          => $aging,
                'top'            => $top,
                'as_of'          => now(),
            ];
        } catch (\Throwable $ex) {
            Log::warning("[OwnerReport] arrears [{$conn}]: " . $ex->getMessage());
        }
        return $out;
    }

    private static function customers(string $conn, Carbon $s, Carbon $e): array
    {
        $out = ['active' => 0, 'new' => 0, 'stopped' => 0, 'isolir' => 0, 'net_change' => 0, 'new_list' => [], 'stopped_list' => []];
        try {
            $db = DB::connection($conn);
            $isp = fn () => $db->table('customers as c')->whereNull('c.reseller_id');
            $withPkg = fn () => $isp()->leftJoin('packages as p', 'p.id', '=', 'c.package_id');

            $active = (int) $isp()->where('c.status', 'active')->count();
            $isolir = self::hasColumn($conn, 'customers', 'service_status')
                ? (int) $isp()->where('c.status', 'active')->where('c.service_status', 'isolir')->count()
                : 0;

            $newQ = fn () => $withPkg()->whereNotNull('c.join_date')
                ->whereBetween('c.join_date', [$s->toDateString(), $e->toDateString()]);
            $new = (int) $newQ()->count();
            $newList = $newQ()->orderByDesc('c.join_date')->orderByDesc('c.id')->limit(self::LIST_LIMIT)
                ->get(['c.name', 'p.name as package', 'c.join_date as d'])
                ->map(fn ($r) => ['name' => (string) $r->name, 'package' => (string) ($r->package ?? '-'), 'date' => $r->d ? Carbon::parse($r->d)->format('Y-m-d') : null])
                ->all();

            // Berhenti: status inactive, bulan/minggu updated_at (heuristik sama dengan dashboard & Analitik Bisnis).
            $stopQ = fn () => $withPkg()->where('c.status', 'inactive')
                ->whereBetween('c.updated_at', [$s->toDateTimeString(), $e->toDateTimeString()]);
            $stopped = (int) $stopQ()->count();
            $stopList = $stopQ()->orderByDesc('c.updated_at')->limit(self::LIST_LIMIT)
                ->get(['c.name', 'p.name as package', 'c.updated_at as d'])
                ->map(fn ($r) => ['name' => (string) $r->name, 'package' => (string) ($r->package ?? '-'), 'date' => $r->d ? Carbon::parse($r->d)->format('Y-m-d') : null])
                ->all();

            $out = [
                'active'       => $active,
                'new'          => $new,
                'stopped'      => $stopped,
                'isolir'       => $isolir,
                'net_change'   => $new - $stopped,
                'new_list'     => $newList,
                'stopped_list' => $stopList,
            ];
        } catch (\Throwable $ex) {
            Log::warning("[OwnerReport] customers [{$conn}]: " . $ex->getMessage());
        }
        return $out;
    }

    private static function tickets(string $conn, Carbon $s, Carbon $e): array
    {
        $out = ['opened' => 0, 'closed' => 0, 'open_now' => 0, 'avg_resolution_hours' => null, 'by_type' => []];
        try {
            if (!self::hasTable($conn, 'tickets')) return $out;
            $hasReseller = self::hasColumn($conn, 'tickets', 'reseller_id');
            $hasType = self::hasColumn($conn, 'tickets', 'type');
            $hasClosedAt = self::hasColumn($conn, 'tickets', 'closed_at');
            $base = function () use ($conn, $hasReseller) {
                $q = DB::connection($conn)->table('tickets');
                if ($hasReseller) $q->whereNull('reseller_id');
                return $q;
            };
            $from = $s->toDateTimeString();
            $to = $e->toDateTimeString();

            $opened = (int) $base()->whereBetween('created_at', [$from, $to])->count();
            $doneAt = $hasClosedAt ? 'COALESCE(resolved_at, closed_at, updated_at)' : 'COALESCE(resolved_at, updated_at)';
            $closedRows = $base()->whereIn('status', ['resolved', 'closed'])
                ->whereRaw("{$doneAt} BETWEEN ? AND ?", [$from, $to])
                ->limit(20000)->get(['created_at', 'resolved_at']);
            $hours = [];
            foreach ($closedRows as $r) {
                if (!$r->resolved_at || !$r->created_at) continue;
                $h = Carbon::parse($r->created_at)->diffInMinutes(Carbon::parse($r->resolved_at), false) / 60;
                if ($h >= 0) $hours[] = $h;
            }
            $openNow = (int) $base()->whereNotIn('status', self::TICKET_DONE)->count();

            $byType = [];
            if ($hasType) {
                $rows = $base()->whereBetween('created_at', [$from, $to])
                    ->selectRaw('type, COUNT(*) as n')->groupBy('type')->get();
                foreach ($rows as $r) {
                    $l = self::ticketTypeLabel($r->type);
                    $byType[$l] = ($byType[$l] ?? 0) + (int) $r->n;
                }
                arsort($byType);
            }

            $out = [
                'opened'               => $opened,
                'closed'               => $closedRows->count(),
                'open_now'             => $openNow,
                'avg_resolution_hours' => $hours ? round(array_sum($hours) / count($hours), 1) : null,
                'by_type'              => array_map(fn ($l, $n) => ['label' => $l, 'count' => $n], array_keys($byType), $byType),
            ];
        } catch (\Throwable $ex) {
            Log::warning("[OwnerReport] tickets [{$conn}]: " . $ex->getMessage());
        }
        return $out;
    }

    /** Insiden yang aktif pada rentang (mulai ≤ akhir periode dan belum selesai / selesai ≥ awal periode). */
    private static function incidents(string $conn, Carbon $s, Carbon $e): array
    {
        $out = ['count' => 0, 'list' => []];
        try {
            if (!self::hasTable($conn, 'incidents')) return $out;
            $q = Incident::on($conn)
                ->whereNotNull('started_at')
                ->where('started_at', '<=', $e->toDateTimeString())
                ->where(fn ($w) => $w->whereNull('resolved_at')->orWhere('resolved_at', '>=', $s->toDateTimeString()));
            $count = (int) (clone $q)->count();
            $list = (clone $q)->orderByDesc('started_at')->limit(self::LIST_LIMIT)->get()
                ->map(function (Incident $i) {
                    $area = null;
                    try {
                        $area = $i->areaSummary();
                    } catch (\Throwable) {
                    }
                    return [
                        'title'            => (string) $i->title,
                        'started_at'       => $i->started_at,
                        'duration_minutes' => $i->resolved_at && $i->started_at
                            ? max(0, (int) round($i->started_at->diffInMinutes($i->resolved_at, false)))
                            : null,
                        'area'             => ($area !== null && $area !== '' && $area !== '-') ? $area : null,
                    ];
                })->all();
            $out = ['count' => $count, 'list' => $list];
        } catch (\Throwable $ex) {
            Log::warning("[OwnerReport] incidents [{$conn}]: " . $ex->getMessage());
        }
        return $out;
    }

    /** RETENSI: pelanggan berisiko tinggi (snapshot churn_scores) — null bila fitur nonaktif / belum tersedia. */
    private static function churn(string $conn): ?array
    {
        $cls = '\\App\\Support\\Features\\Churn\\ChurnRisk';
        if (!class_exists($cls)) return null;
        try {
            return $cls::ownerReportSection($conn, 10);
        } catch (\Throwable $ex) {
            Log::warning('[OwnerReport] churn: ' . $ex->getMessage());
            return null;
        }
    }

    /** Kondisi jaringan saat ini (fitur NetworkStatus, bila tersedia). */
    private static function network(): ?array
    {
        $cls = '\\App\\Support\\Features\\NetworkStatus';
        if (!class_exists($cls) || !method_exists($cls, 'summary')) return null;
        try {
            $s = $cls::summary();
            if (!is_array($s)) return null;
            $n = fn ($v) => is_array($v) || $v instanceof \Countable ? count($v) : (int) $v;
            return [
                'online'       => $n($s['online'] ?? 0),
                'offline'      => $n($s['offline'] ?? 0),
                'unknown'      => $n($s['unknown'] ?? 0),
                'suspect_odps' => $n($s['suspect_odps'] ?? 0),
            ];
        } catch (\Throwable $ex) {
            Log::warning('[OwnerReport] network: ' . $ex->getMessage());
            return null;
        }
    }

    /** 3–6 kalimat sorotan otomatis. */
    private static function highlights(array $d): array
    {
        $out = [];
        $prevWord = self::prevWord($d['period']);
        $rev = $d['revenue'];
        if ($rev['change_pct'] !== null) {
            $c = (float) $rev['change_pct'];
            if (abs($c) < 0.5) {
                $out[] = 'Pendapatan ' . self::rp($rev['total']) . ', relatif sama dengan ' . $prevWord . '.';
            } else {
                $out[] = 'Pendapatan ' . ($c > 0 ? 'naik ' : 'turun ') . self::pct(abs($c)) . ' dibanding ' . $prevWord
                    . ' (' . self::rp($rev['total']) . ' vs ' . self::rp($rev['prev']) . ').';
            }
        } else {
            $out[] = 'Pendapatan periode ini ' . self::rp($rev['total']) . ($rev['prev'] <= 0 ? ' (belum ada pembanding ' . $prevWord . ').' : '.');
        }
        if ($rev['by_method']) {
            $top = $rev['by_method'][0];
            if ($rev['total'] > 0) {
                $out[] = 'Metode pembayaran terbanyak: ' . $top['label'] . ' (' . self::pct(round($top['amount'] / $rev['total'] * 100, 1)) . ' dari pendapatan).';
            }
        }

        $inv = $d['invoices'];
        if ($inv['issued_count'] > 0) {
            $out[] = 'Tingkat koleksi tagihan periode ini ' . self::pct($inv['collection_rate']) . ' (' . $inv['paid_count'] . ' dari '
                . $inv['issued_count'] . ' tagihan lunas).';
        }

        $ar = $d['arrears'];
        if ($ar['total_amount'] > 0) {
            $old = 0;
            foreach ($ar['aging'] as $i => $a) if ($i >= 2) $old += $a['amount'];
            $out[] = 'Tunggakan ' . self::rp($ar['total_amount']) . ' dari ' . $ar['customer_count'] . ' pelanggan'
                . ($old > 0 ? ', ' . self::rp($old) . ' di antaranya lebih dari 60 hari.' : '.');
        } else {
            $out[] = 'Tidak ada tunggakan tagihan.';
        }

        $cu = $d['customers'];
        $net = $cu['net_change'];
        $out[] = 'Pelanggan ' . ($net > 0 ? 'bertambah' : ($net < 0 ? 'berkurang' : 'tetap')) . ' (net ' . ($net > 0 ? '+' : '') . $net
            . ': ' . $cu['new'] . ' baru, ' . $cu['stopped'] . ' berhenti); ' . $cu['isolir'] . ' pelanggan sedang isolir.';

        $tk = $d['tickets'];
        if ($tk['opened'] > 0 || $tk['closed'] > 0) {
            $out[] = $tk['opened'] . ' tiket masuk dan ' . $tk['closed'] . ' selesai'
                . ($tk['avg_resolution_hours'] !== null ? ', rata-rata penyelesaian ' . str_replace('.', ',', (string) $tk['avg_resolution_hours']) . ' jam' : '')
                . '; ' . $tk['open_now'] . ' tiket masih terbuka.';
        }

        if ($d['incidents']['count'] > 0) {
            $out[] = 'Terjadi ' . $d['incidents']['count'] . ' insiden gangguan massal pada periode ini.';
        } elseif (count($out) < 6) {
            $out[] = 'Tidak ada insiden gangguan massal pada periode ini.';
        }

        return array_slice($out, 0, 6);
    }

    // ── Simpan (JSON) & muat ulang ───────────────────────────────────────────

    /** $data → array aman JSON (tanggal ISO 8601 dengan offset, logo_path dibuang). */
    public static function serialize(array $data): array
    {
        $walk = function ($v) use (&$walk) {
            if ($v instanceof \DateTimeInterface) return Carbon::instance($v)->toIso8601String();
            if (is_array($v)) return array_map($walk, $v);
            return $v;
        };
        $out = $walk($data);
        unset($out['logo_path']);
        return $out;
    }

    /** Summary tersimpan → $data untuk view (Carbon dipulihkan, logo terbaru). */
    public static function hydrate(array $summary): array
    {
        $tz = config('app.timezone');
        $c = function ($v) use ($tz) {
            if ($v instanceof Carbon) return $v;
            if (!$v) return null;
            try {
                return Carbon::parse($v)->setTimezone($tz);
            } catch (\Throwable) {
                return null;
            }
        };
        $d = $summary;
        foreach (['start', 'end', 'generated_at'] as $k) $d[$k] = $c($d[$k] ?? null) ?? now();
        if (isset($d['arrears']) && is_array($d['arrears'])) $d['arrears']['as_of'] = $c($d['arrears']['as_of'] ?? null);
        if (!empty($d['incidents']['list']) && is_array($d['incidents']['list'])) {
            foreach ($d['incidents']['list'] as $i => $row) {
                $d['incidents']['list'][$i]['started_at'] = $c($row['started_at'] ?? null);
            }
        }
        $d['logo_path'] = self::logoPath();
        return $d;
    }

    // ── Buat, PDF & kirim ────────────────────────────────────────────────────

    public static function fileName(OwnerReportModel $r): string
    {
        $type = $r->period === 'monthly' ? 'Bulanan' : 'Mingguan';
        return 'Laporan-Owner-' . $type . '-' . $r->period_start->format('Y-m-d') . '_' . $r->period_end->format('Y-m-d') . '.pdf';
    }

    public static function renderPdf(array $data): string
    {
        return Pdf::loadView('features.owner-report.pdf', ['data' => $data])->setPaper('a4', 'portrait')->output();
    }

    private static function storePdf(OwnerReportModel $r, array $data): string
    {
        $conn = $r->getConnectionName() ?: DB::getDefaultConnection();
        $path = "owner-reports/{$conn}/" . $r->id . '-' . self::fileName($r);
        Storage::disk(self::DISK)->put($path, self::renderPdf($data));
        if ($r->file_path && $r->file_path !== $path) {
            try {
                Storage::disk(self::DISK)->delete($r->file_path);
            } catch (\Throwable) {
            }
        }
        $r->file_path = $path;
        $r->save();
        return $path;
    }

    /** Path PDF yang pasti ada (dibuat ulang dari summary bila file hilang). */
    public static function ensurePdf(OwnerReportModel $r): string
    {
        if ($r->file_path && Storage::disk(self::DISK)->exists($r->file_path)) return $r->file_path;
        return self::storePdf($r, self::hydrate((array) $r->summary));
    }

    /**
     * Buat (atau buat ulang) laporan periode untuk perusahaan aktif, simpan record + PDF, lalu kirim bila $send.
     * Gagal render PDF → record berstatus 'failed' dengan pesan error (tidak dikirim).
     */
    public static function generate(string $period, bool $send = false, ?int $userId = null, ?Carbon $end = null): OwnerReportModel
    {
        $period = self::normalizePeriod($period);
        $conn = DB::getDefaultConnection();
        if (!self::ready($conn)) throw new \RuntimeException('Fitur Laporan Owner belum siap (migration belum dijalankan).');

        $data = self::build($period, $end);

        $r = OwnerReportModel::on($conn)->where('period', $period)
            ->whereDate('period_start', $data['start']->toDateString())->first()
            ?? new OwnerReportModel();
        $r->setConnection($conn);
        $r->fill([
            'period'       => $period,
            'period_start' => $data['start']->toDateString(),
            'period_end'   => $data['end']->toDateString(),
            'summary'      => self::serialize($data),
            'status'       => 'generated',
            'sent_to'      => [],
            'error'        => null,
            'created_by'   => $userId ?? $r->created_by,
        ]);
        $r->save();

        try {
            self::storePdf($r, $data);
        } catch (\Throwable $e) {
            Log::error("[OwnerReport] PDF #{$r->id} gagal: " . $e->getMessage());
            $r->forceFill(['status' => 'failed', 'error' => Str::limit('PDF gagal dibuat: ' . $e->getMessage(), 1000, '')])->save();
            return $r;
        }

        if ($send) self::send($r);
        return $r->fresh() ?? $r;
    }

    public static function companyIdFor(?string $conn): int
    {
        return $conn === CompanyContext::CONNECTION_B && !CompanyContext::singleCompany()
            ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A;
    }

    /** Link unduh publik bertanda tangan (berlaku 14 hari) — dipakai pesan WA & email. */
    public static function signedUrl(OwnerReportModel $r): string
    {
        $conn = $r->getConnectionName() ?: DB::getDefaultConnection();
        return URL::temporarySignedRoute('owner-report.file', now()->addDays(self::LINK_DAYS), [
            'report' => $r->id,
            'c'      => self::companyIdFor($conn),
        ]);
    }

    /** Teks WA ringkas. */
    public static function waMessage(array $d, string $url): string
    {
        $type = $d['period'] === 'monthly' ? 'BULANAN' : 'MINGGUAN';
        $rev = $d['revenue'];
        $chg = '';
        if ($rev['change_pct'] !== null) {
            $c = (float) $rev['change_pct'];
            $chg = abs($c) < 0.5 ? ' (sama dengan ' . self::prevWord($d['period']) . ')'
                : ' (' . ($c > 0 ? 'naik ' : 'turun ') . self::pct(abs($c)) . ' dari ' . self::prevWord($d['period']) . ')';
        }
        $inv = $d['invoices'];
        $ar = $d['arrears'];
        $cu = $d['customers'];
        $tk = $d['tickets'];

        $lines = [
            "*LAPORAN OWNER {$type}*",
            (string) $d['company_name'],
            'Periode: ' . $d['period_label'],
            '',
            '*Pendapatan:* ' . self::rp($rev['total']) . $chg,
            '*Tagihan terbit:* ' . $inv['issued_count'] . ' (' . self::rp($inv['issued_amount']) . '), lunas ' . $inv['paid_count']
                . ' — koleksi ' . self::pct($inv['collection_rate']),
            '*Tunggakan:* ' . self::rp($ar['total_amount']) . ' dari ' . $ar['customer_count'] . ' pelanggan',
            '*Pelanggan:* aktif ' . $cu['active'] . ', baru ' . $cu['new'] . ', berhenti ' . $cu['stopped'] . ', isolir ' . $cu['isolir'],
            '*Tiket:* ' . $tk['opened'] . ' masuk, ' . $tk['closed'] . ' selesai, ' . $tk['open_now'] . ' masih terbuka',
        ];
        if (($d['incidents']['count'] ?? 0) > 0) $lines[] = '*Insiden:* ' . $d['incidents']['count'];
        if (!empty($d['network'])) {
            $n = $d['network'];
            $lines[] = '*Jaringan:* ' . $n['online'] . ' online, ' . $n['offline'] . ' offline' . ($n['suspect_odps'] > 0 ? ', ' . $n['suspect_odps'] . ' ODP dicurigai gangguan' : '');
        }
        if (!empty($d['highlights'])) {
            $lines[] = '';
            $lines[] = '*Sorotan:*';
            foreach ($d['highlights'] as $h) $lines[] = '- ' . $h;
        }
        $lines[] = '';
        $lines[] = 'Laporan lengkap (PDF, link berlaku ' . self::LINK_DAYS . ' hari):';
        $lines[] = $url;
        return implode("\n", $lines);
    }

    /**
     * Kirim laporan ke tujuan di pengaturan (WA &/atau email). Hasil per tujuan dicatat di sent_to;
     * status: sent (semua berhasil) / partial / failed (semua gagal / tidak ada tujuan).
     */
    public static function send(OwnerReportModel $r): OwnerReportModel
    {
        $cfg = self::settings();
        $results = [];
        $errors = [];

        try {
            self::ensurePdf($r);
        } catch (\Throwable $e) {
            $r->forceFill(['status' => 'failed', 'error' => Str::limit('PDF gagal dibuat: ' . $e->getMessage(), 1000, '')])->save();
            return $r;
        }

        $data = self::hydrate((array) $r->summary);
        $url = self::signedUrl($r);

        if ($cfg['send_wa']) {
            $numbers = self::parseNumbers($cfg['wa_numbers']);
            if ($numbers && !self::waReady()) {
                foreach ($numbers as $n) $results[] = ['channel' => 'wa', 'to' => $n, 'ok' => false, 'error' => 'WhatsApp/gateway belum aktif'];
            } elseif ($numbers) {
                $msg = self::waMessage($data, $url);
                $wa = app(WhatsappService::class);
                foreach ($numbers as $n) {
                    $ok = false;
                    try {
                        $ok = (bool) $wa->send($n, $msg);
                    } catch (\Throwable $e) {
                        Log::warning("[OwnerReport] WA {$n} gagal: " . $e->getMessage());
                    }
                    $results[] = ['channel' => 'wa', 'to' => $n, 'ok' => $ok];
                }
            }
        }

        if ($cfg['send_email']) {
            foreach (self::parseEmails($cfg['emails']) as $to) {
                $row = ['channel' => 'email', 'to' => $to, 'ok' => false];
                try {
                    Mail::to($to)->send(new OwnerReportMail($r, $data, $url));
                    $row['ok'] = true;
                } catch (\Throwable $e) {
                    Log::warning("[OwnerReport] email {$to} gagal: " . $e->getMessage());
                    $row['error'] = Str::limit($e->getMessage(), 200, '');
                }
                $results[] = $row;
            }
        }

        $ok = count(array_filter($results, fn ($x) => $x['ok']));
        if (!$results) {
            $status = 'failed';
            $errors[] = 'Tidak ada tujuan pengiriman (isi nomor WA / email dan aktifkan salurannya di pengaturan).';
        } elseif ($ok === count($results)) {
            $status = 'sent';
        } elseif ($ok > 0) {
            $status = 'partial';
        } else {
            $status = 'failed';
        }
        foreach ($results as $x) {
            if (!$x['ok']) $errors[] = strtoupper($x['channel'] === 'wa' ? 'WA' : 'Email') . ' ' . $x['to'] . ': ' . ($x['error'] ?? 'gagal terkirim');
        }

        $r->forceFill([
            'sent_to' => $results,
            'status'  => $status,
            'error'   => $errors ? Str::limit(implode('; ', $errors), 1000, '') : null,
        ])->save();
        return $r;
    }

    // ── Jadwal ───────────────────────────────────────────────────────────────

    /** Periode yang jatuh tempo dikirim hari ini menurut pengaturan (weekly_day / monthly_day). */
    public static function duePeriods(?Carbon $today = null): array
    {
        $today ??= now();
        $cfg = self::settings();
        $due = [];
        if ($cfg['weekly_enabled'] && (int) $today->dayOfWeekIso === (int) $cfg['weekly_day']) $due[] = 'weekly';
        if ($cfg['monthly_enabled'] && (int) $today->day === (int) $cfg['monthly_day']) $due[] = 'monthly';
        return $due;
    }

    /** Sudah ada laporan untuk periode terakhir yang lengkap ini (koneksi default)? */
    public static function exists(string $period, ?Carbon $end = null): bool
    {
        [$start] = self::range($period, $end);
        return OwnerReportModel::query()->where('period', self::normalizePeriod($period))
            ->whereDate('period_start', $start->toDateString())->exists();
    }
}
