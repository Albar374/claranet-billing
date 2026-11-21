<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HrAttendanceRecord;
use App\Models\HrEmployee;
use App\Models\HrLeaveRequest;
use App\Services\AbsensiService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * HR Management di aplikasi Android staf: ringkasan kehadiran, live feed, persetujuan
 * izin, daftar karyawan & absensi per tanggal. Hak akses mengikuti permission menu
 * ABSENSI yang sama dengan web (absensi.index, absensi.leaves.index(.edit), dst).
 */
class StaffHrApiController extends Controller
{
    public function __construct(private AbsensiService $absensi)
    {
    }

    private function authorizeMenu(Request $request, string $permission): void
    {
        abort_unless(StaffApiController::canMenu($request->user(), $permission), 403, 'Anda tidak memiliki akses ke menu ini.');
    }

    // ── Ringkasan hari ini ───────────────────────────────────────────────────
    public function summary(Request $request)
    {
        $this->authorizeMenu($request, 'absensi.index');
        AbsensiService::syncProfiles();

        $onLeaveIds = HrLeaveRequest::where('status', 'APPROVED')
            ->whereDate('date_start', '<=', today())->whereDate('date_end', '>=', today())->pluck('employee_id');
        $checkedIds = HrAttendanceRecord::where('attendance_type', 'CHECK_IN')
            ->whereBetween('captured_at', [now()->startOfDay(), now()->endOfDay()])->pluck('employee_id');
        $notYet = HrEmployee::attending()->with('shift')
            ->whereNotIn('id', $checkedIds)->whereNotIn('id', $onLeaveIds)
            ->orderBy('full_name')->limit(30)->get()
            ->map(fn ($e) => [
                'id' => $e->id, 'name' => $e->full_name, 'code' => $e->employee_code, 'title' => $e->title,
                'phone' => $e->phone, 'shift' => $e->shift?->name,
                'shift_start' => $e->shift ? substr((string) $e->shift->start_time, 0, 5) : null,
            ]);

        $live = HrAttendanceRecord::with(['employee', 'officeLocation', 'shift'])
            ->whereBetween('captured_at', [now()->startOfDay(), now()->endOfDay()])
            ->orderByDesc('captured_at')->limit(30)->get()
            ->map(fn ($r) => StaffAbsenApiController::record($r) + ['name' => $r->employee?->full_name ?? '-', 'code' => $r->employee?->employee_code]);

        return response()->json([
            'date'           => today()->toDateString(),
            'summary'        => AbsensiService::todaySummary(),
            'pending_leaves' => HrLeaveRequest::where('status', 'PENDING')->count(),
            'not_yet'        => $notYet,
            'live'           => $live,
        ]);
    }

    // ── Absensi per tanggal ──────────────────────────────────────────────────
    public function records(Request $request)
    {
        $this->authorizeMenu($request, 'absensi.records.index');
        $request->validate(['date' => 'nullable|date_format:Y-m-d', 'q' => 'nullable|string|max:100']);
        $date = $request->filled('date') ? Carbon::parse($request->date) : today();

        $records = HrAttendanceRecord::with(['employee', 'officeLocation', 'shift'])
            ->whereBetween('captured_at', [$date->copy()->startOfDay(), $date->copy()->endOfDay()])
            ->when($request->filled('q'), fn ($q) => $q->whereHas('employee', fn ($e) => $e
                ->where('full_name', 'like', '%' . $request->q . '%')->orWhere('employee_code', 'like', '%' . $request->q . '%')))
            ->orderByDesc('captured_at')->limit(300)->get()
            ->map(fn ($r) => StaffAbsenApiController::record($r) + ['name' => $r->employee?->full_name ?? '-', 'code' => $r->employee?->employee_code]);

        return response()->json(['date' => $date->toDateString(), 'data' => $records]);
    }

