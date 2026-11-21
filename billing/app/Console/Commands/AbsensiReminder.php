<?php

namespace App\Console\Commands;

use App\Models\HrAttendanceRecord;
use App\Models\HrEmployee;
use App\Models\HrLeaveRequest;
use App\Models\HrNotificationLog;
use App\Services\AbsensiService;
use Illuminate\Console\Command;

/**
 * Pengingat absensi (port reminder.job Pandawa HR), dijalankan tiap 15 menit:
 *  - shift mulai + 20 menit belum check-in → REMINDER_ATTENDANCE
 *  - shift mulai + 45 menit belum check-in → ALERT_LATE_ATTENDANCE
 * Karyawan yang sedang izin disetujui / bukan hari kerja shift-nya dilewati.
 */
class AbsensiReminder extends Command
{
    protected $signature = 'absensi:reminder';

    protected $description = 'Kirim pengingat check-in & alert keterlambatan ke karyawan (modul Absensi)';

    public function handle(AbsensiService $absensi): int
    {
        if (AbsensiService::setting('absensi_reminder_enabled') !== '1') {
            return self::SUCCESS;
        }

        // Ikuti perubahan role / user nonaktif sejak sinkron terakhir.
        AbsensiService::syncProfiles();

        $now      = now();
        $dayStart = $now->copy()->startOfDay();
        $dayEnd   = $now->copy()->endOfDay();

        $onLeave = HrLeaveRequest::where('status', 'APPROVED')
            ->whereDate('date_start', '<=', $dayStart)->whereDate('date_end', '>=', $dayStart)
            ->pluck('employee_id')->all();
        $checkedIn = HrAttendanceRecord::where('attendance_type', 'CHECK_IN')
            ->whereBetween('captured_at', [$dayStart, $dayEnd])->pluck('employee_id')->all();

        $employees = HrEmployee::attending()
            ->whereNotIn('id', array_merge($onLeave, $checkedIn))
            ->with('shift')->get();
        $plans = \App\Services\HrScheduleService::range($employees, $dayStart, $dayStart);

        $sent = 0;
        foreach ($employees as $employee) {
            // Jadwal hari ini (pengecualian tanggal > pola mingguan > shift default).
            $plan  = $plans[$employee->id][$dayStart->toDateString()] ?? null;
            $shift = $plan['shift'] ?? null;
            if (!$shift || $plan['off']) {
                continue;
            }

            [$h, $m]  = array_map('intval', explode(':', $shift->start_time) + [0, 0]);
            $reminder = $dayStart->copy()->setTime($h, $m)->addMinutes(20);
            $late     = $reminder->copy()->addMinutes(25);

            foreach ([
                ['REMINDER_ATTENDANCE',   $reminder, 'Reminder Absensi',   "⏰ Halo {$employee->full_name}, jangan lupa melakukan absensi sesuai shift {$shift->name} ({$shift->start_time})."],
                ['ALERT_LATE_ATTENDANCE', $late,     'Alert Keterlambatan', "⚠️ Halo {$employee->full_name}, sistem mendeteksi Anda belum check-in hingga melewati batas toleransi shift {$shift->name}."],
            ] as [$type, $at, $subject, $message]) {
                if (!$now->betweenIncluded($at, $at->copy()->addMinutes(15))) {
                    continue;
                }
                $already = HrNotificationLog::where('employee_id', $employee->id)->where('type', $type)
                    ->whereBetween('sent_at', [$dayStart, $dayEnd])->exists();
                if ($already) {
                    continue;
                }
                $absensi->notifyEmployee($employee, $type, $subject, $message);
                $sent++;
            }
        }

        $this->info("Absensi reminder: {$sent} notifikasi.");
        return self::SUCCESS;
    }
}
