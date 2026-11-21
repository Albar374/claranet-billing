<?php

namespace App\Http\Controllers;

use App\Models\InventoryItem;
use App\Models\ProjectTicket;
use App\Models\ProjectTicketItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ProjectTicketController extends Controller
{
    public function index(Request $request)
    {
        $q = ProjectTicket::with(['technicians', 'createdBy'])->latest();

        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }
        if ($type = $request->input('type')) {
            $q->where('type', $type);
        }
        if ($search = trim((string) $request->input('q', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('project_number', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('client_name', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%");
            });
        }

        $perPage  = in_array((int) $request->input('per_page'), [10, 25, 50, 100]) ? (int) $request->input('per_page') : 10;
        $projects = $q->paginate($perPage)->withQueryString();

        return view('project-tickets.index', compact('projects'));
    }

    public function create()
    {
        return view('project-tickets.create', [
            'project'     => null,
            'technicians' => User::withRoleScoped('teknisi', ['id', 'name']),
            'items'       => InventoryItem::active()->orderBy('name')->get(['id', 'name', 'code', 'stock_current']),
            'ontItemIds'  => $this->ontItemIds(),
            'ontSns'      => $this->ontInStockSns(),
            'cableItemIds'=> $this->cableItemIds(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);

        $project = ProjectTicket::create([
            'project_number' => ProjectTicket::generateNumber(),
            'name'           => $data['name'],
            'type'           => $data['type'],
            'location'       => $data['location'] ?? null,
            'latitude'       => $data['latitude'] ?? null,
            'longitude'      => $data['longitude'] ?? null,
            'description'    => $data['description'] ?? null,
            'priority'       => $data['priority'],
            'status'         => $data['status'],
            'start_date'     => $data['start_date'] ?? null,
            'target_date'    => $data['target_date'] ?? null,
            'notes'          => $data['notes'] ?? null,
            'created_by'     => Auth::id(),
        ]);

        $project->technicians()->sync($data['technicians'] ?? []);
        $this->syncPlannedItems($project, $data['items'] ?? []);

        // Opt-in: tombol "Simpan & Kirim WA Teknisi" (send_notification=1). Aman walau
        // belum ada teknisi (loop kosong) atau nomor kosong (di-skip di service).
        $notif = '';
        if ($request->boolean('send_notification')) {
            try {
                app(\App\Services\WhatsappService::class)->sendProjectTicketTechNotification($project);
                $notif = ' Notifikasi WhatsApp ke teknisi dikirim.';
            } catch (\Throwable $e) {
                $notif = ' (Gagal kirim notifikasi WhatsApp: ' . $e->getMessage() . ')';
            }
        }

        return redirect()->route('project-tickets.show', $project)
            ->with('success', 'Tiket project berhasil dibuat.' . $notif);
    }

    /** Kirim ulang notifikasi WhatsApp ke teknisi yang ditugaskan (manual dari halaman detail). */
    public function notifyTech(ProjectTicket $projectTicket)
    {
        $projectTicket->loadMissing('technicians');

        if ($projectTicket->technicians->isEmpty()) {
            return back()->with('error', 'Belum ada teknisi ditugaskan pada project ini.');
        }

        try {
            app(\App\Services\WhatsappService::class)->sendProjectTicketTechNotification($projectTicket);
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal kirim notifikasi WhatsApp: ' . $e->getMessage());
        }

        return back()->with('success', "Notifikasi WhatsApp ke teknisi project {$projectTicket->project_number} berhasil dikirim.");
    }

    public function show(ProjectTicket $projectTicket)
    {
        $projectTicket->load(['technicians', 'createdBy', 'plannedItems.item', 'items.item.category', 'items.creator']);

        return view('project-tickets.show', ['project' => $projectTicket]);
    }

    public function edit(ProjectTicket $projectTicket)
    {
        $projectTicket->load(['technicians', 'plannedItems.item']);

        return view('project-tickets.edit', [
            'project'     => $projectTicket,
            'technicians' => User::withRoleScoped('teknisi', ['id', 'name']),
            'items'       => InventoryItem::active()->orderBy('name')->get(['id', 'name', 'code', 'stock_current']),
            'ontItemIds'  => $this->ontItemIds(),
            'ontSns'      => $this->ontInStockSns(),
            'cableItemIds'=> $this->cableItemIds(),
        ]);
    }

    public function update(Request $request, ProjectTicket $projectTicket)
    {
        $data = $this->validateData($request);

        $projectTicket->update([
            'name'        => $data['name'],
            'type'        => $data['type'],
            'location'    => $data['location'] ?? null,
            'latitude'    => $data['latitude'] ?? null,
            'longitude'   => $data['longitude'] ?? null,
            'description' => $data['description'] ?? null,
            'priority'    => $data['priority'],
            'status'      => $data['status'],
            'start_date'  => $data['start_date'] ?? null,
            'target_date' => $data['target_date'] ?? null,
            'notes'       => $data['notes'] ?? null,
            'completed_at'=> $data['status'] === 'done' ? ($projectTicket->completed_at ?? now()) : null,
        ]);

        $projectTicket->technicians()->sync($data['technicians'] ?? []);
        $this->syncPlannedItems($projectTicket, $data['items'] ?? []);

        return redirect()->route('project-tickets.show', $projectTicket)
            ->with('success', 'Tiket project berhasil diperbarui.');
    }

    public function updateStatus(Request $request, ProjectTicket $projectTicket)
    {
        $data = $request->validate([
            'status' => 'required|in:open,in_progress,done,cancelled',
        ]);

        // Reopen dari status 'closed' → bersihkan jejak close.
        $update = [
            'status'       => $data['status'],
            'completed_at' => $data['status'] === 'done' ? ($projectTicket->completed_at ?? now()) : null,
        ];
        if ($projectTicket->status === 'closed' && $data['status'] !== 'closed') {
            $update['closed_at'] = null;
            $update['closed_by'] = null;
        }
        $projectTicket->update($update);

        return back()->with('success', 'Status project diperbarui.');
    }

    /** Admin CLOSE project (final). Umumnya dilakukan setelah teknisi menyelesaikan (status done). */
    public function close(ProjectTicket $projectTicket)
    {
        if ($projectTicket->status === 'closed') {
            return back()->with('error', 'Project sudah ditutup.');
        }
        if ($projectTicket->status === 'cancelled') {
            return back()->with('error', 'Project dibatalkan — tidak bisa ditutup.');
        }

        $projectTicket->update([
            'status'       => 'closed',
            'completed_at' => $projectTicket->completed_at ?? now(),
            'closed_at'    => now(),
            'closed_by'    => auth()->id(),
        ]);

        \App\Services\ActivityLogger::log('project_ticket', 'close',
            "Tutup (close) tiket project {$projectTicket->project_number}");

        return back()->with('success', "Tiket project {$projectTicket->project_number} ditutup (closed).");
    }

    public function destroy(ProjectTicket $projectTicket)
    {
        // Cegah hapus bila masih ada barang terpakai (agar stok/riwayat konsisten).
        if ($projectTicket->items()->exists()) {
            return back()->with('error', 'Tidak bisa dihapus: masih ada barang tercatat pada project ini.');
        }
        $projectTicket->plannedItems()->delete();
        $projectTicket->technicians()->detach();
        $projectTicket->delete();

        return redirect()->route('project-tickets.index')
            ->with('success', 'Tiket project dihapus.');
    }

    /** Simpan ulang rencana barang project (upsert sederhana: hapus lalu buat lagi). */
    private function syncPlannedItems(ProjectTicket $project, array $items): void
    {
        $cableIds = $this->cableItemIds();
        DB::transaction(function () use ($project, $items, $cableIds) {
            $project->plannedItems()->delete();
            foreach ($items as $row) {
                if (empty($row['id'])) continue;
                $itemId   = (int) $row['id'];
                $isCable  = in_array($itemId, $cableIds, true);
                $lengthM  = $isCable ? (float) ($row['length_m'] ?? 0) : null;

                // Kabel diukur per meter (qty=1 penanda); barang lain pakai qty.
                if ($isCable) {
                    if ($lengthM <= 0) continue;
                    $qty = 1;
                } else {
                    $qty = (int) ($row['qty'] ?? 0);
                    if ($qty < 1) continue;
                }

                $sns = collect((array) ($row['sn'] ?? []))
                    ->map(fn($s) => trim((string) $s))
                    ->filter()->unique()->values()->all();
                ProjectTicketItem::create([
                    'project_ticket_id' => $project->id,
                    'inventory_item_id' => $itemId,
                    'qty'               => $qty,
                    'length_m'          => $lengthM,
                    'sn'                => $sns ? implode(',', $sns) : null,
                ]);
            }
        });
    }

    private function validateData(Request $request): array
    {
        $data = $request->validate([
            'name'          => 'required|string|max:200',
            'type'          => 'required|in:umum,odp,odc,fo_cut',
            'location'      => 'nullable|string|max:255',
            'latitude'      => 'nullable|numeric|between:-90,90',
            'longitude'     => 'nullable|numeric|between:-180,180',
            'description'   => 'nullable|string|max:5000',
            'priority'      => 'required|in:low,medium,high,critical',
            'status'        => 'required|in:open,in_progress,done,cancelled',
            'start_date'    => 'nullable|date',
            'target_date'   => 'nullable|date',
            'notes'         => 'nullable|string|max:2000',
            'technicians'   => 'nullable|array',
            'technicians.*' => 'integer|exists:mysql.users,id',
            'items'            => 'nullable|array',
            'items.*.id'       => 'nullable|integer|exists:mysql.inventory_items,id',
            'items.*.qty'      => 'nullable|integer|min:1',
            'items.*.length_m' => 'nullable|numeric|min:0.01|max:9999999',
            'items.*.sn'       => 'nullable|array',
            'items.*.sn.*'     => 'nullable|string|max:255',
        ]);

        // Barang ONT: jumlah SN yang dipilih WAJIB sama dengan qty.
        $ontIds   = $this->ontItemIds();
        $cableIds = $this->cableItemIds();
        foreach (($data['items'] ?? []) as $idx => $row) {
            if (empty($row['id'])) continue;
            $itemId = (int) $row['id'];

            // Barang Kabel: panjang (meter) WAJIB diisi dan > 0.
            if (in_array($itemId, $cableIds, true)) {
                if ((float) ($row['length_m'] ?? 0) <= 0) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "items.$idx.length_m" => 'Panjang kabel (meter) wajib diisi untuk barang kategori Kabel.',
                    ]);
                }
                continue;
            }

            if (!in_array($itemId, $ontIds, true)) continue;
            $qty = (int) ($row['qty'] ?? 0);
            $sns = collect((array) ($row['sn'] ?? []))->map(fn($s) => trim((string) $s))->filter()->unique();
            if ($sns->count() !== $qty) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "items.$idx.sn" => "Jumlah SN barang ONT harus sama dengan qty ({$qty}). Terpilih {$sns->count()}.",
                ]);
            }
        }

        return $data;
    }

    /** ID semua item kategori ONT (untuk memunculkan input SN di form). */
    private function ontItemIds(): array
    {
        return InventoryItem::whereHas('category', fn($q) => $q->where('name', 'ONT'))
            ->pluck('id')->map(fn($id) => (int) $id)->all();
    }

    /** ID semua item kategori Kabel (diukur per meter → input Panjang di form). */
    private function cableItemIds(): array
    {
        return InventoryItem::whereHas('category', fn($q) => $q->where('name', 'Kabel'))
            ->pluck('id')->map(fn($id) => (int) $id)->all();
    }

    /**
     * Peta SN ONT yang masih in-stock di gudang: [itemId => [sn, ...]].
     * in/adjustment = masuk stok; out/damaged/check = keluar stok.
     */
    private function ontInStockSns(): array
    {
        $map = [];
        $ontIds = $this->ontItemIds();
        if (empty($ontIds)) return $map;

        $trxs = \App\Models\InventoryTransaction::whereIn('inventory_item_id', $ontIds)
            ->whereNotNull('sn')->where('sn', '!=', '')
            ->orderBy('created_at')->orderBy('id')
            ->get(['inventory_item_id', 'type', 'sn']);

        $state = []; // [itemId][sn] => bool in-stock
        foreach ($trxs as $trx) {
            foreach (explode(',', $trx->sn) as $sn) {
                $sn = trim($sn);
                if ($sn === '') continue;
                if (in_array($trx->type, ['in', 'adjustment'], true)) {
                    $state[$trx->inventory_item_id][$sn] = true;
                } elseif (in_array($trx->type, ['out', 'damaged', 'check'], true)) {
                    $state[$trx->inventory_item_id][$sn] = false;
                }
            }
        }

        foreach ($state as $itemId => $sns) {
            $inStock = array_keys(array_filter($sns));
            if ($inStock) $map[(int) $itemId] = array_values($inStock);
        }
        return $map;
    }
}
