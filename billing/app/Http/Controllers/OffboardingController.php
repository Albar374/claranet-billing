<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\StaffApiController;
use App\Models\HrEmployee;
use App\Models\HrOffboarding;
use App\Services\OffboardingService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Absensi → Offboarding: resign / PHK / kontrak habis — checklist, aset, settlement akhir. */
class OffboardingController extends Controller
{
    public function __construct(private OffboardingService $service)
    {
    }

    public function index(Request $request)
    {
        $status = $request->query('status', 'PROCESS');
        $items = HrOffboarding::with('employee')
            ->when($status !== 'ALL' && array_key_exists($status, HrOffboarding::STATUSES), fn ($q) => $q->where('status', $status))
            ->when($request->filled('search'), fn ($q) => $q->whereHas('employee', fn ($e) => $e->where(fn ($w) => $w
                ->where('full_name', 'like', '%' . $request->search . '%')
                ->orWhere('employee_code', 'like', '%' . $request->search . '%'))))
            ->orderByRaw("status = 'PROCESS' DESC")->orderByDesc('last_working_date')
            ->paginate(25)->withQueryString();

        $counts = HrOffboarding::selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $employees = HrEmployee::where('is_active', true)
            ->whereDoesntHave('offboardings', fn ($q) => $q->where('status', 'PROCESS'))
            ->orderBy('full_name')->get(['id', 'full_name', 'employee_code']);
        $canEdit = StaffApiController::canEdit($request->user(), 'absensi.offboarding.index');

        return view('absensi.offboarding.index', compact('items', 'counts', 'status', 'employees', 'canEdit'));
    }

    public function store(Request $request, HrEmployee $employee)
    {
        $data = $request->validate([
            'type'              => ['required', Rule::in(array_keys(HrOffboarding::TYPES))],
            'notice_date'       => 'required|date',
            'last_working_date' => 'required|date',
            'reason'            => 'nullable|string|max:2000',
        ], [
            'last_working_date.required' => 'Hari kerja terakhir wajib diisi.',
        ]);

        $o = $this->service->start($employee, $data, $request->user());

        return redirect()->route('absensi.offboarding.show', $o)->with('success', "Offboarding {$employee->full_name} dimulai. Lengkapi checklist & pengembalian aset.");
    }

    public function show(Request $request, HrOffboarding $offboarding)
    {
        if ($offboarding->status === 'PROCESS') {
            $this->service->refreshSettlement($offboarding);
        }
        $offboarding->load(['employee.department', 'employee.position', 'employee.salaryProfile', 'createdBy', 'completedBy']);
        $canEdit = StaffApiController::canEdit($request->user(), 'absensi.offboarding.index');

        return view('absensi.offboarding.show', ['o' => $offboarding, 'canEdit' => $canEdit]);
    }

    /** Perbarui checklist / pengembalian aset (list {key, done} & {item_id, returned}). */
    public function update(Request $request, HrOffboarding $offboarding)
    {
        $data = $request->validate([
            'checklist'   => 'nullable|array',
            'checklist.*' => 'array',
            'assets'      => 'nullable|array',
            'assets.*'    => 'array',
            'reason'      => 'nullable|string|max:2000',
        ]);

        $this->service->updateProgress($offboarding, $data['checklist'] ?? null, $data['assets'] ?? null, $request->user(),
            $request->has('reason') ? ($data['reason'] ?? null) : null);

        return back()->with('success', 'Checklist offboarding disimpan.');
    }

    public function complete(Request $request, HrOffboarding $offboarding)
    {
        $o = $this->service->complete($offboarding, $request->user());

        return redirect()->route('absensi.offboarding.show', $o)->with('success', "Offboarding {$o->employee?->full_name} selesai — karyawan dinonaktifkan.");
    }

    public function cancel(Request $request, HrOffboarding $offboarding)
    {
        $data = $request->validate(['note' => 'nullable|string|max:255']);
        $o = $this->service->cancel($offboarding, $request->user(), $data['note'] ?? null);

        return redirect()->route('absensi.offboarding.show', $o)->with('success', 'Offboarding dibatalkan — tanggal resign & akhir kontrak dikembalikan.');
    }
}
