<?php

namespace App\Http\Controllers;

use App\Models\FinanceAccount;
use App\Models\HrAttendanceCorrection;
use App\Models\HrDepartment;
use App\Models\HrEmployee;
use App\Models\HrPosition;
use App\Models\HrReimbursement;
use App\Services\AbsensiService;
use App\Services\HrAccess;
use App\Services\HrCorrectionService;
use App\Services\HrReimbursementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Panel admin HRIS tahap 1: Koreksi Absensi, Reimbursement, Departemen & Jabatan.
 * Wewenang tiap langkah dicek di service (HrAccess); route approve/transfer sengaja
 * tidak memakai kata kerja standar agar HR (tahap 1 Admin Gudang) tetap bisa menyetujui
 * walau hanya punya akses Lihat menu Reimbursement.
 */
class AbsensiHrController extends Controller
{
    public function __construct(
        private AbsensiService $absensi,
        private HrCorrectionService $corrections,
        private HrReimbursementService $reimbursements,
    ) {
    }

    // ── Koreksi absensi ──────────────────────────────────────────────────────
    public function corrections(Request $request)
    {
        $items = HrAttendanceCorrection::with('employee')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('request_number', 'like', "%{$request->search}%")
                ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', "%{$request->search}%"))))
            ->when($request->filled('month'), fn ($q) => $q->whereYear('date', substr($request->month, 0, 4))->whereMonth('date', substr($request->month, 5, 2)))
            ->orderByRaw("status = 'PENDING' desc")->latest()
            ->paginate(20)->withQueryString();

        $employees = HrEmployee::attending()->orderBy('full_name')->get(['id', 'full_name', 'employee_code']);
        $counts = HrAttendanceCorrection::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $canReview = HrCorrectionService::canReview(auth()->user());

        return view('absensi.corrections', compact('items', 'employees', 'counts', 'canReview'));
    }

    /** HR langsung mengoreksi absensi karyawan (langsung diterapkan). */
    public function correctionsStore(Request $request)
    {
        $data = $request->validate([
            'employee_id'    => 'required|exists:hr_employees,id',
            'date'           => 'required|date|before_or_equal:today',
            'check_in_time'  => 'nullable|date_format:H:i',
            'check_out_time' => 'nullable|date_format:H:i',
            'reason'         => 'required|string|max:2000',
        ]);
        $this->corrections->submit(HrEmployee::findOrFail($data['employee_id']), $data, null, auth()->user());

        return back()->with('success', 'Koreksi absensi diterapkan.');
    }

    public function correctionsReview(Request $request, HrAttendanceCorrection $correction)
    {
        abort_unless(HrCorrectionService::canReview(auth()->user()), 403);
        $data = $request->validate(['action' => 'required|in:APPROVE,REJECT', 'note' => 'nullable|string|max:1000']);
        try {
            $this->corrections->review($correction, auth()->user(), $data['action'] === 'APPROVE', $data['note'] ?? null);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }
        return back()->with('success', $data['action'] === 'APPROVE' ? 'Koreksi disetujui & diterapkan ke absensi.' : 'Koreksi ditolak.');
    }

    public function correctionsFile(HrAttendanceCorrection $correction)
    {
        abort_unless($correction->attachment_path && Storage::disk('local')->exists($correction->attachment_path), 404);
        return Storage::disk('local')->response($correction->attachment_path);
    }

    // ── Reimbursement ────────────────────────────────────────────────────────
    public function reimbursements(Request $request)
    {
        $user = auth()->user();
        $visible = HrAccess::visibleEmployeeIds($user);

        $items = HrReimbursement::with(['employee.user.roles', 'coordinator', 'finance', 'financeAccount', 'payslip.period'])
            ->when($visible !== null, fn ($q) => $q->whereIn('employee_id', $visible))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('request_number', 'like', "%{$request->search}%")
                ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', "%{$request->search}%"))))
            ->when($request->filled('month'), fn ($q) => $q->whereYear('created_at', substr($request->month, 0, 4))->whereMonth('created_at', substr($request->month, 5, 2)))
            ->orderByRaw("FIELD(status, 'PENDING_COORDINATOR', 'PENDING_FINANCE', 'APPROVED_FINANCE') = 0, FIELD(status, 'PENDING_COORDINATOR', 'PENDING_FINANCE', 'APPROVED_FINANCE')")
            ->latest()->paginate(20)->withQueryString();

        $items->getCollection()->each(fn ($r) => $r->setAttribute('can', HrReimbursementService::actions($r, $user)));
        $counts   = HrReimbursement::when($visible !== null, fn ($q) => $q->whereIn('employee_id', $visible))->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $accounts = FinanceAccount::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();

        return view('absensi.reimbursements', compact('items', 'counts', 'accounts'));
    }

    public function reimbursementsApprove(Request $request, HrReimbursement $reimbursement)
    {
        $data = $request->validate([
            'note'            => 'nullable|string|max:1000',
            'payout_method'   => 'nullable|in:TRANSFER,PAYROLL',
            'approved_amount' => 'nullable|numeric|min:1|max:9999999999999',
        ]);
        // Tahap Finance bisa memilih "Dibayar bersama gaji" (reimburse ikut slip gaji periode berikutnya).
        if (($data['payout_method'] ?? 'TRANSFER') === 'PAYROLL' && $reimbursement->status === 'PENDING_FINANCE') {
            return $this->attempt(fn () => $this->reimbursements->approveToPayroll($reimbursement, auth()->user(),
                isset($data['approved_amount']) ? (float) $data['approved_amount'] : null, $data['note'] ?? null),
                'Pengajuan disetujui — dibayarkan bersama gaji periode berikutnya.');
        }
        return $this->attempt(fn () => $this->reimbursements->approve($reimbursement, auth()->user(), $data['note'] ?? null), 'Pengajuan disetujui.');
    }

