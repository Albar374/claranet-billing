<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\HrDepartment;
use App\Models\HrEmployee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Absensi → Gaji Karyawan (SalaryProfileController): daftar karyawan + profil gaji.
 * Profil di-set sekali dan berlaku terus sampai diubah. Simpan diteruskan ke route web
 * absensi.salaries.update (validasi, audit & hitung ulang slip DRAFT identik web).
 * Kontrak: docs/payroll-contract.md.
 */
class AbsensiSalaryModule extends OperasionalModule
{
    public const SALARY_TYPES = ['MONTHLY' => 'Bulanan', 'DAILY' => 'Harian'];
    public const ABSENT_MODES = ['PRORATE' => 'Prorata gaji pokok', 'FIXED' => 'Nominal tetap per hari'];
    public const COMPONENT_TYPES = ['EARNING' => 'Pendapatan', 'DEDUCTION' => 'Potongan'];
    // PPh21 TER & BPJS resmi (docs/hr-finance-v2-contract.md §4).
    public const PTKP = ['TK/0' => 'TK/0', 'TK/1' => 'TK/1', 'TK/2' => 'TK/2', 'TK/3' => 'TK/3', 'K/0' => 'K/0', 'K/1' => 'K/1', 'K/2' => 'K/2', 'K/3' => 'K/3'];
    public const TAX_METHODS = ['NONE' => 'Tidak dipotong', 'PERCENT' => 'Persen sederhana', 'TER' => 'PPh21 TER (PP 58/2023)'];
    public const BPJS_MODES = ['NONE' => 'Tidak ada', 'PERCENT' => 'Persen sederhana', 'OFFICIAL' => 'BPJS resmi (Kes, JHT, JP, JKK, JKM)'];

    public function key(): string { return 'hr-salaries'; }
    public function menuRoutes(): array { return ['absensi.salaries.index']; }
    public function title(): string { return 'Gaji Karyawan'; }
    public function icon(): string { return 'fa-money-check-dollar'; }

    public function query(User $user, Request $request): Builder
    {
        return HrEmployee::with(['salaryProfile', 'salaryComponents', 'department', 'position'])
            ->orderByDesc('is_active')->orderBy('full_name');
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['full_name' => 'Nama']; }
    public function searchable(): array { return ['full_name', 'employee_code']; }

