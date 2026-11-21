<?php

namespace App\Services;

use App\Models\AccAccount;
use App\Models\AccJournal;
use App\Models\AccJournalLine;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Akuntansi double-entry (kontrak HR × Finance v2 §9) — BASIS KAS.
 *
 * Jurnal otomatis dibuat dari buku Transaksi Kas (finance_transactions):
 *  - income   → Dr Kas (akun)        / Cr akun kategori (pendapatan)
 *  - expense  → Dr akun kategori     / Cr Kas (akun)
 *  - transfer → Dr Kas tujuan        / Cr Kas asal
 * Kategori "Kasbon Karyawan" (expense) → Dr Piutang Karyawan; "Pelunasan Kasbon" (income) → Cr Piutang Karyawan.
 * Akun kas (anak 1-1000) & akun kategori (anak 4-1000 / 5-1000) dibuat otomatis bila belum ada.
 *
 * Saldo awal akun (opening_balance; akun kas = opening_balance Akun Kas & Bank finance) dijurnal
 * sebagai jurnal "opening" lawan 3-9000 Saldo Awal, dan SELALU ikut dalam saldo per tanggal berapa pun
 * (sama dengan FinanceAccount::balance yang selalu memasukkan saldo awal).
 *
 * Pendapatan invoice pelanggan (tabel payments) & hutang vendor (finance_bills) baru masuk jurnal saat
 * kas benar-benar diterima/dibayar lewat Transaksi Kas; sisa piutang/hutang ditampilkan di Neraca sebagai
 * informasi (non-jurnal).
 */
class AccountingService
{
    /** Nama kategori kasbon (perbandingan huruf kecil) → akun Piutang Karyawan. */
    public const EMPLOYEE_LOAN_CATEGORIES = ['kasbon karyawan', 'pelunasan kasbon'];

    /** COA default: [code, name, type, system_key, description]. Sama dengan seeder migration 230001. */
    public const DEFAULT_ACCOUNTS = [
        ['1-1000', 'Kas & Bank',                       'ASSET',     'cash_bank',             'Induk akun kas/bank — anak akun dibuat otomatis per Akun Kas & Bank finance'],
        ['1-1200', 'Piutang Usaha',                    'ASSET',     'accounts_receivable',   'Piutang pelanggan (jurnal manual). Neraca juga menampilkan sisa invoice belum lunas sebagai informasi'],
        ['1-1300', 'Piutang Karyawan',                 'ASSET',     'employee_receivable',   'Kasbon karyawan: pencairan (Dr) & pelunasan/potong gaji (Cr)'],
        ['2-1000', 'Hutang Usaha',                     'LIABILITY', 'accounts_payable',      'Hutang vendor (jurnal manual). Neraca juga menampilkan tagihan vendor belum lunas sebagai informasi'],
        ['2-1100', 'Hutang Gaji',                      'LIABILITY', 'salary_payable',        null],
        ['2-1200', 'Hutang BPJS & PPh21',              'LIABILITY', 'tax_payable',           null],
        ['3-1000', 'Modal',                            'EQUITY',    'equity',                null],
        ['3-2000', 'Laba Ditahan',                     'EQUITY',    'retained_earnings',     null],
        ['3-9000', 'Saldo Awal',                       'EQUITY',    'opening_equity',        'Lawan saldo awal akun (opening balance)'],
        ['4-1000', 'Pendapatan',                       'REVENUE',   'revenue',               'Induk akun pendapatan — anak akun dibuat otomatis per kategori pemasukan'],
        ['4-9999', 'Pendapatan Lain (Tanpa Kategori)', 'REVENUE',   'uncategorized_income',  'Pemasukan kas tanpa kategori'],
        ['5-1000', 'Beban',                            'EXPENSE',   'expense',               'Induk akun beban — anak akun dibuat otomatis per kategori pengeluaran'],
        ['5-9999', 'Beban Lain (Tanpa Kategori)',      'EXPENSE',   'uncategorized_expense', 'Pengeluaran kas tanpa kategori'],
    ];

    /** Akun sistem yang menjadi induk (header) akun otomatis. */
    private const HEADER_KEYS = ['cash_bank', 'revenue', 'expense'];

    /** Cache akun sistem per request (system_key => AccAccount). */
    private array $systemCache = [];

    // ══ Bagan akun ═══════════════════════════════════════════════════════════

