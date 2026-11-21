<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\FinanceAccount;
use App\Models\HrReimbursement;
use App\Models\User;
use App\Services\HrAccess;
use App\Services\HrReimbursementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Absensi → Reimbursement (AbsensiHrController::reimbursements). Daftar dibatasi
 * HrAccess::visibleEmployeeIds seperti web. Setujui / tolak / transfer memakai route web yang
 * sengaja tidak butuh akses Edit menu — wewenang tiap langkah = HrReimbursementService::actions().
 */
class AbsensiReimbursementModule extends OperasionalModule
{
    public const TONES = ['PENDING_COORDINATOR' => 'warning', 'PENDING_FINANCE' => 'warning', 'APPROVED_FINANCE' => 'info', 'TRANSFERRED' => 'success', 'REJECTED' => 'danger'];

    public function key(): string { return 'absensi-reimbursements'; }
    public function menuRoutes(): array { return ['absensi.reimbursements.index']; }
    public function title(): string { return 'Reimbursement'; }
    public function icon(): string { return 'fa-receipt'; }

    public function query(User $user, Request $request): Builder
    {
        $visible = HrAccess::visibleEmployeeIds($user);
        return HrReimbursement::with(['employee.user.roles', 'coordinator', 'finance', 'financeAccount'])
            ->when($visible !== null, fn ($q) => $q->whereIn('employee_id', $visible))
            ->orderByRaw("FIELD(status, 'PENDING_COORDINATOR', 'PENDING_FINANCE', 'APPROVED_FINANCE') = 0, FIELD(status, 'PENDING_COORDINATOR', 'PENDING_FINANCE', 'APPROVED_FINANCE')")
            ->latest();
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['created_at' => 'Tanggal pengajuan', 'amount' => 'Nominal']; }
    public function searchable(): array { return ['request_number', 'employee.full_name']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(HrReimbursement::STATUSES),
            Field::make('month', 'Bulan')->type('select')->options(self::monthOptions())
                ->apply(fn ($q, $v) => $q->whereYear('created_at', substr($v, 0, 4))->whereMonth('created_at', substr($v, 5, 2))),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->employee?->full_name ?? '-',
            'subtitle' => $model->request_number . ' · ' . $model->category . ' · ' . self::rupiah($model->payable_amount),
            'badge'    => ['label' => $model->status_label, 'tone' => self::TONES[$model->status] ?? 'neutral'],
            'meta'     => Field::formatDate($model->transaction_date, 'date') . ($model->description ? ' · ' . mb_strimwidth($model->description, 0, 60, '…') : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('request_number', 'No.'),
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('amount', 'Nominal')->money(),
            Field::make('status', 'Status')->type('select')->options(HrReimbursement::STATUSES)->badge(self::TONES),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('request_number', 'No. Pengajuan'),
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('category', 'Kategori'),
            Field::make('transaction_date', 'Tanggal Transaksi')->type('date'),
            Field::make('amount', 'Nominal Diajukan')->money(),
            Field::make('approved_amount', 'Nominal Ditransfer')->money(),
            Field::make('description', 'Keterangan')->type('textarea'),
            Field::make('bank', 'Rekening')->value(fn ($m) => $m->account_number ? trim($m->bank_name . ' ' . $m->account_number . ' a.n. ' . $m->account_holder) : null),
            Field::make('attachment', 'Bukti / Nota')->type('url')
                ->value(fn ($m) => $m->attachment_path ? route('absensi.reimbursements.file', [$m->id, 'bukti']) : null),
            Field::make('status', 'Status')->type('select')->options(HrReimbursement::STATUSES)->badge(self::TONES),
            Field::make('coordinator', 'Koordinator')->value(fn ($m) => $m->coordinator?->name),
            Field::make('coordinator_at', 'Disetujui Koordinator')->type('datetime'),
            Field::make('finance', 'Finance')->value(fn ($m) => $m->finance?->name),
            Field::make('finance_at', 'Disetujui Finance')->type('datetime'),
            Field::make('decision_note', 'Catatan Keputusan')->type('textarea'),
            Field::make('finance_account', 'Akun Kas Sumber')->value(fn ($m) => $m->financeAccount?->name),
            Field::make('transfer_proof', 'Bukti Transfer')->type('url')
                ->value(fn ($m) => $m->transfer_proof_path ? route('absensi.reimbursements.file', [$m->id, 'bukti-transfer']) : null),
            Field::make('transferred_at', 'Ditransfer')->type('datetime'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    private static function can(string $what): \Closure
    {
        return fn ($m, $u) => !$m || (HrReimbursementService::actions($m, $u)[$what] ?? false);
    }

    public function actions(): array
    {
        $ctx = $this->contextModel();
        return [
            Action::make('approve', 'Setujui')->route('absensi.reimbursements.approve')->icon('fa-check')->tone('success')
                ->permission('view')->visible(self::can('approve'))
                ->fields([Field::make('note', 'Catatan')->type('textarea')->max(1000)])
                ->confirm('Setujui pengajuan ini?'),
            Action::make('reject', 'Tolak')->route('absensi.reimbursements.reject')->icon('fa-xmark')->tone('danger')
                ->permission('view')->visible(self::can('reject'))
                ->fields([Field::make('note', 'Alasan Penolakan')->type('textarea')->required()->max(1000)]),
            Action::make('transfer', 'Catat Transfer')->route('absensi.reimbursements.transfer')->icon('fa-money-bill-transfer')
                ->permission('view')->visible(self::can('transfer'))
                ->fields([
                    Field::make('amount', 'Nominal Ditransfer')->money()->required()->min(1)
                        ->default($ctx ? (float) $ctx->payable_amount : null),
                    Field::make('finance_account_id', 'Akun Kas / Bank Sumber')->type('select')->required()
                        ->options(fn () => FinanceAccount::where('is_active', true)->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all()),
                    Field::make('proof', 'Bukti Transfer')->type('file')->required()->help('jpg, png, webp, pdf — maks 5 MB'),
                    Field::make('note', 'Catatan')->type('textarea')->max(1000),
                ])
                ->confirm('Transfer akan dicatat sebagai pengeluaran di Keuangan. Lanjutkan?'),
        ];
    }
}