    public function reimbursementsReject(Request $request, HrReimbursement $reimbursement)
    {
        $data = $request->validate(['note' => 'required|string|max:1000'], ['note.required' => 'Tulis alasan penolakan.']);
        return $this->attempt(fn () => $this->reimbursements->reject($reimbursement, auth()->user(), $data['note']), 'Pengajuan ditolak.');
    }

    public function reimbursementsTransfer(Request $request, HrReimbursement $reimbursement)
    {
        $data = $request->validate([
            'amount'             => 'required|numeric|min:1',
            'finance_account_id' => 'required|integer',
            'proof'              => 'required|file|max:5120|mimes:jpg,jpeg,png,webp,pdf',
            'note'               => 'nullable|string|max:1000',
        ], ['proof.required' => 'Unggah bukti transfer.']);
        $path = $request->file('proof')->store('finance/hr', 'public');

        return $this->attempt(function () use ($reimbursement, $data, $path) {
            try {
                return $this->reimbursements->transfer($reimbursement, auth()->user(), (float) $data['amount'], $path, (int) $data['finance_account_id'], $data['note'] ?? null);
            } catch (\Throwable $e) {
                Storage::disk('public')->delete($path);
                throw $e;
            }
        }, 'Transfer dicatat & masuk buku kas Keuangan.');
    }

    public function reimbursementsBulkApprove(Request $request)
    {
        $data = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer', 'note' => 'nullable|string|max:1000']);
        $res = $this->reimbursements->bulkApprove($data['ids'], auth()->user(), $data['note'] ?? null);
        $msg = "{$res['approved']} pengajuan disetujui.";
        if ($res['failed']) {
            $msg .= ' Dilewati: ' . collect($res['failed'])->map(fn ($f) => "{$f['number']} ({$f['reason']})")->implode('; ');
        }
        return back()->with($res['approved'] ? 'success' : 'error', $msg);
    }

    public function reimbursementsFile(HrReimbursement $reimbursement, string $kind)
    {
        $visible = HrAccess::visibleEmployeeIds(auth()->user());
        abort_unless($visible === null || in_array($reimbursement->employee_id, $visible, true), 403);
        if ($kind === 'bukti-transfer') {
            abort_unless($reimbursement->transfer_proof_path && Storage::disk('public')->exists($reimbursement->transfer_proof_path), 404);
            return Storage::disk('public')->response($reimbursement->transfer_proof_path);
        }
        abort_unless($reimbursement->attachment_path && Storage::disk('local')->exists($reimbursement->attachment_path), 404);
        return Storage::disk('local')->response($reimbursement->attachment_path);
    }

    private function attempt(callable $fn, string $success)
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }
        return back()->with('success', $success);
    }

    // ── Departemen & jabatan ─────────────────────────────────────────────────
    public function org()
    {
        $departments = HrDepartment::withCount('employees')->orderBy('name')->get();
        $positions   = HrPosition::with('department')->withCount('employees')->orderByDesc('level')->orderBy('name')->get();
        return view('absensi.org', compact('departments', 'positions'));
    }

    public function departmentsStore(Request $request)
    {
        HrDepartment::create($this->departmentData($request));
        return back()->with('success', 'Departemen ditambahkan.');
    }

    public function departmentsUpdate(Request $request, HrDepartment $department)
    {
        $department->update($this->departmentData($request, $department));
        return back()->with('success', 'Departemen diperbarui.');
    }

    public function departmentsDestroy(HrDepartment $department)
    {
        if ($department->employees()->exists()) {
            return back()->with('error', 'Departemen masih dipakai karyawan. Pindahkan karyawan terlebih dahulu.');
        }
        $department->delete();
        return back()->with('success', 'Departemen dihapus.');
    }

    public function positionsStore(Request $request)
    {
        HrPosition::create($this->positionData($request));
        return back()->with('success', 'Jabatan ditambahkan.');
    }

    public function positionsUpdate(Request $request, HrPosition $position)
    {
        $position->update($this->positionData($request));
        return back()->with('success', 'Jabatan diperbarui.');
    }

    public function positionsDestroy(HrPosition $position)
    {
        if ($position->employees()->exists()) {
            return back()->with('error', 'Jabatan masih dipakai karyawan. Ubah jabatan karyawan terlebih dahulu.');
        }
        $position->delete();
        return back()->with('success', 'Jabatan dihapus.');
    }

    private function departmentData(Request $request, ?HrDepartment $d = null): array
    {
        return $request->validate([
            'name' => 'required|string|max:191',
            'code' => ['nullable', 'string', 'max:30', Rule::unique('hr_departments', 'code')->ignore($d?->id)],
        ]);
    }

    private function positionData(Request $request): array
    {
        return $request->validate([
            'name'          => 'required|string|max:191',
            'department_id' => 'nullable|exists:hr_departments,id',
            'level'         => 'required|integer|min:1|max:10',
        ]);
    }
}