    public function filters(): array
    {
        return [
            Field::make('profile', 'Profil Gaji')->type('select')
                ->options(['set' => 'Sudah diatur (aktif)', 'inactive' => 'Tidak ikut penggajian', 'missing' => 'Belum diatur'])
                ->apply(fn ($q, $v) => match ($v) {
                    'set'      => $q->whereHas('salaryProfile', fn ($p) => $p->where('is_active', true)),
                    'inactive' => $q->whereHas('salaryProfile', fn ($p) => $p->where('is_active', false)),
                    'missing'  => $q->doesntHave('salaryProfile'),
                    default    => null,
                }),
            Field::make('salary_type', 'Jenis Gaji')->type('select')->options(self::SALARY_TYPES)
                ->apply(fn ($q, $v) => $q->whereHas('salaryProfile', fn ($p) => $p->where('salary_type', $v))),
            Field::make('department_id', 'Departemen')->type('select')
                ->options(fn () => HrDepartment::orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    public function row(Model $model): array
    {
        $p = $model->salaryProfile;
        $pay = $p
            ? ($p->salary_type === 'DAILY'
                ? self::rupiah($p->daily_rate) . '/hari'
                : self::rupiah($p->base_salary) . '/bulan')
            : 'Profil gaji belum diatur';

        return [
            'id'       => $model->id,
            'title'    => $model->full_name,
            'subtitle' => trim(($model->employee_code ? $model->employee_code . ' · ' : '') . ($model->department?->name ?? $model->title ?? '')) ?: '-',
            'badge'    => !$p ? ['label' => 'Belum diatur', 'tone' => 'warning']
                : ($p->is_active ? ['label' => self::SALARY_TYPES[$p->salary_type] ?? $p->salary_type, 'tone' => 'success'] : ['label' => 'Tidak ikut', 'tone' => 'neutral']),
            'meta'     => $pay,
        ];
    }

    /** Nilai profil (atau default kolom bila profil belum ada). */
    private static function prof(string $col, mixed $default = 0): \Closure
    {
        return fn ($m) => $m->salaryProfile?->{$col} ?? $default;
    }

    public function listFields(): array
    {
        return [
            Field::make('full_name', 'Nama'),
            Field::make('salary_type', 'Jenis Gaji')->type('select')->options(self::SALARY_TYPES)->value(self::prof('salary_type', null)),
            Field::make('base_salary', 'Gaji Pokok')->money()->value(self::prof('base_salary', null)),
        ];
    }

    public function detailFields(): array
    {
        $isDaily = fn ($m) => $m?->salaryProfile?->salary_type === 'DAILY';

        return [
            Field::make('full_name', 'Nama'),
            Field::make('employee_code', 'Kode Karyawan'),
            Field::make('department', 'Departemen')->value(fn ($m) => $m->department?->name),
            Field::make('position', 'Jabatan')->value(fn ($m) => $m->position?->name ?? $m->title),
            Field::make('profile_status', 'Profil Gaji')->value(fn ($m) => !$m->salaryProfile ? 'Belum diatur'
                : ($m->salaryProfile->is_active ? 'Aktif (ikut penggajian)' : 'Tidak ikut penggajian')),
            Field::make('salary_type', 'Jenis Gaji')->type('select')->options(self::SALARY_TYPES)->value(self::prof('salary_type', null)),
            Field::make('base_salary', 'Gaji Pokok / Bulan')->money()->value(fn ($m) => $isDaily($m) ? null : $m->salaryProfile?->base_salary),
            Field::make('daily_rate', 'Upah / Hari Hadir')->money()->value(fn ($m) => $isDaily($m) ? $m->salaryProfile?->daily_rate : null),
            Field::make('fixed_allowance', 'Tunjangan Tetap / Bulan')->money()->value(self::prof('fixed_allowance', null)),
            Field::make('transport_per_day', 'Uang Transport / Hari')->money()->value(self::prof('transport_per_day', null)),
            Field::make('meal_per_day', 'Uang Makan / Hari')->money()->value(self::prof('meal_per_day', null)),
            Field::make('overtime_rate_per_hour', 'Upah Lembur / Jam')->money()->value(self::prof('overtime_rate_per_hour', null)),
            Field::make('late_deduction_per_occurrence', 'Potongan Terlambat / Kejadian')->money()->value(self::prof('late_deduction_per_occurrence', null)),
            Field::make('late_deduction_per_minute', 'Potongan Terlambat / Menit')->money()->value(self::prof('late_deduction_per_minute', null)),
            Field::make('absent_deduction_mode', 'Potongan Tidak Hadir')->type('select')->options(self::ABSENT_MODES)->value(self::prof('absent_deduction_mode', null)),
            Field::make('absent_deduction_amount', 'Potongan Tidak Hadir / Hari')->money()
                ->value(fn ($m) => $m->salaryProfile?->absent_deduction_mode === 'FIXED' ? $m->salaryProfile->absent_deduction_amount : null),
            Field::make('tax_method', 'Metode PPh21')->type('select')->options(self::TAX_METHODS)->value(self::prof('tax_method', null)),
            Field::make('ptkp_status', 'Status PTKP')->value(fn ($m) => ($m->salaryProfile?->tax_method ?? null) === 'TER' ? $m->salaryProfile?->ptkp_status : null),
            Field::make('tax_percent', 'PPh21 (%)')->type('number')
                ->value(fn ($m) => ($m->salaryProfile?->tax_method ?? 'PERCENT') === 'PERCENT' ? $m->salaryProfile?->tax_percent : null),
            Field::make('tax_borne_by_company', 'PPh21 Ditanggung Perusahaan')->type('toggle')->value(self::prof('tax_borne_by_company', null)),
            Field::make('bpjs_mode', 'Mode BPJS')->type('select')->options(self::BPJS_MODES)->value(self::prof('bpjs_mode', null)),
            Field::make('bpjs_percent', 'BPJS Karyawan (%)')->type('number')
                ->value(fn ($m) => ($m->salaryProfile?->bpjs_mode ?? 'PERCENT') === 'PERCENT' ? $m->salaryProfile?->bpjs_percent : null),
            Field::make('bpjs_programs', 'Program BPJS')->value(fn ($m) => ($m->salaryProfile?->bpjs_mode ?? null) !== 'OFFICIAL' ? null
                : (collect(['bpjs_kesehatan' => 'Kesehatan', 'bpjs_jht' => 'JHT', 'bpjs_jp' => 'JP', 'bpjs_jkk_jkm' => 'JKK+JKM'])
                    ->filter(fn ($l, $col) => (bool) ($m->salaryProfile?->{$col} ?? true))->implode(', ') ?: '-')),
            Field::make('jkk_rate', 'Tarif JKK (%)')->type('number')
                ->value(fn ($m) => ($m->salaryProfile?->bpjs_mode ?? null) === 'OFFICIAL' ? $m->salaryProfile?->jkk_rate : null),
            Field::make('bpjs_wage_base', 'Dasar Upah BPJS')->money()
                ->value(fn ($m) => ($m->salaryProfile?->bpjs_mode ?? null) === 'OFFICIAL' ? $m->salaryProfile?->bpjs_wage_base : null),
            Field::make('notes', 'Catatan')->type('textarea')->value(self::prof('notes', null)),
            Field::make('updated_at', 'Terakhir Diubah')->type('datetime')->value(fn ($m) => $m->salaryProfile?->updated_at),
        ];
    }

    /** Detail + section "Komponen Tambahan" (pendapatan / potongan tetap per karyawan). */
    public function detail(Model $model): array
    {
        $out = ['fields' => $this->resolveFields($this->detailFields(), $model)];
        $comps = $model->salaryComponents->map(fn ($c) => [
            'label'   => $c->name . ' · ' . (self::COMPONENT_TYPES[$c->type] ?? $c->type) . ($c->is_active ? '' : ' (nonaktif)'),
            'value'   => (float) $c->amount,
            'display' => ($c->type === 'DEDUCTION' ? '− ' : '') . self::rupiah($c->amount),
        ])->values()->all();
        if ($comps) $out['sections'] = [['title' => 'Komponen Tambahan', 'fields' => $comps]];

        return $out;
    }

    /** Nama input = kolom hr_salary_profiles (+ components[i][...]) di form web Gaji Karyawan. */
    public function formFields(): array
    {
        return [
            Field::make('salary_type', 'Jenis Gaji')->type('select')->options(self::SALARY_TYPES)->required()->default('MONTHLY')
                ->value(self::prof('salary_type', 'MONTHLY')),
            Field::make('base_salary', 'Gaji Pokok / Bulan')->money()->min(0)->showIf('salary_type', '=', 'MONTHLY')
                ->value(self::prof('base_salary')),
            Field::make('daily_rate', 'Upah / Hari Hadir')->money()->min(0)->showIf('salary_type', '=', 'DAILY')
                ->value(self::prof('daily_rate')),
            Field::make('fixed_allowance', 'Tunjangan Tetap / Bulan')->money()->min(0)->value(self::prof('fixed_allowance')),
            Field::make('transport_per_day', 'Uang Transport / Hari Hadir')->money()->min(0)->value(self::prof('transport_per_day')),
            Field::make('meal_per_day', 'Uang Makan / Hari Hadir')->money()->min(0)->value(self::prof('meal_per_day')),
            Field::make('overtime_rate_per_hour', 'Upah Lembur / Jam')->money()->min(0)->value(self::prof('overtime_rate_per_hour'))
                ->help('Dari pengajuan Lembur (jam) yang disetujui'),
            Field::make('late_deduction_per_occurrence', 'Potongan Terlambat / Kejadian')->money()->min(0)->value(self::prof('late_deduction_per_occurrence')),
            Field::make('late_deduction_per_minute', 'Potongan Terlambat / Menit')->money()->min(0)->value(self::prof('late_deduction_per_minute')),
            Field::make('absent_deduction_mode', 'Potongan Tidak Hadir')->type('select')->options(self::ABSENT_MODES)->default('PRORATE')
                ->showIf('salary_type', '=', 'MONTHLY')->value(self::prof('absent_deduction_mode', 'PRORATE'))
                ->help('Hanya gaji bulanan; harian dibayar per hari hadir'),
            Field::make('absent_deduction_amount', 'Potongan Tidak Hadir / Hari')->money()->min(0)
                ->showIf('absent_deduction_mode', '=', 'FIXED')->value(self::prof('absent_deduction_amount')),
            // Pajak: NONE | PERCENT (lama, tax_percent) | TER (PPh21 TER sesuai status PTKP).
            Field::make('tax_method', 'Metode PPh21')->type('select')->options(self::TAX_METHODS)->required()->default('PERCENT')
                ->value(self::prof('tax_method', 'PERCENT')),
            Field::make('ptkp_status', 'Status PTKP')->type('select')->options(self::PTKP)->default('TK/0')
                ->showIf('tax_method', '=', 'TER')->value(self::prof('ptkp_status', 'TK/0'))
                ->help('TK = tidak kawin, K = kawin; angka = jumlah tanggungan (maks 3)'),
            Field::make('tax_percent', 'PPh21 (% bruto)')->type('number')->min(0)->max(100)
                ->showIf('tax_method', '=', 'PERCENT')->value(self::prof('tax_percent')),
            Field::make('tax_borne_by_company', 'PPh21 Ditanggung Perusahaan')->type('toggle')->default(false)
                ->showIf('tax_method', '!=', 'NONE')->value(fn ($m) => (bool) ($m->salaryProfile?->tax_borne_by_company ?? false))
                ->help('Pajak tidak dipotong dari gaji, tetap dilaporkan'),
            // BPJS: NONE | PERCENT (lama, bpjs_percent) | OFFICIAL (program resmi).
            Field::make('bpjs_mode', 'Mode BPJS')->type('select')->options(self::BPJS_MODES)->required()->default('PERCENT')
                ->value(self::prof('bpjs_mode', 'PERCENT')),
            Field::make('bpjs_percent', 'BPJS Karyawan (% gaji pokok)')->type('number')->min(0)->max(100)
                ->showIf('bpjs_mode', '=', 'PERCENT')->value(self::prof('bpjs_percent')),
            Field::make('bpjs_kesehatan', 'BPJS Kesehatan')->type('toggle')->default(true)->showIf('bpjs_mode', '=', 'OFFICIAL')
                ->value(fn ($m) => (bool) ($m->salaryProfile?->bpjs_kesehatan ?? true))->help('Karyawan 1%, perusahaan 4%'),
            Field::make('bpjs_jht', 'BPJS JHT')->type('toggle')->default(true)->showIf('bpjs_mode', '=', 'OFFICIAL')
                ->value(fn ($m) => (bool) ($m->salaryProfile?->bpjs_jht ?? true))->help('Karyawan 2%, perusahaan 3,7%'),
            Field::make('bpjs_jp', 'BPJS JP (Pensiun)')->type('toggle')->default(true)->showIf('bpjs_mode', '=', 'OFFICIAL')
                ->value(fn ($m) => (bool) ($m->salaryProfile?->bpjs_jp ?? true))->help('Karyawan 1%, perusahaan 2%'),
            Field::make('bpjs_jkk_jkm', 'BPJS JKK & JKM')->type('toggle')->default(true)->showIf('bpjs_mode', '=', 'OFFICIAL')
                ->value(fn ($m) => (bool) ($m->salaryProfile?->bpjs_jkk_jkm ?? true))->help('Ditanggung perusahaan'),
            Field::make('jkk_rate', 'Tarif JKK (%)')->type('number')->min(0.24)->max(1.74)->default(0.24)->showIf('bpjs_mode', '=', 'OFFICIAL')
                ->value(self::prof('jkk_rate', 0.24))->help('0,24 – 1,74 sesuai tingkat risiko'),
            Field::make('bpjs_wage_base', 'Dasar Upah BPJS')->money()->min(0)->showIf('bpjs_mode', '=', 'OFFICIAL')
                ->value(self::prof('bpjs_wage_base', null))->help('Kosongkan = gaji pokok + tunjangan tetap'),
            Field::make('is_active', 'Ikut Penggajian')->type('toggle')->default(true)->value(fn ($m) => (bool) ($m->salaryProfile?->is_active ?? true))
                ->help('Nonaktifkan agar karyawan ini tidak dihitung'),
            Field::make('notes', 'Catatan')->type('textarea')->max(255)->value(self::prof('notes', null)),
            Field::repeater('components', 'Komponen Tambahan')
                ->fields([
                    Field::make('name', 'Nama Komponen')->required()->max(100),
                    Field::make('type', 'Jenis')->type('select')->options(self::COMPONENT_TYPES)->required()->default('EARNING'),
                    Field::make('amount', 'Nominal / Bulan')->money()->required()->min(0),
                    Field::make('is_active', 'Aktif')->type('toggle')->default(true),
                ])
                ->value(fn ($m) => $m->salaryComponents->map(fn ($c) => [
                    'name' => $c->name, 'type' => $c->type, 'amount' => (float) $c->amount, 'is_active' => (bool) $c->is_active,
                ])->values()->all())
                ->help('Tunjangan / potongan tetap tambahan per bulan'),
        ];
    }

    /** Hanya ubah (karyawan dibuat dari Manajemen User / menu Karyawan). */
    public function formFieldsFor(string $mode): array
    {
        return $mode === 'edit' ? $this->formFields() : [];
    }

    public function routes(): array
    {
        return ['update' => 'absensi.salaries.update'];
    }
}
