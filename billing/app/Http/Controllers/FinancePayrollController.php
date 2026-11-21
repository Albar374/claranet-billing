<?php

namespace App\Http\Controllers;

use App\Exports\FinanceReportExport;
use App\Models\FinanceAccount;
use App\Models\FinanceTransaction;
use App\Models\HrDepartment;
use App\Models\HrPayrollPeriod;
use App\Models\HrPayslip;
use App\Services\PayrollService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Finance → Pembayaran Gaji & Laporan Gaji.
 *
 * Periode gaji dihitung & disetujui oleh HR (menu Absensi → Penggajian). Finance hanya membayar
 * periode berstatus APPROVED: PayrollService::pay() membuat 1 transaksi pengeluaran kategori
 * "Gaji & Upah" (reference GAJI-YYYYMM) pada akun kas/bank terpilih dan menandai semua slip PAID,
 * sehingga otomatis masuk Laba Rugi, Arus Kas, Posisi Keuangan & Dashboard Finance.
 *
 * Laporan Gaji merekap slip per periode / departemen / komponen dan merekonsiliasi total neto
 * periode PAID dengan transaksi kas ber-reference GAJI-%.
 */
class FinancePayrollController extends Controller
{
    /** Label periode 'YYYY-MM' → "November 2026". */
    public static function periodLabel(?string $period): string
    {
        if (!$period || !preg_match('/^\d{4}-\d{2}$/', $period)) {
            return (string) $period;
        }
        try {
            return Carbon::createFromFormat('!Y-m', $period)->translatedFormat('F Y');
        } catch (\Throwable) {
            return $period;
        }
    }

    /** Judul periode sesuai tipe (REGULAR → "November 2026", THR/BONUS → "THR … · Maret 2026"). */
    public static function periodTitle(HrPayrollPeriod $p): string
    {
        return PayrollController::periodTitle($p);
    }

    /**
     * Transaksi kas per periode (kontrak v2 §8): GAJI-YYYYMM (+ -RB reimburse, -KB pelunasan kasbon)
     * atau THR-YYYYMM / BONUS-YYYYMM. Hasil: [period_id => Collection<FinanceTransaction>].
     */
    public static function cashTransactionsFor(Collection $periods): Collection
    {
        $refs = $periods->mapWithKeys(fn ($p) => [$p->id => PayrollController::cashReference($p)]);
        if ($refs->isEmpty()) {
            return collect();
        }
        $trxs = FinanceTransaction::with(['category', 'account'])
            ->where(function ($q) use ($refs) {
                foreach ($refs->unique() as $ref) {
                    $q->orWhere('reference', $ref)->orWhere('reference', 'like', $ref . '-%');
                }
            })
            ->orderBy('id')->get();

        return $refs->map(fn ($ref) => $trxs->filter(fn ($t) => $t->reference === $ref || str_starts_with((string) $t->reference, $ref . '-'))->values());
    }

    /** Efek kas bertanda (income +, expense −) dari kumpulan transaksi. */
    public static function signedTotal(Collection $trxs): float
    {
        return (float) $trxs->sum(fn ($t) => $t->type === 'income' ? (float) $t->amount : ($t->type === 'expense' ? -(float) $t->amount : 0));
    }

    /** Akun kas aktif + saldo terkini (pola form Bayar hutang vendor). */
    private function accountsWithBalance(): Collection
    {
        $accounts = FinanceAccount::active()->orderBy('sort_order')->orderBy('name')->get();
        foreach ($accounts as $acc) {
            $acc->current_balance = $acc->balance();
        }

        return $accounts;
    }

