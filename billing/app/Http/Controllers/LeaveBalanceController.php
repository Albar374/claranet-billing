<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\StaffApiController;
use App\Models\HrDepartment;
use App\Models\HrEmployee;
use App\Models\HrLeaveBalance;
use App\Services\AbsensiService;
use App\Services\ActivityLogger;
use App\Services\LeaveBalanceService;
use Illuminate\Http\Request;

/** Absensi → Saldo Cuti: tabel karyawan × tahun (jatah, sisa tahun lalu, penyesuaian, terpakai, sisa). */
class LeaveBalanceController extends Controller
{
    public function __construct(private AbsensiService $absensi)
    {
    }

    public function index(Request $request)
    {
        $year = (int) ($request->integer('year') ?: now()->year);
        $employees = HrEmployee::with('department')
            ->when($request->status !== 'all', fn ($q) => $q->where('is_active', true))
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->department_id))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w
                ->where('full_name', 'like', '%' . $request->search . '%')
                ->orWhere('employee_code', 'like', '%' . $request->search . '%')))
            ->orderBy('full_name')->paginate(25)->withQueryString();

        $rows = $employees->getCollection()->mapWithKeys(fn ($e) => [$e->id => [
            'summary' => LeaveBalanceService::summary($e, $year),
            'notes'   => LeaveBalanceService::row($e, $year, false)?->notes,
        ]]);

        $departments = HrDepartment::orderBy('name')->get();
        $canEdit = StaffApiController::canEdit($request->user(), 'absensi.leave-balances.index');
        $years = range((int) now()->year + 1, (int) now()->year - 4);

        return view('absensi.leave-balances', compact('employees', 'rows', 'year', 'years', 'departments', 'canEdit'));
    }

    public function update(Request $request, HrEmployee $employee)
    {
        $data = $request->validate([
            'year'         => 'required|integer|min:2000|max:2100',
            'quota'        => 'required|integer|min:0|max:365',
            'carried_over' => 'nullable|integer|min:0|max:365',
            'adjustment'   => 'nullable|integer|min:-365|max:365',
            'notes'        => 'nullable|string|max:255',
        ], [
            'quota.required' => 'Jatah cuti wajib diisi.',
        ]);

        $row = HrLeaveBalance::updateOrCreate(
            ['employee_id' => $employee->id, 'year' => (int) $data['year']],
            [
                'quota'        => (int) $data['quota'],
                'carried_over' => (int) ($data['carried_over'] ?? 0),
                'adjustment'   => (int) ($data['adjustment'] ?? 0),
                'notes'        => $data['notes'] ?? null,
                'updated_by'   => $request->user()->id,
            ]
        );

        $this->absensi->audit('UPDATE_LEAVE_BALANCE', 'LEAVE_BALANCE', $row->id, [
            'employee_id' => $employee->id, 'year' => $row->year, 'quota' => $row->quota,
            'carried_over' => $row->carried_over, 'adjustment' => $row->adjustment,
        ]);
        ActivityLogger::log('hr', 'update_leave_balance', "Saldo cuti {$employee->full_name} {$row->year} diperbarui (hak {$row->entitlement} hari)", [
            'subject_type' => HrLeaveBalance::class, 'subject_id' => $row->id,
        ]);

        return back()->with('success', "Saldo cuti {$employee->full_name} tahun {$row->year} disimpan.");
    }
}
