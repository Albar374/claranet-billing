<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HrAttendanceCorrection;
use App\Models\HrEmployee;
use App\Models\HrReimbursement;
use App\Models\StaffNotification;
use App\Services\AbsensiService;
use App\Services\HrAccess;
use App\Services\HrCorrectionService;
use App\Services\HrReimbursementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * API aplikasi MySkynet untuk HRIS tahap 1: koreksi absensi & reimbursement milik
 * sendiri, kotak persetujuan (koordinator / HR / finance), dan notifikasi in-app.
 * Transfer reimbursement (butuh akun kas & bukti) dilakukan Finance di web billing.
 */
class StaffHrisApiController extends Controller
{
    public function __construct(
        private HrCorrectionService $corrections,
        private HrReimbursementService $reimbursements,
    ) {
    }

    private function employee(Request $request): HrEmployee
    {
        $user = $request->user();
        abort_unless(AbsensiService::isEligible($user), 403, 'Akun Anda belum terdaftar sebagai karyawan (role wajib absen).');
        $employee = AbsensiService::profileFor($user);
        abort_unless($employee->is_active, 403, 'Profil karyawan Anda dinonaktifkan oleh admin.');
        return $employee;
    }

    public static function correction(HrAttendanceCorrection $c): array
    {
        return [
            'id'             => $c->id,
            'number'         => $c->request_number,
            'date'           => $c->date->toDateString(),
            'check_in_time'  => $c->check_in_time ? substr($c->check_in_time, 0, 5) : null,
            'check_out_time' => $c->check_out_time ? substr($c->check_out_time, 0, 5) : null,
            'reason'         => $c->reason,
            'status'         => $c->status,
            'status_label'   => $c->status_label,
            'reviewer_name'  => $c->reviewer_name,
            'review_note'    => $c->review_note,
            'reviewed_at'    => $c->reviewed_at?->toIso8601String(),
            'created_at'     => $c->created_at->toIso8601String(),
            'has_attachment' => (bool) $c->attachment_path,
            'employee'       => $c->relationLoaded('employee') && $c->employee ? ['id' => $c->employee->id, 'name' => $c->employee->full_name, 'code' => $c->employee->employee_code] : null,
        ];
    }

    public static function reimbursement(HrReimbursement $r, ?array $can = null): array
    {
        return [
            'id'               => $r->id,
            'number'           => $r->request_number,
            'category'         => $r->category,
            'transaction_date' => $r->transaction_date->toDateString(),
            'amount'           => (float) $r->amount,
            'approved_amount'  => $r->approved_amount !== null ? (float) $r->approved_amount : null,
            'description'      => $r->description,
            'bank_name'        => $r->bank_name,
            'account_number'   => $r->account_number,
            'account_holder'   => $r->account_holder,
            'status'           => $r->status,
            'status_label'     => $r->status_label,
            'decision_note'    => $r->decision_note,
            'coordinator_name' => $r->coordinator?->name,
            'finance_name'     => $r->finance?->name,
            'transferred_at'   => $r->transferred_at?->toIso8601String(),
            'created_at'       => $r->created_at->toIso8601String(),
            'has_attachment'   => (bool) $r->attachment_path,
            'has_transfer_proof' => (bool) $r->transfer_proof_path,
            'employee'         => $r->relationLoaded('employee') && $r->employee ? ['id' => $r->employee->id, 'name' => $r->employee->full_name, 'code' => $r->employee->employee_code] : null,
            'can'              => $can,
        ];
    }

    // ── Koreksi absensi saya ─────────────────────────────────────────────────
    public function corrections(Request $request)
    {
        $employee = $this->employee($request);
        $items = HrAttendanceCorrection::where('employee_id', $employee->id)->latest()->limit(100)->get();
        return response()->json(['data' => $items->map(fn ($c) => self::correction($c))->values()]);
    }

    public function correctionsStore(Request $request)
    {
        $employee = $this->employee($request);
        $data = $request->validate([
            'date'           => 'required|date|before_or_equal:today',
            'check_in_time'  => 'nullable|date_format:H:i',
            'check_out_time' => 'nullable|date_format:H:i',
            'reason'         => 'required|string|max:2000',
            'attachment'     => 'nullable|file|max:5120|mimes:jpg,jpeg,png,webp,pdf',
        ], ['date.before_or_equal' => 'Tanggal koreksi tidak boleh di masa depan.']);

        $path = $request->hasFile('attachment') ? $request->file('attachment')->store('hr/corrections', 'local') : null;
        try {
            $c = $this->corrections->submit($employee, $data, $path);
        } catch (ValidationException $e) {
            if ($path) Storage::disk('local')->delete($path);
            throw $e;
        }
        return response()->json(['message' => 'Koreksi diajukan, menunggu persetujuan HR.', 'data' => self::correction($c)], 201);
    }

    public function correctionsFile(Request $request, HrAttendanceCorrection $correction)
    {
        $user = $request->user();
        $own = (int) $correction->employee?->user_id === (int) $user->id;
        abort_unless($own || HrCorrectionService::canReview($user), 403);
        abort_unless($correction->attachment_path && Storage::disk('local')->exists($correction->attachment_path), 404);
        return Storage::disk('local')->response($correction->attachment_path);
    }

