<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerDismantle;
use App\Models\DismantleTicket;
use App\Models\InventoryItem;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\Request;

class CustomerDismantleController extends Controller
{
    public function index(Request $request)
    {
        $this->autoSync();

        $q = CustomerDismantle::with(['customer.package', 'tickets.technician'])
            ->join('customers', 'customers.id', '=', 'customer_dismantles.customer_id')
            ->select('customer_dismantles.*', 'customers.name as customer_name');
        \App\Support\Features\Branch\BranchAccess::applyToCustomers($q); // MULTI CABANG

        if ($search = $request->search) {
            $q->where(function ($q2) use ($search) {
                $q2->where('customers.name', 'like', "%$search%")
                   ->orWhere('customers.whatsapp', 'like', "%$search%")
                   ->orWhere('customers.customer_id', 'like', "%$search%");
            });
        }

        if ($reason = $request->reason) {
            $q->where('customer_dismantles.reason', $reason);
        }

        if ($equipStatus = $request->equipment_status) {
            $q->where('customer_dismantles.equipment_status', $equipStatus);
        }

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 20;
        $dismantles = $q->orderBy('customer_dismantles.created_at', 'desc')
                        ->paginate($perPage)
                        ->withQueryString();

        $technicians = User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $inventoryItems = InventoryItem::where('is_active', true)->orderBy('name')->get(['id', 'name', 'unit', 'stock_current']);

        $stats = [
            'total'       => CustomerDismantle::count(),
            'not_taken'   => CustomerDismantle::where('equipment_status', 'not_taken')->count(),
            'in_progress' => CustomerDismantle::where('equipment_status', 'in_progress')->count(),
            'taken'       => CustomerDismantle::where('equipment_status', 'taken')->count(),
        ];

        return view('customers.dismantle.index', compact('dismantles', 'technicians', 'inventoryItems', 'stats'));
    }

    public function takeEquipment(Request $request, CustomerDismantle $dismantle)
    {
        $request->validate([
            'technician_ids'           => 'nullable|array',
            'technician_ids.*'         => 'nullable|exists:users,id',
            'notes'                    => 'nullable|string|max:500',
            'equipment_list'           => 'nullable|array',
            'equipment_list.*.name'    => 'required_with:equipment_list|string|max:200',
            'equipment_list.*.qty'     => 'nullable|integer|min:1',
            'equipment_list.*.sn'      => 'nullable|string|max:500',
        ]);

        if ($dismantle->equipment_status !== 'not_taken') {
            return back()->with('error', 'Status alat sudah berubah, tidak bisa diproses ulang.');
        }

        $techIds = array_values(array_filter($request->input('technician_ids', [])));

        // Build equipment list
        $equipList = [];
        foreach ($request->input('equipment_list', []) as $row) {
            $name = trim($row['name'] ?? '');
            if ($name) {
                $equipList[] = [
                    'name' => $name,
                    'qty'  => (int) ($row['qty'] ?? 1),
                    'sn'   => trim($row['sn'] ?? ''),
                ];
            }
        }

        // Create exactly 1 ticket
        $ticket = DismantleTicket::create([
            'customer_dismantle_id' => $dismantle->id,
            'ticket_number'         => DismantleTicket::generateNumber(),
            'technician_id'         => $techIds[0] ?? null,
            'technician_ids'        => $techIds ?: null,
            'status'                => 'in_progress',
            'notes'                 => $request->notes,
            'equipment_list'        => $equipList ?: null,
        ]);

        $dismantle->update([
            'equipment_status' => 'in_progress',
            'requested_by'     => auth()->id(),
            'requested_at'     => now(),
            'notes'            => $request->notes,
        ]);

        return back()->with('success', "Tiket dismantle {$ticket->ticket_number} dibuat. Teknisi dapat langsung mengerjakan.");
    }

    public function cancelRequest(CustomerDismantle $dismantle)
    {
        if ($dismantle->equipment_status !== 'in_progress') {
            return back()->with('error', 'Tidak dapat membatalkan permintaan ini.');
        }

        $dismantle->tickets()->whereIn('status', ['pending', 'in_progress', 'taking', 'pending_return'])->update(['status' => 'cancelled']);

        $dismantle->update([
            'equipment_status' => 'not_taken',
            'requested_by'     => null,
            'requested_at'     => null,
        ]);

        return back()->with('success', 'Permintaan pengambilan alat dibatalkan.');
    }

    public function remove(CustomerDismantle $dismantle)
    {
        $dismantle->delete();
        return back()->with('success', 'Data dismantle dihapus.');
    }

    public function dismantleTickets(Request $request)
    {
        $q = DismantleTicket::with(['dismantle.customer', 'technician'])
            ->join('customer_dismantles', 'customer_dismantles.id', '=', 'dismantle_tickets.customer_dismantle_id')
            ->join('customers', 'customers.id', '=', 'customer_dismantles.customer_id')
            ->select('dismantle_tickets.*', 'customers.name as customer_name');
        \App\Support\Features\Branch\BranchAccess::applyToCustomers($q); // MULTI CABANG

        if ($status = $request->status) {
            $q->where('dismantle_tickets.status', $status);
        } else {
            $q->whereNotIn('dismantle_tickets.status', ['done', 'cancelled']);
        }

        if ($search = $request->search) {
            $q->where(function ($w) use ($search) {
                $w->where('customers.name', 'like', "%$search%")
                  ->orWhere('dismantle_tickets.ticket_number', 'like', "%$search%");
            });
        }

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 25;
        $tickets = $q->orderBy('dismantle_tickets.created_at', 'desc')
                     ->paginate($perPage)->withQueryString();

        $technicians = User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        $counts = [
            'all_active'     => DismantleTicket::whereNotIn('status', ['done','cancelled'])->count(),
            'pending'        => DismantleTicket::where('status', 'pending')->count(),
            'in_progress'    => DismantleTicket::where('status', 'in_progress')->count(),
            'taking'         => DismantleTicket::where('status', 'taking')->count(),
            'pending_return' => DismantleTicket::where('status', 'pending_return')->count(),
            'done'           => DismantleTicket::where('status', 'done')->count(),
        ];

        return view('customers.dismantle.tickets', compact('tickets', 'technicians', 'counts'));
    }

