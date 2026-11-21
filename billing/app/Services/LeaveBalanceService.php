<?php

namespace App\Services;

use App\Models\HrEmployee;
use App\Models\HrLeaveBalance;
use App\Models\HrLeaveRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Saldo cuti tahunan (docs/hr-finance-v2-contract.md §6).
 * - hr_employees.leave_balance = JATAH cuti per tahun (default 12).
 * - Baris hr_leave_balances per tahun dibuat otomatis: quota = jatah karyawan,
 *   carried_over = min(sisa tahun lalu, setting hr_leave_carry_max; default 0).
 * - used = Σ hari kerja terjadwal izin TAHUNAN APPROVED dalam tahun; pending = idem PENDING.
 * - remaining = entitlement − used − pending (yang masih bisa diajukan).
 */
class LeaveBalanceService
{
    public const LEAVE_TYPE = 'TAHUNAN';

    public static function carryMax(): int
    {
        return max(0, (int) setting('hr_leave_carry_max', 0));
    }

    private static function tableReady(): bool
    {
        static $ready = null;
        return $ready ??= Schema::hasTable('hr_leave_balances');
    }

    /** Hari kerja terjadwal karyawan dalam rentang (libur jadwal tidak dihitung). */
    public static function workingDays(HrEmployee $e, Carbon|string $start, Carbon|string $end): int
    {
        $from = Carbon::parse($start)->startOfDay();
        $to   = Carbon::parse($end)->startOfDay();
        if ($to->lt($from)) {
            return 0;
        }
        $defaultDays = PayrollService::defaultWorkingDays();

        $count = 0;
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $plan = HrScheduleService::forDate($e, $d);
            if (!empty($plan['off'])) {
                continue;
            }
            if (($plan['source'] ?? '') === 'free' && !in_array($d->isoWeekday(), $defaultDays, true)) {
                continue;
            }
            $count++;
        }

        return $count;
    }

    /** Hari kerja izin TAHUNAN status tertentu yang jatuh di tahun $year. */
    private static function usedDays(HrEmployee $e, int $year, string $status, ?int $ignoreLeaveId = null): int
    {
        $yStart = Carbon::create($year, 1, 1)->startOfDay();
        $yEnd   = Carbon::create($year, 12, 31)->startOfDay();

        return (int) HrLeaveRequest::where('employee_id', $e->id)
            ->where('leave_type', self::LEAVE_TYPE)
            ->where('status', $status)
            ->when($ignoreLeaveId, fn ($q) => $q->whereKeyNot($ignoreLeaveId))
            ->whereDate('date_start', '<=', $yEnd)
            ->whereDate('date_end', '>=', $yStart)
            ->get(['id', 'date_start', 'date_end'])
            ->sum(fn ($l) => self::workingDays($e,
                $l->date_start->lt($yStart) ? $yStart : $l->date_start,
                ($l->date_end ?? $l->date_start)->gt($yEnd) ? $yEnd : ($l->date_end ?? $l->date_start)));
    }

    /** Baris saldo tahun $year — dibuat otomatis bila belum ada (null bila tabel belum dimigrasi). */
    public static function row(HrEmployee $e, int $year, bool $create = true): ?HrLeaveBalance
    {
        if (!self::tableReady()) {
            return null;
        }
        $row = HrLeaveBalance::where('employee_id', $e->id)->where('year', $year)->first();
        if ($row || !$create) {
            return $row;
        }

        $carry = 0;
        if (self::carryMax() > 0) {
            $prev = self::compute($e, $year - 1, false);
            $carry = min(max(0, $prev['remaining']), self::carryMax());
        }

        try {
            return HrLeaveBalance::firstOrCreate(
                ['employee_id' => $e->id, 'year' => $year],
                ['quota' => (int) ($e->leave_balance ?? 12), 'carried_over' => $carry, 'adjustment' => 0]
            );
        } catch (\Throwable $ex) {
            Log::warning('Saldo cuti: gagal membuat baris tahun ' . $year . ': ' . $ex->getMessage());
            return null;
        }
    }

    private static function compute(HrEmployee $e, int $year, bool $create, ?int $ignoreLeaveId = null): array
    {
        $row = self::row($e, $year, $create);
        $quota   = $row ? (int) $row->quota : (int) ($e->leave_balance ?? 12);
        $carried = $row ? (int) $row->carried_over : 0;
        $adjust  = $row ? (int) $row->adjustment : 0;
        $entitlement = $quota + $carried + $adjust;
        $used    = self::usedDays($e, $year, 'APPROVED', $ignoreLeaveId);
        $pending = self::usedDays($e, $year, 'PENDING', $ignoreLeaveId);

        return [
            'year'         => $year,
            'quota'        => $quota,
            'carried_over' => $carried,
            'adjustment'   => $adjust,
            'entitlement'  => $entitlement,
            'used'         => $used,
            'pending'      => $pending,
            'remaining'    => $entitlement - $used - $pending,
        ];
    }

    /** {"year","quota","carried_over","adjustment","entitlement","used","pending","remaining"} */
    public static function summary(HrEmployee $e, ?int $year = null): array
    {
        return self::compute($e, $year ?? (int) now()->year, true);
    }

    /**
     * Tolak pengajuan/persetujuan cuti tahunan bila sisa tidak cukup (dicek per tahun kalender).
     * $ignoreLeaveId: pengajuan yang sedang diproses (tidak ikut dihitung sebagai pending).
     */
    public static function assertAvailable(HrEmployee $e, Carbon|string $start, Carbon|string $end, ?int $ignoreLeaveId = null): void
    {
        $from = Carbon::parse($start)->startOfDay();
        $to   = Carbon::parse($end)->startOfDay();
        if ($to->lt($from)) {
            return;
        }

        for ($year = $from->year; $year <= $to->year; $year++) {
            $yStart = Carbon::create($year, 1, 1)->startOfDay();
            $yEnd   = Carbon::create($year, 12, 31)->startOfDay();
            $requested = self::workingDays($e, $from->gt($yStart) ? $from : $yStart, $to->lt($yEnd) ? $to : $yEnd);
            if ($requested <= 0) {
                continue;
            }
            $s = self::compute($e, $year, true, $ignoreLeaveId);
            if ($requested > $s['remaining']) {
                throw ValidationException::withMessages([
                    'date_end' => 'Sisa cuti tahunan tidak cukup (sisa ' . max(0, $s['remaining']) . ' hari, diajukan ' . $requested . ' hari).'
                        . ($to->year > $from->year ? ' (tahun ' . $year . ')' : ''),
                ]);
            }
        }
    }
}
