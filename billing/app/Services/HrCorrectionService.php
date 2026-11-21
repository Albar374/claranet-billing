<?php

namespace App\Services;

use App\Models\HrAttendanceCorrection;
use App\Models\HrAttendanceRecord;
use App\Models\HrEmployee;
use App\Models\HrOfficeLocation;
use App\Models\HrShift;
use App\Models\User;
use App\Support\HrRequestNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Koreksi absensi (port CorrectionController PGT Attendance):
 * - karyawan mengajukan jam masuk/pulang untuk satu tanggal → HR menyetujui / menolak;
 * - HR bisa langsung mengoreksi absensi karyawan (langsung diterapkan).
 * Penerapan menulis/memperbarui event CHECK_IN / CHECK_OUT di hr_attendance_records
 * (status dihitung ulang dari shift) agar riwayat, rekap & dashboard tetap konsisten.
 */
class HrCorrectionService
{
    public const PERMISSION = 'absensi.corrections.index';
    private const MARKER = 'Koreksi absensi';

    public function __construct(private AbsensiService $absensi, private HrNotifier $notifier)
    {
    }

    public static function canReview(?User $user): bool
    {
        return $user && (HrAccess::isSuper($user) || \App\Http\Controllers\Api\StaffApiController::canEdit($user, self::PERMISSION));
    }

    /** @param array{date:string, check_in_time?:?string, check_out_time?:?string, reason:string} $data */
    public function submit(HrEmployee $employee, array $data, ?string $attachmentPath = null, ?User $directBy = null): HrAttendanceCorrection
    {
        $date = Carbon::parse($data['date'])->startOfDay();
        if ($date->isFuture()) {
            throw ValidationException::withMessages(['date' => 'Tanggal koreksi tidak boleh di masa depan.']);
        }
        if (empty($data['check_in_time']) && empty($data['check_out_time'])) {
            throw ValidationException::withMessages(['check_in_time' => 'Isi jam masuk dan/atau jam pulang yang benar.']);
        }
        if ($directBy) {
            // Koreksi langsung oleh HR = mengubah absensi → ditolak bila periode gaji terkunci.
            PayrollService::assertUnlocked($date, null, 'date');
        }
        if (!$directBy && HrAttendanceCorrection::where('employee_id', $employee->id)->whereDate('date', $date)->where('status', 'PENDING')->exists()) {
            throw ValidationException::withMessages(['date' => 'Masih ada koreksi tanggal ini yang menunggu persetujuan.']);
        }

        $correction = DB::transaction(fn () => HrAttendanceCorrection::create([
            'request_number' => HrRequestNumber::next(HrAttendanceCorrection::class, 'KRS'),
            'employee_id'    => $employee->id,
            'date'           => $date,
            'check_in_time'  => ($data['check_in_time'] ?? null) ?: null,
            'check_out_time' => ($data['check_out_time'] ?? null) ?: null,
            'reason'         => $data['reason'],
            'attachment_path'=> $attachmentPath,
            'status'         => $directBy ? 'APPROVED' : 'PENDING',
            'reviewer_id'    => $directBy?->id,
            'reviewer_name'  => $directBy?->name,
            'reviewed_at'    => $directBy ? now() : null,
            'direct'         => (bool) $directBy,
        ]));

        $label = $date->translatedFormat('d M Y');
        if ($directBy) {
            $this->apply($correction, $directBy);
            $this->absensi->audit('DIRECT_CORRECTION', 'CORRECTION', $correction->id, ['employee_id' => $employee->id, 'date' => $date->toDateString()]);
            $this->notifier->send($employee, 'correction', 'Absensi Anda dikoreksi', "Absensi tanggal {$label} dikoreksi oleh {$directBy->name}.\nAlasan: {$correction->reason}");
        } else {
            $this->absensi->audit('CREATE_CORRECTION', 'CORRECTION', $correction->id, ['date' => $date->toDateString()], 'EMPLOYEE', $employee);
            $this->notifier->sendMany(
                HrAccess::usersWithEdit(self::PERMISSION), 'correction', 'Pengajuan koreksi absensi',
                "{$employee->full_name} mengajukan koreksi absensi {$label} ({$correction->request_number}).",
                route('absensi.corrections.index', ['status' => 'PENDING']), $employee->user_id,
            );
        }

        return $correction;
    }