    // ── Pembayaran Gaji ──────────────────────────────────────────────────────
    public function index(Request $request)
    {
        // Siap bayar: semua periode APPROVED (biasanya sedikit, tanpa paginasi).
        $approved = HrPayrollPeriod::where('status', 'APPROVED')->orderBy('period')->get();

        // Riwayat dibayar.
        $paidQ = HrPayrollPeriod::where('status', 'PAID');
        if ($request->filled('year')) {
            $paidQ->where('period', 'like', (int) $request->year . '-%');
        }
        $paid = $paidQ->orderByDesc('period')->paginate(12)->withQueryString();

        // Transaksi kas & akun terkait (dimuat manual agar tidak bergantung relasi model).
        $periodIds = $approved->pluck('id')->merge($paid->getCollection()->pluck('id'))->all();
        $trxIds    = $paid->getCollection()->pluck('finance_transaction_id')->filter()->unique()->all();
        $acctIds   = $paid->getCollection()->pluck('finance_account_id')->filter()->unique()->all();
        $trxs      = $trxIds ? FinanceTransaction::whereIn('id', $trxIds)->get()->keyBy('id') : collect();
        $acctNames = $acctIds ? FinanceAccount::whereIn('id', $acctIds)->pluck('name', 'id') : collect();
        // Semua transaksi kas per periode dibayar (gaji + reimburse + pelunasan kasbon / THR / Bonus).
        $cashTrx   = self::cashTransactionsFor($paid->getCollection());

        // Jumlah slip tanpa data rekening (untuk peringatan sebelum transfer).
        $missingBank = $periodIds
            ? HrPayslip::whereIn('payroll_period_id', $periodIds)
                ->where('net', '>', 0)
                ->where(fn ($q) => $q->whereNull('bank_account_number')->orWhere('bank_account_number', '')
                    ->orWhereNull('bank_name')->orWhere('bank_name', ''))
                ->selectRaw('payroll_period_id, COUNT(*) AS c')
                ->groupBy('payroll_period_id')
                ->pluck('c', 'payroll_period_id')
            : collect();

        $summary = [
            'ready_count' => $approved->count(),
            'ready_total' => (float) $approved->sum('total_net'),
            'ready_emp'   => (int) $approved->sum('employee_count'),
            'paid_year'   => (float) HrPayrollPeriod::where('status', 'PAID')
                ->where('period', 'like', now()->year . '-%')->sum('total_net'),
        ];

        $accounts = $this->accountsWithBalance();

        return view('finance.payroll.index', compact(
            'approved', 'paid', 'trxs', 'acctNames', 'missingBank', 'summary', 'accounts', 'cashTrx'
        ));
    }

    /** Bayar periode APPROVED → PayrollService::pay (1 transaksi pengeluaran, slip PAID). */
    public function pay(Request $request, HrPayrollPeriod $period)
    {
        $data = $request->validate([
            'account_id' => 'required|exists:finance_accounts,id',
            'paid_at'    => 'required|date',
        ]);

        if ($period->status !== 'APPROVED') {
            return redirect()->route('finance.payroll.index')->with('error',
                $period->status === 'PAID'
                    ? 'Periode ' . self::periodTitle($period) . ' sudah dibayar.'
                    : 'Periode ' . self::periodTitle($period) . ' belum disetujui HR.');
        }

        try {
            $period = app(PayrollService::class)->pay($period, (int) $data['account_id'], $request->user(), $data['paid_at']);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            return redirect()->route('finance.payroll.index')
                ->with('error', 'Gagal membayar gaji: ' . $e->getMessage());
        }

        $trx = $period->finance_transaction_id ? FinanceTransaction::find($period->finance_transaction_id) : null;
        $acc = FinanceAccount::find($data['account_id']);
        // Transaksi kas lain yang ikut dibuat (reimburse -RB, pelunasan kasbon -KB).
        $all = self::cashTransactionsFor(collect([$period]))->get($period->id, collect());
        $numbers = $all->pluck('trx_number')->filter()->values();

        $redirect = redirect()->route('finance.payroll.index')
            ->with('success', 'Periode ' . self::periodTitle($period) . ' sebesar '
                . format_currency((float) $period->total_net) . ' dibayar'
                . ($numbers->count() > 1
                    ? ' — ' . $numbers->count() . ' transaksi kas: ' . $numbers->implode(', ')
                    : ($trx ? ' — transaksi kas ' . $trx->trx_number : '')) . '.')
            ->with('paid_trx', $trx?->trx_number);

        // Diizinkan walau saldo kurang, tetapi beri peringatan.
        if ($acc && $acc->balance() < 0) {
            $redirect->with('warning', 'Saldo akun ' . $acc->name . ' kini minus (' . format_currency($acc->balance()) . '). Periksa kembali pencatatan kas.');
        }

        return $redirect;
    }

