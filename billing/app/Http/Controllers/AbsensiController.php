<?php

namespace App\Http\Controllers;

use App\Exports\FinanceReportExport;
use App\Models\HrAttendanceRecord;
use App\Models\HrAuditLog;
use App\Models\HrEmployee;
use App\Models\HrLeaveRequest;
use App\Models\HrNotificationLog;
use App\Models\HrOfficeLocation;
use App\Models\HrShift;
use App\Models\Setting;
use App\Services\AbsensiService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Panel admin modul Absensi (Pandawa HR): dashboard + live feed, riwayat &
 * export, monitoring lokasi, persetujuan izin, log notifikasi, audit log,
 * pengaturan serta backup/restore data absensi.
 */
class AbsensiController extends Controller
{
    /** Tabel modul absensi, urut aman untuk restore (induk dulu). */
    private const BACKUP_TABLES = [
        'hr_office_locations', 'hr_shifts', 'hr_employees', 'hr_face_profiles',
        'hr_attendance_records', 'hr_leave_requests', 'hr_notification_logs', 'hr_audit_logs',
    ];

    public function __construct(private AbsensiService $absensi)
    {
    }

    // ── Dashboard ────────────────────────────────────────────────────────────
    public function index()
    {
        AbsensiService::syncProfiles();
        $summary = AbsensiService::todaySummary();

        // Tren 7 hari: hadir vs terlambat.
        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = now()->subDays($i);
            $ins = HrAttendanceRecord::where('attendance_type', 'CHECK_IN')
                ->whereBetween('captured_at', [$d->copy()->startOfDay(), $d->copy()->endOfDay()]);
            $trend[] = [
                'date'    => $d->toDateString(),
                'label'   => $d->translatedFormat('D d/m'),
                'present' => (clone $ins)->count(),
                'late'    => (clone $ins)->where('status', 'LATE')->count(),
            ];
        }

        $pendingLeaves = HrLeaveRequest::with('employee')->where('status', 'PENDING')->orderByDesc('requested_at')->limit(5)->get();
        $pendingCount  = HrLeaveRequest::where('status', 'PENDING')->count();

        // Karyawan aktif yang belum check-in hari ini (bukan yang sedang izin).
        $onLeaveIds = HrLeaveRequest::where('status', 'APPROVED')
            ->whereDate('date_start', '<=', today())->whereDate('date_end', '>=', today())->pluck('employee_id');
        $checkedIds = HrAttendanceRecord::where('attendance_type', 'CHECK_IN')
            ->whereBetween('captured_at', [now()->startOfDay(), now()->endOfDay()])->pluck('employee_id');
        $notYet = HrEmployee::attending()->with('shift')
            ->whereNotIn('id', $checkedIds)->whereNotIn('id', $onLeaveIds)
            ->orderBy('full_name')->limit(12)->get();

        $byLocation = HrOfficeLocation::active()->withCount(['attendances as today_count' => fn ($q) =>
            $q->where('attendance_type', 'CHECK_IN')->whereBetween('captured_at', [now()->startOfDay(), now()->endOfDay()])])
            ->orderByDesc('today_count')->get();

        $live = $this->liveFeed();

