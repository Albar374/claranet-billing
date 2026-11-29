<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\Maintenance\Maintenance;
use App\Support\Features\Maintenance\MaintenanceTask;
use App\Support\Features\Maintenance\MaintenanceTaskItem;
use Illuminate\Http\Request;

/**
 * Portal teknisi: "Tugas Perawatan" — daftar tugas perawatan milik teknisi (ditugaskan langsung, ke tim/role-nya,
 * atau tanpa penanggung jawab), isi checklist (OK/tidak OK, angka, foto), selesaikan. Middleware portal:teknisi.
 * Cakupan selalu dicek lewat Maintenance::isAssigned — teknisi tidak bisa mengisi tugas orang lain walau tahu id-nya.
 * Aksi tulis juga dipakai modul aplikasi staf (app/AppModules/Operasional/TkMaintenance*) lewat WebProxy.
 */
class MaintenanceTaskController extends Controller
{
    use MaintenanceChecklistActions;

    private function unavailable()
    {
        if (!Maintenance::ready()) {
            return redirect()->route('teknisi.dashboard')->with('error', 'Tabel Perawatan Berkala belum ada.');
        }
        if (!Maintenance::enabled()) {
            return redirect()->route('teknisi.dashboard')->with('error', 'Fitur Perawatan Berkala sedang nonaktif.');
        }
        return null;
    }

    private function findTask(int $id): ?MaintenanceTask
    {
        $t = MaintenanceTask::find($id);
        return $t && Maintenance::isAssigned(auth()->user(), $t) ? $t : null;
    }

    public function index(Request $request)
    {
        if ($r = $this->unavailable()) return $r;
        $u = auth()->user();
        $today = now()->toDateString();

        $open = MaintenanceTask::query()->withCount([
                'items as items_total',
                'items as items_filled' => fn ($q) => $q->whereNotNull('result'),
            ]);
        Maintenance::scopeAssigned($open, $u);
        $open = $open->whereIn('status', Maintenance::OPEN)->orderBy('due_date')->orderBy('id')->limit(200)->get();

        $done = Maintenance::myTasks($u)->where('status', 'done')->with('completer:id,name')
            ->orderByDesc('completed_at')->limit(30)->get();
        $overdueCount = $open->filter(fn ($t) => $t->due_date->toDateString() < $today)->count();

        return view('features.maintenance.teknisi.index', compact('open', 'done', 'overdueCount'));
    }

    public function show(int $task)
    {
        if ($r = $this->unavailable()) return $r;
        $t = $this->findTask($task);
        if (!$t) return redirect()->route('teknisi.maintenance.index')->with('error', 'Tugas perawatan tidak ditemukan.');
        $t->load(['items.ticket:id,ticket_number,status', 'items.checker:id,name', 'assignee:id,name', 'completer:id,name', 'plan:id,notes']);
        $canFill = $t->isOpen();
        $ticketEnabled = Maintenance::ticketEnabled();
        return view('features.maintenance.teknisi.show', compact('t', 'canFill', 'ticketEnabled'));
    }

    public function fillItem(Request $request, int $item)
    {
        if ($r = $this->unavailable()) return $r;
        $it = MaintenanceTaskItem::find($item);
        $task = $it ? $this->findTask((int) $it->task_id) : null;
        if (!$it || !$task) return back()->with('error', 'Butir checklist tidak ditemukan.');
        return $this->fillChecklistItem($request, $it);
    }

    public function complete(Request $request, int $task)
    {
        if ($r = $this->unavailable()) return $r;
        $t = $this->findTask($task);
        if (!$t) return back()->with('error', 'Tugas perawatan tidak ditemukan.');
        return $this->completeChecklistTask($request, $t);
    }
}
