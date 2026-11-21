<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\HrShift;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Absensi → Shift Kerja (AbsensiDataController::shifts): CRUD shift (input = absensi/shifts.blade.php). */
class AbsensiShiftModule extends OperasionalModule
{
    public function key(): string { return 'absensi-shifts'; }
    public function menuRoutes(): array { return ['absensi.shifts.index']; }
    public function title(): string { return 'Shift Kerja'; }
    public function icon(): string { return 'fa-business-time'; }

    public function query(User $user, Request $request): Builder
    {
        return HrShift::withCount('employees');
    }

    public function defaultSort(): array { return ['start_time', 'asc']; }
    public function sortable(): array { return ['start_time' => 'Jam mulai', 'name' => 'Nama']; }
    public function searchable(): array { return ['name']; }

    public function filters(): array
    {
        return [
            Field::make('type', 'Tipe')->type('select')->options(HrShift::TYPES),
            $this->statusFilter(),
        ];
    }

    private static function hm(?string $t): string
    {
        return $t ? substr($t, 0, 5) : '-';
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => self::hm($model->start_time) . ' – ' . self::hm($model->end_time) . ' · ' . $model->type_label,
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => $model->days_label . ' · ' . self::num($model->employees_count) . ' karyawan',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('start_time', 'Mulai')->value(fn ($m) => self::hm($m->start_time)),
            Field::make('end_time', 'Selesai')->value(fn ($m) => self::hm($m->end_time)),
            Field::make('employees_count', 'Karyawan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Shift'),
            Field::make('type', 'Tipe')->type('select')->options(HrShift::TYPES),
            Field::make('start_time', 'Jam Mulai')->value(fn ($m) => self::hm($m->start_time)),
            Field::make('end_time', 'Jam Selesai')->value(fn ($m) => self::hm($m->end_time)),
            Field::make('grace_period_minutes', 'Toleransi Terlambat (menit)')->type('number'),
            Field::make('early_leave_tolerance_minutes', 'Toleransi Pulang Cepat (menit)')->type('number'),
            Field::make('working_days', 'Hari Kerja')->type('multiselect')->options(HrShift::DAYS),
            Field::make('employees_count', 'Jumlah Karyawan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Shift')->required()->max(100),
            Field::make('type', 'Tipe')->type('select')->required()->options(HrShift::TYPES)->default('MORNING'),
            Field::make('start_time', 'Jam Mulai')->type('time')->required()->value(fn ($m) => $m->start_time ? substr($m->start_time, 0, 5) : null),
            Field::make('end_time', 'Jam Selesai')->type('time')->required()->value(fn ($m) => $m->end_time ? substr($m->end_time, 0, 5) : null),
            Field::make('grace_period_minutes', 'Toleransi Terlambat (menit)')->type('number')->required()->min(0)->max(600)->default(15),
            Field::make('early_leave_tolerance_minutes', 'Toleransi Pulang Cepat (menit)')->type('number')->required()->min(0)->max(600)->default(0),
            Field::make('working_days', 'Hari Kerja')->type('multiselect')->options(HrShift::DAYS)->default([1, 2, 3, 4, 5, 6])
                ->value(fn ($m) => array_values(array_map('intval', (array) $m->working_days))),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'absensi.shifts.store',
            'update'  => 'absensi.shifts.update',
            'destroy' => 'absensi.shifts.destroy',
        ];
    }
}
