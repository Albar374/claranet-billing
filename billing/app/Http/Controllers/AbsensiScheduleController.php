<?php

namespace App\Http\Controllers;

use App\Models\HrEmployee;
use App\Models\HrShift;
use App\Models\HrShiftPattern;
use App\Models\HrShiftSchedule;
use App\Services\AbsensiService;
use App\Services\HrScheduleService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Jadwal shift permanen: pola mingguan per karyawan yang berlaku terus sampai diubah,
 * plus pengecualian satu tanggal. Dipakai absen (web & aplikasi), reminder, dan koreksi.
 */
class AbsensiScheduleController extends Controller
{
    public function __construct(private HrScheduleService $schedules, private AbsensiService $absensi)
    {
    }

    public function index(Request $request)
    {
        AbsensiService::syncProfiles();

        $employees = HrEmployee::attending()->with(['shift', 'user.roles'])
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('full_name', 'like', "%{$request->search}%")
                ->orWhere('employee_code', 'like', "%{$request->search}%")))
            ->when($request->filled('role'), fn ($q) => $q->whereHas('user', fn ($u) => $u->role($request->role)))
            ->orderBy('full_name')->get();

        $weekStart = ($request->filled('week') ? Carbon::parse($request->week) : now())->startOfWeek(Carbon::MONDAY)->startOfDay();
        $weekEnd   = $weekStart->copy()->addDays(6);
        $plans     = HrScheduleService::range($employees, $weekStart, $weekEnd);
        $patterns  = HrShiftPattern::whereIn('employee_id', $employees->pluck('id'))->get()
            ->groupBy('employee_id')->map(fn ($rows) => $rows->pluck('shift_id', 'weekday')->all());

        $shifts    = HrShift::active()->orderBy('start_time')->get();
        $overrides = HrShiftSchedule::with(['employee', 'shift', 'creator'])->whereDate('date', '>=', now()->startOfDay())
            ->orderBy('date')->limit(200)->get();
        $roles   = AbsensiService::effectiveRoles();
        $canEdit = auth()->user()->canEditMenu('absensi.schedules.index');

        return view('absensi.schedules', compact('employees', 'weekStart', 'weekEnd', 'plans', 'patterns', 'shifts', 'overrides', 'roles', 'canEdit'));
    }

    private function days(Request $request): array
    {
        $data = $request->validate([
            'days'   => 'required|array',
            'days.*' => 'nullable|integer|exists:hr_shifts,id',
        ]);
        return collect(range(1, 7))->mapWithKeys(fn ($wd) => [$wd => isset($data['days'][$wd]) && $data['days'][$wd] !== '' ? (int) $data['days'][$wd] : null])->all();
    }

    /** Simpan pola permanen untuk satu atau banyak karyawan sekaligus. */
    public function patternsUpdate(Request $request)
    {
        $request->validate(['employee_ids' => 'required|array|min:1', 'employee_ids.*' => 'integer|exists:hr_employees,id'],
            ['employee_ids.required' => 'Pilih minimal satu karyawan.']);
        $days = $this->days($request);

        $employees = HrEmployee::whereIn('id', $request->employee_ids)->get();
        foreach ($employees as $employee) {
            $this->schedules->setPattern($employee, $days, $request->user());
        }
        $this->absensi->audit('SET_SHIFT_PATTERN', 'EMPLOYEE', $employees->count() === 1 ? $employees->first()->id : null,
            ['employee_ids' => $employees->pluck('id')->all(), 'days' => $days]);

        return back()->with('success', 'Jadwal tetap disimpan untuk ' . $employees->count() . ' karyawan — berlaku setiap minggu sampai diubah lagi.');
    }

    /** Hapus pola → kembali memakai shift default karyawan. */
    public function patternsDestroy(Request $request, HrEmployee $employee)
    {
        $this->schedules->clearPattern($employee);
        $this->absensi->audit('CLEAR_SHIFT_PATTERN', 'EMPLOYEE', $employee->id, []);
        return back()->with('success', "Pola tetap {$employee->full_name} dihapus, kembali ke shift default.");
    }

    /** Pengecualian satu / beberapa tanggal (tidak mengubah pola permanen). */
    public function datesStore(Request $request)
    {
        $data = $request->validate([
            'employee_id' => 'required|exists:hr_employees,id',
            'date_from'   => 'required|date',
            'date_to'     => 'nullable|date|after_or_equal:date_from',
            'shift_id'    => 'nullable|integer|exists:hr_shifts,id',
            'note'        => 'nullable|string|max:255',
        ]);
        $from = Carbon::parse($data['date_from'])->startOfDay();
        $to   = Carbon::parse($data['date_to'] ?? $data['date_from'])->startOfDay();
        if ($from->diffInDays($to) > 62) {
            return back()->with('error', 'Rentang pengecualian maksimal 2 bulan. Untuk perubahan rutin, ubah pola tetap.');
        }

        $employee = HrEmployee::findOrFail($data['employee_id']);
        $count = 0;
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $this->schedules->setDate($employee, $d, $data['shift_id'] ?? null, $data['note'] ?? null, $request->user());
            $count++;
        }
        $this->absensi->audit('SET_SHIFT_DATE', 'EMPLOYEE', $employee->id, $data);

        return back()->with('success', "Pengecualian jadwal {$employee->full_name} disimpan ({$count} hari). Pola tetap tidak berubah.");
    }

    public function datesDestroy(HrShiftSchedule $schedule)
    {
        $this->absensi->audit('DELETE_SHIFT_DATE', 'EMPLOYEE', $schedule->employee_id, ['date' => $schedule->date->toDateString()]);
        $schedule->delete();
        return back()->with('success', 'Pengecualian dihapus, tanggal itu kembali mengikuti pola tetap.');
    }
}
