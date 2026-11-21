<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\HrEmployee;
use App\Models\HrLeaveRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Absensi → Izin & Cuti (AbsensiController::leaves): daftar + setujui/tolak (PATCH leaves.review.update). */
class AbsensiLeaveModule extends OperasionalModule
{
    public const TONES = ['PENDING' => 'warning', 'APPROVED' => 'success', 'REJECTED' => 'danger'];

    public function key(): string { return 'absensi-leaves'; }
    public function menuRoutes(): array { return ['absensi.leaves.index']; }
    public function title(): string { return 'Izin & Cuti'; }
    public function icon(): string { return 'fa-calendar-minus'; }

    /** Urutan web: PENDING dulu, lalu requested_at terbaru. */
    public function query(User $user, Request $request): Builder
    {
        return HrLeaveRequest::with('employee')->orderByRaw("status = 'PENDING' DESC")->orderByDesc('requested_at');
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['requested_at' => 'Tanggal pengajuan', 'date_start' => 'Tanggal mulai']; }
    public function searchable(): array { return ['reason', 'employee.full_name', 'employee.employee_code']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(HrLeaveRequest::STATUSES),
            Field::make('leave_type', 'Jenis')->type('select')->options(HrLeaveRequest::TYPES),
            Field::make('employee_id', 'Karyawan')->type('select')
                ->options(fn () => HrEmployee::orderBy('full_name')->pluck('full_name', 'id')->all()),
            // Izin yang mencakup tanggal ini (kartu "Izin / Cuti" dashboard absensi).
            Field::make('on_date', 'Berlaku pada tanggal')->type('date')
                ->apply(fn ($q, $v) => $q->whereDate('date_start', '<=', $v)->whereDate('date_end', '>=', $v)),
        ];
    }

    private static function period(Model $m): string
    {
        $a = Field::formatDate($m->date_start, 'date');
        $b = Field::formatDate($m->date_end, 'date');
        return ($a === $b ? $a : $a . ' – ' . $b) . ' (' . (int) $m->total_days . ' hari)';
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->employee?->full_name ?? '-',
            'subtitle' => $model->type_label . ' · ' . self::period($model),
            'badge'    => ['label' => $model->status_label, 'tone' => self::TONES[$model->status] ?? 'neutral'],
            'meta'     => $model->reason ? mb_strimwidth($model->reason, 0, 80, '…') : null,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('leave_type', 'Jenis')->type('select')->options(HrLeaveRequest::TYPES),
            Field::make('date_start', 'Mulai')->type('date'),
            Field::make('status', 'Status')->type('select')->options(HrLeaveRequest::STATUSES)->badge(self::TONES),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('leave_type', 'Jenis')->type('select')->options(HrLeaveRequest::TYPES),
            Field::make('period', 'Periode')->value(fn ($m) => self::period($m)),
            Field::make('request_hours', 'Jumlah Jam')->type('number'),
            Field::make('request_amount', 'Nominal')->money(),
            Field::make('target_date', 'Tanggal Tujuan')->type('date'),
            Field::make('reason', 'Alasan')->type('textarea'),
            Field::make('attachment', 'Lampiran')->type('url')
                ->value(fn ($m) => $m->attachment_path ? route('absensi.leaves.file', $m->id) : null),
            Field::make('status', 'Status')->type('select')->options(HrLeaveRequest::STATUSES)->badge(self::TONES),
            Field::make('notes', 'Catatan Reviewer')->type('textarea'),
            Field::make('rejection_reason', 'Alasan Ditolak')->type('textarea'),
            Field::make('reviewed_by', 'Diproses Oleh'),
            Field::make('reviewed_at', 'Diproses')->type('datetime'),
            Field::make('requested_at', 'Diajukan')->type('datetime'),
        ];
    }

    public function actions(): array
    {
        $pending = fn ($m) => !$m || $m->status === 'PENDING';
        return [
            Action::make('approve', 'Setujui')->route('absensi.leaves.review.update')->method('PATCH')->icon('fa-check')->tone('success')
                ->visible($pending)
                ->fields([Field::make('notes', 'Catatan')->type('textarea')->max(1000)])
                ->input(fn () => ['action' => 'APPROVE'])
                ->confirm('Setujui pengajuan ini?'),
            Action::make('reject', 'Tolak')->route('absensi.leaves.review.update')->method('PATCH')->icon('fa-xmark')->tone('danger')
                ->visible($pending)
                ->fields([
                    Field::make('rejection_reason', 'Alasan Penolakan')->type('textarea')->max(1000),
                    Field::make('notes', 'Catatan')->type('textarea')->max(1000),
                ])
                ->input(fn () => ['action' => 'REJECT']),
        ];
    }
}