    /** Pastikan akun sistem default ada (idempoten). */
    public function ensureDefaults(): void
    {
        foreach (self::DEFAULT_ACCOUNTS as [$code, $name, $type, $key, $desc]) {
            if (AccAccount::where('system_key', $key)->exists()) {
                continue;
            }
            if (AccAccount::where('code', $code)->exists()) {
                $code = $this->nextCode(substr($code, 0, 2) . '9', 3);
            }
            AccAccount::create([
                'code' => $code, 'name' => $name, 'type' => $type, 'normal_balance' => AccAccount::normalFor($type),
                'system_key' => $key, 'is_active' => true, 'opening_balance' => 0, 'description' => $desc,
            ]);
        }
        $this->systemCache = [];
    }

    public function systemAccount(string $key): AccAccount
    {
        if (isset($this->systemCache[$key])) {
            return $this->systemCache[$key];
        }
        $acc = AccAccount::where('system_key', $key)->first();
        if (!$acc) {
            $this->ensureDefaults();
            $acc = AccAccount::where('system_key', $key)->firstOrFail();
        }
        return $this->systemCache[$key] = $acc;
    }

    /** Kode berikutnya: $prefix + nomor urut $width digit (mis. '1-11' + '01' → 1-1101). */
    public function nextCode(string $prefix, int $width): string
    {
        $max = 0;
        foreach (AccAccount::where('code', 'like', $prefix . '%')->pluck('code') as $c) {
            $suffix = substr((string) $c, strlen($prefix));
            if ($suffix !== '' && ctype_digit($suffix) && strlen($suffix) === $width) {
                $max = max($max, (int) $suffix);
            }
        }
        do {
            $max++;
            $code = $prefix . str_pad((string) $max, $width, '0', STR_PAD_LEFT);
        } while (AccAccount::where('code', $code)->exists());

        return $code;
    }

    /** Akun kas/bank (anak 1-1000) untuk Akun Kas & Bank finance; dibuat bila belum ada. */
    public function cashAccount(int $financeAccountId): ?AccAccount
    {
        $acc = AccAccount::where('finance_account_id', $financeAccountId)->first();
        if ($acc) {
            return $acc;
        }
        $fa = FinanceAccount::find($financeAccountId);
        return $fa ? $this->syncFinanceAccount($fa) : null;
    }

    /** Buat/sinkronkan akun kas dari Akun Kas & Bank finance (nama, status, saldo awal) + jurnal saldo awal. */
    public function syncFinanceAccount(FinanceAccount $fa): AccAccount
    {
        $acc = AccAccount::where('finance_account_id', $fa->id)->first();
        $attrs = [
            'name'            => mb_substr((string) $fa->name, 0, 150),
            'is_active'       => (bool) $fa->is_active,
            'opening_balance' => round((float) $fa->opening_balance, 2),
        ];
        if (!$acc) {
            $acc = AccAccount::create($attrs + [
                'code'               => $this->nextCode('1-11', 2),
                'type'               => 'ASSET',
                'normal_balance'     => 'DEBIT',
                'parent_id'          => $this->systemAccount('cash_bank')->id,
                'finance_account_id' => $fa->id,
                'description'        => 'Akun Kas & Bank finance (' . $fa->type_label . ')',
            ]);
        } else {
            $acc->fill($attrs);
            if ($acc->isDirty()) {
                $acc->save();
            }
        }
        $this->syncOpening($acc, $fa->created_at?->toDateString());

        return $acc;
    }

    /**
     * Akun Kas & Bank finance dihapus (hanya bisa bila tanpa transaksi) → FK akun kas COA menjadi null.
     * Akun kas otomatis yang kehilangan tautan dinonaktifkan & jurnal saldo awalnya di-VOID.
     */
    public function releaseDeletedFinanceAccounts(): void
    {
        $orphans = AccAccount::whereNull('finance_account_id')
            ->where('parent_id', $this->systemAccount('cash_bank')->id)
            ->where('description', 'like', 'Akun Kas & Bank finance%')
            ->get();
        foreach ($orphans as $a) {
            $a->update(['opening_balance' => 0, 'is_active' => false]);
            $this->syncOpening($a);
        }
    }

    public function isEmployeeLoanCategory(?FinanceCategory $c): bool
    {
        return $c !== null && in_array(mb_strtolower(trim((string) $c->name)), self::EMPLOYEE_LOAN_CATEGORIES, true);
    }

