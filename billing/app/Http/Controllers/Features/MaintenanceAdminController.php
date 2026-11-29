<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Maintenance\Maintenance;
use App\Support\Features\Maintenance\MaintenanceException;
use App\Support\Features\Maintenance\MaintenancePlan;
use App\Support\Features\Maintenance\MaintenanceTask;
use App\Support\Features\Maintenance\MaintenanceTaskItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

/**
 * Admin: Perawatan Berkala Aset — dashboard (ringkasan, kepatuhan per bulan, terlambat, mendatang, pengaturan),
 * rencana (CRUD), tugas (daftar + kalender, detail, isi checklist atas nama teknisi, selesaikan, batalkan, alihkan),
 * riwayat per aset. Permission: maintenance.index (lihat); aksi tulis wajib maintenance.index.edit (menu.access untuk
 * route *.create/store/edit/update/destroy + dicek ulang di sini).
 */
class MaintenanceAdminController extends Controller
{
    use MaintenanceChecklistActions;

    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, Maintenance::PERMISSION_EDIT);
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Perawatan Berkala.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Perawatan Berkala belum ada. Jalankan php artisan migrate.');
    }

    private function settings(): array
    {
        return [
            'maintenance_enabled'        => (string) setting('maintenance_enabled', '0') === '1',
            'maintenance_lead_days'      => Maintenance::leadDays(),
            'maintenance_notify_admin'   => Maintenance::notifyAdminOnOverdue(),
            'maintenance_ticket_enabled' => Maintenance::ticketEnabled(),
        ];
    }

    /** Teknisi (role teknisi) + penanggung jawab lain yang sudah dipakai rencana. */
    private function assignableUsers()
    {
        try {
            $users = User::withRoleScoped(User::TEKNISI_ROLE, ['id', 'name']);
        } catch (\Throwable) {
            $users = collect();
        }
        $used = MaintenancePlan::whereNotNull('assigned_user_id')->distinct()->pluck('assigned_user_id')
            ->merge(MaintenanceTask::whereNotNull('assigned_user_id')->whereIn('status', Maintenance::OPEN)->distinct()->pluck('assigned_user_id'))
            ->map(fn ($v) => (int) $v)->unique()->diff($users->pluck('id')->map(fn ($v) => (int) $v))->values();
        if ($used->isNotEmpty()) {
            $users = $users->concat(User::whereIn('id', $used)->get(['id', 'name']));
        }
        return $users->sortBy('name')->values();
    }

    private function roleOptions(): array
    {
        try {
            return Role::on('mysql')->where('guard_name', 'web')->orderBy('name')->pluck('name')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    // ── Dashboard ────────────────────────────────────────────────────────────
    public function index()
    {
        if (!Maintenance::ready()) return $this->notReady();

        $summary = Maintenance::summary();
        $compliance = Maintenance::compliance(12);
        $today = now()->toDateString();
        $overdue = MaintenanceTask::with('assignee:id,name')->whereIn('status', Maintenance::OPEN)
            ->whereDate('due_date', '<', $today)->orderBy('due_date')->limit(20)->get();
        $upcoming = MaintenanceTask::with('assignee:id,name')->where('status', 'pending')
            ->whereDate('due_date', '>=', $today)->orderBy('due_date')->limit(20)->get();
        $nextPlans = MaintenancePlan::with('assignee:id,name')->where('is_active', true)->whereNotNull('next_due_at')
            ->whereDate('next_due_at', '<=', now()->addDays(30)->toDateString())
            ->whereDoesntHave('tasks', fn ($q) => $q->whereIn('status', Maintenance::OPEN))
            ->orderBy('next_due_at')->limit(20)->get();
        $settings = $this->settings();
        $canManage = $this->canManage();

        return view('features.maintenance.admin.index', compact('summary', 'compliance', 'overdue', 'upcoming', 'nextPlans', 'settings', 'canManage'));
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $request->validate(['maintenance_lead_days' => 'nullable|integer|min:0|max:60']);
        foreach ([
            'maintenance_enabled'        => 'Perawatan Berkala aktif',
            'maintenance_notify_admin'   => 'Notifikasi admin saat tugas perawatan terlambat',
            'maintenance_ticket_enabled' => 'Item perawatan tidak OK boleh dibuatkan tiket perbaikan',
        ] as $key => $label) {
            Setting::set($key, $request->boolean($key) ? '1' : '0', $label, 'boolean', 'maintenance');
        }
        Setting::set('maintenance_lead_days', (string) max(0, min(60, (int) $request->input('maintenance_lead_days', 3))),
            'Tugas perawatan dibuat N hari sebelum jatuh tempo', 'number', 'maintenance');
        return back()->with('success', 'Pengaturan Perawatan Berkala disimpan.');
    }

    // ── Rencana ──────────────────────────────────────────────────────────────
    public function plans(Request $request)
    {
        if (!Maintenance::ready()) return $this->notReady();
        $q = MaintenancePlan::with('assignee:id,name')->withCount(['tasks as done_count' => fn ($t) => $t->where('status', 'done')]);
        $type = (string) $request->input('asset_type', '');
        if (array_key_exists($type, Maintenance::ASSET_TYPES)) $q->where('asset_type', $type);
        $active = (string) $request->input('active', '');
        if ($active === '1' || $active === '0') $q->where('is_active', $active === '1');
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('asset_label', 'like', $like));
        }
        $plans = $q->orderByDesc('is_active')->orderBy('next_due_at')->orderBy('id')->paginate(25)->withQueryString();
        $canManage = $this->canManage();
        return view('features.maintenance.admin.plans', compact('plans', 'type', 'active', 'canManage'));
    }

    public function createPlan()
    {
        $this->authorizeManage();
        if (!Maintenance::ready()) return $this->notReady();
        $plan = new MaintenancePlan(['interval_value' => 1, 'interval_unit' => 'month', 'is_active' => true, 'asset_type' => 'odp',
            'next_due_at' => now()->addDays(Maintenance::leadDays())->toDateString(),
            'checklist' => [['label' => 'Kondisi fisik & kebersihan', 'require_photo' => true, 'require_value' => false, 'unit' => null]]]);
        return $this->planForm($plan);
    }

    public function editPlan(int $plan)
    {
        $this->authorizeManage();
        if (!Maintenance::ready()) return $this->notReady();
        $p = MaintenancePlan::find($plan);
        if (!$p) return redirect()->route('maintenance.plans')->with('error', 'Rencana tidak ditemukan.');
        return $this->planForm($p);
    }

    private function planForm(MaintenancePlan $plan)
    {
        $assets = Maintenance::assetOptions();
        $users = $this->assignableUsers();
        $roles = $this->roleOptions();
        return view('features.maintenance.admin.plan-form', compact('plan', 'assets', 'users', 'roles'));
    }

    private function validatePlan(Request $request): array
    {
        return $request->validate([
            'name'                      => 'required|string|max:150',
            'asset_type'                => 'required|in:' . implode(',', array_keys(Maintenance::ASSET_TYPES)),
            'asset_id'                  => 'nullable|integer',
            'asset_label'               => 'nullable|string|max:150',
            'interval_value'            => 'required|integer|min:1|max:3650',
            'interval_unit'             => 'required|in:' . implode(',', array_keys(Maintenance::UNITS)),
            'next_due_at'               => 'required|date',
            'assigned_user_id'          => 'nullable|integer',
            'assigned_role'             => 'nullable|string|max:100',
            'is_active'                 => 'nullable|boolean',
            'notes'                     => 'nullable|string|max:2000',
            'checklist'                 => 'required|array|min:1|max:' . Maintenance::MAX_ITEMS,
            'checklist.*.label'         => 'nullable|string|max:200',
            'checklist.*.require_photo' => 'nullable|boolean',
            'checklist.*.require_value' => 'nullable|boolean',
            'checklist.*.unit'          => 'nullable|string|max:20',
        ], [
            'checklist.required' => 'Checklist minimal berisi satu butir pemeriksaan.',
            'next_due_at.required' => 'Tanggal jatuh tempo pertama wajib diisi.',
        ]);
    }

    public function storePlan(Request $request)
    {
        $this->authorizeManage();
        if (!Maintenance::ready()) return $this->notReady();
        $data = $this->validatePlan($request);
        $data['is_active'] = $request->boolean('is_active');
        if (!empty($data['assigned_user_id']) && !User::whereKey((int) $data['assigned_user_id'])->exists()) {
            return back()->withInput()->with('error', 'Teknisi penanggung jawab tidak ditemukan.');
        }
        try {
            $plan = Maintenance::savePlan($data, null, auth()->user());
        } catch (MaintenanceException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        Log::info('[Maintenance] user=' . auth()->id() . " buat rencana #{$plan->id} {$plan->name}");
        return redirect()->route('maintenance.plans')->with('success', "Rencana \"{$plan->name}\" disimpan. Jatuh tempo pertama "
            . $plan->next_due_at->format('d/m/Y') . '.');
    }

    public function updatePlan(Request $request, int $plan)
    {
        $this->authorizeManage();
        if (!Maintenance::ready()) return $this->notReady();
        $p = MaintenancePlan::find($plan);
        if (!$p) return redirect()->route('maintenance.plans')->with('error', 'Rencana tidak ditemukan.');
        $data = $this->validatePlan($request);
        $data['is_active'] = $request->boolean('is_active');
        if (!empty($data['assigned_user_id']) && !User::whereKey((int) $data['assigned_user_id'])->exists()) {
            return back()->withInput()->with('error', 'Teknisi penanggung jawab tidak ditemukan.');
        }
        try {
            Maintenance::savePlan($data, $p, auth()->user());
        } catch (MaintenanceException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        Log::info('[Maintenance] user=' . auth()->id() . " ubah rencana #{$p->id}");
        return redirect()->route('maintenance.plans')->with('success', "Rencana \"{$p->name}\" diperbarui.");
    }

    public function destroyPlan(int $plan)
    {
        $this->authorizeManage();
        if (!Maintenance::ready()) return $this->notReady();
        $p = MaintenancePlan::find($plan);
        if (!$p) return back()->with('error', 'Rencana tidak ditemukan.');
        $r = Maintenance::deletePlan($p);
        Log::info('[Maintenance] user=' . auth()->id() . " hapus rencana #{$plan} ({$r})");
        return redirect()->route('maintenance.plans')->with('success', $r === 'deleted'
            ? "Rencana \"{$p->name}\" dihapus."
            : "Rencana \"{$p->name}\" punya riwayat perawatan — dinonaktifkan (riwayat tetap tersimpan, tugas terbuka dibatalkan).");
    }

    /** Buat tugas sekarang untuk jatuh tempo berikutnya (tanpa menunggu jendela H-N). */
    public function generatePlanTask(int $plan)
    {
        $this->authorizeManage();
        if (!Maintenance::ready()) return $this->notReady();
        $p = MaintenancePlan::find($plan);
        if (!$p) return back()->with('error', 'Rencana tidak ditemukan.');
        if (!$p->is_active) return back()->with('error', 'Rencana nonaktif.');
        if ($open = $p->openTask()) {
            return redirect()->route('maintenance.tasks.show', $open->id)->with('error', 'Rencana ini masih punya tugas terbuka.');
        }
        $task = Maintenance::generateForPlan($p, null, true, auth()->user());
        if (!$task) return back()->with('error', 'Tugas untuk jatuh tempo ' . ($p->next_due_at?->format('d/m/Y') ?? '-') . ' sudah pernah dibuat.');
        Maintenance::notifyNewTask($task);
        return redirect()->route('maintenance.tasks.show', $task->id)->with('success', 'Tugas perawatan dibuat — jatuh tempo ' . $task->due_date->format('d/m/Y') . '.');
    }

    // ── Tugas ────────────────────────────────────────────────────────────────
    public function tasks(Request $request)
    {
        if (!Maintenance::ready()) return $this->notReady();
        $view = $request->input('view') === 'calendar' ? 'calendar' : 'list';
        $status = (string) $request->input('status', '');
        $type = (string) $request->input('asset_type', '');
        $uid = (int) $request->input('user_id');
        try {
            $month = Carbon::createFromFormat('Y-m', (string) $request->input('month', now()->format('Y-m')))->startOfMonth();
        } catch (\Throwable) {
            $month = now()->startOfMonth();
        }

        $q = MaintenanceTask::with(['assignee:id,name', 'completer:id,name']);
        $today = now()->toDateString();
        match ($status) {
            'overdue' => $q->whereIn('status', Maintenance::OPEN)->whereDate('due_date', '<', $today),
            'pending' => $q->where('status', 'pending')->whereDate('due_date', '>=', $today),
            'open'    => $q->whereIn('status', Maintenance::OPEN),
            'done', 'cancelled' => $q->where('status', $status),
            default   => null,
        };
        if (array_key_exists($type, Maintenance::ASSET_TYPES)) $q->where('asset_type', $type);
        if ($uid) $q->where('assigned_user_id', $uid);
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('asset_label', 'like', $like));
        }

        $calendar = null;
        $tasks = null;
        if ($view === 'calendar') {
            $rows = (clone $q)->whereDate('due_date', '>=', $month->toDateString())
                ->whereDate('due_date', '<=', $month->copy()->endOfMonth()->toDateString())
                ->orderBy('due_date')->limit(1000)->get();
            $calendar = $rows->groupBy(fn ($t) => $t->due_date->toDateString());
        } else {
            $tasks = $q->orderByRaw("CASE WHEN status IN ('pending','overdue') THEN 0 ELSE 1 END")
                ->orderByRaw("CASE WHEN status IN ('pending','overdue') THEN due_date END ASC")
                ->orderByDesc('due_date')->orderByDesc('id')->paginate(30)->withQueryString();
        }
        $users = User::whereIn('id', MaintenanceTask::whereNotNull('assigned_user_id')->distinct()->pluck('assigned_user_id'))
            ->orderBy('name')->get(['id', 'name']);

        return view('features.maintenance.admin.tasks', compact('view', 'status', 'type', 'uid', 'month', 'calendar', 'tasks', 'users'));
    }

    public function showTask(int $task)
    {
        if (!Maintenance::ready()) return $this->notReady();
        $t = MaintenanceTask::with(['items.ticket:id,ticket_number,status', 'items.checker:id,name', 'assignee:id,name', 'completer:id,name', 'plan'])->find($task);
        if (!$t) return redirect()->route('maintenance.tasks')->with('error', 'Tugas tidak ditemukan.');
        $canManage = $this->canManage();
        $canFill = $canManage && $t->isOpen() && Maintenance::enabled();
        $users = $canManage && $t->isOpen() ? $this->assignableUsers() : collect();
        $roles = $canManage && $t->isOpen() ? $this->roleOptions() : [];
        $ticketEnabled = Maintenance::ticketEnabled();
        return view('features.maintenance.admin.task-show', compact('t', 'canManage', 'canFill', 'users', 'roles', 'ticketEnabled'));
    }

    private function enabledOrBack()
    {
        if (!Maintenance::ready()) return $this->notReady();
        if (!Maintenance::enabled()) return back()->with('error', 'Fitur Perawatan Berkala sedang nonaktif.');
        return null;
    }

    public function fillItem(Request $request, int $item)
    {
        $this->authorizeManage();
        if ($r = $this->enabledOrBack()) return $r;
        $it = MaintenanceTaskItem::find($item);
        if (!$it) return back()->with('error', 'Butir checklist tidak ditemukan.');
        return $this->fillChecklistItem($request, $it);
    }

    public function completeTask(Request $request, int $task)
    {
        $this->authorizeManage();
        if ($r = $this->enabledOrBack()) return $r;
        $t = MaintenanceTask::find($task);
        if (!$t) return back()->with('error', 'Tugas tidak ditemukan.');
        return $this->completeChecklistTask($request, $t);
    }

    public function cancelTask(Request $request, int $task)
    {
        $this->authorizeManage();
        if (!Maintenance::ready()) return $this->notReady();
        $data = $request->validate(['reason' => 'required|string|max:255'], ['reason.required' => 'Alasan pembatalan wajib diisi.']);
        $t = MaintenanceTask::find($task);
        if (!$t) return back()->with('error', 'Tugas tidak ditemukan.');
        try {
            Maintenance::cancel(auth()->user(), $t, (string) $data['reason']);
        } catch (MaintenanceException $e) {
            return back()->with('error', $e->getMessage());
        }
        Log::info('[Maintenance] user=' . auth()->id() . " batalkan tugas #{$t->id}");
        return back()->with('success', 'Tugas dibatalkan. Rencana dilanjutkan ke jatuh tempo berikutnya.');
    }

    /** Alihkan penanggung jawab tugas terbuka. */
    public function updateTask(Request $request, int $task)
    {
        $this->authorizeManage();
        if (!Maintenance::ready()) return $this->notReady();
        $data = $request->validate(['assigned_user_id' => 'nullable|integer', 'assigned_role' => 'nullable|string|max:100']);
        $t = MaintenanceTask::find($task);
        if (!$t) return back()->with('error', 'Tugas tidak ditemukan.');
        $uid = (int) ($data['assigned_user_id'] ?? 0) ?: null;
        if ($uid && !User::whereKey($uid)->exists()) return back()->with('error', 'Teknisi tidak ditemukan.');
        try {
            Maintenance::reassign($t, $uid, $data['assigned_role'] ?? null);
        } catch (MaintenanceException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Penanggung jawab tugas diperbarui: ' . $t->fresh()->assigneeLabel() . '.');
    }

    // ── Riwayat per aset ─────────────────────────────────────────────────────
    public function history(Request $request)
    {
        if (!Maintenance::ready()) return $this->notReady();
        $type = (string) $request->input('asset_type', '');
        $id = (int) $request->input('asset_id') ?: null;
        $label = trim((string) $request->input('asset_label', ''));
        if (!array_key_exists($type, Maintenance::ASSET_TYPES)) {
            return redirect()->route('maintenance.plans')->with('error', 'Pilih aset untuk melihat riwayat.');
        }
        $q = MaintenanceTask::with(['items', 'completer:id,name', 'assignee:id,name'])->where('asset_type', $type);
        if (isset(Maintenance::ASSET_MODELS[$type])) {
            $q->where('asset_id', $id);
            $name = Maintenance::assetName($type, $id) ?? $label;
        } else {
            $q->where('asset_label', $label);
            $name = $label;
        }
        $tasks = $q->orderByDesc('due_date')->orderByDesc('id')->paginate(20)->withQueryString();
        $plans = MaintenancePlan::where('asset_type', $type)
            ->when(isset(Maintenance::ASSET_MODELS[$type]), fn ($w) => $w->where('asset_id', $id), fn ($w) => $w->where('asset_label', $label))
            ->orderBy('name')->get();
        $typeLabel = Maintenance::ASSET_TYPES[$type];
        return view('features.maintenance.admin.history', compact('tasks', 'plans', 'name', 'typeLabel', 'type', 'id', 'label'));
    }
}
