<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HrAttendanceRecord;
use App\Models\HrEmployee;
use App\Models\HrLeaveRequest;
use App\Models\HrShift;
use App\Services\AbsensiService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * "Absensi Saya" untuk aplikasi Android staf — padanan JSON dari AbsenController (web).
 * Wajah dihitung di aplikasi dengan face-api.js (descriptor sama dengan versi web),
 * sehingga wajah yang direkam di web juga berlaku di aplikasi dan sebaliknya.
 */
class StaffAbsenApiController extends Controller
{
    public function __construct(private AbsensiService $absensi)
    {
    }

    private function employee(Request $request): HrEmployee
    {
        $user = $request->user();
        abort_unless(AbsensiService::isEligible($user), 403, 'Role Anda tidak termasuk role wajib absen.');

        $employee = AbsensiService::profileFor($user);
        abort_unless($employee->is_active, 403, 'Absensi untuk akun Anda dinonaktifkan oleh admin.');
        $employee->forceFill(['last_active_at' => now()])->saveQuietly();

        return $employee;
    }

    public static function record(HrAttendanceRecord $r): array
    {
        return [
            'id'         => $r->id,
            'type'       => $r->attendance_type,
            'type_label' => $r->type_label,
            'status'     => $r->status,
            'status_label' => $r->status_label,
            'time'       => $r->captured_at->format('H:i'),
            'date'       => $r->captured_at->toDateString(),
            'captured_at'=> $r->captured_at->toIso8601String(),
            'office'     => $r->officeLocation?->name ?? $r->branch_code,
            'shift'      => $r->shift?->name,
            'distance'   => round((float) $r->distance_meters),
            'confidence' => round((float) $r->face_confidence * 100),
            'latitude'   => (float) $r->latitude,
            'longitude'  => (float) $r->longitude,
        ];
    }

    public static function leave(HrLeaveRequest $l): array
    {
        return [
            'id'           => $l->id,
            'type'         => $l->leave_type,
            'type_label'   => $l->type_label,
            'status'       => $l->status,
            'status_label' => $l->status_label,
            'reason'       => $l->reason,
            'date_start'   => $l->date_start?->toDateString(),
            'date_end'     => $l->date_end?->toDateString(),
            'total_days'   => $l->total_days,
            'request_hours'  => $l->request_hours,
            'request_amount' => $l->request_amount,
            'notes'        => $l->notes,
            'rejection_reason' => $l->rejection_reason,
            'reviewed_by'  => $l->reviewed_by,
            'reviewed_at'  => $l->reviewed_at?->toIso8601String(),
            'requested_at' => $l->requested_at?->toIso8601String(),
            'has_attachment' => (bool) $l->attachment_path,
            'employee'     => $l->relationLoaded('employee') && $l->employee ? [
                'id' => $l->employee->id, 'name' => $l->employee->full_name, 'code' => $l->employee->employee_code,
            ] : null,
        ];
    }

    private static function shift(?HrShift $s): ?array
    {
        return $s ? [
            'id' => $s->id, 'name' => $s->name, 'type' => $s->type,
            'start_time' => substr((string) $s->start_time, 0, 5), 'end_time' => substr((string) $s->end_time, 0, 5),
            'grace_period_minutes' => $s->grace_period_minutes,
        ] : null;
    }