    public function bulkTicketAction(Request $request)
    {
        $request->validate([
            'action'     => 'required|in:cancel,delete',
            'ticket_ids' => 'required|array|min:1',
            'ticket_ids.*' => 'integer|exists:dismantle_tickets,id',
        ]);

        $ids    = $request->input('ticket_ids');
        $action = $request->input('action');

        if ($action === 'cancel') {
            $count = DismantleTicket::whereIn('id', $ids)
                ->whereNotIn('status', ['done', 'cancelled'])
                ->update(['status' => 'cancelled']);
            return back()->with('success', "{$count} tiket berhasil dibatalkan.");
        }

        if ($action === 'delete') {
            $count = DismantleTicket::whereIn('id', $ids)->count();
            DismantleTicket::whereIn('id', $ids)->delete();
            return back()->with('success', "{$count} tiket berhasil dihapus.");
        }

        return back()->with('error', 'Aksi tidak dikenali.');
    }

    public function assignTicket(Request $request, DismantleTicket $ticket)
    {
        $request->validate([
            'technician_ids'   => 'nullable|array',
            'technician_ids.*' => 'nullable|exists:users,id',
            'notes'            => 'nullable|string|max:500',
        ]);

        $techIds = array_values(array_filter($request->input('technician_ids', [])));

        $ticket->update([
            'technician_id'  => $techIds[0] ?? null,
            'technician_ids' => $techIds ?: null,
            'notes'          => $request->notes ?: $ticket->notes,
        ]);

        return back()->with('success', 'Tiket berhasil diperbarui.');
    }

    public function dismantleReport(Request $request)
    {
        $months = 6;
        $from   = now()->subMonths($months - 1)->startOfMonth();

        // By month
        $byMonth = DismantleTicket::where('created_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(created_at,'%Y-%m') as ym, COUNT(*) as c")
            ->groupBy('ym')->pluck('c', 'ym');

        $doneByMonth = DismantleTicket::where('status', 'done')
            ->where('completed_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(completed_at,'%Y-%m') as ym, COUNT(*) as c")
            ->groupBy('ym')->pluck('c', 'ym');

        $labels = []; $created = []; $done = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $m = now()->subMonths($i)->startOfMonth();
            $key = $m->format('Y-m');
            $labels[]  = $m->locale('id')->isoFormat('MMM YYYY');
            $created[] = (int) ($byMonth[$key] ?? 0);
            $done[]    = (int) ($doneByMonth[$key] ?? 0);
        }

        $stats = [
            'total'          => DismantleTicket::count(),
            'in_progress'    => DismantleTicket::where('status', 'in_progress')->count(),
            'taking'         => DismantleTicket::where('status', 'taking')->count(),
            'pending_return' => DismantleTicket::where('status', 'pending_return')->count(),
            'done'           => DismantleTicket::where('status', 'done')->count(),
            'cancelled'      => DismantleTicket::where('status', 'cancelled')->count(),
        ];

        // Top technicians
        $topTech = DismantleTicket::where('status', 'done')
            ->whereNotNull('technician_id')
            ->selectRaw('technician_id, COUNT(*) as total')
            ->groupBy('technician_id')
            ->orderByDesc('total')
            ->with('technician:id,name')
            ->limit(5)->get();

        $recent = DismantleTicket::with(['dismantle.customer', 'technician'])
            ->whereIn('status', ['in_progress', 'taking', 'pending_return'])
            ->orderBy('created_at', 'desc')
            ->limit(10)->get();

        $chart = compact('labels', 'created', 'done');

        return view('customers.dismantle.report', compact('stats', 'chart', 'topTech', 'recent'));
    }

    public function syncManual()
    {
        $count = $this->autoSync(force: true);
        return back()->with('success', "Sinkronisasi selesai. {$count} data diperbarui.");
    }

    private function autoSync(bool $force = false): int
    {
        $count = 0;

        $overdueIds = Invoice::where('status', 'overdue')
            ->where('due_date', '<', now()->subMonths(2))
            ->distinct()
            ->pluck('customer_id');

        foreach ($overdueIds as $custId) {
            $arrears = $this->calcArrears($custId);
            CustomerDismantle::updateOrCreate(
                ['customer_id' => $custId],
                ['reason' => 'overdue', 'total_arrears' => $arrears]
            );
            $count++;
        }

        Customer::where('status', 'inactive')
            ->whereNotIn('id', CustomerDismantle::pluck('customer_id'))
            ->each(function (Customer $c) use (&$count) {
                CustomerDismantle::create([
                    'customer_id'   => $c->id,
                    'reason'        => 'permanently_off',
                    'total_arrears' => $this->calcArrears($c->id),
                ]);
                $count++;
            });

        return $count;
    }

    private function calcArrears(int $customerId): float
    {
        return (float) Invoice::where('customer_id', $customerId)
            ->whereIn('status', ['overdue', 'unpaid', 'partial'])
            ->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as total')
            ->value('total');
    }
}