    public function review(HrAttendanceCorrection $correction, User $reviewer, bool $approve, ?string $note = null): HrAttendanceCorrection
    {
        if ($approve && $correction->date) {
            // Periode gaji yang sudah disetujui/dibayar mengunci persetujuan koreksi pada tanggalnya.
            PayrollService::assertUnlocked($correction->date);
        }
        $done = DB::transaction(function () use ($correction, $reviewer, $approve, $note) {
            $row = HrAttendanceCorrection::whereKey($correction->id)->lockForUpdate()->first();
            if (!$row || $row->status !== 'PENDING') return null;
            $row->update([
                'status'        => $approve ? 'APPROVED' : 'REJECTED',
                'reviewer_id'   => $reviewer->id,
                'reviewer_name' => $reviewer->name,
                'review_note'   => $note,
                'reviewed_at'   => now(),
            ]);
            if ($approve) $this->apply($row, $reviewer);
            return $row;
        });
        if (!$done) {
            throw ValidationException::withMessages(['status' => 'Koreksi ini sudah diproses sebelumnya.']);
        }

        $this->absensi->audit($approve ? 'APPROVE_CORRECTION' : 'REJECT_CORRECTION', 'CORRECTION', $done->id, ['note' => $note]);
        $label = $done->date->translatedFormat('d M Y');
        $this->notifier->send($done->employee, 'correction',
            $approve ? 'Koreksi absensi disetujui' : 'Koreksi absensi ditolak',
            "Koreksi absensi {$label} ({$done->request_number}) " . ($approve ? 'disetujui' : 'ditolak') . " oleh {$reviewer->name}." . ($note ? "\nCatatan: {$note}" : ''),
        );

        return $done;
    }

    /** Tulis jam koreksi ke event absensi tanggal tsb. */
    private function apply(HrAttendanceCorrection $c, User $by): void
    {
        $employee = $c->employee()->with(['shift', 'officeLocation'])->first();
        $shift  = HrScheduleService::forDate($employee, $c->date)['shift'] ?: $employee->shift ?: HrShift::active()->orderBy('start_time')->first();
        $office = $employee->officeLocation ?: HrOfficeLocation::active()->orderBy('id')->first();
        $marker = self::MARKER . " {$c->request_number} disetujui oleh {$by->name}.";
        $in = null;

        foreach (['CHECK_IN' => $c->check_in_time, 'CHECK_OUT' => $c->check_out_time] as $type => $time) {
            if (!$time) continue;
            $at = Carbon::parse($c->date->toDateString() . ' ' . $time);
            // Pulang lebih awal dari jam masuk = shift malam → pulang di hari berikutnya.
            if ($type === 'CHECK_OUT' && $in && $at->lt($in)) $at->addDay();
            if ($type === 'CHECK_IN') $in = $at;

            $record = HrAttendanceRecord::where('employee_id', $employee->id)->where('attendance_type', $type)
                ->whereDate('captured_at', $at->toDateString())
                ->orderBy('captured_at')->first();

            $status = $shift ? AbsensiService::resolveStatus($shift, $type, $at) : 'PRESENT';
            if ($record) {
                $note = trim((string) $record->note);
                $note = str_starts_with($note, self::MARKER) ? $marker : trim($marker . ' ' . $note);
                $record->update(['captured_at' => $at, 'status' => $status, 'note' => $note]);
            } else {
                HrAttendanceRecord::create([
                    'employee_id'        => $employee->id,
                    'office_location_id' => $office?->id,
                    'shift_id'           => $shift?->id,
                    'attendance_type'    => $type,
                    'status'             => $status,
                    'note'               => $marker,
                    'latitude'           => $office?->latitude ?? 0,
                    'longitude'          => $office?->longitude ?? 0,
                    'branch_code'        => $office?->branch_code,
                    'captured_at'        => $at,
                ]);
            }
        }
    }
}
