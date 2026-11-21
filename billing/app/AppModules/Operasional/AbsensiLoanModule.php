<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Operasional\Hr\Loan;
use App\AppModules\Operasional\Hr\LoanRepayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Absensi → Kasbon (HR): semua pengajuan kasbon karyawan, detail + riwayat cicilan, setujui / tolak.
 * Tulis diteruskan ke route web absensi.loans.* (HrLoanService: audit, notifikasi identik web).
 * Pencairan & pelunasan manual dilakukan Finance di modul finance-loans.
 * Kontrak: docs/hr-finance-v2-contract.md §1.
 */
class AbsensiLoanModule extends OperasionalModule
{
    public function key(): string { return 'hr-loans'; }
    public function menuRoutes(): array { return ['absensi.loans.index']; }
    public function title(): string { return 'Kasbon'; }
    public function icon(): string { return 'fa-hand-holding-dollar'; }

    public function query(User $user, Request $request): Builder
    {
        return Loan::with('employee')
            ->orderByRaw("FIELD(status, 'PENDING', 'APPROVED', 'ACTIVE') = 0, FIELD(status, 'PENDING', 'APPROVED', 'ACTIVE')")
            ->latest();
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['created_at' => 'Tanggal pengajuan', 'amount' => 'Nominal', 'remaining' => 'Sisa']; }
    public function searchable(): array { return ['loan_number', 'purpose', 'employee.full_name']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(Loan::STATUSES),
            Field::make('month', 'Bulan Pengajuan')->type('select')->options(self::monthOptions())
                ->apply(fn ($q, $v) => $q->whereYear('created_at', substr($v, 0, 4))->whereMonth('created_at', substr($v, 5, 2))),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        return [
            ['label' => 'Menunggu Persetujuan', 'value' => Loan::where('status', 'PENDING')->count(), 'type' => 'number', 'tone' => 'warning'],
            ['label' => 'Piutang Berjalan', 'value' => (float) Loan::where('status', 'ACTIVE')->sum('remaining'), 'type' => 'money', 'tone' => 'info'],
        ];
    }

    public static function badgeOf(?string $status): ?array
    {
        return self::statusBadge($status, Loan::STATUSES, Loan::TONES);
    }

    /** "2026-12" → "Desember 2026". */
    public static function periodLabel(?string $p): ?string
    {
        if (!$p || !preg_match('/^\d{4}-\d{2}$/', $p)) return $p;
        return Carbon::createFromFormat('Y-m-d', $p . '-01')->locale('id')->translatedFormat('F Y');
    }

