<?php

namespace App\Http\Controllers;

use App\Exports\FinanceReportExport;
use App\Models\FinanceAccount;
use App\Models\FinanceTransaction;
use App\Models\Payment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;

class FinanceReportController extends Controller
{
    /** Ambil rentang tanggal dari request (default: bulan berjalan). */
    private function range(Request $request): array
    {
        $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : now()->startOfMonth();
        $to   = $request->filled('to')   ? Carbon::parse($request->to)->endOfDay()     : now()->endOfMonth();
        return [$from, $to];
    }

    private function fname(string $base, Carbon $from, Carbon $to): string
    {
        return $base . '-' . $from->format('Ymd') . '-' . $to->format('Ymd');
    }

    private function pdf(string $title, string $subtitle, array $tables, string $filename, string $orientation = 'portrait')
    {
        return Pdf::loadView('finance.reports.pdf', compact('title', 'subtitle', 'tables'))
            ->setPaper('a4', $orientation)
            ->download($filename . '.pdf');
    }

    private function excel(string $sheetTitle, array $headings, array $rows, string $filename)
    {
        return Excel::download(new FinanceReportExport($sheetTitle, $headings, $rows), $filename . '.xlsx');
    }

    // ── Laba Rugi ────────────────────────────────────────────────────────────
    public function labaRugi(Request $request)
    {
        [$from, $to] = $this->range($request);

        // Pendapatan usaha = pembayaran invoice (per metode).
        $invoiceByMethod = Payment::whereBetween('paid_at', [$from, $to])
            ->selectRaw('method, SUM(amount) as total')
            ->groupBy('method')->pluck('total', 'method');
        $invoiceIncome = (float) $invoiceByMethod->sum();

        // Pendapatan lain = ledger income per kategori (tanpa kategori exclude_from_pl, mis. Pelunasan Kasbon).
        $otherIncome = FinanceTransaction::income()->profitLoss()
            ->whereBetween('trx_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('category_id, SUM(amount) as total')->groupBy('category_id')
            ->with('category')->get()
            ->map(fn ($r) => ['name' => $r->category->name ?? 'Tanpa Kategori', 'total' => (float) $r->total]);
        $otherIncomeTotal = (float) $otherIncome->sum('total');

        // Beban per kategori (tanpa kategori exclude_from_pl, mis. Kasbon Karyawan).
        $expenses = FinanceTransaction::expense()->profitLoss()
            ->whereBetween('trx_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('category_id, SUM(amount) as total')->groupBy('category_id')
            ->with('category')->get()
            ->map(fn ($r) => ['name' => $r->category->name ?? 'Tanpa Kategori', 'total' => (float) $r->total])
            ->sortByDesc('total')->values();
        $expenseTotal = (float) $expenses->sum('total');

        $totalIncome = $invoiceIncome + $otherIncomeTotal;
        $net = $totalIncome - $expenseTotal;

        if ($request->filled('export')) {
            $methodLabels = ['cash' => 'Tunai', 'transfer' => 'Transfer', 'midtrans' => 'Midtrans', 'xendit' => 'Xendit', 'doku' => 'DOKU'];
            $periode = $from->translatedFormat('d M Y') . ' — ' . $to->translatedFormat('d M Y');
            $fname   = $this->fname('laba-rugi', $from, $to);

            $lines   = [];
            $lines[] = ['PENDAPATAN', null, 'section'];
            $lines[] = ['Pendapatan Usaha (pembayaran invoice)', $invoiceIncome, ''];
            foreach ($invoiceByMethod as $m => $v) $lines[] = ['   · ' . ($methodLabels[$m] ?? ucfirst($m)), (float) $v, ''];
            foreach ($otherIncome as $r)           $lines[] = [$r['name'], $r['total'], ''];
            $lines[] = ['Total Pendapatan', $totalIncome, 'total'];
            $lines[] = ['BEBAN / PENGELUARAN', null, 'section'];
            foreach ($expenses as $r)              $lines[] = [$r['name'], $r['total'], ''];
            $lines[] = ['Total Beban', $expenseTotal, 'total'];
            $lines[] = ['LABA / RUGI BERSIH', $net, 'grand'];

            if ($request->export === 'excel') {
                $rows = array_map(fn ($l) => [$l[0], $l[1] === null ? '' : $l[1]], $lines);
                return $this->excel('Laba Rugi', ['Keterangan', 'Jumlah'], $rows, $fname);
            }
            $tables = [[
                'headings' => ['Keterangan', 'Jumlah'],
                'align'    => [1 => 'r'],
                'rows'     => array_map(fn ($l) => ['cells' => [$l[0], $l[1] === null ? '' : format_currency($l[1])], 'class' => $l[2]], $lines),
            ]];
            return $this->pdf('Laporan Laba Rugi', $periode, $tables, $fname);
        }

        return view('finance.reports.laba-rugi', compact(
            'from', 'to', 'invoiceByMethod', 'invoiceIncome', 'otherIncome', 'otherIncomeTotal',
            'expenses', 'expenseTotal', 'totalIncome', 'net'
        ));
    }

    // ── Arus Kas ─────────────────────────────────────────────────────────────
    public function arusKas(Request $request)
    {
        [$from, $to] = $this->range($request);
        $beforeFrom = $from->copy()->subDay()->toDateString();
        $fromD = $from->toDateString();
        $toD   = $to->toDateString();

        $accounts = FinanceAccount::orderBy('sort_order')->orderBy('name')->get()->map(function ($acc) use ($beforeFrom, $fromD, $toD) {
            $opening = $acc->balance($beforeFrom);

            $in = (float) FinanceTransaction::where('type', 'income')->where('account_id', $acc->id)
                    ->whereBetween('trx_date', [$fromD, $toD])->sum('amount')
                + (float) FinanceTransaction::where('type', 'transfer')->where('to_account_id', $acc->id)
                    ->whereBetween('trx_date', [$fromD, $toD])->sum('amount');

            $out = (float) FinanceTransaction::where('type', 'expense')->where('account_id', $acc->id)
                    ->whereBetween('trx_date', [$fromD, $toD])->sum('amount')
                + (float) FinanceTransaction::where('type', 'transfer')->where('account_id', $acc->id)
                    ->whereBetween('trx_date', [$fromD, $toD])->sum('amount');

            return (object) [
                'account' => $acc,
                'opening' => $opening,
                'in'      => $in,
                'out'     => $out,
                'closing' => $opening + $in - $out,
            ];
        });

        $totalOpening = $accounts->sum('opening');
        $totalIn      = $accounts->sum('in');
        $totalOut     = $accounts->sum('out');
        $totalClosing = $accounts->sum('closing');

        if ($request->filled('export')) {
            $periode  = $from->translatedFormat('d M Y') . ' — ' . $to->translatedFormat('d M Y');
            $fname    = $this->fname('arus-kas', $from, $to);
            $headings = ['Akun', 'Saldo Awal', 'Kas Masuk', 'Kas Keluar', 'Saldo Akhir'];

            if ($request->export === 'excel') {
                $rows = $accounts->map(fn ($r) => [$r->account->name, $r->opening, $r->in, $r->out, $r->closing])->values()->all();
                $rows[] = ['TOTAL', $totalOpening, $totalIn, $totalOut, $totalClosing];
                return $this->excel('Arus Kas', $headings, $rows, $fname);
            }
            $rows = $accounts->map(fn ($r) => ['cells' => [
                $r->account->name, format_currency($r->opening), format_currency($r->in), format_currency($r->out), format_currency($r->closing),
            ], 'class' => ''])->values()->all();
            $rows[] = ['cells' => ['TOTAL', format_currency($totalOpening), format_currency($totalIn), format_currency($totalOut), format_currency($totalClosing)], 'class' => 'total'];
            $tables = [[
                'headings' => $headings,
                'align'    => [1 => 'r', 2 => 'r', 3 => 'r', 4 => 'r'],
                'rows'     => $rows,
            ]];
            return $this->pdf('Laporan Arus Kas', $periode, $tables, $fname, 'landscape');
        }

        return view('finance.reports.arus-kas', compact(
            'from', 'to', 'accounts', 'totalOpening', 'totalIn', 'totalOut', 'totalClosing'
        ));
    }

    // ── Laporan Pemasukan ────────────────────────────────────────────────────
    public function pemasukan(Request $request)
    {
        [$from, $to] = $this->range($request);

        $invoiceByMethod = Payment::whereBetween('paid_at', [$from, $to])
            ->selectRaw('method, COUNT(*) as cnt, SUM(amount) as total')
            ->groupBy('method')->get();
        $invoiceTotal = (float) $invoiceByMethod->sum('total');

        $otherByCategory = FinanceTransaction::income()
            ->whereBetween('trx_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('category_id, COUNT(*) as cnt, SUM(amount) as total')->groupBy('category_id')
            ->with('category')->get()
            ->map(fn ($r) => (object) [
                'name'  => $r->category->name ?? 'Tanpa Kategori',
                'cnt'   => (int) $r->cnt,
                'total' => (float) $r->total,
            ])->sortByDesc('total')->values();
        $otherTotal = (float) $otherByCategory->sum('total');

        $grandTotal = $invoiceTotal + $otherTotal;

        $entries = FinanceTransaction::income()
            ->whereBetween('trx_date', [$from->toDateString(), $to->toDateString()])
            ->with(['account', 'category'])
            ->orderByDesc('trx_date')->orderByDesc('id')->get();

        if ($request->filled('export')) {
            $methodLabels = ['cash' => 'Tunai', 'transfer' => 'Transfer', 'midtrans' => 'Midtrans', 'xendit' => 'Xendit', 'doku' => 'DOKU'];
            $periode = $from->translatedFormat('d M Y') . ' — ' . $to->translatedFormat('d M Y');
            $fname   = $this->fname('pemasukan', $from, $to);

            $sum   = [];
            $sum[] = ['PENDAPATAN INVOICE', null, 'section'];
            foreach ($invoiceByMethod as $r) $sum[] = [($methodLabels[$r->method] ?? ucfirst($r->method)) . ' (' . $r->cnt . 'x)', (float) $r->total, ''];
            $sum[] = ['PEMASUKAN LAIN', null, 'section'];
            foreach ($otherByCategory as $r) $sum[] = [$r->name . ' (' . $r->cnt . 'x)', (float) $r->total, ''];
            $sum[] = ['TOTAL PEMASUKAN', $grandTotal, 'grand'];

            if ($request->export === 'excel') {
                $rows = array_map(fn ($l) => [$l[0], $l[1] === null ? '' : $l[1]], $sum);
                return $this->excel('Pemasukan', ['Keterangan', 'Jumlah'], $rows, $fname);
            }
            $tables = [
                [
                    'heading'  => 'Ringkasan',
                    'headings' => ['Keterangan', 'Jumlah'],
                    'align'    => [1 => 'r'],
                    'rows'     => array_map(fn ($l) => ['cells' => [$l[0], $l[1] === null ? '' : format_currency($l[1])], 'class' => $l[2]], $sum),
                ],
                [
                    'heading'  => 'Rincian Pemasukan Lain',
                    'headings' => ['Tanggal', 'Keterangan', 'Kategori', 'Akun', 'Jumlah'],
                    'align'    => [4 => 'r'],
                    'rows'     => $entries->map(fn ($t) => ['cells' => [
                        $t->trx_date->format('d/m/Y'), $t->description ?: '-', $t->category->name ?? '-', $t->account->name ?? '-', format_currency($t->amount),
                    ], 'class' => ''])->all(),
                ],
            ];
            return $this->pdf('Laporan Pemasukan', $periode, $tables, $fname);
        }

        return view('finance.reports.pemasukan', compact(
            'from', 'to', 'invoiceByMethod', 'invoiceTotal', 'otherByCategory', 'otherTotal', 'grandTotal', 'entries'
        ));
    }

    // ── Laporan Pengeluaran ──────────────────────────────────────────────────
    public function pengeluaran(Request $request)
    {
        [$from, $to] = $this->range($request);
        $fromD = $from->toDateString();
        $toD   = $to->toDateString();

        $byCategory = FinanceTransaction::expense()
            ->whereBetween('trx_date', [$fromD, $toD])
            ->selectRaw('category_id, COUNT(*) as cnt, SUM(amount) as total')->groupBy('category_id')
            ->with('category')->get()
            ->map(fn ($r) => (object) [
                'name'  => $r->category->name ?? 'Tanpa Kategori',
                'cnt'   => (int) $r->cnt,
                'total' => (float) $r->total,
            ])->sortByDesc('total')->values();

        $byAccount = FinanceTransaction::expense()
            ->whereBetween('trx_date', [$fromD, $toD])
            ->selectRaw('account_id, SUM(amount) as total')->groupBy('account_id')
            ->with('account')->get()
            ->map(fn ($r) => (object) [
                'name'  => $r->account->name ?? '-',
                'total' => (float) $r->total,
            ])->sortByDesc('total')->values();

        $total = (float) $byCategory->sum('total');

        $entries = FinanceTransaction::expense()
            ->whereBetween('trx_date', [$fromD, $toD])
            ->with(['account', 'category'])
            ->orderByDesc('trx_date')->orderByDesc('id')->get();

        if ($request->filled('export')) {
            $periode = $from->translatedFormat('d M Y') . ' — ' . $to->translatedFormat('d M Y');
            $fname   = $this->fname('pengeluaran', $from, $to);

            if ($request->export === 'excel') {
                $headings = ['Tanggal', 'No', 'Keterangan', 'Kategori', 'Akun', 'Jumlah'];
                $rows = $entries->map(fn ($t) => [
                    $t->trx_date->format('Y-m-d'), $t->trx_number, $t->description ?: '', $t->category->name ?? '', $t->account->name ?? '', (float) $t->amount,
                ])->all();
                $rows[] = ['', '', '', '', 'TOTAL', $total];
                return $this->excel('Pengeluaran', $headings, $rows, $fname);
            }
            $tables = [
                [
                    'heading'  => 'Ringkasan per Kategori',
                    'headings' => ['Kategori', 'Jml', 'Total'],
                    'align'    => [1 => 'r', 2 => 'r'],
                    'rows'     => $byCategory->map(fn ($r) => ['cells' => [$r->name, $r->cnt, format_currency($r->total)], 'class' => ''])
                        ->push(['cells' => ['TOTAL', '', format_currency($total)], 'class' => 'total'])->all(),
                ],
                [
                    'heading'  => 'Rincian Pengeluaran',
                    'headings' => ['Tanggal', 'Keterangan', 'Kategori', 'Akun', 'Jumlah'],
                    'align'    => [4 => 'r'],
                    'rows'     => $entries->map(fn ($t) => ['cells' => [
                        $t->trx_date->format('d/m/Y'), $t->description ?: '-', $t->category->name ?? '-', $t->account->name ?? '-', format_currency($t->amount),
                    ], 'class' => ''])->all(),
                ],
            ];
            return $this->pdf('Laporan Pengeluaran', $periode, $tables, $fname);
        }

        return view('finance.reports.pengeluaran', compact(
            'from', 'to', 'byCategory', 'byAccount', 'total', 'entries'
        ));
    }
}
