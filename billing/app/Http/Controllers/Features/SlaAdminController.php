<?php

namespace App\Http\Controllers\Features;

use App\Console\Commands\SlaBackfill;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Sla\Sla;
use App\Support\Features\Sla\SlaPolicy;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Admin: SLA Tiket & Eskalasi — papan live (sesuai target / berisiko / melewati SLA), kebijakan (CRUD), laporan
 * kepatuhan per teknisi / area / jenis per bulan, pengaturan (jam kerja, hari libur, eskalasi, WA).
 * Permission: sla.index (lihat); aksi tulis wajib sla.index.edit (menu.access untuk route *.store/update/destroy +
 * dicek ulang di sini). Data = koneksi default (perusahaan aktif).
 */
class SlaAdminController extends Controller
{
    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, Sla::PERMISSION_EDIT);
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola SLA Tiket.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel SLA Tiket belum ada. Jalankan php artisan migrate.');
    }

    private function roleOptions(): array
    {
        try {
            return Role::on('mysql')->where('guard_name', 'web')->orderBy('name')->pluck('name')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    private function technicians()
    {
        try {
            return User::withRoleScoped(User::TEKNISI_ROLE, ['id', 'name']);
        } catch (\Throwable) {
            return collect();
        }
    }

    // ── Papan ────────────────────────────────────────────────────────────────
    public function index(Request $request)
    {
        if (!Sla::ready()) return $this->notReady();

        $f = $request->only(['state', 'type', 'priority', 'technician', 'search']);
        $counts = Sla::boardCounts(array_diff_key($f, ['state' => 1]));
        $rows = Sla::boardQuery($f)->orderBy('ticket_sla.resolve_due_at')->paginate(50)->withQueryString();

        $techNames = [];
        $ids = $rows->getCollection()->pluck('ticket_id')->all();
        if ($ids) {
            try {
                $pivot = DB::table('ticket_technicians')->whereIn('ticket_id', $ids)->get(['ticket_id', 'user_id']);
                $names = User::whereIn('id', $pivot->pluck('user_id')->unique()->all())->pluck('name', 'id');
                foreach ($pivot as $p) $techNames[(int) $p->ticket_id][] = (string) ($names[$p->user_id] ?? '#' . $p->user_id);
            } catch (\Throwable) {
                // tanpa pivot
            }
        }

        return view('features.sla.index', [
            'rows'        => $rows,
            'counts'      => $counts,
            'filters'     => $f,
            'techNames'   => $techNames,
            'technicians' => $this->technicians(),
            'policyCount' => SlaPolicy::count(),
            'unmeasured'  => Sla::unmeasuredCount(),
            'settings'    => Sla::settings(),
            'canManage'   => $this->canManage(),
            'roles'       => $this->roleOptions(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $request->validate([
            'sla_work_start'        => 'nullable|date_format:H:i',
            'sla_work_end'          => 'nullable|date_format:H:i',
            'sla_work_days'         => 'nullable|array',
            'sla_work_days.*'       => 'integer|between:1,7',
            'sla_holidays'          => 'nullable|string|max:5000',
            'sla_l2_role'           => 'nullable|string|max:100',
            'sla_wa_numbers'        => 'nullable|string|max:1000',
            'sla_escalate_max_days' => 'nullable|integer|min:1|max:365',
        ]);
        Sla::saveSettings([
            'sla_enabled'           => $request->boolean('sla_enabled') ? '1' : '0',
            'sla_work_start'        => $request->input('sla_work_start'),
            'sla_work_end'          => $request->input('sla_work_end'),
            'sla_work_days'         => (array) $request->input('sla_work_days', []),
            'sla_holidays'          => $request->input('sla_holidays'),
            'sla_l2_role'           => $request->input('sla_l2_role'),
            'sla_wa_enabled'        => $request->boolean('sla_wa_enabled') ? '1' : '0',
            'sla_wa_numbers'        => $request->input('sla_wa_numbers'),
            'sla_escalate_max_days' => $request->input('sla_escalate_max_days', 30),
        ]);
        return back()->with('success', 'Pengaturan SLA Tiket disimpan.');
    }

    /** Hitung ulang SLA tiket 90 hari terakhir (perusahaan aktif) — setelah mengubah kebijakan / jam kerja. */
    public function recompute()
    {
        $this->authorizeManage();
        if (!Sla::ready()) return $this->notReady();
        @set_time_limit(300);
        Sla::flush();
        $conn = DB::getDefaultConnection();
        $n = SlaBackfill::recompute($conn, 90);
        return back()->with('success', "SLA dihitung ulang untuk {$n} tiket (90 hari terakhir).");
    }

    // ── Kebijakan ────────────────────────────────────────────────────────────
    public function policies()
    {
        if (!Sla::ready()) return $this->notReady();
        $policies = SlaPolicy::orderByDesc('is_active')->orderBy('ticket_type')->orderBy('priority')->orderBy('id')->get();
        return view('features.sla.policies', ['policies' => $policies, 'canManage' => $this->canManage()]);
    }

    public function createPolicy()
    {
        $this->authorizeManage();
        if (!Sla::ready()) return $this->notReady();
        return view('features.sla.policy-form', ['policy' => new SlaPolicy(['response_hours' => 2, 'resolve_hours' => 24,
            'warn_percent' => 75, 'l3_after_hours' => 4, 'is_active' => true]), 'roles' => $this->roleOptions()]);
    }

    public function storePolicy(Request $request)
    {
        $this->authorizeManage();
        SlaPolicy::create($this->validated($request));
        return redirect()->route('sla.policies')->with('success', 'Kebijakan SLA ditambahkan. Tiket baru memakai kebijakan ini; klik "Hitung Ulang" untuk tiket lama.');
    }

    public function editPolicy(int $policy)
    {
        $this->authorizeManage();
        return view('features.sla.policy-form', ['policy' => SlaPolicy::findOrFail($policy), 'roles' => $this->roleOptions()]);
    }

    public function updatePolicy(Request $request, int $policy)
    {
        $this->authorizeManage();
        SlaPolicy::findOrFail($policy)->update($this->validated($request));
        return redirect()->route('sla.policies')->with('success', 'Kebijakan SLA diperbarui. Klik "Hitung Ulang" agar tiket yang sudah ada ikut berubah.');
    }

    public function destroyPolicy(int $policy)
    {
        $this->authorizeManage();
        SlaPolicy::findOrFail($policy)->delete();
        return redirect()->route('sla.policies')->with('success', 'Kebijakan SLA dihapus.');
    }

    private function validated(Request $request): array
    {
        $d = $request->validate([
            'name'           => 'required|string|max:120',
            'ticket_type'    => 'nullable|in:' . implode(',', array_keys(Sla::TICKET_TYPES)),
            'priority'       => 'nullable|in:' . implode(',', array_keys(Sla::PRIORITIES)),
            'response_hours' => 'required|numeric|min:0.05|max:2000',
            'resolve_hours'  => 'required|numeric|min:0.05|max:5000',
            'warn_percent'   => 'required|integer|min:10|max:99',
            'l3_after_hours' => 'required|numeric|min:0|max:2000',
            'l2_role'        => 'nullable|string|max:100',
        ]);
        $d['ticket_type'] = $d['ticket_type'] ?: null;
        $d['priority'] = $d['priority'] ?: null;
        $d['l2_role'] = trim((string) ($d['l2_role'] ?? '')) ?: null;
        $d['business_hours'] = $request->boolean('business_hours');
        $d['is_active'] = $request->boolean('is_active');
        return $d;
    }

    // ── Laporan ──────────────────────────────────────────────────────────────
    public function report(Request $request)
    {
        if (!Sla::ready()) return $this->notReady();
        $month = (string) $request->input('month', now()->format('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = now()->format('Y-m');
        $group = (string) $request->input('group', 'technician');
        if (!isset(Sla::GROUPS[$group])) $group = 'technician';
        $report = Sla::report($month, $group);
        return view('features.sla.report', [
            'month'  => $month,
            'group'  => $group,
            'rows'   => $report['rows'],
            'total'  => $report['total'],
            'monthLabel' => Carbon::createFromFormat('Y-m', $month)->locale('id')->isoFormat('MMMM YYYY'),
        ]);
    }
}