    // ── Izin / cuti ──────────────────────────────────────────────────────────
    public function leaves(Request $request)
    {
        $this->authorizeMenu($request, 'absensi.leaves.index');
        $request->validate(['status' => ['nullable', Rule::in(array_keys(HrLeaveRequest::STATUSES))]]);

        $page = HrLeaveRequest::with('employee')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByRaw("status = 'PENDING' desc")->orderByDesc('requested_at')->paginate(20);

        return response()->json([
            'data'      => collect($page->items())->map(fn ($l) => StaffAbsenApiController::leave($l)),
            'page'      => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total'     => $page->total(),
            'can_review'=> StaffApiController::canEdit($request->user(), 'absensi.leaves.index'),
        ]);
    }

    public function leavesReview(Request $request, HrLeaveRequest $leave)
    {
        abort_unless(StaffApiController::canEdit($request->user(), 'absensi.leaves.index'), 403, 'Anda hanya memiliki akses lihat pada menu ini.');
        $data = $request->validate([
            'action'           => ['required', Rule::in(['APPROVE', 'REJECT'])],
            'notes'            => 'nullable|string|max:1000',
            'rejection_reason' => 'nullable|string|max:1000',
        ]);

        if (!$this->absensi->reviewLeave($leave->load('employee'), $data['action'], $data['notes'] ?? null, $data['rejection_reason'] ?? null, $request->user()->name)) {
            return response()->json(['message' => 'Pengajuan ini sudah diproses sebelumnya.'], 422);
        }
        $this->absensi->audit($data['action'] === 'APPROVE' ? 'APPROVE_LEAVE' : 'REJECT_LEAVE', 'LEAVE_REQUEST', $leave->id, $data + ['via' => 'app']);

        return response()->json([
            'message' => 'Pengajuan ' . ($data['action'] === 'APPROVE' ? 'disetujui' : 'ditolak') . '.',
            'leave'   => StaffAbsenApiController::leave($leave->fresh('employee')),
        ]);
    }

    public function leavesFile(Request $request, HrLeaveRequest $leave)
    {
        $this->authorizeMenu($request, 'absensi.leaves.index');
        abort_unless($leave->attachment_path && Storage::disk('local')->exists($leave->attachment_path), 404);

        return Storage::disk('local')->response($leave->attachment_path);
    }

    // ── Karyawan ─────────────────────────────────────────────────────────────
    public function employees(Request $request)
    {
        $this->authorizeMenu($request, 'absensi.employees.index');
        AbsensiService::syncProfiles();

        $checkIns = HrAttendanceRecord::whereBetween('captured_at', [now()->startOfDay(), now()->endOfDay()])
            ->orderBy('captured_at')->get()->groupBy('employee_id');

        $employees = HrEmployee::attending()->with(['shift', 'officeLocation', 'faceProfile:id,employee_id', 'user.roles'])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('full_name', 'like', '%' . $request->q . '%')->orWhere('employee_code', 'like', '%' . $request->q . '%')))
            ->orderBy('full_name')->limit(500)->get()
            ->map(function ($e) use ($checkIns) {
                $today = ($checkIns[$e->id] ?? collect())->keyBy('attendance_type');
                return [
                    'id' => $e->id, 'name' => $e->full_name, 'code' => $e->employee_code, 'title' => $e->title,
                    'phone' => $e->phone, 'role' => $e->role_label,
                    'shift' => $e->shift?->name, 'office' => $e->officeLocation?->name,
                    'face_enrolled' => (bool) $e->faceProfile,
                    'check_in'  => $today->has('CHECK_IN') ? $today['CHECK_IN']->captured_at->format('H:i') : null,
                    'check_in_status' => $today->has('CHECK_IN') ? $today['CHECK_IN']->status : null,
                    'check_out' => $today->has('CHECK_OUT') ? $today['CHECK_OUT']->captured_at->format('H:i') : null,
                    'last_active_at' => $e->last_active_at?->toIso8601String(),
                ];
            });

        return response()->json(['data' => $employees]);
    }
}
