<?php

namespace App\Http\Controllers;

use App\Exports\FinanceReportExport;
use App\Models\AccAccount;
use App\Models\AccJournal;
use App\Models\Payment;
use App\Services\AccountingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Finance → Akuntansi (kontrak v2 §9): Bagan Akun, Jurnal Umum (otomatis dari Transaksi Kas + manual),
 * Buku Besar, Neraca Saldo, Neraca, Laba Rugi. Basis kas — lihat App\Services\AccountingService.
 */
class AccountingController extends Controller
{
    public function __construct(private AccountingService $svc) {}

    // ── Helper laporan (pola FinanceReportController) ────────────────────────
    private function range(Request $request): array
    {
        try {
            $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : now()->startOfMonth();
            $to   = $request->filled('to')   ? Carbon::parse($request->to)->endOfDay()     : now()->endOfMonth();
        } catch (\Throwable) {
            [$from, $to] = [now()->startOfMonth(), now()->endOfMonth()];
        }
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }
        return [$from, $to];
    }

    private function asOf(Request $request): Carbon
    {
        try {
            return $request->filled('date') ? Carbon::parse($request->date)->startOfDay() : today();
        } catch (\Throwable) {
            return today();
        }
    }

    private function fname(string $base, Carbon $from, ?Carbon $to = null): string
    {
        return $base . '-' . $from->format('Ymd') . ($to ? '-' . $to->format('Ymd') : '');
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

    private static function periode(Carbon $from, Carbon $to): string
    {
        return $from->translatedFormat('d M Y') . ' — ' . $to->translatedFormat('d M Y');
    }

    /** Baris [label, nilai|null, class] → export Excel/PDF 2 kolom. */
    private function exportLines(Request $request, string $title, string $subtitle, array $lines, string $fname)
    {
        if ($request->export === 'excel') {
            $rows = array_map(fn ($l) => [$l[0], $l[1] === null ? '' : $l[1]], $lines);
            return $this->excel($title, ['Keterangan', 'Jumlah'], $rows, $fname);
        }
        $tables = [[
            'headings' => ['Keterangan', 'Jumlah'],
            'align'    => [1 => 'r'],
            'rows'     => array_map(fn ($l) => ['cells' => [$l[0], $l[1] === null ? '' : format_currency((float) $l[1])], 'class' => $l[2]], $lines),
        ]];
        return $this->pdf($title, $subtitle, $tables, $fname);
    }

    /** Baris tree → baris export ber-indentasi. */
    private static function treeLines(array $tree): array
    {
        $out = [];
        foreach ($tree['rows'] as $r) {
            $out[] = [str_repeat('   ', $r['depth'] + 1) . $r['account']->code . ' ' . $r['account']->name, $r['amount'], $r['header'] ? 'total' : ''];
        }
        return $out;
    }

    // ══ Bagan Akun ═══════════════════════════════════════════════════════════
    public function accounts(Request $request)
    {
        $all = AccAccount::with(['financeAccount', 'financeCategory'])->withCount('lines')->orderBy('code')->get();
        $bal = $this->svc->sums(null, null, true);

        $sections = [];
        foreach (AccAccount::TYPES as $type => $label) {
            $sections[$type] = ['label' => $label, 'tree' => $this->svc->tree($all, $type, $bal, true)];
        }
        $parents  = $all->filter(fn ($a) => !$a->finance_account_id && !$a->finance_category_id)->values();
        $unposted = $this->svc->unpostedCount();

        return view('finance.accounting.accounts', compact('sections', 'parents', 'unposted'));
    }

    private function accountRules(?AccAccount $a = null): array
    {
        return [
            'code'            => ['required', 'string', 'max:20', Rule::unique('acc_accounts', 'code')->ignore($a?->id)],
            'name'            => ['required', 'string', 'max:150'],
            'type'            => ['required', Rule::in(array_keys(AccAccount::TYPES))],
            'parent_id'       => ['nullable', 'integer', 'exists:acc_accounts,id'],
            'opening_balance' => ['nullable', 'numeric', 'between:-999999999999,999999999999'],
            'description'     => ['nullable', 'string', 'max:255'],
            'is_active'       => ['nullable', 'boolean'],
        ];
    }

    private function accountMessages(): array
    {
        return [
            'code.required' => 'Kode akun wajib diisi.',
            'code.unique'   => 'Kode akun sudah dipakai.',
            'name.required' => 'Nama akun wajib diisi.',
            'type.required' => 'Tipe akun wajib dipilih.',
            'type.in'       => 'Tipe akun tidak valid.',
        ];
    }

    /** Validasi induk: tipe sama, bukan diri sendiri / turunannya, bukan akun kas/kategori. */
    private function checkParent(?int $parentId, string $type, ?AccAccount $self = null): ?string
    {
        if (!$parentId) return null;
        $parent = AccAccount::find($parentId);
        if (!$parent) return 'Akun induk tidak ditemukan.';
        if ($parent->type !== $type) return 'Akun induk harus bertipe sama (' . (AccAccount::TYPES[$type] ?? $type) . ').';
        if ($parent->finance_account_id || $parent->finance_category_id) return 'Akun kas/kategori tidak bisa menjadi akun induk.';
        if ($self && in_array($parent->id, $this->svc->descendantIds($self), true)) return 'Akun induk tidak boleh akun itu sendiri atau sub-akunnya.';
        return null;
    }

    public function accountsStore(Request $request)
    {
        $data = $request->validate($this->accountRules(), $this->accountMessages());
        if ($err = $this->checkParent($data['parent_id'] ?? null, $data['type'])) {
            return back()->withInput()->withErrors(['parent_id' => $err]);
        }
        $opening = in_array($data['type'], ['ASSET', 'LIABILITY', 'EQUITY'], true) ? round((float) ($data['opening_balance'] ?? 0), 2) : 0;

        $acc = AccAccount::create([
            'code'            => trim($data['code']),
            'name'            => trim($data['name']),
            'type'            => $data['type'],
            'normal_balance'  => AccAccount::normalFor($data['type']),
            'parent_id'       => $data['parent_id'] ?? null,
            'opening_balance' => $opening,
            'description'     => $data['description'] ?? null,
            'is_active'       => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);
        $this->svc->syncOpening($acc);
        $this->svc->logAccount('create', $acc, "Akun {$acc->code} {$acc->name} dibuat");

        return redirect()->route('finance.accounting.accounts.index')->with('success', "Akun {$acc->code} {$acc->name} ditambahkan.");
    }

    public function accountsUpdate(Request $request, AccAccount $account)
    {
        // Akun kas: nama/status/saldo awal mengikuti Akun Kas & Bank finance — hanya kode yang bisa diubah.
        if ($account->finance_account_id) {
            $data = $request->validate([
                'code' => ['required', 'string', 'max:20', Rule::unique('acc_accounts', 'code')->ignore($account->id)],
            ], $this->accountMessages());
            $account->update(['code' => trim($data['code'])]);
            $this->svc->logAccount('update', $account, "Kode akun kas {$account->name} diubah menjadi {$account->code}");
            return redirect()->route('finance.accounting.accounts.index')
                ->with('success', 'Kode akun diperbarui. Nama & saldo awal akun kas diubah dari menu Akun Kas & Bank.');
        }

        $data = $request->validate($this->accountRules($account), $this->accountMessages());
        $type = $account->system_key ? $account->type : $data['type']; // tipe akun sistem dikunci
        if ($err = $this->checkParent($data['parent_id'] ?? null, $type, $account)) {
            return back()->withInput()->withErrors(['parent_id' => $err]);
        }
        if ($type !== $account->type && AccAccount::where('parent_id', $account->id)->where('type', '!=', $type)->exists()) {
            return back()->withInput()->withErrors(['type' => 'Akun punya sub-akun bertipe lain — ubah/pindahkan sub-akun dulu.']);
        }
        $opening = in_array($type, ['ASSET', 'LIABILITY', 'EQUITY'], true) && $account->system_key !== 'opening_equity'
            ? round((float) ($data['opening_balance'] ?? 0), 2) : 0;

        $account->update([
            'code'            => trim($data['code']),
            'name'            => trim($data['name']),
            'type'            => $type,
            'normal_balance'  => AccAccount::normalFor($type),
            'parent_id'       => $data['parent_id'] ?? null,
            'opening_balance' => $opening,
            'description'     => $data['description'] ?? null,
            'is_active'       => $request->boolean('is_active'),
        ]);
        $this->svc->syncOpening($account);
        $this->svc->logAccount('update', $account, "Akun {$account->code} {$account->name} diperbarui");

        return redirect()->route('finance.accounting.accounts.index')->with('success', "Akun {$account->code} {$account->name} diperbarui.");
    }

    public function accountsDestroy(AccAccount $account)
    {
        if ($account->system_key || $account->finance_account_id) {
            return back()->with('error', 'Akun sistem / akun kas tidak bisa dihapus. Nonaktifkan saja.');
        }
        if (AccAccount::where('parent_id', $account->id)->exists()) {
            return back()->with('error', 'Akun masih punya sub-akun.');
        }
        // Baris jurnal selain jurnal saldo awal VOID milik akun ini.
        $voidOpening = AccJournal::where('source_type', AccJournal::SOURCE_OPENING)->where('source_id', $account->id)
            ->where('status', 'VOID')->pluck('id')->all();
        $used = $account->lines()->when($voidOpening, fn ($q) => $q->whereNotIn('journal_id', $voidOpening))->exists();
        if ($used || abs((float) $account->opening_balance) >= 0.005) {
            return back()->with('error', 'Akun sudah dipakai di jurnal / punya saldo awal. Nonaktifkan saja.');
        }

        DB::transaction(function () use ($account, $voidOpening) {
            if ($voidOpening) AccJournal::whereIn('id', $voidOpening)->delete();
            $account->delete();
        });
        $this->svc->logAccount('delete', $account, "Akun {$account->code} {$account->name} dihapus");

        return back()->with('success', 'Akun dihapus.');
    }

    // ══ Jurnal Umum ══════════════════════════════════════════════════════════
    public function journals(Request $request)
    {
        [$from, $to] = $this->range($request);

        $q = AccJournal::with(['lines.account', 'createdBy'])
            ->whereBetween('journal_date', [$from->toDateString(), $to->toDateString()])
            ->when($request->filled('source'), fn ($w) => $w->where('source_type', $request->source))
            ->when($request->filled('status'), fn ($w) => $w->where('status', $request->status))
            ->when($request->filled('account_id'), fn ($w) => $w->whereHas('lines', fn ($l) => $l->where('account_id', (int) $request->account_id)))
            ->when($request->filled('search'), function ($w) use ($request) {
                $s = trim((string) $request->search);
                $w->where(fn ($x) => $x->where('journal_number', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%"));
            })
            ->orderByDesc('journal_date')->orderByDesc('id');

        if ($request->filled('export')) {
            $rows = [];
            foreach ((clone $q)->get() as $j) {
                foreach ($j->lines as $l) {
                    $rows[] = [$j->journal_date?->format('Y-m-d'), $j->journal_number, $j->description, $j->status_label,
                        $l->account?->code . ' ' . $l->account?->name, (float) $l->debit, (float) $l->credit, $l->memo];
                }
            }
            $fname = $this->fname('jurnal-umum', $from, $to);
            $headings = ['Tanggal', 'No. Jurnal', 'Keterangan', 'Status', 'Akun', 'Debit', 'Kredit', 'Memo'];
            if ($request->export === 'excel') {
                return $this->excel('Jurnal Umum', $headings, $rows, $fname);
            }
            $tables = [[
                'headings' => $headings,
                'align'    => [5 => 'r', 6 => 'r'],
                'rows'     => array_map(fn ($r) => ['cells' => [$r[0], $r[1], $r[2], $r[3], $r[4],
                    $r[5] > 0 ? format_currency($r[5]) : '', $r[6] > 0 ? format_currency($r[6]) : '', $r[7]], 'class' => ''], $rows),
            ]];
            return $this->pdf('Jurnal Umum', self::periode($from, $to), $tables, $fname, 'landscape');
        }

        $totals = (clone $q)->reorder()->where('status', 'POSTED')->selectRaw('COUNT(*) AS cnt, COALESCE(SUM(total), 0) AS total')->toBase()->first();
        $journals = $q->paginate(25)->withQueryString();
        $accounts = AccAccount::orderBy('code')->get(['id', 'code', 'name']);
        $unposted = $this->svc->unpostedCount();

        return view('finance.accounting.journals.index', compact('journals', 'from', 'to', 'accounts', 'totals', 'unposted'));
    }

    public function journalsCreate()
    {
        $accounts = $this->svc->postableAccounts();
        return view('finance.accounting.journals.create', compact('accounts'));
    }

    public function journalsStore(Request $request)
    {
        $data = $request->validate([
            'journal_date'       => ['required', 'date'],
            'description'        => ['required', 'string', 'max:255'],
            'lines'              => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['nullable', 'integer'],
            'lines.*.debit'      => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit'     => ['nullable', 'numeric', 'min:0'],
            'lines.*.memo'       => ['nullable', 'string', 'max:255'],
        ], [
            'journal_date.required' => 'Tanggal jurnal wajib diisi.',
            'description.required'  => 'Keterangan jurnal wajib diisi.',
            'lines.required'        => 'Isi minimal 2 baris jurnal.',
            'lines.min'             => 'Isi minimal 2 baris jurnal.',
            'lines.*.debit.min'     => 'Debit tidak boleh negatif.',
            'lines.*.credit.min'    => 'Kredit tidak boleh negatif.',
        ]);

        $journal = $this->svc->createManual($data, $request->user());

        return redirect()->route('finance.accounting.journals.show', $journal)->with('success', "Jurnal {$journal->journal_number} disimpan.");
    }

    public function journalsShow(AccJournal $journal)
    {
        $journal->load(['lines.account', 'createdBy']);
        $trx = $journal->source_type === AccJournal::SOURCE_FINANCE ? $journal->financeTransaction()->with(['account', 'toAccount', 'category'])->first() : null;
        $openingAccount = $journal->source_type === AccJournal::SOURCE_OPENING ? AccAccount::find($journal->source_id) : null;

        return view('finance.accounting.journals.show', compact('journal', 'trx', 'openingAccount'));
    }

    public function journalsVoid(Request $request, AccJournal $journal)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $this->svc->void($journal, $request->user(), $data['reason'] ?? null);

        return redirect()->route('finance.accounting.journals.show', $journal)->with('success', "Jurnal {$journal->journal_number} dibatalkan.");
    }

    // ══ Buku Besar ═══════════════════════════════════════════════════════════
    public function ledger(Request $request)
    {
        [$from, $to] = $this->range($request);
        $accounts = AccAccount::orderBy('code')->get();
        $account = $request->filled('account_id') ? $accounts->firstWhere('id', (int) $request->account_id) : null;
        $account ??= $accounts->first(fn ($a) => $a->finance_account_id) ?? $accounts->first();

        $data = $account ? $this->svc->ledger($account, $from->toDateString(), $to->toDateString()) : null;

        if ($request->filled('export') && $data) {
            $fname = $this->fname('buku-besar-' . str_replace(' ', '', $account->code), $from, $to);
            $headings = ['Tanggal', 'No. Jurnal', 'Keterangan', 'Debit', 'Kredit', 'Saldo'];
            $rows = [['', '', 'Saldo Awal', '', '', $data['opening']]];
            foreach ($data['rows'] as $r) {
                $rows[] = [Carbon::parse($r->journal_date)->format('Y-m-d'), $r->journal_number,
                    $r->description . ($r->memo ? ' — ' . $r->memo : ''), $r->debit, $r->credit, $r->balance];
            }
            $rows[] = ['', '', 'Total Mutasi / Saldo Akhir', $data['debit'], $data['credit'], $data['closing']];
            if ($request->export === 'excel') {
                return $this->excel('Buku Besar', $headings, $rows, $fname);
            }
            $last = count($rows) - 1;
            $tables = [[
                'heading'  => $account->code . ' ' . $account->name . ' (' . $account->type_label . ', saldo normal ' . ($account->normal_balance === 'DEBIT' ? 'Debit' : 'Kredit') . ')',
                'headings' => $headings,
                'align'    => [3 => 'r', 4 => 'r', 5 => 'r'],
                'rows'     => array_map(fn ($r, $i) => ['cells' => [$r[0], $r[1], $r[2],
                    $r[3] === '' ? '' : ($r[3] > 0 ? format_currency($r[3]) : ''),
                    $r[4] === '' ? '' : ($r[4] > 0 ? format_currency($r[4]) : ''),
                    format_currency((float) $r[5])], 'class' => ($i === 0 || $i === $last) ? 'total' : ''], $rows, array_keys($rows)),
            ]];
            return $this->pdf('Buku Besar', self::periode($from, $to), $tables, $fname, 'landscape');
        }

        return view('finance.accounting.ledger', compact('from', 'to', 'accounts', 'account', 'data'));
    }

    // ══ Neraca Saldo ═════════════════════════════════════════════════════════
    public function trialBalance(Request $request)
    {
        [$from, $to] = $this->range($request);
        $tb = $this->svc->trialBalance($from->toDateString(), $to->toDateString());

        if ($request->filled('export')) {
            $fname = $this->fname('neraca-saldo', $from, $to);
            $headings = ['Kode', 'Akun', 'Saldo Awal Debit', 'Saldo Awal Kredit', 'Mutasi Debit', 'Mutasi Kredit', 'Saldo Akhir Debit', 'Saldo Akhir Kredit'];
            $keys = ['open_d', 'open_c', 'mov_d', 'mov_c', 'close_d', 'close_c'];
            $rows = $tb['rows']->map(fn ($r) => array_merge([$r->account->code, $r->account->name], array_map(fn ($k) => $r->$k, $keys)))->all();
            $rows[] = array_merge(['', 'TOTAL'], array_map(fn ($k) => $tb['totals'][$k], $keys));
            if ($request->export === 'excel') {
                return $this->excel('Neraca Saldo', $headings, $rows, $fname);
            }
            $last = count($rows) - 1;
            $tables = [[
                'headings' => $headings,
                'align'    => [2 => 'r', 3 => 'r', 4 => 'r', 5 => 'r', 6 => 'r', 7 => 'r'],
                'rows'     => array_map(fn ($r, $i) => ['cells' => array_merge([$r[0], $r[1]],
                    array_map(fn ($v) => (float) $v > 0 ? format_currency((float) $v) : '', array_slice($r, 2))),
                    'class' => $i === $last ? 'grand' : ''], $rows, array_keys($rows)),
            ]];
            return $this->pdf('Neraca Saldo', self::periode($from, $to), $tables, $fname, 'landscape');
        }

        return view('finance.accounting.trial-balance', compact('from', 'to', 'tb'));
    }

    // ══ Neraca ═══════════════════════════════════════════════════════════════
    /** Informasi non-jurnal (basis kas): piutang invoice, hutang vendor, gaji terutang per tanggal. */
    private function infoRows(Carbon $asOf): array
    {
        $info = [];
        try {
            [, $p] = FinancePiutangController::summary($asOf);
            $info[] = ['key' => 'piutang', 'label' => 'Piutang Usaha — invoice belum lunas', 'sub' => number_format((int) $p['cnt']) . ' invoice, ' . number_format((int) $p['customers']) . ' pelanggan',
                'amount' => (float) $p['total'], 'group' => 'Aset', 'route' => 'finance.reports.piutang'];
        } catch (\Throwable $e) {
            report($e);
        }
        try {
            if ($h = FinancePiutangController::hutang($asOf)) {
                $info[] = ['key' => 'hutang', 'label' => 'Hutang Vendor — tagihan belum lunas', 'sub' => number_format((int) $h['cnt']) . ' tagihan',
                    'amount' => (float) $h['total'], 'group' => 'Kewajiban', 'route' => 'finance.bills.index'];
            }
        } catch (\Throwable $e) {
            report($e);
        }
        try {
            if ($g = FinancePayrollController::gajiTerutang($asOf)) {
                $info[] = ['key' => 'gaji', 'label' => 'Gaji Terutang — periode disetujui, belum dibayar', 'sub' => number_format((int) $g['cnt']) . ' periode',
                    'amount' => (float) $g['total'], 'group' => 'Kewajiban', 'route' => 'finance.payroll.index'];
            }
        } catch (\Throwable $e) {
            report($e);
        }
        return $info;
    }

    public function balanceSheet(Request $request)
    {
        $asOf = $this->asOf($request);
        $bs   = $this->svc->balanceSheet($asOf->toDateString());
        $info = $this->infoRows($asOf);

        if ($request->filled('export')) {
            $yearLabel = Carbon::parse($bs['year_start'])->year;
            $lines = [['ASET', null, 'section']];
            $lines = array_merge($lines, self::treeLines($bs['assets']));
            $lines[] = ['Total Aset', $bs['total_assets'], 'total'];
            $lines[] = ['KEWAJIBAN', null, 'section'];
            $lines = array_merge($lines, self::treeLines($bs['liabilities']));
            $lines[] = ['Total Kewajiban', $bs['total_liabilities'], 'total'];
            $lines[] = ['EKUITAS', null, 'section'];
            $lines = array_merge($lines, self::treeLines($bs['equity']));
            $lines[] = ['   Laba Ditahan (s/d ' . ($yearLabel - 1) . ', belum ditutup)', $bs['prior_earnings'], ''];
            $lines[] = ['   Laba Tahun Berjalan (' . $yearLabel . ')', $bs['current_earnings'], ''];
            $lines[] = ['Total Ekuitas', $bs['total_equity'], 'total'];
            $lines[] = ['TOTAL KEWAJIBAN + EKUITAS', $bs['total_le'], 'grand'];
            $lines[] = [$bs['balanced'] ? 'Neraca seimbang' : 'SELISIH (periksa jurnal)', $bs['difference'], 'total'];
            if ($info) {
                $lines[] = ['INFORMASI (NON-JURNAL, BASIS KAS)', null, 'section'];
                foreach ($info as $i) {
                    $lines[] = [$i['label'] . ' (' . $i['sub'] . ')', $i['amount'], ''];
                }
            }
            return $this->exportLines($request, 'Neraca', 'Per ' . $asOf->translatedFormat('d M Y'), $lines, 'neraca-' . $asOf->format('Ymd'));
        }

        return view('finance.accounting.balance-sheet', compact('asOf', 'bs', 'info'));
    }

    // ══ Laba Rugi ════════════════════════════════════════════════════════════
    public function incomeStatement(Request $request)
    {
        [$from, $to] = $this->range($request);
        $is = $this->svc->incomeStatement($from->toDateString(), $to->toDateString());

        // Informasi: pembayaran invoice pelanggan periode ini (tabel payments, belum tentu disetor ke Kas).
        $invoicePayments = null;
        try {
            $invoicePayments = (float) Payment::whereBetween('paid_at', [$from, $to])->sum('amount');
        } catch (\Throwable) {
            $invoicePayments = null;
        }

        if ($request->filled('export')) {
            $lines = [['PENDAPATAN', null, 'section']];
            $lines = array_merge($lines, self::treeLines($is['revenue']));
            $lines[] = ['Total Pendapatan', $is['revenue']['total'], 'total'];
            $lines[] = ['BEBAN', null, 'section'];
            $lines = array_merge($lines, self::treeLines($is['expense']));
            $lines[] = ['Total Beban', $is['expense']['total'], 'total'];
            $lines[] = ['LABA / RUGI BERSIH', $is['net'], 'grand'];
            if ($invoicePayments !== null) {
                $lines[] = ['INFORMASI (NON-JURNAL)', null, 'section'];
                $lines[] = ['Pembayaran invoice pelanggan periode ini (tabel pembayaran)', $invoicePayments, ''];
            }
            return $this->exportLines($request, 'Laba Rugi (Akuntansi)', self::periode($from, $to), $lines, $this->fname('laba-rugi-akuntansi', $from, $to));
        }

        return view('finance.accounting.income-statement', compact('from', 'to', 'is', 'invoicePayments'));
    }
}