    /**
     * Akun lawan untuk kategori transaksi kas. Kasbon → Piutang Karyawan; tanpa kategori → akun
     * "Tanpa Kategori"; lainnya → akun yang tertaut ke kategori (dibuat otomatis sebagai anak 4-1000/5-1000).
     */
    public function categoryAccount(?FinanceCategory $c, string $trxType): AccAccount
    {
        if ($c === null) {
            return $this->systemAccount($trxType === 'income' ? 'uncategorized_income' : 'uncategorized_expense');
        }
        if ($this->isEmployeeLoanCategory($c)) {
            return $this->systemAccount('employee_receivable');
        }
        $acc = AccAccount::where('finance_category_id', $c->id)->first();
        if ($acc) {
            return $acc;
        }
        $income = $c->type === 'income';
        $type   = $income ? 'REVENUE' : 'EXPENSE';

        return AccAccount::create([
            'code'                => $this->nextCode($income ? '4-1' : '5-1', 3),
            'name'                => mb_substr((string) $c->name, 0, 150),
            'type'                => $type,
            'normal_balance'      => AccAccount::normalFor($type),
            'parent_id'           => $this->systemAccount($income ? 'revenue' : 'expense')->id,
            'finance_category_id' => $c->id,
            'is_active'           => true,
            'opening_balance'     => 0,
            'description'         => 'Kategori ' . ($income ? 'pemasukan' : 'pengeluaran') . ' finance',
        ]);
    }

    /** Akun yang boleh dipakai di jurnal manual: aktif, bukan akun kas (diisi lewat Transaksi Kas), bukan induk. */
    public function postableAccounts(): Collection
    {
        $parents = AccAccount::whereNotNull('parent_id')->distinct()->pluck('parent_id')->map(fn ($v) => (int) $v)->all();

        return AccAccount::active()->whereNull('finance_account_id')
            ->when($parents, fn ($q) => $q->whereNotIn('id', $parents))
            ->orderBy('code')->get();
    }

    /** Akun punya anak (induk/header). */
    public function hasChildren(AccAccount $a): bool
    {
        return AccAccount::where('parent_id', $a->id)->exists();
    }

    // ══ Jurnal otomatis dari Transaksi Kas ═══════════════════════════════════

    /**
     * Posting (idempoten) jurnal satu transaksi kas: dibuat bila belum ada, baris ditulis ulang bila
     * transaksi berubah, VOID bila transaksi tidak lagi bisa dijurnal (nominal 0 / akun hilang).
     */
    public function postFinanceTransaction(FinanceTransaction $t): ?AccJournal
    {
        try {
            return $this->doPost($t);
        } catch (UniqueConstraintViolationException) {
            // Balapan dengan proses lain (observer vs rebuild / nomor jurnal sama) — ulang sekali.
            return $this->doPost($t);
        }
    }

    private function doPost(FinanceTransaction $t): ?AccJournal
    {
        return DB::transaction(function () use ($t) {
            $journal = AccJournal::where('source_type', AccJournal::SOURCE_FINANCE)
                ->where('source_id', $t->id)->lockForUpdate()->first();

            $lines = $this->linesFor($t);
            if (!$lines) {
                if ($journal && $journal->status !== 'VOID') {
                    $journal->update(['status' => 'VOID']);
                }
                return $journal;
            }

            $date = $t->trx_date ? Carbon::parse($t->trx_date)->toDateString() : now()->toDateString();
            if (!$journal) {
                $journal = new AccJournal([
                    'journal_number' => AccJournal::generateNumber($date),
                    'source_type'    => AccJournal::SOURCE_FINANCE,
                    'source_id'      => $t->id,
                    'created_by'     => $t->created_by,
                ]);
            }
            $journal->fill([
                'journal_date' => $date,
                'description'  => $this->trxDescription($t),
                'status'       => 'POSTED',
                'total'        => round((float) $t->amount, 2),
            ]);
            $journal->save();

            $journal->lines()->delete();
            foreach ($lines as $l) {
                $journal->lines()->create($l);
            }

            return $journal;
        });
    }

    /** Transaksi kas dihapus → jurnalnya VOID (baris tetap disimpan untuk jejak audit). */
    public function voidFinanceTransaction(int $transactionId): void
    {
        AccJournal::where('source_type', AccJournal::SOURCE_FINANCE)->where('source_id', $transactionId)
            ->where('status', '!=', 'VOID')->update(['status' => 'VOID', 'updated_at' => now()]);
    }