    /** CSV transfer bank (1 baris per slip bernilai neto > 0). */
    public function transfer(HrPayrollPeriod $period)
    {
        if (!in_array($period->status, ['APPROVED', 'PAID'], true)) {
            return redirect()->route('finance.payroll.index')
                ->with('error', 'File transfer hanya tersedia untuk periode yang sudah disetujui.');
        }

        $label = self::periodTitle($period);
        $slips = HrPayslip::with('employee')
            ->where('payroll_period_id', $period->id)
            ->where('net', '>', 0)
            ->get()
            ->sortBy(fn ($s) => mb_strtolower($s->employee->full_name ?? ''))
            ->values();

        $filename = 'transfer-' . strtolower(PayrollController::cashReference($period)) . '.csv';

        return response()->streamDownload(function () use ($slips, $label, $period) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
            fputcsv($out, ['No', 'Nama', 'Kode Karyawan', 'Bank', 'No Rekening', 'Atas Nama', 'Nominal Neto', 'Keterangan', 'Status Data']);
            $i = 0;
            foreach ($slips as $s) {
                $emp    = $s->employee;
                $bank   = $s->bank_name ?: ($emp->bank_name ?? '');
                $norek  = $s->bank_account_number ?: ($emp->bank_account_number ?? '');
                $holder = $s->bank_account_holder ?: ($emp->bank_account_holder ?? '');
                $flag   = [];
                if (trim((string) $bank) === '')   $flag[] = 'bank kosong';
                if (trim((string) $norek) === '')  $flag[] = 'no rekening kosong';
                if (trim((string) $holder) === '') $flag[] = 'atas nama kosong';
                fputcsv($out, [
                    ++$i,
                    $emp->full_name ?? '-',
                    $emp->employee_code ?? '',
                    $bank,
                    // Prefix ' agar Excel tidak mengubah no rekening jadi notasi ilmiah.
                    $norek !== '' ? "'" . $norek : '',
                    $holder,
                    (int) round((float) $s->net),
                    (($period->type ?? 'REGULAR') === 'REGULAR' ? 'Gaji ' : '') . $label,
                    $flag ? 'DATA BANK KURANG: ' . implode(', ', $flag) : 'OK',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ── Laporan Gaji ─────────────────────────────────────────────────────────
    public function report(Request $request)
    {
        $valid = fn ($v) => is_string($v) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v);
        $from  = $valid($request->from) ? $request->from : now()->startOfYear()->format('Y-m');
        $to    = $valid($request->to) ? $request->to : now()->format('Y-m');
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $deptId = $request->filled('department_id') ? (int) $request->department_id : null;
        $status = array_key_exists((string) $request->status, HrPayrollPeriod::STATUSES) ? (string) $request->status : null;

        $periods = HrPayrollPeriod::whereBetween('period', [$from, $to])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderBy('period')
            ->when(HrPayrollPeriod::hasTypeColumn(), fn ($q) => $q->orderByRaw("CASE type WHEN 'REGULAR' THEN 0 WHEN 'THR' THEN 1 ELSE 2 END"))
            ->get();

        $slips = $periods->isEmpty() ? collect() : HrPayslip::with(['employee.department'])
            ->whereIn('payroll_period_id', $periods->pluck('id'))
            ->when($deptId, fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $deptId)))
            ->get();
        $byPeriod = $slips->groupBy('payroll_period_id');

        // Per periode (dihitung dari slip agar filter departemen berlaku).
        $periodRows = $periods->map(function ($p) use ($byPeriod) {
            $s = $byPeriod->get($p->id, collect());
            return (object) [
                'period'     => $p,
                'label'      => self::periodTitle($p),
                'employees'  => $s->count(),
                'gross'      => (float) $s->sum('gross'),
                'deductions' => (float) $s->sum('total_deductions'),
                'net'        => (float) $s->sum('net'),
            ];
        })->filter(fn ($r) => !$deptId || $r->employees > 0)->values();

        $totals = [
            'employees'  => $slips->pluck('employee_id')->unique()->count(),
            'slips'      => $slips->count(),
            'gross'      => (float) $slips->sum('gross'),
            'deductions' => (float) $slips->sum('total_deductions'),
            'net'        => (float) $slips->sum('net'),
        ];

        // Per departemen.
        $deptRows = $slips->groupBy(fn ($s) => $s->employee->department_id ?? 0)
            ->map(fn ($g, $id) => (object) [
                'name'       => $g->first()->employee->department->name ?? 'Tanpa Departemen',
                'employees'  => $g->pluck('employee_id')->unique()->count(),
                'gross'      => (float) $g->sum('gross'),
                'deductions' => (float) $g->sum('total_deductions'),
                'net'        => (float) $g->sum('net'),
            ])->sortByDesc('net')->values();

        // Komponen teratas (Σ earnings / deductions per kode; komponen COMP_<id> digabung per label).
        $earn = [];
        $ded  = [];
        $add  = function (array &$bucket, $item) {
            $code  = (string) ($item['code'] ?? '');
            $label = (string) ($item['label'] ?? $code);
            $key   = ($code === '' || str_starts_with($code, 'COMP_')) ? 'L:' . mb_strtolower($label) : $code;
            $bucket[$key] ??= ['label' => $label, 'amount' => 0.0, 'count' => 0];
            $bucket[$key]['amount'] += (float) ($item['amount'] ?? 0);
            $bucket[$key]['count']++;
        };
        foreach ($slips as $s) {
            foreach ((array) $s->earnings as $it) {
                if (is_array($it)) $add($earn, $it);
            }
            foreach ((array) $s->deductions as $it) {
                if (is_array($it)) $add($ded, $it);
            }
            foreach ((array) $s->adjustments as $it) {
                if (!is_array($it)) continue;
                $amt = (float) ($it['amount'] ?? 0);
                if ($amt > 0) {
                    $add($earn, ['code' => 'ADJ_PLUS', 'label' => 'Penyesuaian (tambahan)', 'amount' => $amt]);
                } elseif ($amt < 0) {
                    $add($ded, ['code' => 'ADJ_MINUS', 'label' => 'Penyesuaian (potongan)', 'amount' => abs($amt)]);
                }
            }
        }
        $sortTop    = fn (array $b) => collect($b)->map(fn ($x) => (object) $x)->sortByDesc('amount')->values();
        $earnings   = $sortTop($earn);
        $deductions = $sortTop($ded);

        // Rekap per karyawan sepanjang rentang.
        $empRows = $slips->groupBy('employee_id')->map(fn ($g) => (object) [
            'name'       => $g->first()->employee->full_name ?? '(karyawan terhapus)',
            'code'       => $g->first()->employee->employee_code ?? '',
            'department' => $g->first()->employee->department->name ?? '-',
            'slips'      => $g->count(),
            'gross'      => (float) $g->sum('gross'),
            'deductions' => (float) $g->sum('total_deductions'),
            'net'        => (float) $g->sum('net'),
        ])->sortBy(fn ($r) => mb_strtolower($r->name))->values();

        $recon = self::reconcile($from, $to);

        $departments = HrDepartment::orderBy('name')->get();
        $deptName    = $deptId ? ($departments->firstWhere('id', $deptId)->name ?? null) : null;
        $rangeLabel  = self::periodLabel($from) . ($from !== $to ? ' – ' . self::periodLabel($to) : '');

        if ($request->filled('export')) {
            return $this->export($request->export, compact(
                'rangeLabel', 'deptName', 'periodRows', 'totals', 'deptRows', 'earnings', 'deductions', 'empRows', 'recon', 'from', 'to'
            ));
        }

        return view('finance.reports.gaji', compact(
            'from', 'to', 'deptId', 'status', 'departments', 'deptName', 'rangeLabel',
            'periodRows', 'totals', 'deptRows', 'earnings', 'deductions', 'empRows', 'recon'
        ));
    }

    /**
     * Rekonsiliasi (kontrak v2 §8): untuk setiap periode PAID dalam rentang (REGULAR/THR/BONUS),
     * Σ transaksi kas ber-reference '<REF>' / '<REF>-%' bertanda (expense −, income +) harus = −total_net.
     * REF = GAJI-YYYYMM (+ -RB reimburse, -KB pelunasan kasbon) / THR-YYYYMM / BONUS-YYYYMM.
     * `trx_total` = arus kas keluar bersih (positif) agar sebanding dengan `paid_net`.
     */
    public static function reconcile(string $from, string $to): array
    {
        $paidPeriods = HrPayrollPeriod::where('status', 'PAID')
            ->whereBetween('period', [$from, $to])->get();
        $paidNet = (float) $paidPeriods->sum('total_net');

        $byPeriod = self::cashTransactionsFor($paidPeriods);
        $all      = $byPeriod->flatten(1);
        $trxTotal = -self::signedTotal($all);
        $trxCount = $all->count();

        // Periode yang tidak cocok (untuk ditampilkan).
        $mismatch = $paidPeriods->filter(function ($p) use ($byPeriod) {
            $net = -self::signedTotal($byPeriod->get($p->id, collect()));
            return abs($net - (float) $p->total_net) >= 0.5;
        })->map(fn ($p) => self::periodTitle($p))->values()->all();

        $diff = round($trxTotal - $paidNet, 2);

        return [
            'paid_net'  => $paidNet,
            'trx_total' => $trxTotal,
            'trx_count' => $trxCount,
            'diff'      => $diff,
            'synced'    => abs($diff) < 0.5 && !$mismatch,
            'mismatch'  => $mismatch,
            'expense'   => (float) $all->where('type', 'expense')->sum('amount'),
            'income'    => (float) $all->where('type', 'income')->sum('amount'),
        ];
    }

    private function export(string $type, array $d)
    {
        $fname    = 'laporan-gaji-' . $d['from'] . ($d['from'] !== $d['to'] ? '_' . $d['to'] : '');
        $subtitle = 'Periode ' . $d['rangeLabel'] . ($d['deptName'] ? ' · Departemen ' . $d['deptName'] : '')
            . ' · ' . $d['totals']['employees'] . ' karyawan · ' . $d['totals']['slips'] . ' slip';
        $statuses = HrPayrollPeriod::STATUSES;
        $recon    = $d['recon'];
        $reconTxt = $recon['synced']
            ? 'Tersinkron'
            : 'Selisih ' . format_currency($recon['diff']);

        if ($type === 'excel') {
            $rows   = [];
            $rows[] = ['PER PERIODE', '', '', '', '', ''];
            foreach ($d['periodRows'] as $r) {
                $rows[] = [$r->label, $statuses[$r->period->status] ?? $r->period->status, $r->employees, $r->gross, $r->deductions, $r->net];
            }
            $rows[] = ['TOTAL', '', $d['totals']['slips'], $d['totals']['gross'], $d['totals']['deductions'], $d['totals']['net']];
            $rows[] = ['', '', '', '', '', ''];
            $rows[] = ['PER DEPARTEMEN', '', '', '', '', ''];
            foreach ($d['deptRows'] as $r) {
                $rows[] = [$r->name, '', $r->employees, $r->gross, $r->deductions, $r->net];
            }
            $rows[] = ['', '', '', '', '', ''];
            $rows[] = ['KOMPONEN PENDAPATAN', '', 'Jumlah Slip', 'Total', '', ''];
            foreach ($d['earnings'] as $c) {
                $rows[] = [$c->label, '', $c->count, $c->amount, '', ''];
            }
            $rows[] = ['KOMPONEN POTONGAN', '', 'Jumlah Slip', 'Total', '', ''];
            foreach ($d['deductions'] as $c) {
                $rows[] = [$c->label, '', $c->count, $c->amount, '', ''];
            }
            $rows[] = ['', '', '', '', '', ''];
            $rows[] = ['PER KARYAWAN', 'Departemen', 'Jumlah Slip', 'Bruto', 'Potongan', 'Neto'];
            foreach ($d['empRows'] as $r) {
                $rows[] = [trim($r->name . ($r->code ? ' (' . $r->code . ')' : '')), $r->department, $r->slips, $r->gross, $r->deductions, $r->net];
            }
            $rows[] = ['', '', '', '', '', ''];
            $rows[] = ['REKONSILIASI', 'Neto PAID', $recon['paid_net'], 'Kas keluar bersih GAJI-/THR-/BONUS-', $recon['trx_total'], $reconTxt];

            return Excel::download(
                new FinanceReportExport('Laporan Gaji', ['Keterangan', 'Status / Info', 'Karyawan / Slip', 'Bruto', 'Potongan', 'Neto'], $rows),
                $fname . '.xlsx'
            );
        }

        $m      = fn ($v) => format_currency((float) $v);
        $tables = [];

        $pr = $d['periodRows']->map(fn ($r) => ['cells' => [
            $r->label, $statuses[$r->period->status] ?? $r->period->status, $r->employees, $m($r->gross), $m($r->deductions), $m($r->net),
        ], 'class' => ''])->all();
        $pr[] = ['cells' => ['TOTAL', '', $d['totals']['slips'], $m($d['totals']['gross']), $m($d['totals']['deductions']), $m($d['totals']['net'])], 'class' => 'total'];
        $tables[] = ['heading' => 'Rekap per Periode', 'headings' => ['Periode', 'Status', 'Karyawan', 'Bruto', 'Potongan', 'Neto'],
                     'align' => [2 => 'r', 3 => 'r', 4 => 'r', 5 => 'r'], 'rows' => $pr];

        $tables[] = ['heading' => 'Rekap per Departemen', 'headings' => ['Departemen', 'Karyawan', 'Bruto', 'Potongan', 'Neto'],
                     'align' => [1 => 'r', 2 => 'r', 3 => 'r', 4 => 'r'],
                     'rows' => $d['deptRows']->map(fn ($r) => ['cells' => [$r->name, $r->employees, $m($r->gross), $m($r->deductions), $m($r->net)], 'class' => ''])->all()];

        $tables[] = ['heading' => 'Komponen Pendapatan', 'headings' => ['Komponen', 'Jumlah Slip', 'Total'], 'align' => [1 => 'r', 2 => 'r'],
                     'rows' => $d['earnings']->map(fn ($c) => ['cells' => [$c->label, $c->count, $m($c->amount)], 'class' => ''])->all()];
        $tables[] = ['heading' => 'Komponen Potongan', 'headings' => ['Komponen', 'Jumlah Slip', 'Total'], 'align' => [1 => 'r', 2 => 'r'],
                     'rows' => $d['deductions']->map(fn ($c) => ['cells' => [$c->label, $c->count, $m($c->amount)], 'class' => ''])->all()];

        $tables[] = ['heading' => 'Rekap per Karyawan', 'headings' => ['Karyawan', 'Departemen', 'Slip', 'Bruto', 'Potongan', 'Neto'],
                     'align' => [2 => 'r', 3 => 'r', 4 => 'r', 5 => 'r'],
                     'rows' => $d['empRows']->map(fn ($r) => ['cells' => [
                         trim($r->name . ($r->code ? ' (' . $r->code . ')' : '')), $r->department, $r->slips, $m($r->gross), $m($r->deductions), $m($r->net),
                     ], 'class' => ''])->all()];

        $tables[] = ['heading' => 'Rekonsiliasi Kas', 'headings' => ['Keterangan', 'Jumlah'], 'align' => [1 => 'r'], 'rows' => [
            ['cells' => ['Total neto periode Dibayar (seluruh departemen)', $m($recon['paid_net'])], 'class' => ''],
            ['cells' => ['Pengeluaran kas GAJI-/THR-/BONUS- (termasuk -RB reimburse)', $m($recon['expense'])], 'class' => ''],
            ['cells' => ['Pemasukan kas pelunasan kasbon (-KB)', $m($recon['income'])], 'class' => ''],
            ['cells' => ['Kas keluar bersih (' . $recon['trx_count'] . ' transaksi)', $m($recon['trx_total'])], 'class' => ''],
            ['cells' => ['Status', $reconTxt], 'class' => 'grand'],
        ]];

        return Pdf::loadView('finance.reports.pdf', ['title' => 'Laporan Gaji', 'subtitle' => $subtitle, 'tables' => $tables])
            ->setPaper('a4', 'landscape')
            ->download($fname . '.pdf');
    }

    // ── Ringkasan untuk Dashboard Finance & Posisi Keuangan ─────────────────
    /** Strip "Gaji" di Dashboard Finance; null bila tabel belum ada / error. */
    public static function dashboardSummary(): ?array
    {
        try {
            if (!Schema::hasTable('hr_payroll_periods')) {
                return null;
            }
            $last = HrPayrollPeriod::regular()->orderByDesc('period')->first()
                ?? HrPayrollPeriod::orderByDesc('period')->first();
            if (!$last) {
                return null;
            }
            $ready = HrPayrollPeriod::where('status', 'APPROVED');

            return [
                'period'       => $last->period,
                'label'        => self::periodLabel($last->period),
                'status'       => $last->status,
                'status_label' => HrPayrollPeriod::STATUSES[$last->status] ?? $last->status,
                'net'          => (float) $last->total_net,
                'employees'    => (int) $last->employee_count,
                'ready_count'  => (clone $ready)->count(),
                'ready_total'  => (float) (clone $ready)->sum('total_net'),
            ];
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }

    /**
     * Gaji terutang per tanggal acuan: periode sudah disetujui (approved_at ≤ tanggal) tetapi belum
     * dibayar pada tanggal itu. Null bila tabel belum ada.
     */
    public static function gajiTerutang(Carbon $asOf): ?array
    {
        try {
            if (!Schema::hasTable('hr_payroll_periods')) {
                return null;
            }
            $d = $asOf->toDateString();
            $q = HrPayrollPeriod::whereIn('status', ['APPROVED', 'PAID'])
                ->where(fn ($w) => $w->whereNull('approved_at')->orWhereDate('approved_at', '<=', $d))
                ->where(fn ($w) => $w->where('status', 'APPROVED')
                    ->orWhere(fn ($x) => $x->whereNotNull('paid_at')->whereDate('paid_at', '>', $d)));

            return [
                'cnt'     => (clone $q)->count(),
                'total'   => (float) (clone $q)->sum('total_net'),
                'periods' => (clone $q)->orderBy('period')->pluck('period')->map(fn ($p) => self::periodLabel($p))->all(),
            ];
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }
}
