<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\HrDepartment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Absensi → Departemen & Jabatan, bagian Departemen (AbsensiHrController::org). Jabatan = modul
 * absensi-positions (menu yang sama, permission sama).
 */
class AbsensiDepartmentModule extends OperasionalModule
{
    public function key(): string { return 'absensi-departments'; }
    public function menuRoutes(): array { return ['absensi.org.index']; }
    public function title(): string { return 'Departemen'; }
    public function icon(): string { return 'fa-sitemap'; }

    public function query(User $user, Request $request): Builder
    {
        return HrDepartment::withCount(['employees', 'positions']);
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'employees_count' => 'Jumlah karyawan']; }
    public function searchable(): array { return ['name', 'code']; }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->code ?: null,
            'meta'     => self::num($model->employees_count) . ' karyawan · ' . self::num($model->positions_count) . ' jabatan',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('code', 'Kode'),
            Field::make('employees_count', 'Karyawan')->type('number'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Departemen'),
            Field::make('code', 'Kode'),
            Field::make('employees_count', 'Jumlah Karyawan')->type('number'),
            Field::make('positions_count', 'Jumlah Jabatan')->type('number'),
        ];
    }

    public function detail(Model $model): array
    {
        return parent::detail($model) + ['sections' => [
            ['title' => 'Jabatan', 'fields' => $model->positions()->orderByDesc('level')->orderBy('name')->get()
                ->map(fn ($p) => self::line($p->name, 'Level ' . $p->level))->values()->all()],
        ]];
    }

    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Departemen')->required()->max(191),
            Field::make('code', 'Kode')->max(30)->help('Opsional, unik'),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'absensi.org.departments.store',
            'update'  => 'absensi.org.departments.update',
            'destroy' => 'absensi.org.departments.destroy',
        ];
    }
}