    /** Baris jurnal [account_id, debit, credit, memo] untuk transaksi kas; [] bila tidak bisa dijurnal. */
    public function linesFor(FinanceTransaction $t): array
    {
        $amount = round((float) $t->amount, 2);
        if ($amount <= 0 || !$t->account_id) {
            return [];
        }
        $cash = $this->cashAccount((int) $t->account_id);
        if (!$cash) {
            return [];
        }
        $memo = $this->trxMemo($t);

        if ($t->type === 'transfer') {
            $to = $t->to_account_id ? $this->cashAccount((int) $t->to_account_id) : null;
            if (!$to || $to->id === $cash->id) {
                return [];
            }
            return [
                ['account_id' => $to->id,   'debit' => $amount, 'credit' => 0, 'memo' => $memo],
                ['account_id' => $cash->id, 'debit' => 0, 'credit' => $amount, 'memo' => $memo],
            ];
        }

        $category = $t->category_id ? FinanceCategory::find($t->category_id) : null;
        if ($t->type === 'income') {
            $counter = $this->categoryAccount($category, 'income');
            return [
                ['account_id' => $cash->id,    'debit' => $amount, 'credit' => 0, 'memo' => $memo],
                ['account_id' => $counter->id, 'debit' => 0, 'credit' => $amount, 'memo' => $memo],
            ];
        }
        if ($t->type === 'expense') {
            $counter = $this->categoryAccount($category, 'expense');
            return [
                ['account_id' => $counter->id, 'debit' => $amount, 'credit' => 0, 'memo' => $memo],
                ['account_id' => $cash->id,    'debit' => 0, 'credit' => $amount, 'memo' => $memo],
            ];
        }

        return [];
    }

    private function trxDescription(FinanceTransaction $t): string
    {
        $label = FinanceTransaction::TYPES[$t->type] ?? ucfirst((string) $t->type);
        $text  = trim((string) $t->description);
        if ($text === '' && $t->category_id) {
            $text = (string) (FinanceCategory::whereKey($t->category_id)->value('name') ?? '');
        }
        $desc = $label . ($text !== '' ? ': ' . $text : '') . ' (' . $t->trx_number . ')';

        return mb_substr($desc, 0, 255);
    }

    private function trxMemo(FinanceTransaction $t): ?string
    {
        $parts = array_filter([trim((string) $t->reference), trim((string) $t->description)], fn ($v) => $v !== '');
        $memo = implode(' · ', $parts);
        return $memo !== '' ? mb_substr($memo, 0, 255) : null;
    }

    // ══ Saldo awal ═══════════════════════════════════════════════════════════

    /**
     * Jurnal saldo awal akun (source 'opening', source_id = acc_accounts.id) lawan 3-9000 Saldo Awal.
     * Saldo positif = sisi saldo normal akun. Saldo 0 → jurnal opening (bila ada) di-VOID.
     */
    public function syncOpening(AccAccount $a, ?string $date = null): ?AccJournal
    {
        $journal = AccJournal::where('source_type', AccJournal::SOURCE_OPENING)->where('source_id', $a->id)->first();
        $amount  = round((float) $a->opening_balance, 2);

        if ($a->system_key === 'opening_equity' || abs($amount) < 0.005 || in_array($a->type, ['REVENUE', 'EXPENSE'], true)) {
            if ($journal && $journal->status !== 'VOID') {
                $journal->update(['status' => 'VOID']);
            }
            return $journal;
        }

        $equity = $this->systemAccount('opening_equity');
        $abs    = abs($amount);
        // Akun di sisi debit bila (saldo normal DEBIT & positif) atau (saldo normal KREDIT & negatif).
        $accountDebit = ($a->normal_balance === 'DEBIT') === ($amount > 0);
        $lines = [
            ['account_id' => $a->id,      'debit' => $accountDebit ? $abs : 0, 'credit' => $accountDebit ? 0 : $abs, 'memo' => 'Saldo awal'],
            ['account_id' => $equity->id, 'debit' => $accountDebit ? 0 : $abs, 'credit' => $accountDebit ? $abs : 0, 'memo' => 'Saldo awal ' . $a->code],
        ];

        return DB::transaction(function () use ($journal, $a, $abs, $lines, $date) {
            $d = $journal?->journal_date?->toDateString() ?? $date ?? $a->created_at?->toDateString() ?? now()->toDateString();
            if (!$journal) {
                $journal = new AccJournal([
                    'journal_number' => AccJournal::generateNumber($d),
                    'source_type'    => AccJournal::SOURCE_OPENING,
                    'source_id'      => $a->id,
                    'journal_date'   => $d,
                ]);
            }
            $journal->fill([
                'description' => mb_substr('Saldo awal ' . $a->code . ' ' . $a->name, 0, 255),
                'status'      => 'POSTED',
                'total'       => $abs,
            ]);
            $journal->save();
            $journal->lines()->delete();
            foreach ($lines as $l) {
                $journal->lines()->create($l);
            }
            return $journal;
        });
    }

    // ══ Jurnal manual ════════════════════════════════════════════════════════

