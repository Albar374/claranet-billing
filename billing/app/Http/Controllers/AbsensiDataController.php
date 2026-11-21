<?php

namespace App\Http\Controllers;

use App\Models\HrEmployee;
use App\Models\HrFaceProfile;
use App\Models\HrOfficeLocation;
use App\Models\HrShift;
use App\Services\AbsensiService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Data master modul Absensi di panel admin: karyawan (user billing dengan role
 * wajib absen — shift, lokasi, rekam wajah), shift kerja, dan lokasi kantor (geofence).
 */
class AbsensiDataController extends Controller
{
    public function __construct(private AbsensiService $absensi)
    {
    }

    // ── Karyawan (= user billing dengan role wajib absen) ────────────────────
    public function employees(Request $request)
    {
        AbsensiService::syncProfiles();

        $employees = HrEmployee::with(['user.roles', 'shift', 'officeLocation', 'faceProfile'])
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = $request->search;
                $q->where(fn ($w) => $w->where('full_name', 'like', "%{$s}%")
                    ->orWhere('employee_code', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%")
                    ->orWhereHas('user', fn ($u) => $u->where('username', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")));
            })
            ->when($request->filled('role'), fn ($q) => $q->whereHas('user', fn ($u) => $u->role($request->role)))
            ->when($request->filled('shift_id'), fn ($q) => $request->shift_id === 'none' ? $q->whereNull('shift_id') : $q->where('shift_id', $request->shift_id))
            ->when($request->filled('office_location_id'), fn ($q) => $q->where('office_location_id', $request->office_location_id))
            ->when($request->status === 'active', fn ($q) => $q->attending())
            ->when($request->status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->status === 'ineligible', fn ($q) => $q->where('is_active', true)->whereNotIn('id', HrEmployee::attending()->select('id')))
            ->when($request->face === 'enrolled', fn ($q) => $q->has('faceProfile'))
            ->when($request->face === 'missing', fn ($q) => $q->doesntHave('faceProfile'))
            // ?today=absent → wajib absen yang belum check-in hari ini & tidak sedang izin (widget "Belum Absen" dashboard).
            ->when($request->input('today') === 'absent', fn ($q) => $q->attending()
                ->whereNotIn('id', \App\Models\HrAttendanceRecord::where('attendance_type', 'CHECK_IN')
                    ->whereBetween('captured_at', [now()->startOfDay(), now()->endOfDay()])->select('employee_id'))
                ->whereNotIn('id', \App\Models\HrLeaveRequest::where('status', 'APPROVED')
                    ->whereDate('date_start', '<=', today())->whereDate('date_end', '>=', today())->select('employee_id')))
            ->orderByDesc('is_active')->orderBy('full_name')
            ->paginate(20)->withQueryString();

        $shifts    = HrShift::orderBy('start_time')->get();
        $locations = HrOfficeLocation::orderBy('name')->get();
        $roles     = AbsensiService::effectiveRoles();
        $departments  = \App\Models\HrDepartment::orderBy('name')->get();
        $positions    = \App\Models\HrPosition::orderByDesc('level')->orderBy('name')->get();
        $allEmployees = HrEmployee::orderBy('full_name')->get(['id', 'full_name']);
        $groups       = AbsensiService::availableRoles()->all();
        $stats = [
            'total'    => HrEmployee::count(),
            'active'   => HrEmployee::attending()->count(),
            'enrolled' => HrFaceProfile::count(),
            'online'   => HrEmployee::where('last_active_at', '>=', now()->subMinutes(10))->count(),
        ];

        return view('absensi.employees.index', compact('employees', 'shifts', 'locations', 'roles', 'stats', 'departments', 'positions', 'allEmployees', 'groups'));
    }

    /** Nama & akun dikelola di Manajemen User; di sini hanya data absensinya. */
    public function employeesUpdate(Request $request, HrEmployee $employee)
    {
        $data = $request->validate([
            'employee_code'      => ['nullable', 'string', 'max:50', Rule::unique('hr_employees', 'employee_code')->ignore($employee->id)],
            'phone'              => 'nullable|string|max:30',
            'title'              => 'nullable|string|max:191',
            'shift_id'           => 'nullable|exists:hr_shifts,id',
            'office_location_id' => 'nullable|exists:hr_office_locations,id',
            'department_id'      => 'nullable|exists:hr_departments,id',
            'position_id'        => 'nullable|exists:hr_positions,id',
            'manager_id'         => ['nullable', 'exists:hr_employees,id', Rule::notIn([$employee->id])],
            'hr_group'           => 'nullable|string|max:50',
            'coordinator_level'  => ['nullable', Rule::in(array_keys(HrEmployee::COORDINATOR_LEVELS))],
            'employment_status'  => ['nullable', Rule::in(array_keys(HrEmployee::EMPLOYMENT_STATUSES))],
            'joined_at'          => 'nullable|date',
            'contract_end_date'  => 'nullable|date',
            'leave_balance'      => 'nullable|integer|min:0|max:365',
        ], ['manager_id.not_in' => 'Atasan tidak boleh diri sendiri.']);
        $data['is_active'] = $request->boolean('is_active');
        $data['employment_status'] = $data['employment_status'] ?? 'TETAP';
        $data['leave_balance'] = $data['leave_balance'] ?? $employee->leave_balance;

        $employee->update($data);
        $this->absensi->audit('UPDATE_EMPLOYEE', 'EMPLOYEE', $employee->id, ['is_active' => $data['is_active'], 'coordinator_level' => $data['coordinator_level'] ?? null, 'hr_group' => $data['hr_group'] ?? null]);

        return back()->with('success', "Data absensi {$employee->full_name} berhasil diperbarui.");
    }

    /** Atur shift / lokasi / status beberapa karyawan sekaligus. */
    public function employeesBulkUpdate(Request $request)
    {
        $data = $request->validate([
            'ids'                => 'required|array|min:1',
            'ids.*'              => 'integer|exists:hr_employees,id',
            'shift_id'           => 'nullable|string',
            'office_location_id' => 'nullable|string',
            'status'             => 'nullable|in:active,inactive',
        ]);

        $changes = [];
        foreach (['shift_id' => HrShift::class, 'office_location_id' => HrOfficeLocation::class] as $field => $model) {
            $val = $data[$field] ?? '';
            if ($val === 'none') {
                $changes[$field] = null;
            } elseif ($val !== '' && $model::whereKey($val)->exists()) {
                $changes[$field] = (int) $val;
            }
        }
        if (!empty($data['status'])) {
            $changes['is_active'] = $data['status'] === 'active';
        }
        if (!$changes) {
            return back()->with('error', 'Pilih minimal satu perubahan (shift, lokasi, atau status).');
        }

        $count = HrEmployee::whereIn('id', $data['ids'])->update($changes);
        $this->absensi->audit('BULK_UPDATE_EMPLOYEE', 'EMPLOYEE', null, ['ids' => $data['ids'], 'changes' => $changes]);

        return back()->with('success', "{$count} karyawan berhasil diperbarui.");
    }

    /** Halaman rekam wajah oleh admin (kamera perangkat admin). */
    public function faceEdit(HrEmployee $employee)
    {
        $employee->load('faceProfile');
        $sampleCount = max(1, min(10, (int) AbsensiService::setting('absensi_enroll_samples')));

        return view('absensi.employees.face', compact('employee', 'sampleCount'));
    }

    public function faceStore(Request $request, HrEmployee $employee)
    {
        $data = $request->validate([
            'samples'                => 'required|array|min:1|max:10',
            'samples.*.descriptor'   => 'required|array|size:128',
            'samples.*.descriptor.*' => 'numeric',
            'confidence_threshold'   => 'nullable|numeric|min:0.3|max:0.9',
        ]);

        try {
            $this->absensi->enrollFace($employee, $data['samples'], 'admin:' . $request->user()->name,
                isset($data['confidence_threshold']) ? (float) $data['confidence_threshold'] : null);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        }

        session()->flash('success', "Wajah {$employee->full_name} berhasil direkam.");
        return response()->json(['message' => 'Wajah berhasil direkam.', 'redirect' => route('absensi.employees.index')]);
    }

    /** Ubah ambang wajah per karyawan. */
    public function faceUpdate(Request $request, HrEmployee $employee)
    {
        $data = $request->validate(['confidence_threshold' => 'required|numeric|min:0.3|max:0.9']);
        abort_unless($employee->faceProfile, 404);
        $employee->faceProfile->update(['confidence_threshold' => $data['confidence_threshold']]);
        $this->absensi->audit('UPDATE_FACE_THRESHOLD', 'FACE_PROFILE', $employee->id, $data);

        return back()->with('success', 'Ambang verifikasi wajah diperbarui.');
    }

    public function faceDestroy(HrEmployee $employee)
    {
        $employee->faceProfile?->delete();
        $this->absensi->audit('RESET_FACE_PROFILE', 'FACE_PROFILE', $employee->id);

        return back()->with('success', "Data wajah {$employee->full_name} dihapus. Karyawan perlu rekam wajah ulang.");
    }

    // ── Shift ────────────────────────────────────────────────────────────────
    public function shifts()
    {
        $shifts = HrShift::withCount('employees')->orderBy('start_time')->get();
        return view('absensi.shifts', compact('shifts'));
    }

    private function shiftData(Request $request): array
    {
        $data = $request->validate([
            'name'                          => 'required|string|max:100',
            'type'                          => ['required', Rule::in(array_keys(HrShift::TYPES))],
            'start_time'                    => 'required|date_format:H:i',
            'end_time'                      => 'required|date_format:H:i',
            'grace_period_minutes'          => 'required|integer|min:0|max:600',
            'early_leave_tolerance_minutes' => 'required|integer|min:0|max:600',
            'working_days'                  => 'nullable|array',
            'working_days.*'                => 'integer|between:1,7',
        ]);
        $data['working_days'] = array_values(array_map('intval', $data['working_days'] ?? []));
        $data['is_active']    = $request->boolean('is_active');
        return $data;
    }

    public function shiftsStore(Request $request)
    {
        $shift = HrShift::create($this->shiftData($request));
        $this->absensi->audit('CREATE_SHIFT', 'SHIFT', $shift->id, ['name' => $shift->name]);
        return back()->with('success', 'Shift berhasil ditambahkan.');
    }

    public function shiftsUpdate(Request $request, HrShift $shift)
    {
        $shift->update($this->shiftData($request));
        $this->absensi->audit('UPDATE_SHIFT', 'SHIFT', $shift->id, ['name' => $shift->name]);
        return back()->with('success', 'Shift berhasil diperbarui.');
    }

    public function shiftsDestroy(HrShift $shift)
    {
        if ($shift->employees()->exists()) {
            return back()->with('error', 'Shift masih dipakai karyawan. Pindahkan karyawan atau nonaktifkan shift.');
        }
        $this->absensi->audit('DELETE_SHIFT', 'SHIFT', $shift->id, ['name' => $shift->name]);
        $shift->delete();
        return back()->with('success', 'Shift berhasil dihapus.');
    }

    // ── Lokasi kantor ────────────────────────────────────────────────────────
    public function locations()
    {
        $locations = HrOfficeLocation::withCount('employees')->orderBy('name')->get();
        return view('absensi.locations', compact('locations'));
    }

    private function locationData(Request $request, ?HrOfficeLocation $location = null): array
    {
        $data = $request->validate([
            'name'          => 'required|string|max:191',
            'address'       => 'nullable|string|max:500',
            'latitude'      => 'required|numeric|between:-90,90',
            'longitude'     => 'required|numeric|between:-180,180',
            'radius_meters' => 'required|integer|min:10|max:100000',
            'branch_code'   => ['required', 'string', 'max:50', Rule::unique('hr_office_locations', 'branch_code')->ignore($location?->id)],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        return $data;
    }

    public function locationsStore(Request $request)
    {
        $location = HrOfficeLocation::create($this->locationData($request));
        $this->absensi->audit('CREATE_LOCATION', 'OFFICE_LOCATION', $location->id, ['name' => $location->name]);
        return back()->with('success', 'Lokasi kantor berhasil ditambahkan.');
    }

    public function locationsUpdate(Request $request, HrOfficeLocation $location)
    {
        $location->update($this->locationData($request, $location));
        $this->absensi->audit('UPDATE_LOCATION', 'OFFICE_LOCATION', $location->id, ['name' => $location->name]);
        return back()->with('success', 'Lokasi kantor berhasil diperbarui.');
    }

    public function locationsDestroy(HrOfficeLocation $location)
    {
        if ($location->employees()->exists()) {
            return back()->with('error', 'Lokasi masih dipakai karyawan. Pindahkan karyawan atau nonaktifkan lokasi.');
        }
        $this->absensi->audit('DELETE_LOCATION', 'OFFICE_LOCATION', $location->id, ['name' => $location->name]);
        $location->delete();
        return back()->with('success', 'Lokasi kantor berhasil dihapus.');
    }
}
