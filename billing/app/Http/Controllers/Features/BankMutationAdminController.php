<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\CompanyContext;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\BankMutation\BankMutation;
use App\Support\Features\BankMutation\BankMutationException;
use App\Support\Features\BankMutation\Mutation;
use App\Support\Features\BankMutation\MutationLog;
use App\Support\Features\BankMutation\MutationParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin: Mutasi Bank — antrian tinjau (kandidat ganda / tak ada kandidat), cocokkan manual, abaikan,
 * impor CSV / tempel, input manual, pengaturan (rekening, rahasia webhook, jendela hari, kode unik,
 * penanganan kelebihan), log audit.
 * Permission: bank-mutations.index (lihat); aksi tulis wajib bank-mutations.index.edit
 * (menu.access untuk route *.store/*.update + dicek ulang di sini).
 */
class BankMutationAdminController extends Controller
{
    private const EXPORT_MAX = 50000;

    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'bank-mutations.index.edit');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Mutasi Bank.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Mutasi Bank belum ada. Jalankan php artisan migrate.');
    }

    private function ready(): bool
    {
        return BankMutation::hasTable(BankMutation::CONN, 'bank_mutations') && BankMutation::hasTable(BankMutation::CONN, 'bank_mutation_logs');
    }

    public function index(Request $request)
    {
        if (!$this->ready()) return $this->notReady();

        $tab = (string) $request->input('tab', 'review');
        $q = $this->filteredQuery($request);
        $mutations = $q->orderByDesc('mutation_date')->orderByDesc('id')->paginate(25)->withQueryString();

        $monthStart = now()->startOfMonth();
        $summary = [
            'open'          => Mutation::whereIn('status', ['review', 'unmatched'])->count(),
            'matched_today' => Mutation::where('status', 'matched')->where('matched_at', '>=', now()->startOfDay())->count(),
            'auto_month'    => Mutation::where('status', 'matched')->where('match_type', 'auto')->where('matched_at', '>=', $monthStart)->count(),
            'amount_month'  => (float) Mutation::where('status', 'matched')->where('matched_at', '>=', $monthStart)->sum('paid_amount'),
        ];
        $logs = MutationLog::orderByDesc('id')->limit(20)->get();

        $settings = [
            'bank_mutation_enabled'        => BankMutation::enabled(),
            'bank_mutation_auto_match'     => BankMutation::autoMatch(),
            'bank_mutation_notify'         => BankMutation::notifyEnabled(),
            'bank_mutation_window_days'    => BankMutation::windowDays(),
            'bank_mutation_code_max'       => BankMutation::maxCode(),
            'bank_mutation_extra_handling' => BankMutation::extraHandling(),
            'bank_mutation_note'           => (string) setting('bank_mutation_note', ''),
            'has_secret'                   => BankMutation::secret() !== null,
        ];
        $accounts = BankMutation::accounts();
        $codesReady = BankMutation::hasTable(DB::getDefaultConnection(), 'invoice_transfer_codes');
        $canManage = $this->canManage();
        $webhookUrl = route('webhook.bank-mutation');

        return view('features.bank-mutation.admin.index', compact(
            'mutations', 'summary', 'logs', 'settings', 'accounts', 'canManage', 'tab', 'webhookUrl', 'codesReady'
        ));
    }

    /** Query daftar mutasi sesuai filter halaman (tab + pencarian) — dipakai index & ekspor. */
    private function filteredQuery(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $q = Mutation::query();
        match ((string) $request->input('tab', 'review')) {
            'matched' => $q->where('status', 'matched'),
            'ignored' => $q->where('status', 'ignored'),
            'all'     => null,
            default   => $q->whereIn('status', ['review', 'unmatched']),
        };
        if ($s = trim((string) $request->input('search'))) {
            $num = MutationParser::parseAmount($s);
            $q->where(function ($w) use ($s, $num) {
                $w->where('description', 'like', "%{$s}%")
                    ->orWhere('invoice_number', 'like', "%{$s}%")
                    ->orWhere('customer_name', 'like', "%{$s}%");
                if ($num !== null && $num > 0) $w->orWhere('amount', abs($num));
            });
        }
        return $q;
    }

    private static function companyLabel(?string $conn): string
    {
        if ($conn === null || $conn === '') return '';
        try {
            $id = $conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A;
            return (string) (CompanyContext::nameFor($id) ?? $conn);
        } catch (\Throwable) {
            return $conn;
        }
    }

    /** Ekspor Excel daftar mutasi + status cocok (filter sama dengan halaman: tab & pencarian). */
    public function export(Request $request)
    {
        if (!$this->ready()) return $this->notReady();
        @set_time_limit(300);

        $headings = ['ID', 'Tanggal Mutasi', 'Sumber', 'Bank', 'Rekening', 'Nominal', 'Keterangan', 'Status', 'Jenis Cocok',
            'Perusahaan Invoice', 'No. Invoice', 'Pelanggan', 'Masuk ke Invoice', 'Selisih', 'Penanganan Selisih',
            'Jumlah Kandidat', 'Catatan', 'Dicocokkan Pada', 'Dicatat Pada'];
        $rows = [];
        foreach ($this->filteredQuery($request)->orderByDesc('mutation_date')->orderByDesc('id')->limit(self::EXPORT_MAX)->cursor() as $m) {
            $rows[] = [
                $m->id, $m->mutation_date, $m->source, $m->bank, $m->account, (float) $m->amount, $m->description,
                Mutation::STATUS_LABELS[$m->status] ?? $m->status,
                $m->match_type === 'auto' ? 'Otomatis' : ($m->match_type === 'manual' ? 'Manual' : ''),
                self::companyLabel($m->invoice_connection), $m->invoice_number, $m->customer_name,
                $m->paid_amount !== null ? (float) $m->paid_amount : null,
                $m->extra_amount !== null ? (float) $m->extra_amount : null,
                match ($m->extra_handling) { 'saldo' => 'Masuk saldo', 'ignore' => 'Diabaikan', default => (string) $m->extra_handling },
                is_array($m->candidates) ? count($m->candidates) : 0,
                $m->note, $m->matched_at, $m->created_at,
            ];
        }

        return Excel::download(new RowsExport('Mutasi Bank', $headings, $rows), 'mutasi-bank-' . now()->format('Ymd-His') . '.xlsx');
    }

    /** Ekspor Excel log audit Mutasi Bank (opsional ?from=&to= tanggal). */
    public function exportLog(Request $request)
    {
        if (!$this->ready()) return $this->notReady();
        @set_time_limit(300);

        $q = MutationLog::query();
        foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
            if (!$request->filled($k)) continue;
            try {
                $d = \Carbon\Carbon::parse((string) $request->input($k));
                $q->where('created_at', $op, $k === 'from' ? $d->startOfDay() : $d->endOfDay());
            } catch (\Throwable) {
            }
        }
        $rows = [];
        foreach ($q->orderByDesc('id')->limit(self::EXPORT_MAX)->cursor() as $log) {
            $rows[] = [
                $log->created_at, $log->action, $log->bank_mutation_id, $log->user_name ?? 'sistem', $log->message,
                is_array($log->data) && $log->data ? json_encode($log->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
            ];
        }

        return Excel::download(new RowsExport('Log Mutasi Bank', ['Waktu', 'Aksi', 'Mutasi #', 'Pengguna', 'Pesan', 'Data'], $rows),
            'log-mutasi-bank-' . now()->format('Ymd-His') . '.xlsx');
    }

    /** Template CSV impor mutasi (format yang dibaca MutationParser::parseText). */
    public function template()
    {
        $csv = "tanggal;keterangan;nominal;tipe;rekening\n"
            . "28/11/2026 09:15;TRSF E-BANKING CR BUDI SANTOSO;150.123;CR;1234567890\n"
            . "28/11/2026 10:02;SETORAN TUNAI SITI;200.456;CR;1234567890\n"
            . "28/11/2026 11:30;BIAYA ADM;15.000;DB;1234567890\n";
        return response("\xEF\xBB\xBF" . $csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template-mutasi-bank.csv"',
        ]);
    }

    public function show(int $mutation)
    {
        if (!$this->ready()) return $this->notReady();
        $m = Mutation::findOrFail($mutation);
        // Kandidat dihitung ulang supaya status invoice terkini (kandidat tersimpan bisa basi).
        $candidates = $m->isOpen() ? BankMutation::findCandidates((float) $m->amount, $m->mutation_date ?? $m->created_at) : ($m->candidates ?? []);
        $logs = MutationLog::where('bank_mutation_id', $m->id)->orderByDesc('id')->get();
        $canManage = $this->canManage();
        $currentConn = DB::getDefaultConnection();

        return view('features.bank-mutation.admin.show', compact('m', 'candidates', 'logs', 'canManage', 'currentConn'));
    }

    /** Cari invoice terbuka di perusahaan aktif (AJAX) untuk pencocokan manual. */
    public function invoices(Request $request)
    {
        if (!$this->ready()) return response()->json([]);
        return response()->json(BankMutation::searchInvoices((string) $request->input('q'), DB::getDefaultConnection()));
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'bank_mutation_window_days'    => 'required|integer|min:1|max:60',
            'bank_mutation_code_max'       => 'required|integer|min:10|max:999',
            'bank_mutation_extra_handling' => 'required|in:ignore,saldo',
            'bank_mutation_note'           => 'nullable|string|max:500',
            'webhook_secret'               => 'nullable|string|min:8|max:200',
            'accounts'                     => 'nullable|array|max:10',
            'accounts.*.bank'              => 'nullable|string|max:50',
            'accounts.*.number'            => 'nullable|string|max:40',
            'accounts.*.name'              => 'nullable|string|max:100',
        ]);

        $g = 'bank_mutation';
        foreach ([
            'bank_mutation_enabled'    => 'Mutasi Bank aktif',
            'bank_mutation_auto_match' => 'Cocokkan otomatis (1 kandidat)',
            'bank_mutation_notify'     => 'Notifikasi pelanggan saat transfer cocok',
        ] as $key => $label) {
            Setting::set($key, $request->boolean($key) ? '1' : '0', $label, 'boolean', $g);
        }
        Setting::set('bank_mutation_window_days', (string) $data['bank_mutation_window_days'], 'Jendela pencocokan (hari)', 'number', $g);
        Setting::set('bank_mutation_code_max', (string) $data['bank_mutation_code_max'], 'Kode unik maksimum', 'number', $g);
        Setting::set('bank_mutation_extra_handling', $data['bank_mutation_extra_handling'], 'Penanganan kelebihan transfer', 'text', $g);
        Setting::set('bank_mutation_note', trim((string) ($data['bank_mutation_note'] ?? '')), 'Catatan instruksi transfer', 'text', $g);
        BankMutation::saveAccounts($data['accounts'] ?? []);

        $secretMsg = '';
        if ($request->boolean('clear_secret')) {
            Setting::setSecret(BankMutation::SECRET_KEY, '', 'Rahasia webhook Mutasi Bank', $g);
            $secretMsg = ' Rahasia webhook dihapus (webhook menolak semua kiriman).';
        } elseif (trim((string) ($data['webhook_secret'] ?? '')) !== '') {
            Setting::setSecret(BankMutation::SECRET_KEY, (string) $data['webhook_secret'], 'Rahasia webhook Mutasi Bank', $g);
            $secretMsg = ' Rahasia webhook diperbarui.';
        }

        BankMutation::log(null, 'settings', 'Pengaturan Mutasi Bank diubah' . ($secretMsg !== '' ? ' (rahasia webhook diubah)' : ''), [
            'enabled' => $request->boolean('bank_mutation_enabled'), 'auto_match' => $request->boolean('bank_mutation_auto_match'),
            'window_days' => (int) $data['bank_mutation_window_days'], 'extra_handling' => $data['bank_mutation_extra_handling'],
        ], auth()->user());

        return back()->with('success', 'Pengaturan Mutasi Bank disimpan.' . $secretMsg);
    }

    /** Impor CSV / tempel teks mutasi (internet banking). Baris debit dilewati. */
    public function import(Request $request)
    {
        $this->authorizeManage();
        if (!$this->ready()) return $this->notReady();
        $request->validate([
            'text' => 'nullable|string|max:500000',
            'file' => 'nullable|file|mimes:csv,txt|max:2048',
        ]);
        $text = (string) $request->input('text', '');
        if ($request->hasFile('file')) $text = (string) file_get_contents($request->file('file')->getRealPath());
        if (trim($text) === '') return back()->with('error', 'Isi teks mutasi atau unggah file CSV.');

        $rows = MutationParser::parseText($text);
        if (!$rows) return back()->with('error', 'Tidak ada baris mutasi yang terbaca. Format: tanggal;keterangan;nominal;tipe(CR/DB).');

        $sum = BankMutation::ingest($rows, 'import', auth()->user(), 'CR');
        BankMutation::log(null, 'import', "Impor {$sum['received']} baris: {$sum['credit']} kredit baru, {$sum['matched']} cocok otomatis, "
            . "{$sum['debit_skipped']} debit dilewati, {$sum['duplicate']} duplikat, {$sum['invalid']} tidak valid", array_diff_key($sum, ['ids' => 1]), auth()->user());

        return redirect()->route('bank-mutations.index')->with('success',
            "Impor selesai: {$sum['credit']} mutasi kredit baru ({$sum['matched']} cocok otomatis, " . ($sum['review'] + $sum['unmatched'])
            . " perlu ditinjau). {$sum['debit_skipped']} debit dilewati, {$sum['duplicate']} duplikat, {$sum['invalid']} baris tidak valid.");
    }

    /** Input satu mutasi kredit secara manual (mis. dari notifikasi SMS bank). */
    public function storeManual(Request $request)
    {
        $this->authorizeManage();
        if (!$this->ready()) return $this->notReady();
        $data = $request->validate([
            'date'        => 'required|date',
            'amount'      => 'required|numeric|min:1|max:1000000000',
            'description' => 'nullable|string|max:500',
            'account'     => 'nullable|string|max:60',
        ]);
        $sum = BankMutation::ingest([[
            'id' => 'man:' . Str::uuid(), 'date' => $data['date'], 'amount' => (float) $data['amount'], 'type' => 'CR',
            'description' => (string) ($data['description'] ?? ''), 'account' => $data['account'] ?? null,
        ]], 'manual', auth()->user());
        $id = $sum['ids'][0] ?? null;
        $msg = $sum['matched'] ? 'Mutasi dicatat dan langsung cocok otomatis.' : 'Mutasi dicatat — perlu ditinjau.';
        return $id ? redirect()->route('bank-mutations.show', $id)->with('success', $msg) : back()->with('error', 'Mutasi gagal dicatat.');
    }

    public function match(Request $request, int $mutation)
    {
        $this->authorizeManage();
        $m = Mutation::findOrFail($mutation);
        $data = $request->validate([
            'conn'           => 'nullable|string|max:20',
            'invoice_id'     => 'nullable|integer',
            'invoice_number' => 'nullable|string|max:60',
            'extra_handling' => 'nullable|in:default,ignore,saldo',
        ]);

        $current = DB::getDefaultConnection();
        $conn = (string) ($data['conn'] ?? '') !== '' ? (string) $data['conn'] : $current;
        // Perusahaan lain hanya boleh bila invoice itu memang kandidat nominal mutasi ini.
        if ($conn !== $current) {
            $isCandidate = collect(BankMutation::findCandidates((float) $m->amount, $m->mutation_date ?? $m->created_at))
                ->contains(fn ($c) => $c['conn'] === $conn && (int) $c['invoice_id'] === (int) ($data['invoice_id'] ?? 0));
            if (!$isCandidate) return back()->with('error', 'Invoice perusahaan lain hanya bisa dipilih dari daftar kandidat.');
        }

        $invoiceId = (int) ($data['invoice_id'] ?? 0);
        if ($invoiceId <= 0 && trim((string) ($data['invoice_number'] ?? '')) !== '') {
            $invoiceId = (int) \App\Models\Invoice::on($conn)->where('invoice_number', trim($data['invoice_number']))->value('id');
        }
        if ($invoiceId <= 0) return back()->with('error', 'Pilih invoice yang akan dicocokkan.');

        $handling = ($data['extra_handling'] ?? 'default') === 'default' ? null : $data['extra_handling'];
        try {
            $payment = BankMutation::applyPayment($m, $conn, $invoiceId, auth()->user(), 'manual', $handling);
        } catch (BankMutationException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error("[BankMutation] cocok manual mutasi #{$m->id} gagal: " . $e->getMessage());
            return back()->with('error', 'Gagal mencatat pembayaran: ' . $e->getMessage());
        }
        return redirect()->route('bank-mutations.show', $m->id)->with('success', "Mutasi dicocokkan — pembayaran {$payment->payment_number} tercatat.");
    }

    public function ignore(Request $request, int $mutation)
    {
        $this->authorizeManage();
        $m = Mutation::findOrFail($mutation);
        $data = $request->validate(['reason' => 'nullable|string|max:200']);
        try {
            BankMutation::ignore($m, auth()->user(), trim((string) ($data['reason'] ?? '')));
        } catch (BankMutationException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Mutasi diabaikan.');
    }

    public function rematch(int $mutation)
    {
        $this->authorizeManage();
        $m = Mutation::findOrFail($mutation);
        $status = BankMutation::rematch($m, auth()->user());
        return back()->with($status === 'matched' ? 'success' : 'info',
            'Hasil cocokkan ulang: ' . (Mutation::STATUS_LABELS[$status] ?? $status) . '.');
    }
}
