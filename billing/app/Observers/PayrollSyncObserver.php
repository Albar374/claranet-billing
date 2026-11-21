<?php

namespace App\Observers;

use App\Models\HrAttendanceCorrection;
use App\Models\HrAttendanceRecord;
use App\Models\HrEmployee;
use App\Models\HrLeaveRequest;
use App\Models\HrSalaryComponent;
use App\Models\HrSalaryProfile;
use App\Models\HrShiftPattern;
use App\Models\HrShiftSchedule;
use App\Services\PayrollService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Sinkron otomatis penggajian: setiap perubahan absensi / izin / koreksi / jadwal / profil gaji
 * → slip DRAFT periode terkait dihitung ulang. Dijalankan setelah commit dan dibungkus try/catch
 * sehingga TIDAK PERNAH menggagalkan absen, persetujuan izin, dsb. Periode APPROVED/PAID tidak disentuh.
 */
class PayrollSyncObserver implements ShouldHandleEventsAfterCommit
{
    public function created(Model $model): void
    {
        $this->sync($model, 'created');
    }

    public function updated(Model $model): void
    {
        $this->sync($model, 'updated');
    }

    public function deleted(Model $model): void
    {
        $this->sync($model, 'deleted');
    }

    private function sync(Model $m, string $event): void
    {
        try {
            $svc = app(PayrollService::class);

            if ($m instanceof HrAttendanceRecord) {
                foreach ($this->pairs($m, 'employee_id', 'captured_at', $event) as [$empId, $date]) {
                    if ($e = HrEmployee::find($empId)) $svc->recalculateEmployee($e, $date);
                }
            } elseif ($m instanceof HrLeaveRequest) {
                $this->syncLeave($svc, $m, $event);
            } elseif ($m instanceof HrAttendanceCorrection) {
                if ($event === 'updated' && $m->wasChanged('status') && $m->status === 'APPROVED' && $m->date) {
                    if ($e = HrEmployee::find($m->employee_id)) $svc->recalculateEmployee($e, $m->date);
                }
            } elseif ($m instanceof HrShiftSchedule) {
                foreach ($this->pairs($m, 'employee_id', 'date', $event) as [$empId, $date]) {
                    if ($e = HrEmployee::find($empId)) $svc->recalculateEmployee($e, $date);
                }
            } elseif ($m instanceof HrSalaryProfile || $m instanceof HrSalaryComponent || $m instanceof HrShiftPattern) {
                $ids = array_unique(array_filter([$m->employee_id, $this->previous($m, 'employee_id', $event)]));
                foreach ($ids as $empId) {
                    if ($e = HrEmployee::find($empId)) $svc->recalculateEmployeeDrafts($e);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Payroll sync gagal (' . class_basename($m) . " #{$m->getKey()} {$event}): " . $e->getMessage());
        }
    }

    private function syncLeave(PayrollService $svc, HrLeaveRequest $l, string $event): void
    {
        $relevant = match ($event) {
            'deleted' => $l->status === 'APPROVED',
            'updated' => $l->wasChanged('status')
                || ($l->status === 'APPROVED' && $l->wasChanged(['date_start', 'date_end', 'target_date', 'leave_type', 'request_hours', 'employee_id'])),
            default   => $l->status === 'APPROVED',
        };
        if (!$relevant) return;

        $dates = array_filter([
            $l->date_start, $l->date_end, $l->target_date,
            $this->previous($l, 'date_start', $event), $this->previous($l, 'date_end', $event), $this->previous($l, 'target_date', $event),
        ]);
        if (!$dates) return;
        $dates = array_map(fn ($d) => Carbon::parse($d)->toDateString(), $dates);

        $ids = array_unique(array_filter([$l->employee_id, $this->previous($l, 'employee_id', $event)]));
        foreach ($ids as $empId) {
            if ($e = HrEmployee::find($empId)) $svc->recalculateEmployeeRange($e, min($dates), max($dates));
        }
    }

    /** Pasangan [employee_id, tanggal] sekarang + sebelum diubah (bila berubah). */
    private function pairs(Model $m, string $empKey, string $dateKey, string $event): array
    {
        $out = [];
        if ($m->{$dateKey}) {
            $out[] = [$m->{$empKey}, Carbon::parse($m->{$dateKey})->toDateString()];
        }
        $prevDate = $this->previous($m, $dateKey, $event);
        $prevEmp  = $this->previous($m, $empKey, $event) ?? $m->{$empKey};
        if ($prevDate || $this->previous($m, $empKey, $event)) {
            $date = $prevDate ? Carbon::parse($prevDate)->toDateString() : ($out[0][1] ?? null);
            if ($date) $out[] = [$prevEmp, $date];
        }
        return array_values(array_unique($out, SORT_REGULAR));
    }

    /** Nilai atribut sebelum update terakhir (null bila tidak berubah / bukan update). */
    private function previous(Model $m, string $key, string $event)
    {
        if ($event !== 'updated' || !$m->wasChanged($key)) return null;
        if (method_exists($m, 'getPrevious')) {
            return $m->getPrevious()[$key] ?? null;
        }
        return null;
    }
}
