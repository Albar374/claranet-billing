<?php

namespace App\Http\Controllers;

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
 * Menu "Absensi Saya" untuk user billing yang role-nya wajib absen (port Pandawa HR):
 * absensi wajah + GPS, rekam wajah, riwayat, izin/cuti. Memakai login billing biasa
 * dan tampil di layout yang biasa dipakai user (admin / portal teknisi-gudang-sales).
 */
class AbsenController extends Controller
{
    public function __construct(private AbsensiService $absensi)
    {
    }

    /** Profil absensi user login; 403 bila role-nya tidak wajib absen. */
    private function employee(Request $request): HrEmployee
    {
        $user = $request->user();
        abort_unless(AbsensiService::isEligible($user), 403, 'Role Anda tidak termasuk role wajib absen.');

        $employee = AbsensiService::profileFor($user);
        abort_unless($employee->is_active, 403, 'Absensi untuk akun Anda dinonaktifkan oleh admin.');
        $employee->forceFill(['last_active_at' => now()])->saveQuietly();

        return $employee;
    }

    /** Layout sesuai portal user (sama seperti halaman Profil). */
    private function layout(Request $request): string
    {
        return in_array($request->user()->portalType(), ['teknisi', 'gudang', 'sales'], true)
            ? 'layouts.staff-portal' : 'layouts.app';
    }

    private function page(Request $request, string $view, array $data)
    {
        return view($view, $data + ['layout' => $this->layout($request)]);
    }

    // ── Dashboard ────────────────────────────────────────────────────────────
    public function dashboard(Request $request)
    {
        $employee = $this->employee($request)->load(['shift', 'officeLocation', 'faceProfile']);

        $today = HrAttendanceRecord::where('employee_id', $employee->id)
            ->whereBetween('captured_at', [now()->startOfDay(), now()->endOfDay()])
            ->orderBy('captured_at')->get()->keyBy('attendance_type');

        $monthStart = now()->startOfMonth();
        $monthIns   = HrAttendanceRecord::where('employee_id', $employee->id)
            ->where('attendance_type', 'CHECK_IN')->where('captured_at', '>=', $monthStart);
        $stats = [
            'present' => (clone $monthIns)->count(),
            'late'    => (clone $monthIns)->where('status', 'LATE')->count(),
            'early'   => HrAttendanceRecord::where('employee_id', $employee->id)->where('attendance_type', 'CHECK_OUT')
                ->where('status', 'EARLY_LEAVE')->where('captured_at', '>=', $monthStart)->count(),
            'leave'   => HrLeaveRequest::where('employee_id', $employee->id)->where('status', 'APPROVED')
                ->where('date_end', '>=', $monthStart)->sum('total_days'),
        ];
        $leaveStats = $this->leaveStats($employee);
        $leaveBalance = $this->leaveBalance($employee);

        $recent = HrAttendanceRecord::with('officeLocation')->where('employee_id', $employee->id)
            ->orderByDesc('captured_at')->limit(6)->get();

        return $this->page($request, 'absen.dashboard', compact('employee', 'today', 'stats', 'leaveStats', 'leaveBalance', 'recent'));
    }

    // ── Absensi (scan) ───────────────────────────────────────────────────────
    public function scanForm(Request $request)
    {
        $employee = $this->employee($request)->load(['shift', 'officeLocation', 'faceProfile']);
        if (!$employee->faceProfile) {
            return redirect()->route('absen.enroll')->with('error', 'Rekam wajah terlebih dahulu sebelum absensi.');
        }

        $today = HrAttendanceRecord::where('employee_id', $employee->id)
            ->whereBetween('captured_at', [now()->startOfDay(), now()->endOfDay()])
            ->pluck('attendance_type')->all();
        $nextType = !in_array('CHECK_IN', $today, true) ? 'CHECK_IN' : (!in_array('CHECK_OUT', $today, true) ? 'CHECK_OUT' : null);

        $plan   = \App\Services\HrScheduleService::forDate($employee, now());
        $shifts = $plan['shift'] ? collect([$plan['shift']]) : ($plan['blocks'] ? collect() : HrShift::active()->orderBy('start_time')->get());

        return $this->page($request, 'absen.scan', compact('employee', 'nextType', 'shifts', 'plan'));
    }

    public function scanStore(Request $request)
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

        try {
            $record = $this->absensi->scan($this->employee($request)->load(['shift', 'officeLocation', 'faceProfile']), $data, $request->userAgent(), $request->ip());
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json([
            'message' => ($record->attendance_type === 'CHECK_IN' ? 'Check-in' : 'Check-out') . ' berhasil tercatat.',
            'record'  => [
                'type'       => $record->type_label,
                'status'     => $record->status_label,
                'time'       => $record->captured_at->format('H:i'),
                'office'     => $record->officeLocation?->name,
                'distance'   => round($record->distance_meters),
                'confidence' => round($record->face_confidence * 100),
            ],
        ]);
    }

    // ── Rekam wajah ──────────────────────────────────────────────────────────
    public function enrollForm(Request $request)
    {
        $employee = $this->employee($request)->load('faceProfile');
        $canEnroll = !$employee->faceProfile && AbsensiService::setting('absensi_self_enroll') === '1';
        $sampleCount = max(1, min(10, (int) AbsensiService::setting('absensi_enroll_samples')));

        return $this->page($request, 'absen.enroll', compact('employee', 'canEnroll', 'sampleCount'));
    }