    public function row(Model $m): array
    {
        $info = $m->status === 'ACTIVE'
            ? 'Sisa ' . self::rupiah($m->remaining) . ' · cicilan ' . self::rupiah($m->installment_amount) . '/bln'
            : self::num($m->installments) . 'x cicilan';

        return [
            'id'       => $m->id,
            'title'    => $m->employee?->full_name ?? '-',
            'subtitle' => $m->loan_number . ' · ' . self::rupiah($m->principal()) . ' · ' . $info,
            'badge'    => self::badgeOf($m->status),
            'meta'     => Field::formatDate($m->created_at, 'date') . ($m->purpose ? ' · ' . mb_strimwidth((string) $m->purpose, 0, 60, '…') : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('loan_number', 'No. Kasbon'),
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('amount', 'Diajukan')->money(),
            Field::make('remaining', 'Sisa')->money(),
            Field::make('status', 'Status')->type('select')->options(Loan::STATUSES)->badge(Loan::TONES),
        ];
    }

    public function detailFields(): array
    {
        return self::loanFields();
    }

    /** Field detail kasbon (dipakai juga modul finance-loans). */
    public static function loanFields(): array
    {
        return [
            Field::make('loan_number', 'No. Kasbon'),
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('status', 'Status')->type('select')->options(Loan::STATUSES)->badge(Loan::TONES),
            Field::make('purpose', 'Keperluan')->type('textarea'),
            Field::make('amount', 'Nominal Diajukan')->money(),
            Field::make('approved_amount', 'Nominal Disetujui')->money(),
            Field::make('installments', 'Jumlah Cicilan (bulan)')->type('number'),
            Field::make('installment_amount', 'Cicilan / Bulan')->money(),
            Field::make('start_period', 'Mulai Dipotong')->display(fn ($v) => self::periodLabel($v) ?? '-'),
            Field::make('paid_amount', 'Sudah Dibayar')->money(),
            Field::make('remaining', 'Sisa Pinjaman')->money(),
            Field::make('approved_by', 'Disetujui / Ditolak oleh')->value(fn ($m) => $m->approved_by ? User::find($m->approved_by)?->name : null),
            Field::make('approved_at', 'Tanggal Keputusan')->type('datetime'),
            Field::make('rejected_reason', 'Alasan Penolakan')->type('textarea'),
            Field::make('disbursed_by', 'Dicairkan oleh')->value(fn ($m) => $m->disbursed_by ? User::find($m->disbursed_by)?->name : null),
            Field::make('disbursed_at', 'Tanggal Cair')->type('datetime'),
            Field::make('finance_account', 'Akun Kas Pencairan')->value(fn ($m) => $m->finance_account_id ? \App\Models\FinanceAccount::find($m->finance_account_id)?->name : null),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    /** Section "Riwayat Cicilan" (sama dengan detail web). */
    public static function repaymentSection(Model $m): array
    {
        $rows = $m->repayments->map(fn ($r) => [
            'label'   => Field::formatDate($r->paid_date, 'date') . ' · ' . (LoanRepayment::SOURCES[$r->source] ?? $r->source) . ($r->notes ? ' · ' . $r->notes : ''),
            'value'   => (float) $r->amount,
            'display' => self::rupiah($r->amount),
        ])->values()->all();

        return $rows ? [['title' => 'Riwayat Cicilan', 'fields' => $rows]] : [];
    }

    public function detail(Model $model): array
    {
        $out = ['fields' => $this->resolveFields($this->detailFields(), $model)];
        if ($s = self::repaymentSection($model)) $out['sections'] = $s;
        return $out;
    }

    /** Bulan ini + 6 bulan ke depan (periode gaji pertama dipotong). */
    private static function startPeriodOptions(): array
    {
        $out = [];
        $d = now()->startOfMonth();
        for ($i = 0; $i < 7; $i++) {
            $out[$d->format('Y-m')] = $d->copy()->locale('id')->translatedFormat('F Y');
            $d->addMonth();
        }
        return $out;
    }

    public function actions(): array
    {
        return [
            Action::make('approve', 'Setujui')->route('absensi.loans.approve.update')->icon('fa-check')->tone('success')
                ->visible(fn ($m) => !$m || $m->status === 'PENDING')
                ->fields([
                    Field::make('approved_amount', 'Nominal Disetujui')->money()->required()->min(1),
                    Field::make('installments', 'Jumlah Cicilan (bulan)')->type('number')->required()->min(1)->max(24),
                    Field::make('start_period', 'Mulai Dipotong Gaji')->type('select')->options(fn () => self::startPeriodOptions())
                        ->help('Kosongkan = periode bulan setelah pencairan'),
                ])
                ->fieldValues(fn ($m) => ['approved_amount' => (float) $m->amount, 'installments' => (int) $m->installments, 'start_period' => $m->start_period])
                ->confirm('Setujui kasbon ini? Selanjutnya Finance mencairkan dana.'),
            Action::make('reject', 'Tolak')->route('absensi.loans.reject.update')->icon('fa-xmark')->tone('danger')
                ->visible(fn ($m) => !$m || $m->status === 'PENDING')
                ->fields([Field::make('reason', 'Alasan Penolakan')->type('textarea')->required()->max(255)]),
        ];
    }
}
