<?php

namespace App\Observers;

use App\Models\HrDepartment;
use App\Models\HrEmployee;
use App\Models\HrPosition;
use App\Models\HrSalaryProfile;
use App\Services\EmployeeDataService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Riwayat karyawan otomatis (docs/hr-finance-v2-contract.md §7):
 * HrEmployee (position_id, department_id, employment_status) & HrSalaryProfile
 * (base_salary / daily_rate) → hr_employee_histories. Dibungkus try/catch — tidak pernah
 * menggagalkan penyimpanan data karyawan / profil gaji.
 */
class EmployeeHistoryObserver
{
    public function created(Model $model): void
    {
        if ($model instanceof HrSalaryProfile) {
            $this->salary($model, true);
        }
    }

    public function updated(Model $model): void
    {
        try {
            if ($model instanceof HrEmployee) {
                $this->employee($model);
            } elseif ($model instanceof HrSalaryProfile) {
                $this->salary($model, false);
            }
        } catch (\Throwable $e) {
            Log::warning('EmployeeHistoryObserver: ' . $e->getMessage());
        }
    }

    private function employee(HrEmployee $e): void
    {
        if ($e->wasChanged('position_id')) {
            EmployeeDataService::history($e, 'POSITION',
                self::name(HrPosition::class, $e->getOriginal('position_id')),
                self::name(HrPosition::class, $e->position_id));
        }
        if ($e->wasChanged('department_id')) {
            EmployeeDataService::history($e, 'DEPARTMENT',
                self::name(HrDepartment::class, $e->getOriginal('department_id')),
                self::name(HrDepartment::class, $e->department_id));
        }
        if ($e->wasChanged('employment_status')) {
            $labels = HrEmployee::EMPLOYMENT_STATUSES;
            $old = $e->getOriginal('employment_status');
            EmployeeDataService::history($e, 'STATUS',
                $old ? ($labels[$old] ?? $old) : null,
                $e->employment_status ? ($labels[$e->employment_status] ?? $e->employment_status) : null);
        }
    }

    private function salary(HrSalaryProfile $p, bool $created): void
    {
        try {
            $fields = ['base_salary' => 'Gaji pokok', 'daily_rate' => 'Upah harian'];
            foreach ($fields as $field => $label) {
                $new = (float) $p->{$field};
                if ($created) {
                    if ($new <= 0) continue;
                    $old = null;
                } else {
                    if (!$p->wasChanged($field)) continue;
                    $oldRaw = (float) $p->getOriginal($field);
                    if (round($oldRaw) === round($new)) continue;
                    $old = $label . ' Rp ' . number_format($oldRaw, 0, ',', '.');
                }
                EmployeeDataService::history($p->employee_id, 'SALARY', $old,
                    $label . ' Rp ' . number_format($new, 0, ',', '.'));
            }
        } catch (\Throwable $e) {
            Log::warning('EmployeeHistoryObserver (gaji): ' . $e->getMessage());
        }
    }

    private static function name(string $model, $id): ?string
    {
        if (!$id) return null;
        return $model::find($id)?->name ?? ('#' . $id);
    }
}