    // ── Ringkasan ────────────────────────────────────────────────────────────
    public function summary(Request $request)
    {
        $employee = $this->employee($request)->load(['shift', 'officeLocation', 'faceProfile']);

        $today = HrAttendanceRecord::with(['officeLocation', 'shift'])->where('employee_id', $employee->id)
            ->whereBetween('captured_at', [now()->startOfDay(), now()->endOfDay()])
            ->orderBy('captured_at')->get()->keyBy('attendance_type');
        $nextType = !$today->has('CHECK_IN') ? 'CHECK_IN' : (!$today->has('CHECK_OUT') ? 'CHECK_OUT' : null);

        $monthStart = now()->startOfMonth();
        $monthIns   = HrAttendanceRecord::where('employee_id', $employee->id)
            ->where('attendance_type', 'CHECK_IN')->where('captured_at', '>=', $monthStart);
        $leaves = HrLeaveRequest::where('employee_id', $employee->id);

        $plan   = \App\Services\HrScheduleService::forDate($employee, now());
        $shifts = $plan['shift'] ? collect([$plan['shift']]) : ($plan['blocks'] ? collect() : HrShift::active()->orderBy('start_time')->get());
        $office = $employee->officeLocation;

        return response()->json([
            'employee' => [
                'id'            => $employee->id,
                'name'          => $employee->full_name,
                'code'          => $employee->employee_code,
                'title'         => $employee->title,
                'shift'         => self::shift($employee->shift),
                'office'        => $office ? [
                    'id' => $office->id, 'name' => $office->name, 'address' => $office->address,
                    'latitude' => (float) $office->latitude, 'longitude' => (float) $office->longitude,
                    'radius_meters' => (int) $office->radius_meters,
                ] : null,
                'face_enrolled'   => (bool) $employee->faceProfile,
                'can_self_enroll' => !$employee->faceProfile && AbsensiService::setting('absensi_self_enroll') === '1',
            ],
            'today' => [
                'check_in'  => $today->has('CHECK_IN') ? self::record($today['CHECK_IN']) : null,
                'check_out' => $today->has('CHECK_OUT') ? self::record($today['CHECK_OUT']) : null,
                'next_type' => $nextType,
            ],
            'month' => [
                'present' => (clone $monthIns)->count(),
                'late'    => (clone $monthIns)->where('status', 'LATE')->count(),
                'early'   => HrAttendanceRecord::where('employee_id', $employee->id)->where('attendance_type', 'CHECK_OUT')
                    ->where('status', 'EARLY_LEAVE')->where('captured_at', '>=', $monthStart)->count(),
                'leave'   => (int) (clone $leaves)->where('status', 'APPROVED')->where('date_end', '>=', $monthStart)->sum('total_days'),
            ],
            'leaves' => [
                'pending'  => (clone $leaves)->where('status', 'PENDING')->count(),
                'approved' => (clone $leaves)->where('status', 'APPROVED')->count(),
                'rejected' => (clone $leaves)->where('status', 'REJECTED')->count(),
            ],
            'shifts' => $shifts->map(fn ($s) => self::shift($s))->values(),
            // Jadwal shift (pola permanen + pengecualian tanggal). day_off=true → absen diblokir hari ini.
            'schedule' => [
                'day_off'  => $plan['blocks'],
                'source'   => $plan['source'],
                'note'     => $plan['note'],
                'upcoming' => \App\Services\HrScheduleService::upcoming($employee),
            ],
            'recent' => HrAttendanceRecord::with(['officeLocation', 'shift'])->where('employee_id', $employee->id)
                ->orderByDesc('captured_at')->limit(6)->get()->map(fn ($r) => self::record($r)),
            'config' => [
                'descriptor_model' => AbsensiService::DESCRIPTOR_MODEL,
                'enroll_samples'   => max(1, min(10, (int) AbsensiService::setting('absensi_enroll_samples'))),
                'liveness_min'     => (float) AbsensiService::setting('absensi_liveness_min'),
                'gps_max_age'      => (int) AbsensiService::setting('absensi_gps_max_age'),
                'gps_max_accuracy' => (int) AbsensiService::setting('absensi_gps_max_accuracy'),
            ],
            'server_time' => now()->toIso8601String(),
        ]);
    }