    // ── Reimbursement saya ───────────────────────────────────────────────────
    public function reimbursements(Request $request)
    {
        $employee = $this->employee($request);
        $items = HrReimbursement::with(['coordinator', 'finance'])->where('employee_id', $employee->id)->latest()->limit(100)->get();
        return response()->json([
            'data'       => $items->map(fn ($r) => self::reimbursement($r))->values(),
            'categories' => HrReimbursement::CATEGORIES,
            'last_bank'  => $employee->bank_account_number ? [
                'bank_name' => $employee->bank_name, 'account_number' => $employee->bank_account_number, 'account_holder' => $employee->bank_account_holder,
            ] : null,
            'skips_coordinator' => HrAccess::skipsCoordinator($employee),
        ]);
    }

    public function reimbursementsStore(Request $request)
    {
        $employee = $this->employee($request);
        $data = $request->validate([
            'category'         => 'required|string|max:100',
            'transaction_date' => 'required|date|before_or_equal:today',
            'amount'           => 'required|numeric|min:1|max:1000000000',
            'description'      => 'nullable|string|max:2000',
            'bank_name'        => 'required|string|max:100',
            'account_number'   => 'required|string|max:50',
            'account_holder'   => 'required|string|max:100',
            'attachment'       => 'required|file|max:5120|mimes:jpg,jpeg,png,webp,pdf',
        ], ['attachment.required' => 'Lampirkan foto nota / bukti belanja.']);

        $path = $request->file('attachment')->store('hr/reimbursements', 'local');
        $r = $this->reimbursements->submit($employee, $data, $path);
        return response()->json(['message' => 'Reimbursement diajukan.', 'data' => self::reimbursement($r)], 201);
    }

    public function reimbursementsFile(Request $request, HrReimbursement $reimbursement, string $kind)
    {
        $visible = HrAccess::visibleEmployeeIds($request->user());
        abort_unless($visible === null || in_array($reimbursement->employee_id, $visible, true), 403);
        [$disk, $path] = $kind === 'bukti-transfer' ? ['public', $reimbursement->transfer_proof_path] : ['local', $reimbursement->attachment_path];
        abort_unless($path && Storage::disk($disk)->exists($path), 404);
        return Storage::disk($disk)->response($path);
    }

    // ── Kotak persetujuan ────────────────────────────────────────────────────
    public function approvals(Request $request)
    {
        $user = $request->user();
        $corrections = HrCorrectionService::canReview($user)
            ? HrAttendanceCorrection::with('employee')->where('status', 'PENDING')->oldest()->limit(100)->get()->map(fn ($c) => self::correction($c))->values()
            : collect();

        $visible = HrAccess::visibleEmployeeIds($user);
        $reimbursements = HrReimbursement::with(['employee.user.roles', 'coordinator', 'finance'])
            ->whereIn('status', ['PENDING_COORDINATOR', 'PENDING_FINANCE'])
            ->when($visible !== null && !HrAccess::isHr($user), fn ($q) => $q->whereIn('employee_id', $visible))
            ->oldest()->limit(200)->get()
            ->map(fn ($r) => [$r, HrReimbursementService::actions($r, $user)])
            ->filter(fn ($p) => $p[1]['approve'] || $p[1]['reject'])
            ->map(fn ($p) => self::reimbursement($p[0], $p[1]))->values();

        return response()->json(['corrections' => $corrections, 'reimbursements' => $reimbursements]);
    }

    public function approveCorrection(Request $request, HrAttendanceCorrection $correction)
    {
        abort_unless(HrCorrectionService::canReview($request->user()), 403, 'Anda tidak berwenang menyetujui koreksi.');
        $data = $request->validate(['action' => 'required|in:APPROVE,REJECT', 'note' => 'nullable|string|max:1000']);
        $c = $this->corrections->review($correction, $request->user(), $data['action'] === 'APPROVE', $data['note'] ?? null);
        return response()->json(['message' => $data['action'] === 'APPROVE' ? 'Koreksi disetujui.' : 'Koreksi ditolak.', 'data' => self::correction($c->load('employee'))]);
    }

    public function approveReimbursement(Request $request, HrReimbursement $reimbursement)
    {
        $data = $request->validate(['action' => 'required|in:APPROVE,REJECT', 'note' => 'nullable|required_if:action,REJECT|string|max:1000'],
            ['note.required_if' => 'Tulis alasan penolakan.']);
        $r = $data['action'] === 'APPROVE'
            ? $this->reimbursements->approve($reimbursement, $request->user(), $data['note'] ?? null)
            : $this->reimbursements->reject($reimbursement, $request->user(), $data['note']);
        return response()->json(['message' => $data['action'] === 'APPROVE' ? 'Pengajuan disetujui.' : 'Pengajuan ditolak.', 'data' => self::reimbursement($r)]);
    }

    // ── Notifikasi ───────────────────────────────────────────────────────────
    public function notifications(Request $request)
    {
        $uid = $request->user()->id;
        $items = StaffNotification::where('user_id', $uid)->latest()->limit(100)->get(['id', 'type', 'title', 'body', 'url', 'read_at', 'created_at']);
        return response()->json([
            'unread' => StaffNotification::unreadCount($uid),
            'data'   => $items->map(fn ($n) => [
                // url: dipakai aplikasi untuk membuka layar terkait (mis. detail kasbon dari hr_loan.*).
                'id' => $n->id, 'type' => $n->type, 'title' => $n->title, 'body' => $n->body, 'url' => $n->url,
                'read' => $n->read_at !== null, 'created_at' => $n->created_at->toIso8601String(),
            ])->values(),
        ]);
    }

    public function notificationsRead(Request $request, int $id)
    {
        StaffNotification::where('id', $id)->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);
        return response()->json(['unread' => StaffNotification::unreadCount($request->user()->id)]);
    }

    public function notificationsReadAll(Request $request)
    {
        StaffNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);
        return response()->json(['unread' => 0]);
    }
}