    public function enrollStore(Request $request)
    {
        $employee = $this->employee($request)->load('faceProfile');
        // Rekam ulang hanya lewat admin (mencegah wajah diganti orang lain).
        if ($employee->faceProfile || AbsensiService::setting('absensi_self_enroll') !== '1') {
            return response()->json(['message' => 'Rekam ulang wajah hanya bisa dilakukan oleh admin HR.'], 403);
        }

        $data = $request->validate([
            'samples'                => 'required|array|min:1|max:10',
            'samples.*.descriptor'   => 'required|array|size:128',
            'samples.*.descriptor.*' => 'numeric',
            'samples.*.confidence'   => 'nullable|numeric',
            'samples.*.livenessScore'=> 'nullable|numeric',
        ]);

        try {
            $this->absensi->enrollFace($employee, $data['samples'], 'self:' . $employee->employee_code);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        }

        session()->flash('success', 'Wajah berhasil direkam. Sekarang Anda bisa absensi.');
        return response()->json(['message' => 'Wajah berhasil direkam.', 'redirect' => route('absen.scan')]);
    }

    // ── Riwayat ──────────────────────────────────────────────────────────────
    public function history(Request $request)
    {
        $employee = $this->employee($request);
        $month = $request->filled('month') ? Carbon::parse($request->month . '-01') : now();

        $records = HrAttendanceRecord::with(['officeLocation', 'shift'])
            ->where('employee_id', $employee->id)
            ->whereBetween('captured_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->orderByDesc('captured_at')->get();

        // Kelompokkan per tanggal: [check-in, check-out].
        $days = $records->groupBy(fn ($r) => $r->captured_at->toDateString())
            ->map(fn ($items) => $items->keyBy('attendance_type'));
        // ?status=LATE|EARLY_LEAVE|... → hanya hari yang punya absen berstatus tsb (widget dashboard). Ringkasan tetap sebulan penuh.
        if ($request->filled('status')) {
            $days = $days->filter(fn ($pair) => $pair->contains(fn ($r) => $r->status === $request->status));
        }

        return $this->page($request, 'absen.history', compact('employee', 'month', 'days', 'records'));
    }

    // ── Izin / Cuti ──────────────────────────────────────────────────────────
    private function leaveStats(HrEmployee $employee): array
    {
        $q = HrLeaveRequest::where('employee_id', $employee->id);
        return [
            'total'    => (clone $q)->count(),
            'pending'  => (clone $q)->where('status', 'PENDING')->count(),
            'approved' => (clone $q)->where('status', 'APPROVED')->count(),
            'rejected' => (clone $q)->where('status', 'REJECTED')->count(),
        ];
    }

    public function leaves(Request $request)
    {
        $employee = $this->employee($request);
        $leaves = HrLeaveRequest::where('employee_id', $employee->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            // ?from=Y-m-d → izin yang berakhir pada/after tanggal tsb (widget "Hari Izin" bulan ini di dashboard).
            ->when($request->filled('from'), fn ($q) => $q->whereDate('date_end', '>=', Carbon::parse($request->from)))
            ->orderByDesc('requested_at')->paginate(15)->withQueryString();
        $stats = $this->leaveStats($employee);
        $leaveBalance = $this->leaveBalance($employee);

        return $this->page($request, 'absen.leaves', compact('employee', 'leaves', 'stats', 'leaveBalance'));
    }

    /** Saldo cuti tahunan tahun berjalan (null bila gagal dihitung). */
    private function leaveBalance(HrEmployee $employee): ?array
    {
        try {
            return \App\Services\LeaveBalanceService::summary($employee);
        } catch (\Throwable $e) {
            \Log::warning('Saldo cuti gagal dihitung: ' . $e->getMessage());
            return null;
        }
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

        // Cuti tahunan: tolak bila sisa saldo tidak cukup.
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

        $this->absensi->audit('CREATE_LEAVE_REQUEST', 'LEAVE_REQUEST', $leave->id, ['leave_type' => $leave->leave_type, 'total_days' => $leave->total_days], 'EMPLOYEE', $employee);
        $this->absensi->notifyAdmin('LEAVE_REQUESTED',
            "📝 *Pengajuan izin baru*\nNama: {$employee->full_name} ({$employee->employee_code})\nJenis: {$leave->type_label}\nTanggal: " .
            $start->format('d/m/Y') . ' – ' . $end->format('d/m/Y') . " ({$leave->total_days} hari)\nAlasan: {$leave->reason}",
            ['leave_id' => $leave->id]);

        return redirect()->route('absen.leaves')->with('success', 'Pengajuan berhasil dikirim dan menunggu persetujuan.');
    }

    public function leavesAttachment(Request $request, HrLeaveRequest $leave)
    {
        $employee = $this->employee($request);
        abort_unless((int) $leave->employee_id === (int) $employee->id, 403);

        $request->validate(['attachment' => 'required|file|max:5120|mimes:jpg,jpeg,png,pdf,webp']);
        if ($leave->attachment_path) {
            Storage::disk('local')->delete($leave->attachment_path);
        }
        $leave->update(['attachment_path' => $request->file('attachment')->store('hr/leaves', 'local')]);
        $this->absensi->audit('UPLOAD_LEAVE_ATTACHMENT', 'LEAVE_REQUEST', $leave->id, [], 'EMPLOYEE', $employee);

        return back()->with('success', 'Lampiran berhasil diunggah.');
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
            return back()->with('error', 'Hanya pengajuan dengan status Menunggu yang bisa dibatalkan.');
        }

        if ($leave->attachment_path) {
            Storage::disk('local')->delete($leave->attachment_path);
        }
        $leave->delete();
        $this->absensi->audit('CANCEL_LEAVE_REQUEST', 'LEAVE_REQUEST', $leave->id, [], 'EMPLOYEE', $employee);

        return back()->with('success', 'Pengajuan dibatalkan.');
    }
}
