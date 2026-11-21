<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Keuangan\Support\ReportModule;
use App\AppModules\Operasional\AbsensiPayrollModule;
use App\Models\HrDepartment;
use App\Models\HrPayrollPeriod;
use App\Models\HrPayslip;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Laporan Finance → Laporan Gaji (FinancePayrollController laporan gaji): rekap gaji satu periode
 * (DISETUJUI / DIBAYAR) — ringkasan total, per departemen, lalu rincian per karyawan.
 * Angka dibaca langsung dari slip (hr_payslips) sama dengan sumber laporan web.
 * Ekspor PDF/Excel memakai route web finance.reports.gaji (?export=pdf|excel).
 */
class FinanceGajiModule extends ReportModule
{
    public const STATUSES = ['APPROVED', 'PAID'];

    public function key(): string { return 'finance-gaji'; }
    public function menuRoutes(): array { return ['finance.reports.gaji']; }
    public function title(): string { return 'Laporan Gaji'; }
    public function icon(): string { return 'fa-chart-column'; }

    /** Opsi periode laporan (terbaru dulu). */
    private static function periodOptions(): array
    {
        try {
            return HrPayrollPeriod::whereIn('status', self::STATUSES)->orderByDesc('period')->pluck('period')
                ->mapWithKeys(fn ($p) => [$p => AbsensiPayrollModule::periodLabel($p)])->all();
        } catch (\Throwable) {
            return []; // tabel penggajian belum dimigrasi
        }
    }

    private static function departmentOptions(): array
    {
        return HrDepartment::orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [
            self::filter('period', 'Periode (default terbaru)')->options(fn () => self::periodOptions()),
            self::filter('department_id', 'Departemen')->options(fn () => self::departmentOptions()),
        ];
    }

    /** Periode terpilih (filter) atau periode disetujui/dibayar terbaru. */
    private function selectedPeriod(): ?HrPayrollPeriod
    {
        $p = $this->f('period');
        // Laporan gaji bulanan: hanya periode REGULAR (THR/BONUS punya period yang sama).
        $q = HrPayrollPeriod::regular()->whereIn('status', self::STATUSES);

        return is_string($p) && preg_match('/^\d{4}-\d{2}$/', $p)
            ? (clone $q)->where('period', $p)->first()
            : $q->orderByDesc('period')->first();
    }

    protected function build(User $user, Request $request): array
    {
        $period = $this->selectedPeriod();
        if (!$period) {
            return [[self::count('kosong', 'Belum ada periode gaji yang disetujui / dibayar', 0, 'Ringkasan')]];
        }

        $dept = $this->f('department_id');
        $slips = HrPayslip::with(['employee.department'])
            ->where('payroll_period_id', $period->id)
            ->when($dept !== null && is_numeric($dept), fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('department_id', (int) $dept)))
            ->get()
            ->sortBy(fn ($s) => mb_strtolower((string) $s->employee?->full_name))
            ->values();

        $label = 'Gaji ' . AbsensiPayrollModule::periodLabel($period->period);
        $status = HrPayrollPeriod::STATUSES[$period->status] ?? $period->status;
        $sub = $label . ' · ' . $status;

        $rows = [
            self::sum('total-bruto', 'Total Bruto', $slips->sum(fn ($s) => (float) $s->gross), 'Ringkasan', $sub, 'info', $slips->count()),
            self::sum('total-potongan', 'Total Potongan', $slips->sum(fn ($s) => (float) $s->total_deductions), 'Ringkasan', $sub, 'danger'),
            self::sum('total-bersih', 'TOTAL GAJI BERSIH', $slips->sum(fn ($s) => (float) $s->net), 'Ringkasan',
                $sub . ($period->paid_at ? ' · dibayar ' . Field::formatDate($period->paid_at, 'date') : ''), 'success', $slips->count()),
        ];

        $byDept = $slips->groupBy(fn ($s) => $s->employee?->department?->name ?? 'Tanpa Departemen')->sortKeys();
        $i = 0;
        foreach ($byDept as $name => $group) {
            $rows[] = self::sum('dept-' . $i++, (string) $name, $group->sum(fn ($s) => (float) $s->net), 'Per Departemen',
                $group->count() . ' karyawan · bruto ' . Field::formatMoney($group->sum(fn ($s) => (float) $s->gross)), 'info', $group->count());
        }

        foreach ($slips as $s) {
            $info = collect([
                $s->slip_number,
                'hadir ' . (int) $s->present_days . '/' . (int) $s->scheduled_days,
                'bruto ' . Field::formatMoney($s->gross),
                'potongan ' . Field::formatMoney($s->total_deductions),
            ])->filter()->implode(' · ');
            $rows[] = [
                'id' => 'slip-' . $s->id, 'title' => $s->employee?->full_name ?? '-', 'subtitle' => $info,
                'amount' => (float) $s->net, 'badge' => 'Rincian', 'tone' => 'neutral', 'grp' => 'Rincian',
                'ref_id' => $s->id, 'v1' => (float) $s->gross, 'v2' => (float) $s->total_deductions, 't1' => $s->slip_number,
            ];
        }

        return [$rows];
    }

    public function actions(): array
    {
        $opts = self::periodOptions();
        $fields = fn () => [
            Field::make('period', 'Periode')->type('select')->required()->options($opts)
                ->default(array_key_first($opts)),
            Field::make('department_id', 'Departemen')->type('select')->options(fn () => self::departmentOptions())
                ->help('Kosongkan = semua departemen'),
        ];

        return [
            Action::make('export-pdf', 'Ekspor PDF')->route('finance.reports.gaji')->method('GET')->download()->global()
                ->icon('fa-cloud-arrow-down')->tone('neutral')->fields($fields())
                ->input(fn ($m, array $data) => ['export' => 'pdf', 'from' => $data['period'] ?? null, 'to' => $data['period'] ?? null, 'department_id' => $data['department_id'] ?? null]),
            Action::make('export-excel', 'Ekspor Excel')->route('finance.reports.gaji')->method('GET')->download()->global()
                ->icon('fa-cloud-arrow-down')->tone('neutral')->fields($fields())
                ->input(fn ($m, array $data) => ['export' => 'excel', 'from' => $data['period'] ?? null, 'to' => $data['period'] ?? null, 'department_id' => $data['department_id'] ?? null]),
        ];
    }
}