        return view('absensi.dashboard', compact('summary', 'trend', 'pendingLeaves', 'pendingCount', 'notYet', 'byLocation', 'live'));
    }

    private function liveFeed(): array
    {
        return HrAttendanceRecord::with(['employee', 'officeLocation'])
            ->whereBetween('captured_at', [now()->startOfDay(), now()->endOfDay()])
            ->orderByDesc('captured_at')->limit(20)->get()
            ->map(fn ($r) => [
                'id'       => $r->id,
                'name'     => $r->employee?->full_name ?? '-',
                'code'     => $r->employee?->employee_code,
                'type'     => $r->type_label,
                'is_in'    => $r->attendance_type === 'CHECK_IN',
                'status'   => $r->status_label,
                'badge'    => $r->status_badge,
                'time'     => $r->captured_at->format('H:i'),
                'office'   => $r->officeLocation?->name ?? $r->branch_code,
                'distance' => round($r->distance_meters),
            ])->all();
    }

    /** Polling live feed (pengganti Socket.IO): dipanggil dashboard tiap 15 detik. */
    public function live()
    {
        return response()->json(['summary' => AbsensiService::todaySummary(), 'items' => $this->liveFeed()]);
    }

    // ── Riwayat absensi ──────────────────────────────────────────────────────
    private function recordsQuery(Request $request)
    {
        return HrAttendanceRecord::with(['employee', 'officeLocation', 'shift'])
            ->when($request->filled('from'), fn ($q) => $q->where('captured_at', '>=', Carbon::parse($request->from)->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('captured_at', '<=', Carbon::parse($request->to)->endOfDay()))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('type'), fn ($q) => $q->where('attendance_type', $request->type))
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->employee_id))
            ->when($request->filled('office_location_id'), fn ($q) => $q->where('office_location_id', $request->office_location_id))
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = $request->search;
                $q->whereHas('employee', fn ($w) => $w->where('full_name', 'like', "%{$s}%")->orWhere('employee_code', 'like', "%{$s}%"));
            })
            ->orderByDesc('captured_at');
    }

    public function records(Request $request)
    {
        if (!$request->filled('from') && !$request->filled('to')) {
            $request->merge(['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]);
        }

        if ($request->filled('export')) {
            return $this->exportRecords($request);
        }

        $records   = $this->recordsQuery($request)->paginate(25)->withQueryString();
        $employees = HrEmployee::orderBy('full_name')->get(['id', 'full_name', 'employee_code']);
        $locations = HrOfficeLocation::orderBy('name')->get(['id', 'name']);

        return view('absensi.records', compact('records', 'employees', 'locations'));
    }

    private function exportRecords(Request $request)
    {
        $rows = $this->recordsQuery($request)->limit(20000)->get()->map(fn ($r) => [
            $r->captured_at->format('d/m/Y'),
            $r->captured_at->format('H:i:s'),
            $r->employee?->employee_code,
            $r->employee?->full_name,
            $r->type_label,
            $r->status_label,
            $r->shift?->name,
            $r->officeLocation?->name ?? $r->branch_code,
            round($r->distance_meters) . ' m',
            round($r->face_confidence * 100) . '%',
            $r->note,
        ])->all();

        $headings = ['Tanggal', 'Jam', 'Kode', 'Nama', 'Tipe', 'Status', 'Shift', 'Lokasi', 'Jarak', 'Kecocokan Wajah', 'Catatan'];
        $period   = Carbon::parse($request->from)->format('d/m/Y') . ' – ' . Carbon::parse($request->to)->format('d/m/Y');
        $filename = 'absensi-' . Carbon::parse($request->from)->format('Ymd') . '-' . Carbon::parse($request->to)->format('Ymd');

        $this->absensi->audit('EXPORT_ATTENDANCE', 'ATTENDANCE', null, ['format' => $request->export, 'rows' => count($rows)]);

        if ($request->export === 'excel') {
            return Excel::download(new FinanceReportExport('Absensi', $headings, $rows), $filename . '.xlsx');
        }

        $tables = [[
            'headings' => $headings,
            'align'    => [],
            'rows'     => array_map(fn ($r) => ['cells' => $r], $rows),
        ]];

        return Pdf::loadView('finance.reports.pdf', [
            'title'    => 'Laporan Absensi Karyawan',
            'subtitle' => 'Periode ' . $period . ' · ' . setting('company_name', config('app.name')),
            'tables'   => $tables,
        ])->setPaper('a4', 'landscape')->download($filename . '.pdf');
    }

    /** Rekap per karyawan (hadir, terlambat, pulang cepat, izin) untuk periode. */
    public function recap(Request $request)
    {
        $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : now()->startOfMonth();
        $to   = $request->filled('to') ? Carbon::parse($request->to)->endOfDay() : now()->endOfDay();

        $agg = HrAttendanceRecord::whereBetween('captured_at', [$from, $to])
            ->selectRaw("employee_id,
                SUM(attendance_type = 'CHECK_IN') as present,
                SUM(attendance_type = 'CHECK_IN' AND status = 'LATE') as late,
                SUM(attendance_type = 'CHECK_OUT' AND status = 'EARLY_LEAVE') as early,
                SUM(attendance_type = 'CHECK_OUT') as checkout")
            ->groupBy('employee_id')->get()->keyBy('employee_id');

        $leaves = HrLeaveRequest::where('status', 'APPROVED')
            ->whereDate('date_start', '<=', $to)->whereDate('date_end', '>=', $from)
            ->selectRaw('employee_id, SUM(total_days) as days')->groupBy('employee_id')->pluck('days', 'employee_id');

        $rows = HrEmployee::with('shift')->orderBy('full_name')->get()->map(fn ($e) => [
            'employee' => $e,
            'present'  => (int) ($agg[$e->id]->present ?? 0),
            'late'     => (int) ($agg[$e->id]->late ?? 0),
            'early'    => (int) ($agg[$e->id]->early ?? 0),
            'checkout' => (int) ($agg[$e->id]->checkout ?? 0),
            'leave'    => (int) ($leaves[$e->id] ?? 0),
        ]);

        if ($request->filled('export')) {
            $headings = ['Kode', 'Nama', 'Jabatan', 'Shift', 'Hadir', 'Terlambat', 'Pulang Cepat', 'Check-out', 'Izin (hari)'];
            $data = $rows->map(fn ($r) => [
                $r['employee']->employee_code, $r['employee']->full_name, $r['employee']->title, $r['employee']->shift?->name,
                $r['present'], $r['late'], $r['early'], $r['checkout'], $r['leave'],
            ])->all();
            $filename = 'rekap-absensi-' . $from->format('Ymd') . '-' . $to->format('Ymd');

            if ($request->export === 'excel') {
                return Excel::download(new FinanceReportExport('Rekap Absensi', $headings, $data), $filename . '.xlsx');
            }
            return Pdf::loadView('finance.reports.pdf', [
                'title'    => 'Rekap Absensi Karyawan',
                'subtitle' => 'Periode ' . $from->format('d/m/Y') . ' – ' . $to->format('d/m/Y'),
                'tables'   => [['headings' => $headings, 'align' => [4 => 'r', 5 => 'r', 6 => 'r', 7 => 'r', 8 => 'r'], 'rows' => array_map(fn ($r) => ['cells' => $r], $data)]],
            ])->setPaper('a4', 'landscape')->download($filename . '.pdf');
        }

        return view('absensi.recap', compact('rows', 'from', 'to'));
    }

    // ── Monitoring lokasi ────────────────────────────────────────────────────
    public function monitoring(Request $request)
    {
        $date = $request->filled('date') ? Carbon::parse($request->date) : today();

        $locations = HrOfficeLocation::active()->get(['id', 'name', 'latitude', 'longitude', 'radius_meters', 'branch_code']);
        $points = HrAttendanceRecord::with(['employee:id,full_name,employee_code', 'officeLocation:id,name'])
            ->whereBetween('captured_at', [$date->copy()->startOfDay(), $date->copy()->endOfDay()])
            ->orderByDesc('captured_at')->get()
            ->map(fn ($r) => [
                'lat'      => $r->latitude,
                'lng'      => $r->longitude,
                'name'     => $r->employee?->full_name ?? '-',
                'code'     => $r->employee?->employee_code,
                'type'     => $r->type_label,
                'is_in'    => $r->attendance_type === 'CHECK_IN',
                'status'   => $r->status_label,
                'time'     => $r->captured_at->format('H:i'),
                'office'   => $r->officeLocation?->name,
                'distance' => round($r->distance_meters),
                'accuracy' => round($r->accuracy),
            ]);

        $online = HrEmployee::with('officeLocation')->where('last_active_at', '>=', now()->subMinutes(10))->orderByDesc('last_active_at')->get();

        return view('absensi.monitoring', compact('date', 'locations', 'points', 'online'));
    }

    // ── Izin / Cuti ──────────────────────────────────────────────────────────
    public function leaves(Request $request)
    {
        $leaves = HrLeaveRequest::with('employee')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('leave_type'), fn ($q) => $q->where('leave_type', $request->leave_type))
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->employee_id))
            // ?date=Y-m-d → izin yang berlaku pada tanggal tsb (dipakai widget "Izin / Cuti" dashboard).
            ->when($request->filled('date'), fn ($q) => $q->whereDate('date_start', '<=', Carbon::parse($request->date))->whereDate('date_end', '>=', Carbon::parse($request->date)))
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = $request->search;
                $q->where(fn ($w) => $w->where('reason', 'like', "%{$s}%")
                    ->orWhereHas('employee', fn ($e) => $e->where('full_name', 'like', "%{$s}%")->orWhere('employee_code', 'like', "%{$s}%")));
            })
            ->orderByRaw("status = 'PENDING' DESC")->orderByDesc('requested_at')
            ->paginate(20)->withQueryString();

        $stats = [
            'total'    => HrLeaveRequest::count(),
            'pending'  => HrLeaveRequest::where('status', 'PENDING')->count(),
            'approved' => HrLeaveRequest::where('status', 'APPROVED')->count(),
            'rejected' => HrLeaveRequest::where('status', 'REJECTED')->count(),
        ];
        $employees = HrEmployee::orderBy('full_name')->get(['id', 'full_name', 'employee_code']);

        return view('absensi.leaves', compact('leaves', 'stats', 'employees'));
    }

    public function leavesReviewUpdate(Request $request, HrLeaveRequest $leave)
    {
        $data = $request->validate([
            'action'           => ['required', Rule::in(['APPROVE', 'REJECT'])],
            'notes'            => 'nullable|string|max:1000',
            'rejection_reason' => 'nullable|string|max:1000',
        ]);
        try {
            $reviewed = $this->absensi->reviewLeave($leave->load('employee'), $data['action'], $data['notes'] ?? null, $data['rejection_reason'] ?? null, $request->user()->name);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Periode gaji terkunci.
            return back()->with('error', collect($e->errors())->flatten()->first());
        }
        if (!$reviewed) {
            return back()->with('error', 'Pengajuan ini sudah diproses sebelumnya.');
        }
        $this->absensi->audit($data['action'] === 'APPROVE' ? 'APPROVE_LEAVE' : 'REJECT_LEAVE', 'LEAVE_REQUEST', $leave->id, $data);

        return back()->with('success', 'Pengajuan ' . ($data['action'] === 'APPROVE' ? 'disetujui' : 'ditolak') . '.');
    }

    public function leavesBulkUpdate(Request $request)
    {
        $data = $request->validate([
            'ids'    => 'required|array|min:1',
            'ids.*'  => 'integer',
            'action' => ['required', Rule::in(['APPROVE', 'REJECT'])],
            'notes'  => 'nullable|string|max:1000',
        ]);

        $leaves = HrLeaveRequest::with('employee')->whereIn('id', $data['ids'])->where('status', 'PENDING')->get();
        $locked = [];
        foreach ($leaves as $leave) {
            try {
                $this->absensi->reviewLeave($leave, $data['action'], $data['notes'] ?? null, null, $request->user()->name);
            } catch (\Illuminate\Validation\ValidationException $e) {
                // Periode gaji terkunci → lewati pengajuan ini, lanjutkan yang lain.
                $locked[$leave->id] = collect($e->errors())->flatten()->first();
            }
        }
        $done = $leaves->reject(fn ($l) => isset($locked[$l->id]));
        $this->absensi->audit('BULK_' . ($data['action'] === 'APPROVE' ? 'APPROVED' : 'REJECTED') . '_LEAVE', 'LEAVE_REQUEST', null,
            ['ids' => $done->pluck('id'), 'count' => $done->count()]);

        $msg = $done->count() . ' pengajuan berhasil ' . ($data['action'] === 'APPROVE' ? 'disetujui' : 'ditolak') . '.';
        if ($locked) {
            return back()->with('success', $msg)->with('error', count($locked) . ' pengajuan dilewati: ' . collect($locked)->unique()->implode(' '));
        }
        return back()->with('success', $msg);
    }

    public function leavesFile(HrLeaveRequest $leave)
    {
        abort_unless($leave->attachment_path && Storage::disk('local')->exists($leave->attachment_path), 404);
        return Storage::disk('local')->response($leave->attachment_path);
    }

    // ── Notifikasi ───────────────────────────────────────────────────────────
    public function notifications(Request $request)
    {
        $logs = HrNotificationLog::with('employee')
            ->when($request->filled('channel'), fn ($q) => $q->where('channel', $request->channel))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByDesc('sent_at')->paginate(25)->withQueryString();
        $types = HrNotificationLog::distinct()->orderBy('type')->pluck('type');

        return view('absensi.notifications', compact('logs', 'types'));
    }

    public function notificationsTestStore(Request $request)
    {
        $data = $request->validate([
            'channel'   => ['required', Rule::in(['WHATSAPP', 'EMAIL'])],
            'recipient' => 'required|string|max:191',
        ]);

        $msg = "🔔 Tes notifikasi modul Absensi dari " . setting('company_name', config('app.name')) . ' — ' . now()->format('d/m/Y H:i');
        $ok = $data['channel'] === 'WHATSAPP'
            ? $this->absensi->sendWa($data['recipient'], $msg, 'TEST')
            : $this->absensi->sendEmail($data['recipient'], 'Tes notifikasi Absensi', $msg, 'TEST');

        return back()->with($ok ? 'success' : 'error', $ok ? 'Notifikasi tes terkirim.' : 'Notifikasi tes gagal dikirim. Periksa gateway WhatsApp / konfigurasi email.');
    }

    // ── Audit log ────────────────────────────────────────────────────────────
    public function audit(Request $request)
    {
        $logs = HrAuditLog::query()
            ->when($request->filled('entity'), fn ($q) => $q->where('entity', $request->entity))
            ->when($request->filled('actor_type'), fn ($q) => $q->where('actor_type', $request->actor_type))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('action', 'like', "%{$request->search}%")->orWhere('actor_name', 'like', "%{$request->search}%")))
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', Carbon::parse($request->from)->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', Carbon::parse($request->to)->endOfDay()))
            ->orderByDesc('id')->paginate(30)->withQueryString();
        $entities = HrAuditLog::distinct()->orderBy('entity')->pluck('entity');

        return view('absensi.audit', compact('logs', 'entities'));
    }

    // ── Pengaturan + backup/restore ──────────────────────────────────────────
    public function settings()
    {
        $values = collect(AbsensiService::SETTINGS)->mapWithKeys(fn ($v, $k) => [$k => AbsensiService::setting($k)]);
        $counts = collect(self::BACKUP_TABLES)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()]);

        $availableRoles = AbsensiService::availableRoles();
        $selectedRoles  = AbsensiService::attendanceRoles();

        return view('absensi.settings', compact('values', 'counts', 'availableRoles', 'selectedRoles'));
    }

    public function settingsUpdate(Request $request)
    {
        $data = $request->validate([
            'absensi_face_threshold'   => 'required|numeric|min:0.3|max:0.9',
            'absensi_liveness_min'     => 'required|numeric|min:0|max:1',
            'absensi_gps_max_age'      => 'required|integer|min:10|max:3600',
            'absensi_gps_max_accuracy' => 'required|integer|min:0|max:5000',
            'absensi_enroll_samples'   => 'required|integer|min:1|max:10',
            'absensi_admin_phone'      => 'nullable|string|max:30',
            'absensi_roles'            => 'nullable|array',
            'absensi_roles.*'          => ['string', Rule::in(AbsensiService::availableRoles()->all())],
        ]);
        $roles = array_values($data['absensi_roles'] ?? []);
        unset($data['absensi_roles']);
        foreach (['absensi_self_enroll', 'absensi_notify_wa', 'absensi_notify_email', 'absensi_reminder_enabled'] as $toggle) {
            $data[$toggle] = $request->boolean($toggle) ? '1' : '0';
        }

        foreach ($data as $key => $value) {
            Setting::set($key, (string) ($value ?? ''), AbsensiService::SETTINGS[$key][1] ?? $key, 'text', 'absensi');
        }
        Setting::set('absensi_roles', json_encode($roles), 'Role wajib absen', 'text', 'absensi');
        AbsensiService::syncProfiles();
        $this->absensi->audit('UPDATE_SETTINGS', 'SETTINGS', null, $data + ['absensi_roles' => $roles]);

        return back()->with('success', 'Pengaturan absensi disimpan.');
    }

    /** Unduh backup JSON seluruh data modul absensi. */
    public function backupEdit()
    {
        $payload = [
            'app'        => 'skynet-billing-absensi',
            'version'    => 1,
            'created_at' => now()->toIso8601String(),
            'tables'     => collect(self::BACKUP_TABLES)->mapWithKeys(fn ($t) => [$t => DB::table($t)->get()])->all(),
        ];
        $this->absensi->audit('BACKUP', 'SYSTEM', null, ['tables' => count(self::BACKUP_TABLES)]);

        return response()->streamDownload(function () use ($payload) {
            echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        }, 'backup-absensi-' . now()->format('Ymd-His') . '.json', ['Content-Type' => 'application/json']);
    }

    /** Restore dari backup JSON — MENGGANTI seluruh data absensi. */
    public function restoreStore(Request $request)
    {
        $request->validate([
            'file'    => 'required|file|max:51200',
            'confirm' => 'required|in:RESTORE',
        ], ['confirm.in' => 'Ketik RESTORE untuk konfirmasi.']);

        $json = json_decode((string) file_get_contents($request->file('file')->getRealPath()), true);
        if (!is_array($json) || ($json['app'] ?? '') !== 'skynet-billing-absensi' || !is_array($json['tables'] ?? null)) {
            return back()->with('error', 'File bukan backup absensi yang valid.');
        }

        DB::transaction(function () use ($json) {
            Schema::disableForeignKeyConstraints();
            foreach (array_reverse(self::BACKUP_TABLES) as $table) {
                DB::table($table)->delete();
            }
            foreach (self::BACKUP_TABLES as $table) {
                $columns = Schema::getColumnListing($table);
                $rows = collect($json['tables'][$table] ?? [])
                    ->map(fn ($r) => array_intersect_key((array) $r, array_flip($columns)))
                    ->map(fn ($r) => array_map(fn ($v) => is_array($v) ? json_encode($v) : $v, $r));
                foreach ($rows->chunk(500) as $chunk) {
                    DB::table($table)->insert($chunk->values()->all());
                }
            }
            Schema::enableForeignKeyConstraints();
        });
        $this->absensi->audit('RESTORE', 'SYSTEM', null, ['source_created_at' => $json['created_at'] ?? null]);

        return back()->with('success', 'Data absensi berhasil dipulihkan dari backup.');
    }
}
