<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\HrAttendanceCorrection;
use App\Models\HrEmployee;
use App\Models\User;
use App\Services\HrCorrectionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Absensi → Koreksi Absensi (AbsensiHrController::corrections): daftar, koreksi langsung oleh HR
 * (corrections.store, langsung diterapkan), dan setujui/tolak pengajuan karyawan (corrections.review —
 * wewenang dicek HrCorrectionService::canReview seperti web).
 */
class AbsensiCorrectionModule extends OperasionalModule
{
    public const TONES = ['PENDING' => 'warning', 'APPROVED' => 'success', 'REJECTED' => 'danger'];

    public function key(): string { return 'absensi-corrections'; }
    public function menuRoutes(): array { return ['absensi.corrections.index']; }
    public function title(): string { return 'Koreksi Absensi'; }
    public function icon(): string { return 'fa-pen-to-square'; }

    public function query(User $user, Request $request): Builder
    {
        return HrAttendanceCorrection::with('employee')->orderByRaw("status = 'PENDING' desc")->latest();
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['date' => 'Tanggal koreksi', 'created_at' => 'Tanggal pengajuan']; }
    public function searchable(): array { return ['request_number', 'employee.full_name']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(HrAttendanceCorrection::STATUSES),
            Field::make('month', 'Bulan')->type('select')->options(self::monthOptions())
                ->apply(fn ($q, $v) => $q->whereYear('date', substr($v, 0, 4))->whereMonth('date', substr($v, 5, 2))),
        ];
    }

    private static function hours(Model $m): string
    {
        return 'Masuk ' . ($m->check_in_time ? substr($m->check_in_time, 0, 5) : '-') . ' · Pulang ' . ($m->check_out_time ? substr($m->check_out_time, 0, 5) : '-');
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->employee?->full_name ?? '-',
            'subtitle' => $model->request_number . ' · ' . Field::formatDate($model->date, 'date'),
            'badge'    => ['label' => $model->status_label, 'tone' => self::TONES[$model->status] ?? 'neutral'],
            'meta'     => self::hours($model) . ($model->direct ? ' · koreksi langsung HR' : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('request_number', 'No.'),
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('date', 'Tanggal')->type('date'),
            Field::make('status', 'Status')->type('select')->options(HrAttendanceCorrection::STATUSES)->badge(self::TONES),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('request_number', 'No. Pengajuan'),
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('date', 'Tanggal')->type('date'),
            Field::make('check_in_time', 'Jam Masuk')->type('time'),
            Field::make('check_out_time', 'Jam Pulang')->type('time'),
            Field::make('reason', 'Alasan')->type('textarea'),
            Field::make('attachment', 'Lampiran')->type('url')
                ->value(fn ($m) => $m->attachment_path ? route('absensi.corrections.file', $m->id) : null),
            Field::make('status', 'Status')->type('select')->options(HrAttendanceCorrection::STATUSES)->badge(self::TONES),
            Field::make('direct', 'Koreksi Langsung HR')->type('toggle'),
            Field::make('reviewer_name', 'Reviewer'),
            Field::make('review_note', 'Catatan Reviewer')->type('textarea'),
            Field::make('reviewed_at', 'Diproses')->type('datetime'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    /** Form "Koreksi langsung" di absensi/corrections.blade.php. */
    public function formFields(): array
    {
        return [
            Field::make('employee_id', 'Karyawan')->type('select')->required()
                ->options(fn () => HrEmployee::attending()->orderBy('full_name')->get(['id', 'full_name', 'employee_code'])
                    ->mapWithKeys(fn ($e) => [$e->id => $e->full_name . ($e->employee_code ? ' (' . $e->employee_code . ')' : '')])->all()),
            Field::make('date', 'Tanggal')->type('date')->required()->help('Tidak boleh di masa depan'),
            Field::make('check_in_time', 'Jam Masuk')->type('time'),
            Field::make('check_out_time', 'Jam Pulang')->type('time'),
            Field::make('reason', 'Alasan')->type('textarea')->required()->max(2000),
        ];
    }

    public function formFieldsFor(string $mode): array
    {
        return $mode === 'create' ? $this->formFields() : [];
    }

    public function routes(): array
    {
        return ['store' => 'absensi.corrections.store'];
    }

    public function actions(): array
    {
        $can = fn ($m, $u) => HrCorrectionService::canReview($u) && (!$m || $m->status === 'PENDING');
        $note = Field::make('note', 'Catatan')->type('textarea')->max(1000);
        return [
            Action::make('approve', 'Setujui')->route('absensi.corrections.review')->icon('fa-check')->tone('success')
                ->permission('view')->visible($can)->fields([$note])->input(fn () => ['action' => 'APPROVE'])
                ->confirm('Setujui koreksi & terapkan ke absensi?'),
            Action::make('reject', 'Tolak')->route('absensi.corrections.review')->icon('fa-xmark')->tone('danger')
                ->permission('view')->visible($can)->fields([$note])->input(fn () => ['action' => 'REJECT']),
        ];
    }
}