    // ── Scan & rekam wajah ───────────────────────────────────────────────────
    public function scan(Request $request)
    {
        $data = $request->validate([
            'attendance_type'      => ['required', Rule::in(['CHECK_IN', 'CHECK_OUT'])],
            'shift_id'             => 'required|integer',
            'descriptor'           => 'required|array|size:128',
            'descriptor.*'         => 'numeric',
            'descriptor_model'     => 'nullable|string|max:50',
            'liveness_passed'      => 'required|boolean',
            'liveness_score'       => 'required|numeric|min:0|max:1',
            'latitude'             => 'required|numeric|between:-90,90',
            'longitude'            => 'required|numeric|between:-180,180',
            'accuracy'             => 'nullable|numeric|min:0',
            'location_captured_at' => 'required|integer',
            'is_mocked'            => 'nullable|boolean',
            'note'                 => 'nullable|string|max:500',
        ]);

        $employee = $this->employee($request)->load(['shift', 'officeLocation', 'faceProfile']);
        try {
            $record = $this->absensi->scan($employee, $data, $request->userAgent(), $request->ip());
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json([
            'message' => ($record->attendance_type === 'CHECK_IN' ? 'Check-in' : 'Check-out') . ' berhasil tercatat.',
            'record'  => self::record($record),
        ]);
    }

    public function enroll(Request $request)
    {
        $employee = $this->employee($request)->load('faceProfile');
        // Rekam ulang hanya lewat admin (mencegah wajah diganti orang lain).
        if ($employee->faceProfile || AbsensiService::setting('absensi_self_enroll') !== '1') {
            return response()->json(['message' => 'Rekam ulang wajah hanya bisa dilakukan oleh admin HR.'], 403);
        }

        $data = $request->validate([
            'samples'                   => 'required|array|min:1|max:10',
            'samples.*.descriptor'      => 'required|array|size:128',
            'samples.*.descriptor.*'    => 'numeric',
            'samples.*.confidence'      => 'nullable|numeric',
            'samples.*.livenessScore'   => 'nullable|numeric',
            'samples.*.descriptorModel' => 'nullable|string|max:50',
        ]);

        try {
            $this->absensi->enrollFace($employee, $data['samples'], 'app:' . $employee->employee_code);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json(['message' => 'Wajah berhasil direkam. Sekarang Anda bisa absensi.']);
    }

    // ── Riwayat ──────────────────────────────────────────────────────────────
    public function history(Request $request)
    {
        $employee = $this->employee($request);
        $request->validate(['month' => 'nullable|date_format:Y-m']);
        $month = $request->filled('month') ? Carbon::createFromFormat('Y-m-d', $request->month . '-01') : now();

        $records = HrAttendanceRecord::with(['officeLocation', 'shift'])
            ->where('employee_id', $employee->id)
            ->whereBetween('captured_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->orderByDesc('captured_at')->get();

        $days = $records->groupBy(fn ($r) => $r->captured_at->toDateString())
            ->map(function ($items, $date) {
                $byType = $items->keyBy('attendance_type');
                return [
                    'date'      => $date,
                    'check_in'  => $byType->has('CHECK_IN') ? self::record($byType['CHECK_IN']) : null,
                    'check_out' => $byType->has('CHECK_OUT') ? self::record($byType['CHECK_OUT']) : null,
                ];
            })->values();

        $ins = $records->where('attendance_type', 'CHECK_IN');

        return response()->json([
            'month' => $month->format('Y-m'),
            'label' => $month->translatedFormat('F Y'),
            'stats' => [
                'present' => $ins->count(),
                'late'    => $ins->where('status', 'LATE')->count(),
                'early'   => $records->where('attendance_type', 'CHECK_OUT')->where('status', 'EARLY_LEAVE')->count(),
            ],
            'days' => $days,
        ]);
    }

    // ── Izin / cuti ──────────────────────────────────────────────────────────
    public function leaveTypes()
    {
        return response()->json(collect(HrLeaveRequest::TYPES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values());
    }

    public function leaves(Request $request)
    {
        $employee = $this->employee($request);
        $page = HrLeaveRequest::where('employee_id', $employee->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByDesc('requested_at')->paginate(20);

        return response()->json([
            'data'      => collect($page->items())->map(fn ($l) => self::leave($l)),
            'page'      => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total'     => $page->total(),
        ]);
    }

    public function leavesStore(Request $request)
    {
        $employee = $this->employee($request);
        $data = $request->validate([
            'leave_type'     => ['required', Rule::in(array_keys(HrLeaveRequest::TYPES))],
            'reason'         => 'required|string|max:2000',
            'date_start'     => 'required|date',
            'date_end'       => 'required|date|after_or_equal:date_start',
            'request_hours'  => 'nullable|numeric|min:0|max:999',
            'request_amount' => 'nullable|numeric|min:0',
            'target_date'    => 'nullable|date',
            'notes'          => 'nullable|string|max:1000',
            'attachment'     => 'nullable|file|max:5120|mimes:jpg,jpeg,png,pdf,webp',
        ], [
            'date_end.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);

        $start = Carbon::parse($data['date_start']);
        $end   = Carbon::parse($data['date_end']);

        // Cuti tahunan: 422 bila sisa saldo tidak cukup (GET /api/staff/cuti/saldo untuk sisa).
        if ($data['leave_type'] === \App\Services\LeaveBalanceService::LEAVE_TYPE) {
            \App\Services\LeaveBalanceService::assertAvailable($employee, $start, $end);
        }

        $leave = HrLeaveRequest::create([
            'employee_id'    => $employee->id,
            'leave_type'     => $data['leave_type'],
            'reason'         => $data['reason'],
            'date_start'     => $start,
            'date_end'       => $end,
            'total_days'     => max(1, (int) $start->diffInDays($end) + 1),
            'request_hours'  => $data['request_hours'] ?? null,
            'request_amount' => $data['request_amount'] ?? null,
            'target_date'    => $data['target_date'] ?? null,
            'notes'          => $data['notes'] ?? null,
            'status'         => 'PENDING',
            'requested_at'   => now(),
        ]);

        if ($request->hasFile('attachment')) {
            $leave->update(['attachment_path' => $request->file('attachment')->store('hr/leaves', 'local')]);
        }

        $this->absensi->audit('CREATE_LEAVE_REQUEST', 'LEAVE_REQUEST', $leave->id, ['leave_type' => $leave->leave_type, 'total_days' => $leave->total_days, 'via' => 'app'], 'EMPLOYEE', $employee);
        $this->absensi->notifyAdmin('LEAVE_REQUESTED',
            "📝 *Pengajuan izin baru*\nNama: {$employee->full_name} ({$employee->employee_code})\nJenis: {$leave->type_label}\nTanggal: " .
            $start->format('d/m/Y') . ' – ' . $end->format('d/m/Y') . " ({$leave->total_days} hari)\nAlasan: {$leave->reason}",
            ['leave_id' => $leave->id]);

        return response()->json(['message' => 'Pengajuan berhasil dikirim dan menunggu persetujuan.', 'leave' => self::leave($leave->fresh())], 201);
    }

    public function leavesFile(Request $request, HrLeaveRequest $leave)
    {
        abort_unless((int) $leave->employee_id === (int) $this->employee($request)->id && $leave->attachment_path, 404);
        abort_unless(Storage::disk('local')->exists($leave->attachment_path), 404);

        return Storage::disk('local')->response($leave->attachment_path);
    }

    public function leavesCancel(Request $request, HrLeaveRequest $leave)
    {
        $employee = $this->employee($request);
        abort_unless((int) $leave->employee_id === (int) $employee->id, 403);
        if ($leave->status !== 'PENDING') {
            return response()->json(['message' => 'Hanya pengajuan dengan status Menunggu yang bisa dibatalkan.'], 422);
        }

        if ($leave->attachment_path) {
            Storage::disk('local')->delete($leave->attachment_path);
        }
        $leave->delete();
        $this->absensi->audit('CANCEL_LEAVE_REQUEST', 'LEAVE_REQUEST', $leave->id, ['via' => 'app'], 'EMPLOYEE', $employee);

        return response()->json(['message' => 'Pengajuan dibatalkan.']);
    }
}
