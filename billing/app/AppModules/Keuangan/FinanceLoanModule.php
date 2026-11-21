<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\AppModules\Operasional\AbsensiLoanModule;
use App\AppModules\Operasional\Hr\Loan;
use App\Models\FinanceAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Finance → Kasbon Karyawan: kasbon yang sudah DISETUJUI HR (siap cair) dan yang BERJALAN, plus ringkasan
 * piutang karyawan. Aksi Cairkan (finance.loans.disburse.update → pengeluaran "Kasbon Karyawan") dan
 * Pelunasan manual (finance.loans.repay.update → pemasukan "Pelunasan Kasbon") diteruskan ke route web.
 * Kontrak: docs/hr-finance-v2-contract.md §1.
 */
class FinanceLoanModule extends AppModule
{
    public function key(): string { return 'finance-loans'; }
    public function menuRoutes(): array { return ['finance.loans.index']; }
    public function title(): string { return 'Kasbon Karyawan'; }
    public function icon(): string { return 'fa-hand-holding-dollar'; }

    public function query(User $user, Request $request): Builder
    {
        return Loan::with('employee')->whereIn('status', ['APPROVED', 'ACTIVE', 'PAID_OFF'])
            ->orderByRaw("FIELD(status, 'APPROVED', 'ACTIVE', 'PAID_OFF')")
            ->latest('approved_at');
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['approved_at' => 'Tanggal disetujui', 'remaining' => 'Sisa']; }
    public function searchable(): array { return ['loan_number', 'purpose', 'employee.full_name']; }

    private static function accounts(): \Closure
    {
        return fn () => FinanceAccount::active()->orderBy('sort_order')->orderBy('name')->get()
            ->mapWithKeys(fn ($a) => [$a->id => $a->name . ' (' . $a->type_label . ')'])->all();
    }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')
                ->options(['APPROVED' => 'Siap dicairkan', 'ACTIVE' => 'Berjalan', 'PAID_OFF' => 'Lunas']),
        ];
    }

    /** Ringkasan sama dengan web: siap cair, piutang karyawan berjalan. */
    public function listSummary(Builder $q, User $user): array
    {
        $ready = Loan::where('status', 'APPROVED');
        return [
            ['label' => 'Piutang Karyawan', 'value' => (float) Loan::where('status', 'ACTIVE')->sum('remaining'), 'type' => 'money', 'tone' => 'info'],
            ['label' => 'Siap Dicairkan', 'value' => (float) (clone $ready)->sum('approved_amount'), 'type' => 'money', 'tone' => 'warning'],
            ['label' => 'Menunggu Cair', 'value' => (clone $ready)->count(), 'type' => 'number', 'tone' => 'warning'],
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->employee?->full_name ?? '-',
            'subtitle' => $m->loan_number . ' · ' . Field::formatMoney($m->principal()) . ' · ' . (int) $m->installments . 'x ' . Field::formatMoney($m->installment_amount),
            'badge'    => AbsensiLoanModule::badgeOf($m->status),
            'meta'     => $m->status === 'APPROVED' ? 'Menunggu pencairan' : 'Sisa ' . Field::formatMoney($m->remaining),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('loan_number', 'No. Kasbon'),
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('approved_amount', 'Disetujui')->money(),
            Field::make('remaining', 'Sisa')->money(),
            Field::make('status', 'Status')->type('select')->options(Loan::STATUSES)->badge(Loan::TONES),
        ];
    }

    public function detailFields(): array
    {
        return AbsensiLoanModule::loanFields();
    }

    public function detail(Model $model): array
    {
        $out = ['fields' => $this->resolveFields($this->detailFields(), $model)];
        if ($s = AbsensiLoanModule::repaymentSection($model)) $out['sections'] = $s;
        return $out;
    }

    public function actions(): array
    {
        $today = fn () => now()->toDateString();
        return [
            Action::make('disburse', 'Cairkan')->route('finance.loans.disburse.update')->icon('fa-money-bill-wave')->tone('success')
                ->visible(fn ($m) => !$m || $m->status === 'APPROVED')
                ->fields([
                    Field::make('account_id', 'Cairkan dari Akun Kas / Bank')->type('select')->required()->options(self::accounts()),
                    Field::make('date', 'Tanggal Cair')->type('date')->help('Kosongkan = hari ini'),
                ])
                ->fieldValues(fn ($m) => ['date' => $today()])
                ->input(fn ($m, array $data) => empty($data['date']) ? ['date' => $today()] : [])
                ->confirm('Cairkan kasbon ini? Akan dibuat transaksi pengeluaran "Kasbon Karyawan" pada akun yang dipilih dan cicilan mulai dipotong dari gaji.'),
            Action::make('repay', 'Pelunasan Manual')->route('finance.loans.repay.update')->icon('fa-money-bill-transfer')->tone('primary')
                ->visible(fn ($m) => !$m || $m->status === 'ACTIVE')
                ->fields([
                    Field::make('amount', 'Nominal Pelunasan')->money()->required()->min(1),
                    Field::make('account_id', 'Diterima di Akun Kas / Bank')->type('select')->required()->options(self::accounts()),
                    Field::make('date', 'Tanggal')->type('date')->help('Kosongkan = hari ini'),
                    Field::make('notes', 'Catatan')->type('textarea')->max(255),
                ])
                ->fieldValues(fn ($m) => ['amount' => (float) $m->remaining, 'date' => $today()])
                ->input(fn ($m, array $data) => empty($data['date']) ? ['date' => $today()] : [])
                ->confirm('Catat pelunasan kasbon? Akan dibuat transaksi pemasukan "Pelunasan Kasbon".'),
        ];
    }
}
