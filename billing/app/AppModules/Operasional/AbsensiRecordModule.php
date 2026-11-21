<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\HrAttendanceRecord;
use App\Models\HrEmployee;
use App\Models\HrOfficeLocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Absensi → Riwayat Absensi (AbsensiController::records). Hanya baca. Tanpa filter tanggal,
 * periode default = awal bulan s/d hari ini (sama dengan web).
 */
class AbsensiRecordModule extends OperasionalModule
{
    public const TONES = ['PRESENT' => 'success', 'LATE' => 'warning', 'EARLY_LEAVE' => 'warning', 'ABSENT' => 'danger', 'PENDING' => 'neutral', 'REJECTED' => 'danger'];

    public function key(): string { return 'absensi-records'; }
    public function menuRoutes(): array { return ['absensi.records.index']; }
    public function title(): string { return 'Riwayat Absensi'; }
    public function icon(): string { return 'fa-clock-rotate-left'; }

    public function query(User $user, Request $request): Builder
    {
        $q = HrAttendanceRecord::with(['employee', 'officeLocation', 'shift']);
        if (($id = $request->route('id')) !== null && $id !== '_') return $q;
        if ($this->filterValue('from') === null && $this->filterValue('to') === null) {
            $q->where('captured_at', '>=', now()->startOfMonth())->where('captured_at', '<=', now()->endOfDay());
        }
        return $q;
    }

    public function defaultSort(): array { return ['captured_at', 'desc']; }
    public function sortable(): array { return ['captured_at' => 'Waktu']; }
    public function searchable(): array { return ['employee.full_name', 'employee.employee_code']; }

    public function filters(): array
    {
        return [
            self::dateFrom('captured_at'),
            self::dateTo('captured_at'),
            Field::make('status', 'Status')->type('select')->options(HrAttendanceRecord::STATUSES),
            Field::make('type', 'Tipe')->type('select')->options(HrAttendanceRecord::TYPES)
                ->apply(fn ($q, $v) => $q->where('attendance_type', $v)),
            Field::make('employee_id', 'Karyawan')->type('select')
                ->options(fn () => HrEmployee::orderBy('full_name')->get(['id', 'full_name', 'employee_code'])
                    ->mapWithKeys(fn ($e) => [$e->id => $e->full_name . ($e->employee_code ? ' (' . $e->employee_code . ')' : '')])->all()),
            Field::make('office_location_id', 'Lokasi')->type('select')
                ->options(fn () => HrOfficeLocation::orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->employee?->full_name ?? '-',
            'subtitle' => $model->type_label . ' · ' . Field::formatDate($model->captured_at),
            'badge'    => ['label' => $model->status_label, 'tone' => self::TONES[$model->status] ?? 'neutral'],
            'meta'     => trim(($model->officeLocation?->name ?? $model->branch_code ?? '') . ' · ' . round((float) $model->distance_meters) . ' m', ' ·'),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('captured_at', 'Waktu')->type('datetime'),
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee?->full_name),
            Field::make('attendance_type', 'Tipe')->type('select')->options(HrAttendanceRecord::TYPES),
            Field::make('status', 'Status')->type('select')->options(HrAttendanceRecord::STATUSES)->badge(self::TONES),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('captured_at', 'Waktu')->type('datetime'),
            Field::make('employee', 'Karyawan')->value(fn ($m) => $m->employee ? $m->employee->full_name . ($m->employee->employee_code ? ' (' . $m->employee->employee_code . ')' : '') : null),
            Field::make('attendance_type', 'Tipe')->type('select')->options(HrAttendanceRecord::TYPES),
            Field::make('status', 'Status')->type('select')->options(HrAttendanceRecord::STATUSES)->badge(self::TONES),
            Field::make('shift', 'Shift')->value(fn ($m) => $m->shift?->name),
            Field::make('office', 'Lokasi Kantor')->value(fn ($m) => $m->officeLocation?->name ?? $m->branch_code),
            $this->locationField('location', 'Koordinat'),
            Field::make('distance_meters', 'Jarak (m)')->type('number')->value(fn ($m) => round((float) $m->distance_meters)),
            Field::make('accuracy', 'Akurasi GPS (m)')->type('number')->value(fn ($m) => round((float) $m->accuracy)),
            Field::make('face_confidence', 'Kecocokan Wajah')->value(fn ($m) => round((float) $m->face_confidence * 100) . '%'),
            Field::make('fake_gps_detected', 'Fake GPS Terdeteksi')->type('toggle'),
            Field::make('note', 'Catatan')->type('textarea'),
        ];
    }
}