    /**
     * Buat jurnal manual. $data: journal_date, description, lines[{account_id, debit, credit, memo}].
     * Wajib seimbang (Σ debit = Σ kredit > 0), minimal 2 baris, tiap baris satu sisi saja.
     */
    public function createManual(array $data, ?User $by = null): AccJournal
    {
        $postable = $this->postableAccounts()->keyBy('id');
        $lines = [];
        $errors = [];
        foreach (array_values((array) ($data['lines'] ?? [])) as $i => $l) {
            $debit  = round((float) ($l['debit'] ?? 0), 2);
            $credit = round((float) ($l['credit'] ?? 0), 2);
            $accId  = (int) ($l['account_id'] ?? 0);
            if ($accId === 0 && $debit == 0 && $credit == 0) {
                continue; // baris kosong
            }
            $n = $i + 1;
            if (!$postable->has($accId)) {
                $errors["lines.{$i}.account_id"] = "Baris {$n}: akun tidak valid (akun kas/bank diisi lewat Transaksi Kas; akun induk & nonaktif tidak bisa dipakai).";
            }
            if ($debit < 0 || $credit < 0) {
                $errors["lines.{$i}.debit"] = "Baris {$n}: nominal tidak boleh negatif.";
            } elseif ($debit > 0 && $credit > 0) {
                $errors["lines.{$i}.debit"] = "Baris {$n}: isi debit ATAU kredit, tidak keduanya.";
            } elseif ($debit == 0 && $credit == 0) {
                $errors["lines.{$i}.debit"] = "Baris {$n}: isi nominal debit atau kredit.";
            }
            $memo = trim((string) ($l['memo'] ?? ''));
            $lines[] = ['account_id' => $accId, 'debit' => $debit, 'credit' => $credit, 'memo' => $memo !== '' ? mb_substr($memo, 0, 255) : null];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if (count($lines) < 2) {
            throw ValidationException::withMessages(['lines' => 'Jurnal minimal 2 baris (debit & kredit).']);
        }
        $totalD = round(array_sum(array_column($lines, 'debit')), 2);
        $totalC = round(array_sum(array_column($lines, 'credit')), 2);
        if ($totalD <= 0 || abs($totalD - $totalC) >= 0.005) {
            throw ValidationException::withMessages([
                'lines' => 'Jurnal tidak seimbang: total debit ' . format_currency($totalD) . ' ≠ total kredit ' . format_currency($totalC) . '.',
            ]);
        }

        $date = Carbon::parse($data['journal_date'] ?? now())->toDateString();
        $create = function () use ($date, $data, $by, $totalD, $lines) {
            return DB::transaction(function () use ($date, $data, $by, $totalD, $lines) {
                $j = AccJournal::create([
                    'journal_number' => AccJournal::generateNumber($date),
                    'journal_date'   => $date,
                    'description'    => mb_substr(trim((string) ($data['description'] ?? '')), 0, 255) ?: 'Jurnal manual',
                    'source_type'    => AccJournal::SOURCE_MANUAL,
                    'source_id'      => null,
                    'status'         => 'POSTED',
                    'total'          => $totalD,
                    'created_by'     => $by?->id,
                ]);
                foreach ($lines as $l) {
                    $j->lines()->create($l);
                }
                return $j;
            });
        };
        try {
            $j = $create();
        } catch (UniqueConstraintViolationException) {
            $j = $create(); // nomor jurnal bentrok dengan proses paralel — ulang sekali
        }

        $this->log('create', "Jurnal manual {$j->journal_number} dibuat (" . format_currency($totalD) . ')', $j, ['total' => $totalD]);

        return $j;
    }

    /** Batalkan (VOID) jurnal manual. Jurnal otomatis dibatalkan lewat hapus Transaksi Kas / ubah saldo awal. */
    public function void(AccJournal $j, ?User $by = null, ?string $reason = null): AccJournal
    {
        if (!$j->is_manual) {
            throw ValidationException::withMessages(['journal' => 'Hanya jurnal manual yang bisa dibatalkan. Jurnal otomatis mengikuti Transaksi Kas / saldo awal akun.']);
        }
        if ($j->status === 'VOID') {
            throw ValidationException::withMessages(['journal' => 'Jurnal sudah dibatalkan.']);
        }
        $j->update(['status' => 'VOID']);
        $this->log('void', "Jurnal manual {$j->journal_number} dibatalkan" . ($reason ? ": {$reason}" : ''), $j, ['reason' => $reason, 'by' => $by?->id]);

        return $j;
    }

    // ══ Backfill ═════════════════════════════════════════════════════════════

    /**
     * Bangun ulang: COA default, akun kas & kategori, saldo awal, jurnal semua transaksi kas,
     * dan VOID jurnal yang transaksi kasnya sudah terhapus. Idempoten.
     *
     * @return array{accounts:int, posted:int, voided:int, failed:int}
     */
    public function rebuild(?callable $progress = null): array
    {
        $stats = ['accounts' => 0, 'posted' => 0, 'voided' => 0, 'failed' => 0];
        $this->ensureDefaults();

        foreach (FinanceAccount::orderBy('id')->get() as $fa) {
            $this->syncFinanceAccount($fa);
            $stats['accounts']++;
        }
        foreach (FinanceCategory::orderBy('id')->get() as $c) {
            if (!$this->isEmployeeLoanCategory($c)) {
                $this->categoryAccount($c, $c->type);
                $stats['accounts']++;
            }
        }
        foreach (AccAccount::whereNull('finance_account_id')->where('opening_balance', '!=', 0)->get() as $a) {
            $this->syncOpening($a);
        }

        FinanceTransaction::query()->chunkById(500, function ($rows) use (&$stats, $progress) {
            foreach ($rows as $t) {
                try {
                    $this->postFinanceTransaction($t);
                    $stats['posted']++;
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    report($e);
                }
            }
            if ($progress) {
                $progress($stats);
            }
        });

        $stats['voided'] = AccJournal::where('source_type', AccJournal::SOURCE_FINANCE)
            ->where('status', 'POSTED')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('finance_transactions')
                ->whereColumn('finance_transactions.id', 'acc_journals.source_id'))
            ->update(['status' => 'VOID', 'updated_at' => now()]);

        return $stats;
    }

