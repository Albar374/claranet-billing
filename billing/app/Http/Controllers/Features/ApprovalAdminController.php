<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Support\Features\Approval\Approval;
use App\Support\Features\Approval\ApprovalException;
use App\Support\Features\Approval\ApprovalRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Halaman admin "Persetujuan Berjenjang" (/persetujuan). Permission approvals.index (kotak masuk, riwayat, detail)
 * + approvals.index.edit (setujui / tolak, pengaturan). Konteks perusahaan = koneksi default.
 * "Permintaan Saya" (pembuat) ada di ApprovalMineController (/persetujuan-saya, tanpa izin menu).
 */
class ApprovalAdminController extends Controller
{
    private function canEdit(): bool
    {
        return Approval::canApprove(auth()->user());
    }

    /** Filter daftar dari query string (status, action, requester, q, from, to). */
    public static function filtered(Request $request, string $defaultStatus = 'pending'): Builder
    {
        $q = ApprovalRequest::query();
        $status = (string) $request->query('status', $defaultStatus);
        if ($status === 'history') {
            $q->where('status', '!=', 'pending');
        } elseif ($status !== 'all' && array_key_exists($status, ApprovalRequest::STATUSES)) {
            $q->where('status', $status);
        }
        if (($a = (string) $request->query('action', '')) !== '') $q->where('action_key', $a);
        if ($request->filled('requester')) $q->where('requested_by', (int) $request->query('requester'));
        if (($s = trim((string) $request->query('q', ''))) !== '') {
            $q->where(fn ($w) => $w->where('summary', 'like', "%{$s}%")->orWhere('subject_label', 'like', "%{$s}%")
                ->orWhere('requested_name', 'like', "%{$s}%")->orWhere('reason', 'like', "%{$s}%"));
        }
        foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
            $v = (string) $request->query($k, '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                $q->where('created_at', $op, $k === 'from' ? $v . ' 00:00:00' : $v . ' 23:59:59');
            }
        }
        return $q;
    }

    public static function filterValues(Request $request, string $defaultStatus = 'pending'): array
    {
        return [
            'status'    => (string) $request->query('status', $defaultStatus),
            'action'    => (string) $request->query('action', ''),
            'requester' => (string) $request->query('requester', ''),
            'q'         => (string) $request->query('q', ''),
            'from'      => (string) $request->query('from', ''),
            'to'        => (string) $request->query('to', ''),
        ];
    }

    /** Label aksi untuk filter: registry + action_key yang pernah tercatat. */
    public static function actionOptions(): array
    {
        $out = [];
        foreach (Approval::registry() as $k => $def) $out[$k] = (string) ($def['label'] ?? $k);
        try {
            foreach (ApprovalRequest::query()->select('action_key')->distinct()->limit(100)->pluck('action_key') as $k) {
                $out[$k] ??= (string) $k;
            }
        } catch (\Throwable) {}
        return $out;
    }

    public function index(Request $request)
    {
        $ready = Approval::ready();
        $tab = $request->query('tab') === 'settings' && $this->canEdit() ? 'settings' : 'list';
        $requests = null;
        $summary = ['status' => [], 'pending_amount' => 0, 'today' => 0];
        $requesters = [];
        if ($ready) {
            $requests = self::filtered($request)
                ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")
                ->latest('id')->paginate(25)->withQueryString();
            $summary = Approval::summary();
            $requesters = ApprovalRequest::query()->whereNotNull('requested_by')->select('requested_by', 'requested_name')
                ->distinct()->orderBy('requested_name')->limit(200)->get()
                ->mapWithKeys(fn ($r) => [(int) $r->requested_by => (string) $r->requested_name])->all();
        }

        return view('features.approval.index', [
            'mode'       => 'inbox',
            'tab'        => $tab,
            'ready'      => $ready,
            'enabled'    => Approval::enabled(),
            'requests'   => $requests,
            'summary'    => $summary,
            'requesters' => $requesters,
            'actions'    => self::actionOptions(),
            'filters'    => self::filterValues($request),
            'settings'   => Approval::settings(),
            'canEdit'    => $this->canEdit(),
            'canViewInbox' => true,
            'myPending'  => $ready ? ApprovalRequest::query()->where('requested_by', auth()->id())->where('status', 'pending')->count() : 0,
        ]);
    }

    /** Batas baris ekspor Excel. */
    private const EXPORT_LIMIT = 50000;

    /**
     * Ekspor Excel riwayat permintaan persetujuan sesuai filter halaman (status, aksi, pembuat, cari, tanggal).
     * Tanpa parameter status = sama dengan halaman (menunggu). Maks. 50.000 baris, dibaca per potongan.
     */
    public function export(Request $request)
    {
        abort_unless(Approval::ready(), 404);
        @set_time_limit(300);
        $headings =['ID', 'Diajukan', 'Aksi', 'Ringkasan', 'Subjek', 'Nominal', 'Alasan', 'Pembuat', 'Status',
            'Diputuskan oleh', 'Diputuskan', 'Catatan keputusan', 'Dijalankan', 'Hasil', 'Error'];
        $rows = [];
        self::filtered($request)
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")->orderByDesc('id')
            ->limit(self::EXPORT_LIMIT)
            ->select(['id', 'action_key', 'subject_type', 'subject_id', 'subject_label', 'summary', 'amount', 'reason', 'status',
                'requested_name', 'decided_name', 'decision_note', 'decided_at', 'executed_at', 'result_message', 'error', 'created_at'])
            ->cursor()
            ->each(function (ApprovalRequest $r) use (&$rows) {
                $rows[] = [
                    $r->id,
                    $r->created_at?->format('Y-m-d H:i'),
                    $r->actionLabel(),
                    $r->summary,
                    trim(($r->subjectShort() ? $r->subjectShort() . ' ' : '') . ($r->subject_label ?? ($r->subject_id ? '#' . $r->subject_id : ''))),
                    $r->amount !== null ? (float) $r->amount : null,
                    $r->reason,
                    $r->requested_name,
                    $r->statusLabel(),
                    $r->decided_name,
                    $r->decided_at?->format('Y-m-d H:i'),
                    $r->decision_note,
                    $r->executed_at?->format('Y-m-d H:i'),
                    $r->result_message,
                    $r->error,
                ];
            });

        return Excel::download(new RowsExport('Persetujuan', $headings, $rows), 'persetujuan-' . now()->format('Ymd-His') . '.xlsx');
    }

    public function show(int $approval)
    {
        abort_unless(Approval::ready(), 404);
        $r = ApprovalRequest::query()->findOrFail($approval);
        return view('features.approval.show', self::showData($r, 'inbox'));
    }

    /** Data halaman detail (dipakai juga ApprovalMineController). */
    public static function showData(ApprovalRequest $r, string $mode): array
    {
        $user = auth()->user();
        $related = collect();
        if ($r->subject_type && $r->subject_id) {
            $related = ApprovalRequest::query()->where('id', '!=', $r->id)
                ->where('subject_type', $r->subject_type)->where('subject_id', $r->subject_id)
                ->latest('id')->limit(10)->get();
        }
        $isMaker = $r->requested_by && (int) $r->requested_by === (int) $user?->id;
        return [
            'r'          => $r,
            'mode'       => $mode,
            'rows'       => Approval::describe($r),
            'related'    => $related,
            'isMaker'    => $isMaker,
            'canDecide'  => $r->isPending() && !$isMaker && Approval::canApprove($user),
            'canCancel'  => $r->isPending() && $isMaker,
            'canViewInbox' => self::canViewInbox(),
        ];
    }

    /** Boleh membuka /persetujuan (kotak masuk): penyetuju, atau pemegang izin lihat approvals.index. */
    public static function canViewInbox(): bool
    {
        $user = auth()->user();
        if (!$user instanceof \App\Models\User) return false;
        if (Approval::canApprove($user)) return true;
        try {
            return app(\App\Services\DeveloperRoleContextService::class)->canAccessPermission($user, Approval::MENU);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Respons keputusan: JSON (aplikasi staf / AJAX) atau kembali dengan flash. */
    public static function decisionResponse(Request $request, bool $ok, string $message, ?ApprovalRequest $r = null)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => $ok, 'message' => $message, 'status' => $r?->status], $ok ? 200 : 422);
        }
        return back()->with($ok ? 'success' : 'error', $message);
    }

    public function approve(Request $request, int $approval)
    {
        abort_unless($this->canEdit(), 403, 'Anda tidak berhak menyetujui.');
        $data = $request->validate(['decision_note' => 'nullable|string|max:1000']);
        $r = ApprovalRequest::query()->findOrFail($approval);
        try {
            $msg = Approval::approve($r, $request->user(), $data['decision_note'] ?? null);
        } catch (ApprovalException $e) {
            return self::decisionResponse($request, false, $e->getMessage(), $r);
        }
        $ok = $r->status === 'executed';
        return self::decisionResponse($request, $ok, $ok ? "Permintaan #{$r->id} disetujui. {$msg}" : $msg, $r);
    }

    public function reject(Request $request, int $approval)
    {
        abort_unless($this->canEdit(), 403, 'Anda tidak berhak menolak.');
        $data = $request->validate(['decision_note' => 'required|string|max:1000'], [
            'decision_note.required' => 'Alasan penolakan wajib diisi.',
        ]);
        $r = ApprovalRequest::query()->findOrFail($approval);
        try {
            Approval::reject($r, $request->user(), (string) $data['decision_note']);
        } catch (ApprovalException $e) {
            return self::decisionResponse($request, false, $e->getMessage(), $r);
        }
        return self::decisionResponse($request, true, "Permintaan #{$r->id} ditolak.", $r);
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $data = $request->validate([
            'approval_enabled'      => 'nullable|boolean',
            'approval_expire_hours' => 'required|integer|min:1|max:720',
            'approval_wa_numbers'   => 'nullable|string|max:500',
            'actions'               => 'nullable|array',
            'actions.*.on'          => 'nullable|boolean',
            'actions.*.threshold'   => 'nullable|numeric|min:0',
        ]);
        Approval::saveSettings($data);
        return redirect()->route('approvals.index', ['tab' => 'settings'])->with('success', 'Pengaturan Persetujuan Berjenjang disimpan.');
    }
}
