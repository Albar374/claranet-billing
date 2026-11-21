<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\AppModules\Operasional\AbsensiPayrollModule;
use App\Models\FinanceAccount;
use App\Models\FinanceTransaction;
use App\Models\HrPayrollPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Finance → Pembayaran Gaji (FinancePayrollController): periode gaji yang sudah DISETUJUI HR
 * (menunggu dibayar) dan yang sudah DIBAYAR. Aksi Bayar (pilih akun kas/bank) diteruskan ke route web
 * finance.payroll.pay.update → 1 transaksi pengeluaran "Gaji & Upah" + slip PAID + notifikasi karyawan.
 * File transfer bank (CSV) diunduh dari finance.payroll.transfer. Kontrak: docs/payroll-contract.md.
 */
class FinancePayrollModule extends AppModule
{
    public function key(): string { return 'finance-payroll'; }
    public function menuRoutes(): array { return ['finance.payroll.index']; }
    public function title(): string { return 'Pembayaran Gaji'; }
    public function icon(): string { return 'fa-hand-holding-dollar'; }

    public function query(User $user, Request $request): Builder
    {
        return HrPayrollPeriod::whereIn('status', ['APPROVED', 'PAID'])
            ->orderByRaw("FIELD(status, 'APPROVED', 'PAID')");
    }

    public function defaultSort(): array { return ['period', 'desc']; }
    public function sortable(): array { return ['period' => 'Periode', 'total_net' => 'Total Gaji Bersih', 'paid_at' => 'Tanggal Bayar']; }
    public function searchable(): array { return ['period', 'notes']; }

    private static function accounts(): \Closure
    {
        return fn () => FinanceAccount::active()->orderBy('sort_order')->orderBy('name')->get()
            ->mapWithKeys(fn ($a) => [$a->id => $a->name . ' (' . $a->type_label . ')'])->all();
    }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(['APPROVED' => 'Menunggu dibayar', 'PAID' => 'Dibayar']),
            Field::make('year', 'Tahun')->type('select')
                ->options(fn () => collect(range((int) now()->year + 1, (int) now()->year - 4))->mapWithKeys(fn ($y) => [(string) $y => (string) $y])->all())
                ->apply(fn ($q, $v) => $q->where('period', 'like', $v . '-%')),
        ];
    }

    /** Kartu ringkasan: total gaji menunggu dibayar & yang dibayar tahun berjalan (sama dengan web). */
    public function listSummary(Builder $q, User $user): array
    {
        $pending = HrPayrollPeriod::where('status', 'APPROVED');
        $paidYear = HrPayrollPeriod::where('status', 'PAID')->where('period', 'like', now()->format('Y') . '-%');

        return [
            ['label' => 'Menunggu Dibayar', 'value' => (float) (clone $pending)->sum('total_net'), 'type' => 'money', 'tone' => 'warning'],
            ['label' => 'Dibayar ' . now()->format('Y'), 'value' => (float) $paidYear->sum('total_net'), 'type' => 'money', 'tone' => 'success'],
            ['label' => 'Periode Menunggu', 'value' => (clone $pending)->count(), 'type' => 'number', 'tone' => 'info'],
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => AbsensiPayrollModule::titleOf($m),
            'subtitle' => Field::formatNumber($m->employee_count) . ' karyawan'
                . ($m->status === 'PAID' && $m->paid_at ? ' · dibayar ' . Field::formatDate($m->paid_at, 'date') : ' · menunggu pembayaran'),
            'badge'    => ['label' => $m->status === 'PAID' ? 'Dibayar' : 'Menunggu Bayar', 'tone' => $m->status === 'PAID' ? 'success' : 'warning'],
            'meta'     => Field::formatMoney($m->total_net),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('period', 'Periode')->display(fn ($v) => AbsensiPayrollModule::periodLabel($v)),
            Field::make('range', 'Rentang Tanggal')->value(fn ($m) => Field::formatDate($m->start_date, 'date') . ' — ' . Field::formatDate($m->end_date, 'date')),
            Field::make('status', 'Status')->type('select')->options(HrPayrollPeriod::STATUSES)->badge(AbsensiPayrollModule::TONES),
            Field::make('employee_count', 'Jumlah Karyawan')->type('number'),
            Field::make('total_gross', 'Total Bruto')->money(),
            Field::make('total_deductions', 'Total Potongan')->money(),
            Field::make('total_net', 'Total Dibayar (Bersih)')->money(),
            Field::make('approved_by', 'Disetujui HR')->value(fn ($m) => $m->approved_by ? User::find($m->approved_by)?->name : null),
            Field::make('approved_at', 'Tanggal Disetujui')->type('datetime'),
            Field::make('finance_account', 'Dibayar dari Akun')->value(fn ($m) => $m->finance_account_id ? FinanceAccount::find($m->finance_account_id)?->name : null),
            Field::make('finance_transaction', 'No. Transaksi Kas')->value(fn ($m) => $m->finance_transaction_id ? FinanceTransaction::find($m->finance_transaction_id)?->trx_number : null),
            Field::make('paid_by', 'Dibayar oleh')->value(fn ($m) => $m->paid_by ? User::find($m->paid_by)?->name : null),
            Field::make('paid_at', 'Tanggal Bayar')->type('datetime'),
        ];
    }

    /** Detail + section "Rincian Transfer" (rekening tujuan & gaji bersih per karyawan). */
    public function detail(Model $m): array
    {
        $out = ['fields' => $this->resolveFields($this->detailFields(), $m)];
        $rows = $m->payslips()->with('employee')->get()
            ->sortBy(fn ($s) => mb_strtolower((string) $s->employee?->full_name))
            ->map(function ($s) {
                $bank = $s->bank_account_number
                    ? trim($s->bank_name . ' ' . $s->bank_account_number . ($s->bank_account_holder ? ' a.n. ' . $s->bank_account_holder : ''))
                    : 'Rekening belum diisi';
                return ['label' => ($s->employee?->full_name ?? '-') . ' · ' . $bank, 'value' => (float) $s->net, 'display' => Field::formatMoney($s->net)];
            })->values()->all();
        if ($rows) $out['sections'] = [['title' => 'Rincian Transfer', 'fields' => $rows]];

        return $out;
    }

    public function actions(): array
    {
        return [
            // Bayar → web membuat 1 pengeluaran kas (kategori Gaji & Upah) + slip PAID + notifikasi (atomik).
            Action::make('pay', 'Bayar')->route('finance.payroll.pay.update')->icon('fa-money-bill-wave')->tone('success')
                ->visible(fn ($m) => !$m || $m->status === 'APPROVED')
                ->fields([
                    Field::make('account_id', 'Bayar dari Akun Kas / Bank')->type('select')->required()->options(self::accounts()),
                    Field::make('paid_at', 'Tanggal Bayar')->type('date')->help('Kosongkan = hari ini'),
                ])
                ->fieldValues(fn ($m) => ['paid_at' => now()->toDateString()])
                ->input(fn ($m, array $data) => empty($data['paid_at']) ? ['paid_at' => now()->toDateString()] : [])
                ->confirm('Bayar gaji periode ini? Akan dibuat 1 transaksi pengeluaran sebesar total gaji bersih pada akun yang dipilih dan slip karyawan menjadi DIBAYAR.'),

            // CSV transfer bank (rekening + nominal per karyawan).
            Action::make('transfer', 'Unduh File Transfer (CSV)')->route('finance.payroll.transfer')->method('GET')->download()
                ->icon('fa-cloud-arrow-down')->tone('neutral'),
        ];
    }
}
