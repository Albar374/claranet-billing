<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\Models\HrDepartment;
use App\Models\HrEmployee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Absensi → Saldo Cuti: karyawan × tahun (jatah, sisa tahun lalu, penyesuaian, terpakai, menunggu, sisa).
 * Ringkasan dari LeaveBalanceService::summary (sama dengan web); ubah diteruskan ke
 * absensi.leave-balances.update (PUT absensi/saldo-cuti/{employee}). Kontrak: docs/hr-finance-v2-contract.md §6.
 */
class AbsensiLeaveBalanceModule extends OperasionalModule
{
    /** @var array<string, array> cache summary per "employee:year" dalam satu request */
    private array $sum = [];

    public function key(): string { return 'hr-leave-balances'; }
    public function menuRoutes(): array { return ['absensi.leave-balances.index']; }
    public function title(): string { return 'Saldo Cuti'; }
    public function icon(): string { return 'fa-umbrella-beach'; }

    public function query(User $user, Request $request): Builder
    {
        return HrEmployee::with(['department', 'position'])->where('is_active', true)->orderBy('full_name');
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['full_name' => 'Nama']; }
    public function searchable(): array { return ['full_name', 'employee_code']; }

    private static function yearOptions(): array
    {
        $y = (int) now()->year;
        return collect(range($y + 1, $y - 3))->mapWithKeys(fn ($v) => [(string) $v => (string) $v])->all();
    }

    public function filters(): array
    {
        return [
            // Tahun hanya memengaruhi ringkasan (bukan baris), jadi apply kosong.
            Field::make('year', 'Tahun')->type('select')->options(fn () => self::yearOptions())->apply(fn ($q, $v) => null),
            Field::make('department_id', 'Departemen')->type('select')
                ->options(fn () => HrDepartment::orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    private function year(): int
    {
        $v = $this->filterValue('year') ?? $this->request?->query('year');
        return is_numeric($v) ? (int) $v : (int) now()->year;
    }

    /** Ringkasan saldo (service B4) — fallback hitung kasar dari kolom bila service belum ada. */
    private function summary(Model $e, ?int $year = null): array
    {
        $year ??= $this->year();
        $k = $e->id . ':' . $year;
        if (isset($this->sum[$k])) return $this->sum[$k];

        $s = null;
        if (class_exists(\App\Services\LeaveBalanceService::class)) {
            try {
                $s = \App\Services\LeaveBalanceService::summary($e, $year);
            } catch (\Throwable) {
                $s = null;
            }
        }
        if (!is_array($s)) {
            $row = $this->balanceRow($e, $year);
            $quota = (int) ($row->quota ?? $e->leave_balance ?? 12);
            $carry = (int) ($row->carried_over ?? 0);
            $adj = (int) ($row->adjustment ?? 0);
            $s = ['year' => $year, 'quota' => $quota, 'carried_over' => $carry, 'adjustment' => $adj,
                'entitlement' => $quota + $carry + $adj, 'used' => 0, 'pending' => 0, 'remaining' => $quota + $carry + $adj];
        }
        return $this->sum[$k] = $s;
    }

    private function balanceRow(Model $e, int $year): ?object
    {
        try {
            return DB::table('hr_leave_balances')->where('employee_id', $e->id)->where('year', $year)->first();
        } catch (\Throwable) {
            return null;
        }
    }

    public function row(Model $m): array
    {
        $s = $this->summary($m);
        $remaining = (int) ($s['remaining'] ?? 0);

        return [
            'id'       => $m->id,
            'title'    => $m->full_name,
            'subtitle' => trim(($m->employee_code ? $m->employee_code . ' · ' : '') . ($m->department?->name ?? $m->title ?? '')) ?: '-',
            'badge'    => ['label' => 'Sisa ' . $remaining . ' hari', 'tone' => $remaining <= 0 ? 'danger' : ($remaining <= 3 ? 'warning' : 'success')],
            'meta'     => $this->year() . ' · hak ' . (int) ($s['entitlement'] ?? 0) . ' · terpakai ' . (int) ($s['used'] ?? 0)
                . ((int) ($s['pending'] ?? 0) > 0 ? ' · menunggu ' . (int) $s['pending'] : ''),
        ];
    }

    private function sv(string $key): \Closure
    {
        return fn ($m) => $this->summary($m)[$key] ?? null;
    }

    public function listFields(): array
    {
        return [
            Field::make('full_name', 'Nama'),
            Field::make('entitlement', 'Hak Cuti')->type('number')->value($this->sv('entitlement')),
            Field::make('used', 'Terpakai')->type('number')->value($this->sv('used')),
            Field::make('remaining', 'Sisa')->type('number')->value($this->sv('remaining')),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('full_name', 'Nama'),
            Field::make('employee_code', 'Kode Karyawan'),
            Field::make('department', 'Departemen')->value(fn ($m) => $m->department?->name),
            Field::make('year', 'Tahun')->value($this->sv('year')),
            Field::make('leave_balance', 'Jatah Cuti / Tahun (default)')->type('number'),
            Field::make('quota', 'Jatah Tahun Ini')->type('number')->value($this->sv('quota')),
            Field::make('carried_over', 'Sisa Tahun Lalu')->type('number')->value($this->sv('carried_over')),
            Field::make('adjustment', 'Penyesuaian')->type('number')->value($this->sv('adjustment')),
            Field::make('entitlement', 'Total Hak Cuti')->type('number')->value($this->sv('entitlement')),
            Field::make('used', 'Terpakai (disetujui)')->type('number')->value($this->sv('used')),
            Field::make('pending', 'Menunggu Persetujuan')->type('number')->value($this->sv('pending')),
            Field::make('remaining', 'Sisa Cuti')->type('number')->value($this->sv('remaining')),
            Field::make('notes', 'Catatan')->type('textarea')->value(fn ($m) => $this->balanceRow($m, $this->year())?->notes),
        ];
    }

    /** Nama input = form web absensi.leave-balances.update. */
    public function formFields(): array
    {
        return [
            Field::make('year', 'Tahun')->type('select')->required()->options(fn () => self::yearOptions())
                ->value(fn ($m) => (string) $this->year()),
            Field::make('quota', 'Jatah Cuti (hari)')->type('number')->required()->min(0)->max(365)->value($this->sv('quota')),
            Field::make('carried_over', 'Sisa Tahun Lalu (hari)')->type('number')->min(0)->max(365)->value($this->sv('carried_over')),
            Field::make('adjustment', 'Penyesuaian (hari)')->type('number')->min(-365)->max(365)->value($this->sv('adjustment'))
                ->help('Boleh negatif, mis. potong cuti bersama'),
            Field::make('notes', 'Catatan')->type('textarea')->max(255)
                ->value(fn ($m) => $this->balanceRow($m, $this->year())?->notes),
        ];
    }

    public function formFieldsFor(string $mode): array
    {
        return $mode === 'edit' ? $this->formFields() : [];
    }

    public function routes(): array
    {
        return ['update' => 'absensi.leave-balances.update'];
    }
}