    // ══ Saldo & laporan ══════════════════════════════════════════════════════

    /**
     * Σ debit/kredit per akun dari jurnal POSTED.
     * $asOf = true  → saldo s/d $to (semua jurnal ≤ $to + jurnal saldo awal, berlaku selalu).
     * $asOf = false → mutasi periode $from..$to (tanpa jurnal saldo awal).
     *
     * @return array<int, array{d: float, c: float}>
     */
    public function sums(?string $from, ?string $to, bool $asOf, ?array $accountIds = null): array
    {
        $q = DB::table('acc_journal_lines as l')
            ->join('acc_journals as j', 'j.id', '=', 'l.journal_id')
            ->where('j.status', 'POSTED');

        if ($asOf) {
            if ($to) {
                $q->where(fn ($w) => $w->where('j.journal_date', '<=', $to)->orWhere('j.source_type', AccJournal::SOURCE_OPENING));
            }
        } else {
            $q->where(fn ($w) => $w->whereNull('j.source_type')->orWhere('j.source_type', '<>', AccJournal::SOURCE_OPENING));
            if ($from) $q->where('j.journal_date', '>=', $from);
            if ($to)   $q->where('j.journal_date', '<=', $to);
        }
        if ($accountIds !== null) {
            $q->whereIn('l.account_id', $accountIds ?: [0]);
        }

        return $q->groupBy('l.account_id')
            ->selectRaw('l.account_id, COALESCE(SUM(l.debit), 0) AS d, COALESCE(SUM(l.credit), 0) AS c')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->account_id => ['d' => (float) $r->d, 'c' => (float) $r->c]])
            ->all();
    }

    /** Saldo akun (bertanda saldo normal) per tanggal, termasuk akun anak. */
    public function accountBalance(AccAccount $a, ?string $asOf = null): float
    {
        $ids = $this->descendantIds($a);
        $sum = 0.0;
        foreach ($this->sums(null, $asOf, true, $ids) as $s) {
            $sum += $a->signed($s['d'], $s['c']);
        }
        return round($sum, 2);
    }

    /** Id akun + seluruh turunannya. */
    public function descendantIds(AccAccount $a): array
    {
        $ids = [$a->id];
        $frontier = [$a->id];
        for ($depth = 0; $depth < 10 && $frontier; $depth++) {
            $frontier = AccAccount::whereIn('parent_id', $frontier)->whereNotIn('id', $ids)->pluck('id')->map(fn ($v) => (int) $v)->all();
            $ids = array_merge($ids, $frontier);
        }
        return $ids;
    }

    private static function dayBefore(string $date): string
    {
        return Carbon::parse($date)->subDay()->toDateString();
    }

    /**
     * Buku besar satu akun (termasuk akun anaknya) periode $from..$to.
     * @return array{account: AccAccount, opening: float, rows: Collection, debit: float, credit: float, closing: float}
     */
    public function ledger(AccAccount $a, string $from, string $to): array
    {
        $ids = $this->descendantIds($a);
        $opening = 0.0;
        foreach ($this->sums(null, self::dayBefore($from), true, $ids) as $s) {
            $opening += $a->signed($s['d'], $s['c']);
        }

        $rows = DB::table('acc_journal_lines as l')
            ->join('acc_journals as j', 'j.id', '=', 'l.journal_id')
            ->join('acc_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.status', 'POSTED')
            ->whereIn('l.account_id', $ids)
            ->where(fn ($w) => $w->whereNull('j.source_type')->orWhere('j.source_type', '<>', AccJournal::SOURCE_OPENING))
            ->whereBetween('j.journal_date', [$from, $to])
            ->orderBy('j.journal_date')->orderBy('j.id')->orderBy('l.id')
            ->select('j.id as journal_id', 'j.journal_number', 'j.journal_date', 'j.description', 'j.source_type',
                'l.memo', 'l.debit', 'l.credit', 'a.code as account_code', 'a.name as account_name')
            ->get();

        $running = $opening;
        $debit = 0.0;
        $credit = 0.0;
        $rows = $rows->map(function ($r) use (&$running, &$debit, &$credit, $a) {
            $d = (float) $r->debit;
            $c = (float) $r->credit;
            $debit += $d;
            $credit += $c;
            $running += $a->signed($d, $c);
            $r->debit = $d;
            $r->credit = $c;
            $r->balance = round($running, 2);
            return $r;
        });

        return [
            'account' => $a,
            'opening' => round($opening, 2),
            'rows'    => $rows,
            'debit'   => round($debit, 2),
            'credit'  => round($credit, 2),
            'closing' => round($running, 2),
        ];
    }

    /**
     * Neraca saldo periode: saldo awal, mutasi, saldo akhir per akun (kolom debit/kredit).
     * @return array{rows: Collection, totals: array, balanced: bool}
     */
    public function trialBalance(string $from, string $to): array
    {
        $open = $this->sums(null, self::dayBefore($from), true);
        $mov  = $this->sums($from, $to, false);
        $zero = ['d' => 0.0, 'c' => 0.0];

        $rows = AccAccount::orderBy('code')->get()->map(function (AccAccount $a) use ($open, $mov, $zero) {
            $o = $open[$a->id] ?? $zero;
            $m = $mov[$a->id] ?? $zero;
            $netOpen  = round($o['d'] - $o['c'], 2);
            $netClose = round($netOpen + $m['d'] - $m['c'], 2);
            return (object) [
                'account'   => $a,
                'open_d'    => max($netOpen, 0),
                'open_c'    => max(-$netOpen, 0),
                'mov_d'     => round($m['d'], 2),
                'mov_c'     => round($m['c'], 2),
                'close_d'   => max($netClose, 0),
                'close_c'   => max(-$netClose, 0),
            ];
        })->filter(fn ($r) => $r->open_d + $r->open_c + $r->mov_d + $r->mov_c + $r->close_d + $r->close_c > 0.004)->values();

        $totals = [];
        foreach (['open_d', 'open_c', 'mov_d', 'mov_c', 'close_d', 'close_c'] as $k) {
            $totals[$k] = round((float) $rows->sum($k), 2);
        }

        return [
            'rows'     => $rows,
            'totals'   => $totals,
            'balanced' => abs($totals['close_d'] - $totals['close_c']) < 0.01 && abs($totals['mov_d'] - $totals['mov_c']) < 0.01,
        ];
    }

    /**
     * Susun baris laporan berjenjang untuk satu tipe akun. amount = saldo akun + seluruh turunan.
     * @return array{rows: array<int, array{account: AccAccount, depth: int, amount: float, header: bool}>, total: float}
     */
    public function tree(Collection $accounts, string $type, array $sums, bool $showZero = false): array
    {
        $list  = $accounts->where('type', $type)->keyBy('id');
        $zero  = ['d' => 0.0, 'c' => 0.0];
        $own   = [];
        foreach ($list as $a) {
            $s = $sums[$a->id] ?? $zero;
            $own[$a->id] = $a->signed($s['d'], $s['c']);
        }
        $byParent = $list->groupBy(fn ($a) => (int) $a->parent_id);
        $rows = [];
        $walk = function (AccAccount $a, int $depth) use (&$walk, &$rows, $byParent, $own): float {
            $idx = count($rows);
            $rows[] = null;
            $sum = $own[$a->id];
            $kids = $depth < 10 ? $byParent->get($a->id, collect())->sortBy('code') : collect();
            foreach ($kids as $child) {
                $sum += $walk($child, $depth + 1);
            }
            $rows[$idx] = ['account' => $a, 'depth' => $depth, 'amount' => round($sum, 2), 'header' => $kids->isNotEmpty()];
            return $sum;
        };
        $roots = $list->filter(fn ($a) => !$a->parent_id || !$list->has($a->parent_id))->sortBy('code');
        foreach ($roots as $root) {
            $walk($root, 0);
        }
        if (!$showZero) {
            $rows = array_filter($rows, fn ($r) => abs($r['amount']) >= 0.005);
        }

        return ['rows' => array_values($rows), 'total' => round(array_sum($own), 2)];
    }

    /** Laba (pendapatan − beban) dari Σ debit/kredit. */
    public function profit(Collection $accounts, array $sums): float
    {
        $p = 0.0;
        foreach ($accounts as $a) {
            if (!isset($sums[$a->id]) || !in_array($a->type, ['REVENUE', 'EXPENSE'], true)) continue;
            $s = $sums[$a->id];
            $p += $a->type === 'REVENUE' ? $s['c'] - $s['d'] : -($s['d'] - $s['c']);
        }
        return round($p, 2);
    }

    /**
     * Laba rugi periode (basis kas, dari jurnal).
     * @return array{revenue: array, expense: array, net: float}
     */
    public function incomeStatement(string $from, string $to): array
    {
        $accounts = AccAccount::orderBy('code')->get();
        $mov = $this->sums($from, $to, false);
        $rev = $this->tree($accounts, 'REVENUE', $mov);
        $exp = $this->tree($accounts, 'EXPENSE', $mov);

        return ['revenue' => $rev, 'expense' => $exp, 'net' => round($rev['total'] - $exp['total'], 2)];
    }

    /**
     * Neraca per tanggal. Ekuitas = akun ekuitas + Laba Ditahan (s/d akhir tahun lalu, belum ditutup)
     * + Laba Tahun Berjalan. Selalu seimbang karena setiap jurnal seimbang.
     */
    public function balanceSheet(string $asOf): array
    {
        $accounts  = AccAccount::orderBy('code')->get();
        $bal       = $this->sums(null, $asOf, true);
        $yearStart = Carbon::parse($asOf)->startOfYear()->toDateString();
        $prior     = $this->profit($accounts, $this->sums(null, self::dayBefore($yearStart), true));
        $current   = $this->profit($accounts, $this->sums($yearStart, $asOf, false));

        $assets      = $this->tree($accounts, 'ASSET', $bal);
        $liabilities = $this->tree($accounts, 'LIABILITY', $bal);
        $equity      = $this->tree($accounts, 'EQUITY', $bal);

        $totalEquity = round($equity['total'] + $prior + $current, 2);
        $totalLE     = round($liabilities['total'] + $totalEquity, 2);

        return [
            'assets'            => $assets,
            'liabilities'       => $liabilities,
            'equity'            => $equity,
            'prior_earnings'    => $prior,
            'current_earnings'  => $current,
            'year_start'        => $yearStart,
            'total_assets'      => $assets['total'],
            'total_liabilities' => $liabilities['total'],
            'total_equity'      => $totalEquity,
            'total_le'          => $totalLE,
            'difference'        => round($assets['total'] - $totalLE, 2),
            'balanced'          => abs($assets['total'] - $totalLE) < 0.01,
        ];
    }

    /** Jumlah transaksi kas yang belum punya jurnal POSTED (indikator perlu `accounting:rebuild`). */
    public function unpostedCount(): int
    {
        try {
            return FinanceTransaction::query()->where('amount', '>', 0)
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('acc_journals')
                    ->where('acc_journals.source_type', AccJournal::SOURCE_FINANCE)
                    ->whereColumn('acc_journals.source_id', 'finance_transactions.id'))
                ->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    private function log(string $action, string $description, ?AccJournal $subject = null, array $meta = []): void
    {
        try {
            ActivityLogger::log('accounting', $action, $description, [
                'subject_type' => $subject ? AccJournal::class : null,
                'subject_id'   => $subject?->id,
                'metadata'     => $meta,
            ]);
        } catch (\Throwable) {
            // log tidak boleh menggagalkan proses
        }
    }

    /** Log aktivitas akun (dipakai controller). */
    public function logAccount(string $action, AccAccount $a, string $description): void
    {
        try {
            ActivityLogger::log('accounting', $action, $description, [
                'subject_type' => AccAccount::class,
                'subject_id'   => $a->id,
                'metadata'     => ['code' => $a->code, 'type' => $a->type],
            ]);
        } catch (\Throwable) {
        }
    }
}
