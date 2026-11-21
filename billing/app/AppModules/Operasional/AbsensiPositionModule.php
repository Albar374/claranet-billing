<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\HrDepartment;
use App\Models\HrPosition;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Absensi → Departemen & Jabatan, bagian Jabatan (AbsensiHrController::org). Satu halaman web
 * berisi dua tabel; menu `absensi.org.index` membuka modul Departemen, modul ini memakai
 * permission yang sama.
 */
class AbsensiPositionModule extends OperasionalModule
{
    public function key(): string { return 'absensi-positions'; }
    /** Route yang sama — Registry memetakan menu ke modul pertama (Departemen). */
    public function menuRoutes(): array { return ['absensi.org.index']; }
    public function title(): string { return 'Jabatan'; }
    public function icon(): string { return 'fa-user-tie'; }

    /** Sama dengan AbsensiHrController::org (level tertinggi dulu, lalu nama). */
    public function query(User $user, Request $request): Builder
    {
        return HrPosition::with('department')->withCount('employees')->orderByDesc('level')->orderBy('name');
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['name' => 'Nama', 'level' => 'Level']; }
    public function searchable(): array { return ['name', 'department.name']; }

    private static function departmentOptions(): \Closure
    {
        return fn () => HrDepartment::orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [Field::make('department_id', 'Departemen')->type('select')->options(self::departmentOptions())];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->department?->name ?? 'Tanpa departemen',
            'badge'    => ['label' => 'Level ' . $model->level, 'tone' => 'info'],
            'meta'     => self::num($model->employees_count) . ' karyawan',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('department', 'Departemen')->value(fn ($m) => $m->department?->name),
            Field::make('level', 'Level')->type('number'),
            Field::make('employees_count', 'Karyawan')->type('number'),
        ];
    }

    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Jabatan')->required()->max(191),
            Field::make('department_id', 'Departemen')->type('select')->options(self::departmentOptions()),
            Field::make('level', 'Level')->type('number')->required()->min(1)->max(10)->default(1)
                ->help('1 – 10 (makin besar makin tinggi)'),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'absensi.org.positions.store',
            'update'  => 'absensi.org.positions.update',
            'destroy' => 'absensi.org.positions.destroy',
        ];
    }
}
