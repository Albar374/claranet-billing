<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\DismantleTicket;
use App\Models\InventoryItem;
use App\Models\Setting;
use App\Models\User;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\DeviceRetrieval\DeviceRetrieval;
use App\Support\Features\DeviceRetrieval\DeviceRetrievalException;
use App\Support\Features\DeviceRetrieval\DeviceRetrievalItem;
use Illuminate\Http\Request;

/**
 * Admin "Penarikan Perangkat" (/penarikan-perangkat, izin device-retrieval.index; aksi tulis device-retrieval.index.edit):
 * daftar tugas tarik (tiket dismantle + daftar perangkat), detail tugas (tugaskan teknisi, tambah perangkat, catat hasil
 * per perangkat), laporan perangkat belum kembali (umur) & perangkat hilang, pengaturan.
 * Buat tugas manual dipanggil dari kartu di detail pelanggan.
 */
class DeviceRetrievalAdminController extends Controller
{
    use DeviceRetrievalItemActions;

    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, DeviceRetrieval::PERMISSION_EDIT);
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Penarikan Perangkat.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Penarikan Perangkat belum ada. Jalankan php artisan migrate.');
    }

    /** Aksi tulis ditolak saat fitur nonaktif (halaman tetap bisa dibuka). */
    private function disabled()
    {
        return DeviceRetrieval::enabled() ? null : back()->with('error', 'Fitur Penarikan Perangkat sedang nonaktif. Aktifkan di Pengaturan halaman Penarikan Perangkat.');
    }

    private function technicians()
    {
        return User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    private function findTicket(int $id): ?DismantleTicket
    {
        return DismantleTicket::with(['dismantle.customer.package', 'technician:id,name'])->find($id);
    }

    // ── Daftar tugas ─────────────────────────────────────────────────────────
    public function index(Request $request)
    {
        if (!DeviceRetrieval::ready()) return $this->notReady();

        $view = (string) $request->input('view', 'open');
        $itemTicketIds = DeviceRetrievalItem::query()->select('dismantle_ticket_id');
        $q = DismantleTicket::query()->with(['dismantle.customer:id,name,customer_id,address,whatsapp,status', 'technician:id,name'])
            ->addSelect([
                'items_total'   => DeviceRetrievalItem::query()->selectRaw('COUNT(*)')->whereColumn('dismantle_ticket_id', 'dismantle_tickets.id'),
                'items_pending' => DeviceRetrievalItem::query()->selectRaw('COUNT(*)')->whereColumn('dismantle_ticket_id', 'dismantle_tickets.id')->whereNull('outcome'),
            ]);
        if ($view === 'done') {
            $q->where('status', 'done')->whereIn('id', $itemTicketIds);
        } elseif ($view === 'all') {
            $q->where(fn ($w) => $w->whereIn('status', DeviceRetrieval::OPEN_TICKET)->orWhereIn('id', $itemTicketIds));
        } else {
            $view = 'open';
            $q->whereIn('status', DeviceRetrieval::OPEN_TICKET);
        }
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('ticket_number', 'like', $like)
                ->orWhereHas('dismantle.customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('customer_id', 'like', $like)));
        }
        if ($tech = (int) $request->input('technician_id')) {
            $q->where(fn ($w) => $w->where('technician_id', $tech)->orWhereJsonContains('technician_ids', $tech));
        }

        $tickets = $q->orderByDesc('dismantle_tickets.id')->paginate(25)->withQueryString();
        $summary = DeviceRetrieval::summary();
        $settings = DeviceRetrieval::settings();
        $technicians = $this->technicians();
        $canManage = $this->canManage();

        return view('features.device-retrieval.admin.index', compact('tickets', 'summary', 'settings', 'technicians', 'canManage', 'view'));
    }

    // ── Detail tugas ─────────────────────────────────────────────────────────
    public function show(int $ticket)
    {
        if (!DeviceRetrieval::ready()) return $this->notReady();
        $t = $this->findTicket($ticket);
        if (!$t) return redirect()->route('device-retrieval.index')->with('error', 'Tugas tarik tidak ditemukan.');

        $items = DeviceRetrievalItem::with('processor:id,name')->where('dismantle_ticket_id', $t->id)->orderBy('id')->get();
        $canManage = $this->canManage();
        $enabled = DeviceRetrieval::enabled();
        $technicians = $canManage ? $this->technicians() : collect();
        $inventoryItems = $canManage && $items->contains(fn ($i) => $i->isPending() && !$i->inventory_transaction_id)
            ? InventoryItem::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->limit(1000)->get(['id', 'code', 'name'])
            : collect();

        return view('features.device-retrieval.admin.show', compact('t', 'items', 'canManage', 'enabled', 'technicians', 'inventoryItems'));
    }

    /** Buat tugas tarik dari detail pelanggan (tombol manual). */
    public function store(Request $request, int $customer)
    {
        $this->authorizeManage();
        if ($r = $this->disabled()) return $r;
        $data = $request->validate([
            'technician_ids'   => 'nullable|array',
            'technician_ids.*' => 'nullable|integer|exists:users,id',
            'notes'            => 'nullable|string|max:500',
        ]);
        $c = Customer::find($customer);
        if (!$c) return back()->with('error', 'Pelanggan tidak ditemukan.');

        $existing = DeviceRetrieval::openTicketFor($c);
        try {
            $t = DeviceRetrieval::createTask($c, auth()->user(), 'manual', $data['technician_ids'] ?? [], $data['notes'] ?? null);
        } catch (DeviceRetrievalException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('device-retrieval.tasks.show', $t->id)->with('success', $existing
            ? 'Pelanggan ini sudah punya tugas tarik berjalan (' . $t->ticket_number . ').'
            : 'Tugas tarik ' . $t->ticket_number . ' dibuat.');
    }

    /** Lengkapi daftar perangkat tiket dismantle yang dibuat dari alur lama. */
    public function prepare(int $ticket)
    {
        $this->authorizeManage();
        if ($r = $this->disabled()) return $r;
        $t = $this->findTicket($ticket);
        if (!$t) return back()->with('error', 'Tugas tarik tidak ditemukan.');
        if ($t->status === 'cancelled') return back()->with('error', 'Tugas sudah dibatalkan.');
        $n = DeviceRetrieval::ensureItems($t, null, auth()->user());
        return back()->with($n ? 'success' : 'error', $n ? "{$n} perangkat ditambahkan ke tugas." : 'Daftar perangkat sudah ada / pelanggan tidak ditemukan.');
    }

    public function assign(Request $request, int $ticket)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'technician_ids'   => 'nullable|array',
            'technician_ids.*' => 'nullable|integer|exists:users,id',
            'notes'            => 'nullable|string|max:500',
        ]);
        $t = $this->findTicket($ticket);
        if (!$t) return back()->with('error', 'Tugas tarik tidak ditemukan.');
        try {
            DeviceRetrieval::assign($t, $data['technician_ids'] ?? [], $data['notes'] ?? null);
        } catch (DeviceRetrievalException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Teknisi tugas diperbarui.');
    }

    public function addItem(Request $request, int $ticket)
    {
        $this->authorizeManage();
        if ($r = $this->disabled()) return $r;
        $data = $request->validate([
            'name'       => 'required|string|max:150',
            'sn'         => 'nullable|string|max:500',
            'qty'        => 'nullable|integer|min:1|max:1000',
            'unit_value' => 'nullable|numeric|min:0|max:999999999',
        ]);
        $t = $this->findTicket($ticket);
        if (!$t) return back()->with('error', 'Tugas tarik tidak ditemukan.');
        try {
            DeviceRetrieval::addManualItem($t, $data, auth()->user());
        } catch (DeviceRetrievalException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Perangkat "' . $data['name'] . '" ditambahkan.');
    }

    public function recordItem(Request $request, int $item)
    {
        $this->authorizeManage();
        if ($r = $this->disabled()) return $r;
        $it = DeviceRetrievalItem::find($item);
        if (!$it) return back()->with('error', 'Perangkat tidak ditemukan.');
        return $this->recordItemOutcome($request, $it, true);
    }

    public function charge(Request $request, int $item)
    {
        $this->authorizeManage();
        $data = $request->validate(['charge_note' => 'nullable|string|max:255']);
        $it = DeviceRetrievalItem::find($item);
        if (!$it) return back()->with('error', 'Perangkat tidak ditemukan.');
        try {
            DeviceRetrieval::markCharged($it, $data['charge_note'] ?? null);
        } catch (DeviceRetrievalException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Perangkat "' . $it->name . '" ditandai sudah ditagih.');
    }

    // ── Laporan ─────────────────────────────────────────────────────────────
    public function report(Request $request)
    {
        if (!DeviceRetrieval::ready()) return $this->notReady();
        $tab = in_array($request->input('tab'), ['outstanding', 'lost', 'refused'], true) ? $request->input('tab') : 'outstanding';
        $aging = (string) $request->input('aging', '');

        if ($tab === 'outstanding') {
            $q = DeviceRetrieval::outstandingQuery();
            DeviceRetrieval::applyAging($q, $aging);
            $q->orderBy('created_at');
        } else {
            $q = DeviceRetrievalItem::query()->where('outcome', $tab === 'lost' ? 'lost' : 'refused')->orderByDesc('processed_at');
            if ($tab === 'lost' && $request->input('charge') === 'open') $q->where('charge_flag', true)->whereNull('charged_at');
        }
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sn', 'like', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('customer_id', 'like', $like)));
        }
        $items = $q->with(['customer:id,name,customer_id,whatsapp', 'ticket:id,ticket_number,status,technician_id', 'ticket.technician:id,name', 'processor:id,name'])
            ->paginate(25)->withQueryString();

        $summary = DeviceRetrieval::summary();
        $monthly = DeviceRetrieval::monthly(6);
        $canManage = $this->canManage();
        return view('features.device-retrieval.admin.report', compact('items', 'summary', 'monthly', 'tab', 'aging', 'canManage'));
    }

    // ── Pengaturan ───────────────────────────────────────────────────────────
    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $request->validate([
            'device_retrieval_default_technician_id'  => 'nullable|integer|min:0',
            'device_retrieval_default_value'          => 'nullable|numeric|min:0|max:999999999',
            'device_retrieval_reminder_after_days'    => 'nullable|integer|min:0|max:365',
            'device_retrieval_reminder_interval_days' => 'nullable|integer|min:1|max:365',
            'device_retrieval_reminder_max'           => 'nullable|integer|min:1|max:20',
        ]);
        foreach ([
            'device_retrieval_enabled'     => 'Penarikan Perangkat aktif',
            'device_retrieval_auto_create' => 'Buat tugas tarik otomatis saat pelanggan berhenti',
            'device_retrieval_lost_charge' => 'Perangkat hilang ditandai perlu ditagih',
            'device_retrieval_wa_reminder' => 'Pengingat WA pengembalian perangkat',
        ] as $key => $label) {
            Setting::set($key, $request->boolean($key) ? '1' : '0', $label, 'boolean', 'device_retrieval');
        }
        Setting::set('device_retrieval_default_technician_id', (string) max(0, (int) $request->input('device_retrieval_default_technician_id', 0)),
            'Teknisi default tugas tarik otomatis', 'number', 'device_retrieval');
        Setting::set('device_retrieval_default_value', (string) max(0, (float) $request->input('device_retrieval_default_value', 0)),
            'Nilai default perangkat tanpa data inventaris', 'number', 'device_retrieval');
        Setting::set('device_retrieval_reminder_after_days', (string) max(0, min(365, (int) $request->input('device_retrieval_reminder_after_days', 3))),
            'Pengingat WA pertama N hari setelah tugas dibuat', 'number', 'device_retrieval');
        Setting::set('device_retrieval_reminder_interval_days', (string) max(1, min(365, (int) $request->input('device_retrieval_reminder_interval_days', 7))),
            'Jeda antar pengingat WA (hari)', 'number', 'device_retrieval');
        Setting::set('device_retrieval_reminder_max', (string) max(1, min(20, (int) $request->input('device_retrieval_reminder_max', 3))),
            'Maksimum pengingat WA per perangkat', 'number', 'device_retrieval');
        return back()->with('success', 'Pengaturan Penarikan Perangkat disimpan.');
    }
}
