<?php

namespace App\Http\Controllers;

use App\Models\ComplaintType;
use App\Models\Customer;
use App\Models\MikrotikDevice;
use App\Models\Package;
use App\Models\Zone;
use App\Models\TicketProgress;
use App\Services\AppNotificationService;
use Illuminate\Http\JsonResponse;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\Setting;
use App\Models\Vlan;
use App\Models\Ticket;
use App\Models\User;
use App\Services\DeveloperRoleContextService;
use App\Services\MikrotikService;
use App\Services\OltService;
use App\Http\Controllers\Concerns\CompressesImageUpload;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    use CompressesImageUpload;

    public function __construct(private DeveloperRoleContextService $developerRoleContext)
    {
    }

    public function index(Request $request)
    {
        $user         = auth()->user();
        $isTechnician = $this->developerRoleContext->hasRole($user, 'Teknisi');

        $q = Ticket::with(['customer.package', 'customer.zone', 'customer.oltDevice', 'customer.odp', 'customer.mikrotikDevice', 'technicians', 'reseller', 'complaintType', 'createdBy', 'resolvedBy'])
            ->where(function ($q) { $q->whereNull('type')->orWhere('type', '!=', 'pemasangan'); })
            ->whereNull('closed_at')
            ->whereNull('reseller_id')
            ->latest();
        \App\Support\Features\Branch\BranchAccess::applyToTickets($q); // MULTI CABANG

        if ($isTechnician) {
            $q->whereHas('technicians', fn($t) => $t->where('users.id', $user->id));
        }

        if ($request->search) {
            $s = trim((string) $request->search);
            $q->where(function ($query) use ($s) {
                $query->where('ticket_number', 'like', "%{$s}%")
                      ->orWhere('title', 'like', "%{$s}%")
                      ->orWhere('description', 'like', "%{$s}%")
                      ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$s}%")
                          ->orWhere('customer_id', 'like', "%{$s}%")
                          ->orWhere('whatsapp', 'like', "%{$s}%"))
                      ->orWhereHas('technicians', fn($t) => $t->where('users.name', 'like', "%{$s}%"));
            });
        }
        if ($request->status)   $q->where('status', $request->status);
        if ($request->priority) $q->where('priority', $request->priority);

        $perPage       = in_array((int)$request->per_page, [10, 25, 50, 100]) ? (int)$request->per_page : 10;
        $tickets       = $q->paginate($perPage)->withQueryString();
        $sz = safe_zone_ids(); $sr = safe_reseller_ids();
        $customers     = \App\Support\Features\Branch\BranchAccess::applyToCustomers(Customer::where('status', 'active')) // MULTI CABANG
            ->when($sz !== null, fn($q) => $q->where(fn($q) =>
                $q->where(fn($i) => $i->whereNull('reseller_id')->whereIn('zone_id', $sz))
                  ->orWhere(fn($i) => $i->whereNotNull('reseller_id')->whereIn('reseller_id', $sr))
            ))
            ->with('zone:id,name')
            ->orderBy('name')->get(['id', 'name', 'customer_id', 'whatsapp', 'reseller_id', 'zone_id']);
        $technicians   = \App\Support\Features\Branch\BranchStaff::arrangeForUser(User::ispTeknisi(['id', 'name'])); // MULTI CABANG: teknisi cabang aktif di atas
        $resellers     = \App\Models\Reseller::safeMode()->orderBy('name')->get(['id', 'name']);
        $complaintTypes = ComplaintType::where('is_active', true)->orderBy('name')->get(['id', 'name', 'color']);

        return view('tickets.index', compact('tickets', 'customers', 'technicians', 'resellers', 'complaintTypes', 'isTechnician'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id'       => 'nullable|exists:customers,id',
            'reseller_id'       => 'nullable|exists:resellers,id',
            'complaint_type_id' => 'nullable|exists:complaint_types,id',
            'title'             => 'required|string|max:200',
            'description'       => 'nullable|string',
            'priority'          => 'required|in:low,medium,high,critical',
            'technician_ids'    => 'nullable|array',
            'technician_ids.*'  => 'exists:users,id',
        ]);

        $techIds = $data['technician_ids'] ?? [];
        unset($data['technician_ids']);

        // Auto-isi reseller_id dari customer kalau kosong
        if (empty($data['reseller_id']) && !empty($data['customer_id'])) {
            $custResellerId = Customer::where('id', $data['customer_id'])->value('reseller_id');
            if ($custResellerId) $data['reseller_id'] = $custResellerId;
        }

        $this->guardTeknisiScope($techIds, $data['reseller_id'] ?? null);

        // Auto-assign: pick technician with fewest open/in_progress tickets
        // (hanya dari teknisi yang boleh untuk tiket ini — teknisi mitra tidak untuk tiket ISP).
        if ($request->boolean('auto_assign') && empty($techIds)) {
            $tech = User::roleInsensitive(User::TEKNISI_ROLE)
                ->whereIn('id', \App\Support\Features\Branch\BranchStaff::preferred(User::assignableTeknisi(['id'], !empty($data['reseller_id']) ? (int) $data['reseller_id'] : null), \App\Support\Features\Branch\BranchStaff::branchIdForCustomer($data['customer_id'] ?? null))->pluck('id')) // MULTI CABANG
                ->where('is_active', true)
                ->withCount(['tickets as active_tickets_count' => fn($q) => $q->whereIn('status', ['open', 'in_progress'])])
                ->orderBy('active_tickets_count')
                ->orderBy('name')
                ->first();
            if ($tech) $techIds = [$tech->id];
        }

        $data['ticket_number'] = Ticket::generateNumber();
        $data['created_by']    = auth()->id();
        $data['status']        = 'open';

        $ticket = Ticket::create($data);
        if ($techIds) $ticket->syncTechnicians($techIds);

        // Notifikasi WhatsApp ke pelanggan + teknisi HANYA bila admin menekan tombol
        // "Buat & Kirim Notifikasi" (send_notification=1). Tombol "Buat Tiket" biasa tidak mengirim.
        // sendTicketNotification() aman dipanggil meski belum ada teknisi (loop kosong).
        $sendNotif = $request->boolean('send_notification');
        if ($sendNotif && setting('whatsapp_enabled')) {
            try {
                $ticket->load(['customer.package', 'customer.zone', 'customer.oltDevice', 'customer.odp', 'complaintType', 'technicians']);
                app(\App\Services\WhatsappService::class)->sendTicketNotification($ticket);
            } catch (\Throwable $e) {
                \Log::warning('Ticket WA notif gagal: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);
            }
        }
        if (!$techIds) \App\Support\Features\Dispatch\SmartDispatch::autoAssign($ticket); // SMART DISPATCH (dispatch_auto_assign, aman bila gagal)

        // Notif in-app ke admin + teknisi yang ditugaskan.
        // Admin tidak punya route tickets.show — arahkan ke index. Teknisi punya tickets.show
        // di portal-nya sendiri (tetap bisa klik dari notif bell mereka).
        app(\App\Services\AppNotificationService::class)->notifyTicketCreated(
            $ticket,
            route('tickets.index')
        );

        $msg = "Tiket {$ticket->ticket_number} berhasil dibuat.";
        if ($sendNotif) {
            $msg .= setting('whatsapp_enabled')
                ? ' Notifikasi WhatsApp dikirim ke pelanggan & teknisi.'
                : ' (Notifikasi WhatsApp tidak aktif, jadi tidak dikirim.)';
        }
        return back()->with('success', $msg);
    }

    public function update(Request $request, Ticket $ticket)
    {
        $user         = auth()->user();
        $isTechnician = $this->developerRoleContext->hasRole($user, 'Teknisi');

        if ($isTechnician) {
            $data = $request->validate([
                'status'           => 'required|in:open,in_progress,resolved,closed',
                'technician_notes' => 'nullable|string',
                'photo_progress_1' => 'nullable|image|max:5120',
                'photo_progress_2' => 'nullable|image|max:5120',
            ]);
            if ($data['status'] === 'resolved' && !$ticket->resolved_at) {
                $data['resolved_at'] = now();
                $data['resolved_by'] = auth()->id();
            }
            if ($data['status'] === 'closed' && !$ticket->closed_at) {
                if ($msg = $this->installationCloseBlockedReason($ticket)) {
                    return back()->with('error', $msg);
                }
                $data['closed_at'] = now();
                // Bila ditutup langsung tanpa pernah "resolved", catat penutup sbg resolver.
                if (!$ticket->resolved_by) { $data['resolved_by'] = auth()->id(); $data['resolved_at'] = $ticket->resolved_at ?? now(); }
            }
        } else {
            $data = $request->validate([
                'customer_id'       => 'nullable|exists:customers,id',
                'reseller_id'       => 'nullable|exists:resellers,id',
                'complaint_type_id' => 'nullable|exists:complaint_types,id',
                'title'             => 'required|string|max:200',
                'description'       => 'nullable|string',
                'priority'          => 'required|in:low,medium,high,critical',
                'status'            => 'required|in:open,in_progress,resolved,closed',
                'technician_ids'    => 'nullable|array',
                'technician_ids.*'  => 'exists:users,id',
                'technician_notes'  => 'nullable|string',
                'photo_progress_1'  => 'nullable|image|max:5120',
                'photo_progress_2'  => 'nullable|image|max:5120',
            ]);
            if ($data['status'] === 'resolved' && !$ticket->resolved_at) {
                $data['resolved_at'] = now();
                $data['resolved_by'] = auth()->id();
            }
            if ($data['status'] === 'closed' && !$ticket->closed_at) {
                // Admin boleh tutup tanpa foto lapangan lengkap (cek hanya untuk teknisi).
                $data['closed_at'] = now();
                if (!$ticket->resolved_by) { $data['resolved_by'] = auth()->id(); $data['resolved_at'] = $ticket->resolved_at ?? now(); }
            }
            // Sinkron penugasan (teknisi + reseller) HANYA bila form edit lengkap yang
            // mengirim technician_ids/reseller_id. BUG lama: quick-status (hanya kirim
            // status+catatan) masuk sini juga → sync([]) MENGHAPUS semua teknisi &
            // reseller di-null-kan → di Laporan Selesai nama teknisi hilang.
            if ($request->has('technician_ids') || $request->has('reseller_id')) {
                $techIds     = $data['technician_ids'] ?? [];
                $this->guardTeknisiScope($techIds, $request->has('reseller_id') ? ($data['reseller_id'] ?? null) : $ticket->reseller_id);
                $prevTechIds = $ticket->technicians()->pluck('users.id')->all();
                $newTechIds  = array_diff($techIds, $prevTechIds);
                $ticket->syncTechnicians($techIds);

                // reseller_id hanya diubah bila request memang mengirimnya (termasuk kosong
                // = dihapus user; validate() tetap menyertakan key-nya). BUG lama: hanya kirim
                // technician_ids → reseller_id di-null-kan → tiket reseller jadi tiket ISP.

                // Auto-kirim WA ke teknisi yang baru ditambahkan
                if (!empty($newTechIds)) {
                    $ticket->load(['customer.package', 'customer.zone', 'customer.oltDevice', 'customer.odp', 'complaintType', 'technicians', 'prospect.package', 'prospect.zone']);
                    app(\App\Services\WhatsappService::class)->sendTicketTechNotification($ticket, $newTechIds);
                }
            }
            unset($data['technician_ids']);
        }

        foreach (['photo_progress_1', 'photo_progress_2'] as $field) {
            if ($request->hasFile($field)) {
                if ($ticket->$field) {
                    \Storage::disk('public')->delete($ticket->$field);
                }
                $data[$field] = $this->storeUpload($request->file($field), 'tickets/progress');
            } else {
                unset($data[$field]);
            }
        }

        $prevStatus = $ticket->status;
        $ticket->update($data);

        // Notifikasi ke pelanggan jika status berubah
        if ($ticket->customer_id && isset($data['status']) && $data['status'] !== $prevStatus) {
            try {
                $url = route('pelanggan.tickets.show', $ticket->id);
                app(AppNotificationService::class)->notifyCustomerTicketStatus(
                    $ticket->customer_id, $ticket->ticket_number, $data['status'], $url
                );
            } catch (\Throwable) {}
        }

        return back()->with('success', "Tiket {$ticket->ticket_number} berhasil diperbarui.");
    }

    public function addProgress(Request $request, Ticket $ticket)
    {
        $request->validate([
            'message' => 'required|string|max:1000',
        ], ['message.required' => 'Isi progress wajib diisi.']);

        $user         = auth()->user();
        $isTechnician = app(\App\Services\DeveloperRoleContextService::class)->hasRole($user, 'Teknisi');

        TicketProgress::create([
            'ticket_id'  => $ticket->id,
            'actor_type' => $isTechnician ? 'technician' : 'admin',
            'actor_id'   => $user->id,
            'actor_name' => $user->name,
            'message'    => $request->message,
        ]);

        // Notifikasi ke pelanggan jika tiket berasal dari pelanggan
        if ($ticket->customer_id) {
            try {
                $url = route('pelanggan.tickets.show', $ticket->id);
                app(AppNotificationService::class)->notifyCustomerProgress(
                    $ticket->customer_id, $ticket->ticket_number, $user->name, $url
                );
            } catch (\Throwable) {}
        }

        return back()->with('success', 'Progress berhasil ditambahkan.');
    }

    public function notifyTech(Ticket $ticket)
    {
        $ticket->load(['customer.package', 'customer.zone', 'customer.oltDevice', 'customer.odp', 'complaintType', 'technicians', 'prospect.package', 'prospect.zone']);
        app(\App\Services\WhatsappService::class)->sendTicketTechNotification($ticket);
        return back()->with('success', "Notifikasi WhatsApp ke teknisi tiket {$ticket->ticket_number} berhasil dikirim.");
    }

    public function notifyCustomer(Ticket $ticket)
    {
        $ticket->load(['customer.package', 'customer.zone', 'customer.oltDevice', 'customer.odp', 'complaintType', 'technicians', 'prospect.package', 'prospect.zone']);
        app(\App\Services\WhatsappService::class)->sendTicketCustomerNotification($ticket);
        return back()->with('success', "Notifikasi WhatsApp ke pelanggan tiket {$ticket->ticket_number} berhasil dikirim.");
    }

    public function destroy(Ticket $ticket)
    {
        $number   = $ticket->ticket_number;
        $type     = $ticket->type;
        $prospect = $ticket->prospect;

        try {
            $ticket->delete();
        } catch (\Throwable $e) {
            return back()->with('error', "Gagal hapus tiket {$number}: " . $e->getMessage());
        }

        // Untuk tiket pemasangan dengan prospect: kembalikan prospect ke status 'approved'
        // supaya bisa di-ticketed ulang oleh admin/reseller (kalau prospect masih ada).
        if ($type === 'pemasangan' && $prospect && in_array($prospect->status, ['ticketed', 'in_progress'])) {
            $prospect->update(['status' => 'approved', 'technician_id' => null]);
            return back()->with('success', "Tiket {$number} dihapus. Calon pelanggan {$prospect->name} dikembalikan ke status 'approved'.");
        }

        return back()->with('success', "Tiket {$number} berhasil dihapus.");
    }

    public function pendingTicket(Ticket $ticket)
    {
        $prospect = $ticket->prospect;
        $number   = $ticket->ticket_number;

        $ticket->delete();

        if ($prospect) {
            // Pending tiket → pindahkan calon pelanggan ke daftar Pelanggan Pending (on_hold),
            // bukan kembali ke antrian pelanggan baru.
            $prospect->update([
                'status'        => 'on_hold',
                'technician_id' => null,
            ]);

            return redirect()->route('prospects.pending')
                ->with('success', "Tiket {$number} dibatalkan. {$prospect->name} dipindahkan ke Pelanggan Pending.");
        }

        return back()->with('success', "Tiket {$number} dibatalkan.");
    }

    public function bulkDelete(Request $request)
    {
        $request->validate(['ids' => 'required|array', 'ids.*' => 'exists:tickets,id']);
        $count = Ticket::whereIn('id', $request->ids)->delete();
        return back()->with('success', "{$count} tiket berhasil dihapus.");
    }

    public function bulkDeleteInstallation(Request $request)
    {
        $request->validate(['ids' => 'required|array', 'ids.*' => 'exists:tickets,id']);
        $count = Ticket::whereIn('id', $request->ids)->where('type', 'pemasangan')->delete();
        return back()->with('success', "{$count} tiket pemasangan berhasil dihapus.");
    }

    /** Halaman detail Tiket Gangguan (menggantikan modal popup). */
    public function troubleShow(Ticket $ticket)
    {
        abort_if($ticket->type === 'pemasangan', 404, 'Gunakan halaman tiket pemasangan.');
        $ticket->load([
            'customer.package', 'customer.zone', 'customer.oltDevice', 'customer.odp', 'customer.mikrotikDevice',
            'complaintType', 'repairTypes', 'technicians', 'createdBy', 'resolvedBy',
            'progresses',
        ]);
        // Data untuk form edit admin (teknisi & jenis gangguan).
        $technicians    = \App\Support\Features\Branch\BranchStaff::arrange(User::assignableTeknisi(['id', 'name'], $ticket->reseller_id ? (int) $ticket->reseller_id : null), \App\Support\Features\Branch\BranchStaff::branchIdForTicket($ticket)); // MULTI CABANG
        $complaintTypes = ComplaintType::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        return view('tickets.trouble-show', compact('ticket', 'technicians', 'complaintTypes'));
    }

    public function installationShow(Ticket $ticket)
    {
        $ticket->load(['prospect.zone', 'prospect.package', 'prospect.odp', 'prospect.sales', 'prospect.createdBy', 'prospect.approvedBy', 'prospect.mikrotikDevice', 'prospect.oltDevice', 'technicians', 'createdBy', 'resolvedBy']);

        $odps = Odp::active()->whereNotNull('latitude')->whereNotNull('longitude')
            ->withCount('customers')
            ->get(['id', 'name', 'latitude', 'longitude', 'capacity'])
            ->map(fn($o) => [
                'id'       => $o->id,
                'name'     => $o->name,
                'lat'      => $o->latitude,
                'lng'      => $o->longitude,
                'capacity' => $o->capacity,
                'used'     => $o->customers_count,
            ]);

        $mikrotikDevices = MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get(['id', 'name']);
        $oltDevices      = OltDevice::where('is_active', true)->orderBy('name')->get(['id', 'name', 'device_type']);
        $vlans           = Vlan::where('is_active', true)->orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);
        $zones           = Zone::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $packages        = Package::where('is_active', true)->orderBy('name')->get(['id', 'name']);

        // Barang yang sudah dipasang teknisi untuk tiket ini (InventoryTransaction 'out'
        // ber-notes ref tiket, terkait Customer/ProspectCustomer). Sama seperti sisi teknisi.
        $installedItems = \App\Models\InventoryTransaction::with(['item.category', 'creator'])
            ->where('notes', 'like', '%' . $ticket->ticket_number . '%')
            ->where(function ($q) use ($ticket) {
                if ($ticket->customer_id) {
                    $q->orWhere(fn($qq) => $qq->where('related_type', \App\Models\Customer::class)->where('related_id', $ticket->customer_id));
                }
                if ($ticket->prospect_id) {
                    $q->orWhere(fn($qq) => $qq->where('related_type', \App\Models\ProspectCustomer::class)->where('related_id', $ticket->prospect_id));
                }
            })
            ->latest('id')
            ->get();

        return view('tickets.installation-show', compact('ticket', 'odps', 'mikrotikDevices', 'oltDevices', 'vlans', 'zones', 'packages', 'installedItems'));
    }

    /**
     * AJAX (admin): cek status PPPoE pelanggan/calon pelanggan tiket ini di MikroTik —
     * online (sesi aktif) atau tidak. Mirip TeknisiPortalController::ticketPppoeStatus.
     */
    public function installationPppoeStatus(Ticket $ticket)
    {
        $entity   = $ticket->customer ?? $ticket->prospect;
        $username = $entity?->pppoe_username;
        if (!$username) {
            return response()->json(['online' => false, 'available' => false]);
        }

        // Status dari RADIUS (radacct) bila aktif; fallback MikroTik bila off/error.
        $radius = app(\App\Services\RadiusService::class);
        if ($radius->enabled()) {
            $st = $radius->userStatus($username);
            if ($st['available']) return response()->json($st + ['source' => 'radius']);
        }

        $service  = new MikrotikService();
        $deviceId = $entity->mikrotik_device_id ?? null;
        $devices  = $deviceId
            ? MikrotikDevice::where('id', $deviceId)->where('is_active', true)->get()
            : MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->get();

        foreach ($devices as $device) {
            try {
                if (!$service->connect($device)) continue;
                $s      = $service->getActivePppoeSession($username);
                $secret = $service->getPppSecretInfo($username);
                $service->disconnect();

                if ($s) {
                    return response()->json([
                        'online'    => true,
                        'available' => true,
                        'address'   => $s['address'] ?? null,
                        'uptime'    => $s['uptime']  ?? null,
                        'caller'    => $s['caller-id'] ?? null,
                    ]);
                }
                if ($secret) {
                    return response()->json([
                        'online'    => false,
                        'available' => true,
                        'last_disconnect_reason' => $secret['last_disconnect_reason'] ?? null,
                        'last_logged_out'        => $secret['last_logged_out'] ?? null,
                    ]);
                }
            } catch (\Throwable) {}
        }

        return response()->json(['online' => false, 'available' => false]);
    }

    public function updateTechnicalData(Request $request, Ticket $ticket)
    {
        $prospect = $ticket->prospect;
        abort_if(!$prospect, 404);

        // MikroTik tak wajib bila RADIUS aktif (pelanggan bisa auth ke RADIUS pusat).
        $mtRule = setting('radius_enabled', '0') === '1' ? 'nullable' : 'required';
        $validated = $request->validate([
            'pppoe_username'    => 'nullable|string|max:100',
            'pppoe_password'    => 'nullable|string|max:100',
            'ip_address'        => 'nullable|ip',
            'modem_sn'          => 'nullable|string|max:100',
            'mikrotik_device_id'=> $mtRule . '|exists:mikrotik_devices,id',
            'olt_device_id'     => 'nullable|exists:olt_devices,id',
            'olt_type'          => 'nullable|in:gpon,epon',
            'olt_port'          => 'nullable|string|max:50',
            'olt_ont_id'        => 'nullable|string|max:50',
            'vlan'              => 'nullable|integer|min:1|max:4094',
            'user_vlan'         => 'nullable|integer|min:1|max:4094',
            'odp_id'            => 'nullable|exists:odps,id',
        ], [
            'mikrotik_device_id.required' => 'MikroTik Device wajib dipilih.',
        ]);

        $oldUser = trim((string) $prospect->pppoe_username);
        $prospect->update($validated);

        // Auto-sinkron ke RADIUS: tulis/update secret sesuai data teknis terbaru (idempoten).
        // Bila username PPPoE berubah, hapus entri lama agar tak ada secret yatim.
        $msg = 'Data teknis berhasil diperbarui.';
        try {
            $radius = app(\App\Services\RadiusService::class);
            if ($radius->enabled()) {
                $newUser = trim((string) $prospect->pppoe_username);
                if ($oldUser !== '' && $oldUser !== $newUser) {
                    $radius->deleteUserByUsername($oldUser);
                    try { $radius->disconnectUser($oldUser); } catch (\Throwable) {}
                }
                if ($newUser !== '' && !empty($prospect->pppoe_password)) {
                    $radius->provision($newUser, (string) $prospect->pppoe_password,
                        $prospect->package_id, $prospect->reseller_id, 'mysql', false, 'edit-teknis-ticket=' . $ticket->id);
                    $msg .= ' Secret RADIUS ikut diperbarui.';
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[TicketController] updateTechnicalData RADIUS sync: ' . $e->getMessage());
        }

        return redirect()->route('installation-tickets.show', $ticket)->with('success', $msg);
    }

    /**
     * Sinkron ke RADIUS dari data teknis tiket: tulis/update secret PPPoE (sesuai paket)
     * ke database RADIUS LALU kick sesi aktif agar re-auth dengan profil terbaru.
     * Tombol "Sync RADIUS" di card Data Teknis.
     */
    public function syncTechnicalRadius(Ticket $ticket)
    {
        $prospect = $ticket->prospect;
        abort_if(!$prospect, 404);

        $username = trim((string) $prospect->pppoe_username);
        if ($username === '') {
            return back()->with('error', 'PPPoE Username belum diisi. Simpan data teknis dulu.');
        }
        if (empty($prospect->pppoe_password)) {
            return back()->with('error', 'PPPoE Password belum diisi.');
        }

        $radius = app(\App\Services\RadiusService::class);
        if (!$radius->enabled()) {
            return back()->with('error', 'Integrasi RADIUS belum diaktifkan di Pengaturan.');
        }

        try {
            $radius->provision($username, (string) $prospect->pppoe_password,
                $prospect->package_id, $prospect->reseller_id, 'mysql', false, 'sync-radius-ticket=' . $ticket->id);
            $kicked = 0;
            try { $kicked = (int) $radius->disconnectUser($username); } catch (\Throwable) {}
            $note = $kicked > 0 ? " Sesi aktif di-kick ({$kicked}) — akan tersambung ulang dengan profil terbaru." : ' (tidak ada sesi aktif untuk di-kick).';
            return back()->with('success', "Secret PPPoE '{$username}' disinkron ke RADIUS." . $note);
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal sinkron RADIUS: ' . $e->getMessage());
        }
    }

    /**
     * Sinkron PPPoE ke MikroTik dari data teknis tiket pemasangan: tulis /ppp/secret
     * (username = PPPoE id, password, profile = mikrotik_profile paket calon pelanggan).
     * Tanpa mengaktifkan pelanggan — hanya push secret ke router terpilih.
     */
    public function syncTechnicalMikrotik(Ticket $ticket)
    {
        $prospect = $ticket->prospect;
        abort_if(!$prospect, 404);

        $username = trim((string) $prospect->pppoe_username);
        if ($username === '') {
            return back()->with('error', 'PPPoE Username belum diisi. Simpan data teknis dulu.');
        }
        if (empty($prospect->mikrotik_device_id)) {
            return back()->with('error', 'MikroTik Device belum dipilih pada data teknis.');
        }
        $device = MikrotikDevice::find($prospect->mikrotik_device_id);
        if (!$device) {
            return back()->with('error', 'MikroTik Device tidak ditemukan.');
        }

        $profile = $prospect->package?->mikrotik_profile ?: 'default';
        // MikroTik use_radius → secret dikelola RADIUS; JANGAN push /ppp/secret (bentrok).
        if ($device->use_radius) {
            return back()->with('success', "MikroTik {$device->name} memakai RADIUS — secret PPPoE dikelola RADIUS, tidak perlu push ke MikroTik.");
        }
        $svc = new MikrotikService();
        if (!$svc->connect($device)) {
            return back()->with('error', 'Gagal konek ke MikroTik ' . $device->name . ': ' . ($svc->getLastError() ?? 'tidak diketahui'));
        }
        try {
            $ok = $svc->addPPPoEUser(
                $username,
                (string) ($prospect->pppoe_password ?? ''),
                $profile,
                'pppoe',
                $prospect->name ?? '',
                $prospect->reseller_id ? (int) $prospect->reseller_id : null
            );
        } finally {
            $svc->disconnect();
        }

        if (!$ok) {
            return back()->with('error', 'Gagal menulis PPPoE secret ke MikroTik: ' . ($svc->getLastError() ?? 'tidak diketahui'));
        }

        \App\Services\ActivityLogger::log('ticket', 'sync_mikrotik',
            "Sinkron PPPoE {$username} (profile {$profile}) ke MikroTik {$device->name} dari tiket {$ticket->ticket_number}");

        return back()->with('success', "PPPoE '{$username}' berhasil disinkron ke MikroTik {$device->name} (profile: {$profile}).");
    }

    public function updateProspectData(Request $request, Ticket $ticket)
    {
        $prospect = $ticket->prospect;
        abort_if(!$prospect, 404);

        $validated = $request->validate([
            'name'      => 'required|string|max:100',
            'whatsapp'  => 'nullable|string|max:20',
            'email'     => 'nullable|email|max:100',
            'id_card'   => 'nullable|string|max:30',
            'zone_id'   => 'nullable|exists:zones,id',
            'package_id'=> 'nullable|exists:packages,id',
            'address'   => 'nullable|string|max:500',
            'latitude'  => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'notes'     => 'nullable|string|max:1000',
        ]);

        $prospect->update($validated);

        return redirect()->route('installation-tickets.show', $ticket)
            ->with('success', 'Data pelanggan berhasil diperbarui.');
    }

    public function uploadProspectPhotos(Request $request, Ticket $ticket)
    {
        $prospect = $ticket->prospect;
        abort_if(!$prospect, 404);

        $request->validate([
            'id_card_photo' => 'nullable|image|max:5120',
            'house_photo'   => 'nullable|image|max:5120',
            'htp_photo'     => 'nullable|image|max:5120',
        ]);

        $data = [];

        if ($request->hasFile('id_card_photo')) {
            if ($prospect->id_card_photo) {
                \Storage::disk('public')->delete($prospect->id_card_photo);
            }
            $data['id_card_photo'] = $this->storeProspectPhoto($request->file('id_card_photo'), 'prospects/ktp');
        }

        if ($request->hasFile('house_photo')) {
            if ($prospect->house_photo) {
                \Storage::disk('public')->delete($prospect->house_photo);
            }
            $data['house_photo'] = $this->storeProspectPhoto($request->file('house_photo'), 'prospects/rumah');
        }

        if ($request->hasFile('htp_photo')) {
            if ($prospect->htp_photo) {
                \Storage::disk('public')->delete($prospect->htp_photo);
            }
            $data['htp_photo'] = $this->storeProspectPhoto($request->file('htp_photo'), 'prospects/htp');
        }

        if (!empty($data)) {
            $prospect->update($data);
        }

        return back()->with('success', 'Foto berhasil diperbarui.');
    }

    private function storeProspectPhoto(\Illuminate\Http\UploadedFile $file, string $folder): string
    {
        return $this->compressAndStore($file, $folder, 1280, 82, 'public');
    }

    public function installationIndex(Request $request)
    {
        $isTechnician = $this->developerRoleContext->hasRole(auth()->user(), 'Teknisi');

        // `customer` di-eager-load untuk data teknis mode "Technical" (PPPoE + redaman);
        // tanpa ini ticketTechInfo() memicu N+1 saat membaca pelanggan hasil aktivasi.
        $q = Ticket::with(['prospect.package', 'prospect.zone', 'technicians', 'reseller', 'createdBy', 'customer'])
            ->where('type', 'pemasangan')
            ->whereNull('closed_at')
            ->whereNull('reseller_id')
            ->latest();
        \App\Support\Features\Branch\BranchAccess::applyToTickets($q); // MULTI CABANG

        if ($isTechnician) {
            $q->whereHas('technicians', fn($t) => $t->where('users.id', auth()->id()));
        }

        if ($request->search) {
            $s = trim((string) $request->search);
            $q->where(function ($query) use ($s) {
                $query->where('ticket_number', 'like', "%{$s}%")
                      ->orWhere('title', 'like', "%{$s}%")
                      ->orWhereHas('prospect', fn($p) => $p->where('name', 'like', "%{$s}%")
                          ->orWhere('whatsapp', 'like', "%{$s}%"))
                      // Pemasangan bisa sudah punya customer (hasil aktivasi) → cari juga nama/ID/WA-nya.
                      ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$s}%")
                          ->orWhere('customer_id', 'like', "%{$s}%")
                          ->orWhere('whatsapp', 'like', "%{$s}%"))
                      // Cari juga berdasarkan nama teknisi yang ditugaskan.
                      ->orWhereHas('technicians', fn($t) => $t->where('users.name', 'like', "%{$s}%"));
            });
        }
        if ($request->status) $q->where('status', $request->status);
        // Filter bulan (Y-m) berdasarkan tanggal tiket dibuat.
        if ($request->filled('month')) {
            $q->whereYear('created_at', substr($request->month, 0, 4))
              ->whereMonth('created_at', substr($request->month, 5, 2));
        }

        $perPage         = in_array((int)$request->per_page, [10, 25, 50, 100]) ? (int)$request->per_page : 10;
        $tickets         = $q->paginate($perPage)->withQueryString();
        $technicians     = \App\Support\Features\Branch\BranchStaff::arrangeForUser(User::ispTeknisi(['id', 'name'])); // MULTI CABANG: teknisi cabang aktif di atas
        $resellers       = \App\Models\Reseller::safeMode()->orderBy('name')->get(['id', 'name']);
        $mikrotikDevices = MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get(['id', 'name']);
        $oltDevices      = OltDevice::where('is_active', true)->orderBy('name')->get(['id', 'name', 'device_type']);

        $defaultBillingDate = (int) Setting::get('default_billing_date', 1);
        $vlans              = Vlan::where('is_active', true)->orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);
        $odps               = Odp::active()->orderBy('name')->get(['id', 'name', 'capacity']);
        $techInfo           = $this->ticketTechInfo($tickets);

        return view('tickets.installation', compact('tickets', 'technicians', 'resellers', 'mikrotikDevices', 'oltDevices', 'defaultBillingDate', 'vlans', 'odps', 'isTechnician', 'techInfo'));
    }

    /**
     * Data teknis per tiket untuk kolom mode "Technical" di daftar tiket pemasangan
     * (aktif maupun yang sudah selesai): username PPPoE + redaman (rx_power) ONU.
     *
     * Sumber data: pelanggan hasil aktivasi bila tiketnya sudah punya customer_id,
     * kalau belum pakai calon pelanggan (prospect) — keduanya menyimpan
     * pppoe_username + olt_device_id/olt_port/olt_ont_id.
     *
     * Redaman diambil dari OnuData (pin ke DB `mysql`/shared) yang ditaut lewat
     * olt_device_id + port + onu_id. Query-nya DIPERSEMPIT di SQL dengan whereIn
     * ketiga kolom supaya tidak menarik seluruh baris ONU milik OLT yang muncul
     * di halaman ini.
     *
     * @param  iterable  $tickets  tiket pada halaman ini saja
     * @return array<int, array{pppoe:?string, rx:?float, olt:?string, port:?string}>
     */
    private function ticketTechInfo($tickets): array
    {
        $out         = [];
        $keyByTicket = [];
        $deviceIds   = [];
        $ports       = [];
        $ontIds      = [];

        foreach ($tickets as $t) {
            // Pelanggan aktif lebih otoritatif daripada prospect (nilai bisa berubah
            // setelah aktivasi, mis. PPPoE disesuaikan atau ONU dipindah port).
            $src = $t->customer ?: $t->prospect;
            if (!$src) continue;

            $out[$t->id] = [
                'pppoe' => filled($src->pppoe_username) ? $src->pppoe_username : null,
                'rx'    => null,
                'olt'   => null,
                'port'  => null,
            ];

            if (!$src->olt_device_id || !filled($src->olt_port) || !filled($src->olt_ont_id)) continue;

            $out[$t->id]['port'] = $src->olt_port . ':' . $src->olt_ont_id;
            $keyByTicket[$t->id] = $src->olt_device_id . '|' . $src->olt_port . '|' . $src->olt_ont_id;
            $deviceIds[] = $src->olt_device_id;
            $ports[]     = $src->olt_port;
            $ontIds[]    = $src->olt_ont_id;
        }

        if (empty($keyByTicket)) return $out;

        $deviceIds = array_values(array_unique($deviceIds));
        $oltNames  = OltDevice::whereIn('id', $deviceIds)->pluck('name', 'id');

        $onus = \App\Models\OnuData::whereIn('olt_device_id', $deviceIds)
            ->whereIn('port',   array_values(array_unique($ports)))
            ->whereIn('onu_id', array_values(array_unique($ontIds)))
            ->get(['olt_device_id', 'port', 'onu_id', 'rx_power'])
            ->keyBy(fn($o) => $o->olt_device_id . '|' . $o->port . '|' . $o->onu_id);

        foreach ($keyByTicket as $tid => $key) {
            $dev = (int) explode('|', $key)[0];
            $out[$tid]['olt'] = $oltNames[$dev] ?? ('OLT#' . $dev);
            $out[$tid]['rx']  = $onus->get($key)?->rx_power;
        }

        return $out;
    }

    /* ===================== TIKET SURVEI ===================== */

    /** Daftar Tiket Survei (type='survei') yang masih aktif. */
    public function surveyIndex(Request $request)
    {
        $isTechnician = $this->developerRoleContext->hasRole(auth()->user(), 'Teknisi');

        $q = Ticket::with(['prospect.package', 'prospect.zone', 'technicians', 'createdBy'])
            ->where('type', 'survei')
            ->whereNull('closed_at')
            ->latest();
        \App\Support\Features\Branch\BranchAccess::applyToTickets($q); // MULTI CABANG

        if ($isTechnician) {
            $q->whereHas('technicians', fn($t) => $t->where('users.id', auth()->id()));
        }

        if ($request->search) {
            $s = trim((string) $request->search);
            $q->where(function ($query) use ($s) {
                $query->where('ticket_number', 'like', "%{$s}%")
                      ->orWhere('title', 'like', "%{$s}%")
                      ->orWhereHas('prospect', fn($p) => $p->where('name', 'like', "%{$s}%")
                          ->orWhere('whatsapp', 'like', "%{$s}%"))
                      ->orWhereHas('technicians', fn($t) => $t->where('users.name', 'like', "%{$s}%"));
            });
        }
        if ($request->status) $q->where('status', $request->status);

        $perPage     = in_array((int)$request->per_page, [10, 25, 50, 100]) ? (int)$request->per_page : 10;
        $tickets     = $q->paginate($perPage)->withQueryString();
        $technicians = User::ispTeknisi(['id', 'name']);

        return view('tickets.survey', compact('tickets', 'technicians', 'isTechnician'));
    }

    /** Detail Tiket Survei: data calon pelanggan + jadwal teknisi + form hasil survei. */
    public function surveyShow(Ticket $ticket)
    {
        abort_unless($ticket->type === 'survei', 404, 'Bukan tiket survei.');
        $ticket->load(['prospect.zone', 'prospect.package', 'prospect.odp', 'prospect.sales', 'prospect.createdBy', 'technicians', 'createdBy']);

        // Teknisi hanya boleh membuka tiket yang ditugaskan padanya.
        $isTechnician = $this->developerRoleContext->hasRole(auth()->user(), 'Teknisi');
        if ($isTechnician) {
            abort_unless($ticket->technicians->contains('id', auth()->id()), 403);
        }

        $odps = Odp::active()->whereNotNull('latitude')->whereNotNull('longitude')
            ->withCount('customers')
            ->get(['id', 'name', 'latitude', 'longitude', 'capacity'])
            ->map(fn($o) => [
                'id'       => $o->id,
                'name'     => $o->name,
                'lat'      => $o->latitude,
                'lng'      => $o->longitude,
                'capacity' => $o->capacity,
                'used'     => $o->customers_count,
            ]);
        $technicians = \App\Support\Features\Branch\BranchStaff::arrange(User::assignableTeknisi(['id', 'name'], $ticket->reseller_id ? (int) $ticket->reseller_id : null), \App\Support\Features\Branch\BranchStaff::branchIdForTicket($ticket)); // MULTI CABANG

        return view('tickets.survey-show', compact('ticket', 'odps', 'technicians', 'isTechnician'));
    }

    /** Simpan hasil survei lapangan (foto ODP/Jalur/Rumah/Output ODP + kendala). */
    public function uploadSurveyResult(Request $request, Ticket $ticket)
    {
        abort_unless($ticket->type === 'survei', 404, 'Bukan tiket survei.');

        $request->validate([
            'survey_photo_odp'        => 'nullable|image|max:5120',
            'survey_photo_jalur'      => 'nullable|image|max:5120',
            'survey_photo_rumah'      => 'nullable|image|max:5120',
            'survey_photo_output_odp' => 'nullable|image|max:5120',
            'survey_notes'            => 'nullable|string|max:2000',
        ]);

        $data = [];
        foreach (['survey_photo_odp', 'survey_photo_jalur', 'survey_photo_rumah', 'survey_photo_output_odp'] as $field) {
            if ($request->hasFile($field)) {
                if ($ticket->$field) {
                    \Storage::disk('public')->delete($ticket->$field);
                }
                $data[$field] = $this->storeUpload($request->file($field), 'tickets/survey');
            }
        }
        if ($request->has('survey_notes')) {
            $data['survey_notes'] = $request->input('survey_notes');
        }

        // Tandai survei selesai bila sudah ada minimal satu hasil (foto/kendala).
        $data['surveyed_at'] = $ticket->surveyed_at ?? now();
        if ($ticket->status === 'open') {
            $data['status']      = 'resolved';
            $data['resolved_at'] = now();
            $data['resolved_by'] = auth()->id();
        }

        $ticket->update($data);

        return back()->with('success', 'Hasil survei berhasil disimpan.');
    }

    /** Arsipkan tiket survei yang sudah selesai (keluar dari daftar aktif). */
    public function completeSurvey(Ticket $ticket)
    {
        abort_unless($ticket->type === 'survei', 404, 'Bukan tiket survei.');

        $ticket->update([
            'closed_at'   => now(),
            'status'      => 'closed',
            'resolved_at' => $ticket->resolved_at ?? now(),
            'resolved_by' => $ticket->resolved_by ?? auth()->id(),
        ]);

        return redirect()->route('survey-tickets.index')
            ->with('success', "Tiket survei {$ticket->ticket_number} ditandai selesai.");
    }

    public function bulkDeleteSurvey(Request $request)
    {
        $request->validate(['ids' => 'required|array', 'ids.*' => 'exists:tickets,id']);
        $count = Ticket::whereIn('id', $request->ids)->where('type', 'survei')->delete();
        return back()->with('success', "{$count} tiket survei berhasil dihapus.");
    }

    /**
     * Survei layak pasang → dorong calon pelanggan ke Antrian Pelanggan Baru.
     * Meng-approve prospect (generate customer ID + PPPoE, sama seperti approve
     * biasa) lalu menutup tiket survei.
     */
    public function surveyToQueue(Request $request, Ticket $ticket)
    {
        abort_unless($ticket->type === 'survei', 404, 'Bukan tiket survei.');

        $prospect = $ticket->prospect;
        if (!$prospect) {
            return back()->with('error', 'Data calon pelanggan tidak ditemukan.');
        }
        if (!$ticket->surveyed_at) {
            return back()->with('error', 'Hasil survei belum dilengkapi. Isi hasil survei terlebih dahulu.');
        }

        // Approve prospect bila belum (mirror ProspectCustomerController@approve).
        if ($prospect->status === 'pending' || $prospect->status === 'on_hold') {
            $connectionType = $prospect->connection_type ?: 'pppoe';
            $update = [
                'status'          => 'approved',
                'connection_type' => $connectionType,
                'approved_by'     => auth()->id(),
                'approved_at'     => now(),
            ];
            if (!$prospect->suggested_customer_id) {
                $update['suggested_customer_id'] = Customer::generateId();
            }
            $customerId = $update['suggested_customer_id'] ?? $prospect->suggested_customer_id;

            if ($connectionType === 'pppoe') {
                if (!$prospect->pppoe_username) {
                    $pppoe = Customer::generatePppoe($customerId, $prospect->reseller_id);
                    $update['pppoe_username'] = $pppoe['username'];
                    $update['pppoe_password'] = $pppoe['password'];
                }
                $update['ip_address'] = null;
            } else {
                $update['pppoe_username'] = null;
                $update['pppoe_password'] = null;
            }

            $prospect->update($update);
        }

        // Tutup (arsipkan) tiket survei.
        $ticket->update([
            'closed_at'   => now(),
            'status'      => 'closed',
            'resolved_at' => $ticket->resolved_at ?? now(),
            'resolved_by' => $ticket->resolved_by ?? auth()->id(),
        ]);

        $route = $prospect->reseller_id
            ? ['customer-queue.index', ['from' => 'kemitraan']]
            : ['customer-queue.index', []];

        return redirect()->route($route[0], $route[1])
            ->with('success', "Survei {$ticket->ticket_number} selesai. {$prospect->name} dimasukkan ke Antrian Pelanggan Baru.");
    }

    public function updateTechnicians(Request $request, Ticket $ticket)
    {
        $request->validate([
            'technician_ids'   => 'nullable|array',
            'technician_ids.*' => 'exists:users,id',
        ]);

        $techIds     = $request->input('technician_ids', []);
        $this->guardTeknisiScope($techIds, $ticket->reseller_id);
        $prevTechIds = $ticket->technicians()->pluck('users.id')->all();
        $newTechIds  = array_diff($techIds, $prevTechIds);
        $ticket->syncTechnicians($techIds);

        // Auto-kirim WA ke teknisi yang baru ditambahkan
        if (!empty($newTechIds)) {
            $ticket->load(['customer.package', 'customer.zone', 'customer.oltDevice', 'customer.odp', 'complaintType', 'technicians', 'prospect.package', 'prospect.zone']);
            app(\App\Services\WhatsappService::class)->sendTicketTechNotification($ticket, $newTechIds);
        }

        return back()->with('success', "Teknisi tiket {$ticket->ticket_number} berhasil diperbarui.");
    }

    /**
     * Teknisi mitra hanya boleh ditugaskan ke tiket milik reseller-nya sendiri.
     * Tiket ISP (reseller kosong) menolak teknisi mitra; tiket mitra menolak teknisi
     * mitra lain. Teknisi ISP tetap boleh di tiket mitra (perilaku lama kemitraan).
     */
    private function guardTeknisiScope(array $techIds, $resellerId): void
    {
        $techIds = array_values(array_filter(array_map('intval', $techIds)));
        if (!$techIds) return;

        $mitra = array_intersect($techIds, User::teknisiMitraUserIds());
        if (!$mitra) return;

        $own = $resellerId
            ? User::assignableTeknisi(['id'], (int) $resellerId)->pluck('id')->map(fn ($v) => (int) $v)->all()
            : [];
        if (array_diff($mitra, $own)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'technician_ids' => $resellerId
                    ? 'Teknisi mitra lain tidak bisa ditugaskan ke tiket ini.'
                    : 'Teknisi mitra tidak bisa ditugaskan ke tiket ISP.',
            ]);
        }
    }

    public function generatePppoe(Request $request): JsonResponse
    {
        // Jika ada prospect_id, gunakan suggested_customer_id-nya agar PPPoE sinkron dengan ID pelanggan
        $customerId = null;
        if ($request->prospect_id) {
            $prospect   = \App\Models\ProspectCustomer::find($request->prospect_id);
            $customerId = $prospect?->suggested_customer_id;
        }
        return response()->json(Customer::generatePppoe($customerId));
    }

    public function activate(Request $request, Ticket $ticket)
    {
        $data = $request->validate([
            'pppoe_username'    => 'nullable|string|max:100',
            'pppoe_password'    => 'nullable|string|max:100',
            'ip_address'        => 'nullable|string|max:45',
            'netmask'           => 'nullable|string|max:45',
            'gateway'           => 'nullable|string|max:45',
            'dns'               => 'nullable|string|max:255',
            'modem_sn'          => 'nullable|string|max:100',
            // Pakai RADIUS → MikroTik tak wajib (atau mode RADIUS global).
            'use_radius'        => 'nullable|boolean',
            'mikrotik_device_id'=> ($request->boolean('use_radius') || setting('radius_global_mode', '0') === '1' ? 'nullable' : 'required') . '|exists:mikrotik_devices,id',
            'olt_device_id'     => 'nullable|exists:olt_devices,id',
            'olt_type'          => 'nullable|string|max:50',
            'olt_port'          => 'nullable|string|max:50',
            'olt_ont_id'        => 'nullable|string|max:50',
            'onu_name'          => 'nullable|string|max:64',
            'onu_type'          => 'nullable|string|max:100',
            'gemport'           => 'nullable|integer|min:0',
            'tcont'             => 'nullable|integer|min:0',
            'service_port'      => 'nullable|integer|min:0',
            'vport'             => 'nullable|integer|min:0',
            'service'           => 'nullable|integer|min:0',
            'vlan'              => 'nullable|integer',
            'user_vlan'         => 'nullable|integer',
            'olt_profile'       => 'nullable|string|max:64',
            'join_date'         => 'nullable|date',
            'odp_id'            => 'nullable|exists:odps,id',
        ], [
            'mikrotik_device_id.required' => 'MikroTik Device wajib dipilih (atau centang Pakai RADIUS).',
        ]);

        // Extract OLT command params before saving (not in prospect fillable)
        $onuType    = $data['onu_type'] ?? null;
        $onuName    = $data['onu_name'] ?? '';
        $gemport    = isset($data['gemport'])      ? (int)$data['gemport']      : null;
        $tcont      = isset($data['tcont'])        ? (int)$data['tcont']        : null;
        $servicePort= isset($data['service_port']) ? (int)$data['service_port'] : null;
        $vport      = isset($data['vport'])        ? (int)$data['vport']        : null;
        $vlan       = isset($data['vlan'])         ? (int)$data['vlan']         : null;
        $userVlan   = isset($data['user_vlan'])    ? (int)$data['user_vlan']    : null;
        $service    = isset($data['service'])      ? (int)$data['service']      : null;
        $oltProfile = $data['olt_profile'] ?? '';

        $data['billing_date'] = (int) Setting::get('default_billing_date', 1);

        // Pakai RADIUS → tak terkait MikroTik: kosongkan device & tandai flag.
        $data['use_radius'] = $request->boolean('use_radius');
        if ($data['use_radius']) $data['mikrotik_device_id'] = null;

        $prospect = $ticket->prospect;
        if ($prospect) {
            // Jangan timpa kredensial PPPoE prospect dengan nilai kosong bila checkbox
            // tidak dicentang (field ikut terkirim kosong) — pertahankan yang sudah ada.
            $saveData = $data;
            if (empty($saveData['pppoe_username'])) unset($saveData['pppoe_username']);
            if (empty($saveData['pppoe_password'])) unset($saveData['pppoe_password']);
            $prospect->update($saveData);
            $prospect->load('package');
        }

        $ticket->update(['activated_at' => now()]);

        $messages = ["Tiket {$ticket->ticket_number} berhasil diaktivasi."];
        $errors   = [];

        // ── Push ke Mikrotik ─────────────────────────────────────────────────
        $isStatic = ($prospect?->connection_type ?? '') === 'static';

        // Checkbox baru: "Sync MikroTik" (push PPPoE ke MikroTik) & "WAN PPPoE" OLT
        // (kirim OMCI WAN PPPoE ke OLT). Keduanya independen.
        $syncMikrotik = $request->boolean('sync_mikrotik');
        $oltWanPppoe  = $request->boolean('olt_wan_pppoe');

        if (!empty($data['mikrotik_device_id']) && ($isStatic || ($syncMikrotik && !empty($data['pppoe_username'])))) {
            $mikrotikDevice = MikrotikDevice::find($data['mikrotik_device_id']);
            if ($mikrotikDevice) {
                $mikrotikSvc = new MikrotikService();
                try {
                if ($mikrotikSvc->connect($mikrotikDevice)) {
                    if ($isStatic && !empty($data['ip_address'])) {
                        // Static IP → upsert Simple Queue dengan IP + limit + opsi burst/limit-at dari profile
                        $pkg       = $prospect?->package;
                        $qd        = MikrotikService::buildQueueDataForPackage($pkg);
                        $maxLimit  = $qd['max_limit'];
                        $queueName = $prospect?->suggested_customer_id ?: ('static-' . $prospect?->id);
                        $ok = $mikrotikSvc->upsertSimpleQueue(
                            $queueName,
                            $data['ip_address'],
                            $maxLimit,
                            ($prospect?->name ?? '') . ' · ' . ($pkg?->name ?? ''),
                            $qd['opts']
                        );
                        $mikrotikSvc->disconnect();
                        if ($ok) {
                            $messages[] = "Simple Queue '{$queueName}' ditambahkan ke Mikrotik ({$mikrotikDevice->name}) — IP {$data['ip_address']}, limit {$maxLimit}.";
                        } else {
                            $errors[] = "Gagal menambahkan Simple Queue ke Mikrotik.";
                        }
                    } elseif ($mikrotikDevice->use_radius) {
                        // MikroTik use_radius → secret dikelola RADIUS (CustomerObserver dual-write).
                        // JANGAN push /ppp/secret ke MikroTik ini (bentrok).
                        $mikrotikSvc->disconnect();
                        $messages[] = "MikroTik {$mikrotikDevice->name} memakai RADIUS — secret PPPoE dikelola RADIUS, tidak di-push ke MikroTik.";
                    } else {
                        $profile = $prospect?->package?->mikrotik_profile ?? 'default';
                        $ok = $mikrotikSvc->addPPPoEUser(
                            $data['pppoe_username'],
                            $data['pppoe_password'] ?? '',
                            $profile,
                            'pppoe',
                            $prospect?->name ?? ''
                        );
                        $mikrotikSvc->disconnect();
                        if ($ok) {
                            $messages[] = "PPPoE user ditambahkan ke Mikrotik ({$mikrotikDevice->name}).";
                        } else {
                            $errors[] = "Gagal menambahkan PPPoE user ke Mikrotik.";
                        }
                    }
                } else {
                    $errors[] = "Tidak bisa konek ke Mikrotik ({$mikrotikDevice->name}).";
                }
                } catch (\Throwable $e) {
                    // Jangan sampai error perangkat/koneksi menjadi HTTP 500 —
                    // data prospect sudah tersimpan; tampilkan pesan ramah saja.
                    try { $mikrotikSvc->disconnect(); } catch (\Throwable $ignore) {}
                    \Illuminate\Support\Facades\Log::warning('Aktivasi: MikroTik push gagal', ['ticket' => $ticket->ticket_number, 'error' => $e->getMessage()]);
                    $errors[] = "MikroTik ({$mikrotikDevice->name}): " . $e->getMessage();
                }
            }
        }

        // ── Push ke OLT ──────────────────────────────────────────────────────
        // Static IP tidak perlu register OLT (langsung via MikroTik queue).
        // Toggle "Sinkronisasi OLT": bila OFF (sync_olt=0) → hanya push PPPoE ke MikroTik,
        // lewati provisioning OLT (default ON agar perilaku lama tetap).
        $syncOlt = $request->boolean('sync_olt', true);
        if ($syncOlt && !$isStatic && !empty($data['olt_device_id']) && !empty($data['olt_port']) && !empty($data['olt_ont_id']) && !empty($onuType)) {
            $oltDevice = OltDevice::find($data['olt_device_id']);
            if ($oltDevice) {
                // Paksa telnet untuk provisioning (sama seperti modul OLT)
                $telnetDevice = $oltDevice->replicate(['id']);
                $telnetDevice->id = $oltDevice->id;
                $telnetDevice->connection_type = 'telnet';

                // WAN PPPoE (OMCI) hanya dikirim bila checkbox "WAN PPPoE" dicentang;
                // jika tidak → ONU didaftarkan mode bridge (kredensial dikosongkan).
                $oltPppoeUser = $oltWanPppoe ? ($data['pppoe_username'] ?? '') : '';
                $oltPppoePass = $oltWanPppoe ? ($data['pppoe_password'] ?? '') : '';

                $oltSvc = new OltService();
                try {
                if ($oltSvc->connect($telnetDevice)) {
                    $result = $oltSvc->registerOnt(
                        $data['olt_port'],
                        $data['olt_ont_id'],
                        $data['modem_sn'] ?? '',
                        $onuType,
                        $onuName,
                        $gemport,
                        $servicePort,
                        $vport,
                        $vlan,
                        $userVlan,
                        $tcont,
                        $oltProfile,
                        $service,
                        $oltPppoeUser,
                        $oltPppoePass,
                    );
                    $oltSvc->disconnect();
                    if ($result['success']) {
                        $messages[] = "ONU berhasil didaftarkan ke OLT ({$oltDevice->name}).";

                        // Catat ONU ke monitoring + tautkan datanya ke pelanggan/prospek.
                        // SN ONU = modem_sn yang dipakai register. Isi olt_* dari kolom sinkronisasi.
                        $sn = strtoupper((string) ($data['modem_sn'] ?? ''));
                        try {
                            \App\Models\OnuData::updateOrCreate(
                                ['olt_device_id' => $oltDevice->id, 'port' => (string) $data['olt_port'], 'onu_id' => (string) $data['olt_ont_id']],
                                ['serial_number' => $sn, 'onu_name' => $onuName ?: ($prospect->name ?? ''), 'onu_type' => $onuType, 'status' => 'online', 'last_synced_at' => now()]
                            );
                        } catch (\Throwable $e) { /* monitoring opsional */ }

                        // Tautkan ke prospek (olt_sn disimpan via modem_sn) & — bila sudah jadi pelanggan — ke record pelanggan.
                        if ($prospect) {
                            $prospect->forceFill([
                                'olt_device_id' => $oltDevice->id,
                                'olt_port'      => $data['olt_port'],
                                'olt_ont_id'    => $data['olt_ont_id'],
                                'modem_sn'      => $sn ?: $prospect->modem_sn,
                            ])->save();
                        }
                        if ($ticket->customer_id && ($cust = $ticket->customer)) {
                            $cust->forceFill([
                                'olt_device_id' => $oltDevice->id,
                                'olt_port'      => $data['olt_port'],
                                'olt_ont_id'    => $data['olt_ont_id'],
                                'olt_sn'        => $sn ?: $cust->olt_sn,
                                'modem_sn'      => $sn ?: $cust->modem_sn,
                            ])->save();
                            $messages[] = "Data OLT (ONT ID {$data['olt_ont_id']}, SN {$sn}) ditautkan ke pelanggan {$cust->name}.";
                        }
                    } else {
                        $errors[] = "OLT: " . ($result['message'] ?? 'Gagal mendaftarkan ONU.');
                    }
                } else {
                    $errors[] = "Tidak bisa konek ke OLT ({$oltDevice->name}): " . $oltSvc->getLastError();
                }
                } catch (\Throwable $e) {
                    try { $oltSvc->disconnect(); } catch (\Throwable $ignore) {}
                    \Illuminate\Support\Facades\Log::warning('Aktivasi: OLT push gagal', ['ticket' => $ticket->ticket_number, 'error' => $e->getMessage()]);
                    $errors[] = "OLT ({$oltDevice->name}): " . $e->getMessage();
                }
            }
        }

        // ── Provision ke RADIUS saat aktivasi ───────────────────────────────
        // PPPoE RADIUS tak punya MikroTik untuk di-push; secret HARUS ditulis ke
        // database RADIUS sekarang (radcheck + group paket), bukan menunggu convert.
        // Idempoten: convert nanti akan re-sync lewat observer.
        if (!$isStatic && !empty($prospect?->pppoe_username)) {
            try {
                $radius = app(\App\Services\RadiusService::class);
                if ($radius->enabled()) {
                    $radius->provision(
                        (string) $prospect->pppoe_username,
                        (string) $prospect->pppoe_password,
                        $prospect->package_id,
                        $prospect->reseller_id,
                        'mysql',
                        false,
                        'activate-ticket=' . $ticket->id
                    );
                    $messages[] = "Secret PPPoE '{$prospect->pppoe_username}' ditulis ke RADIUS.";
                }
            } catch (\Throwable $e) {
                $errors[] = 'RADIUS: ' . $e->getMessage();
            }
        }

        if ($errors) {
            return back()
                ->with('success', implode(' ', $messages))
                ->with('error', 'Perangkat: ' . implode(' ', $errors));
        }

        return back()->with('success', implode(' ', $messages));
    }

    public function convertToCustomer(Request $request, Ticket $ticket)
    {
        $p = $ticket->prospect;

        if (!$p) {
            return back()->with('error', 'Data calon pelanggan tidak ditemukan.');
        }

        if ($p->status === 'activated') {
            return back()->with('error', 'Pelanggan sudah pernah diaktifkan.');
        }

        // ── Anti klik-ganda ────────────────────────────────────────────────
        // Customer::create di bawah langsung permanen, lalu CustomerObserver menulis
        // ke RADIUS secara SINKRON (bisa tertahan ±10 dtk saat server RADIUS lambat).
        // Klik kedua dalam jendela itu dulu lolos cek status di atas → INSERT kedua
        // → "Duplicate entry … customers_customer_id_unique" → HTTP 500, padahal
        // pelanggan dari klik pertama sudah jadi. Kunci per tiket menolak klik kedua.
        $lock = \Illuminate\Support\Facades\Cache::lock('ticket:convert-customer:' . $ticket->id, 60);
        if (!$lock->get()) {
            return back()->with('error', 'Aktivasi pelanggan ini sedang diproses. Tunggu sebentar, lalu muat ulang halaman.');
        }

        try {
            $result = \Illuminate\Support\Facades\DB::transaction(function () use ($ticket, $p) {
                // Kunci baris prospek & cek ulang status DI DALAM transaksi — cek di
                // awal method dibaca tanpa kunci, jadi bisa basi.
                $p = \App\Models\ProspectCustomer::whereKey($p->id)->lockForUpdate()->first();
                if (!$p || $p->status === 'activated') {
                    return ['already' => true];
                }

                // Gunakan suggested_customer_id dari prospect agar sinkron dengan PPPoE username.
                // Jika belum ada (data lama), generate baru dan sinkronkan PPPoE-nya sekaligus.
                $customerId = $p->suggested_customer_id;
                if (!$customerId) {
                    $customerId = Customer::generateId();
                    $pppoe      = Customer::generatePppoe($customerId);
                    $p->update([
                        'suggested_customer_id' => $customerId,
                        'pppoe_username'        => $pppoe['username'],
                        'pppoe_password'        => $pppoe['password'],
                    ]);
                    $p->refresh();
                }

                // Prospek reseller → pelanggan milik reseller (reseller_id ikut). Untuk pelanggan
                // reseller, invoice TIDAK dibuat saat aktivasi — invoice pertama muncul bulan depan
                // via cron generateMonthly (sesuai kebijakan billing reseller).
                $isReseller = !empty($p->reseller_id);

                // ── Idempoten ──
                // Bila pelanggan dengan ID ini SUDAH ada (percobaan sebelumnya terputus
                // setelah create tapi sebelum status prospek & tiket ter-update), pakai
                // yang ada — jangan buat lagi. Ini sekaligus memulihkan data yang
                // "nyangkut" tanpa perlu SQL manual.
                $customer = Customer::where('customer_id', $customerId)->first();
                $reused   = $customer !== null;
                if ($customer && !$customer->matchesProspect($p)) {
                    // ID sudah dipakai pelanggan LAIN → jangan tautkan ke orang yang salah.
                    throw new \RuntimeException(
                        "ID pelanggan {$customerId} sudah dipakai oleh \"{$customer->name}\" (bukan orang yang sama). "
                        . 'Ubah/kosongkan ID usulan pada data calon pelanggan, lalu ulangi aktivasi.'
                    );
                }
                if (!$customer) {
                    $customer = Customer::create([
                        'customer_id'          => $customerId,
                        'reseller_id'          => $p->reseller_id,
                        'name'                 => $p->name,
                        'email'                => $p->email,
                        'whatsapp'             => $p->whatsapp,
                        'id_card'              => $p->id_card,
                        'ktp_photo'            => $p->id_card_photo,
                        'address'              => $p->address,
                        'installation_address' => $p->installation_address,
                        'zone_id'              => $p->zone_id,
                        'regional_id'          => $p->regional_id,
                        'package_id'           => $p->package_id,
                        'sales_id'             => $p->sales_id,
                        'sales_name'           => $p->sales_name,
                        'latitude'             => $p->latitude,
                        'longitude'            => $p->longitude,
                        'maps_url'             => $p->maps_url,
                        'pppoe_username'       => $p->pppoe_username,
                        'pppoe_password'       => $p->pppoe_password,
                        'ip_address'           => $p->ip_address,
                        'netmask'              => $p->netmask,
                        'gateway'              => $p->gateway,
                        'dns'                  => $p->dns,
                        'mikrotik_device_id'   => $p->use_radius ? null : $p->mikrotik_device_id,
                        'use_radius'           => (bool) $p->use_radius,
                        'olt_device_id'        => $p->olt_device_id,
                        'olt_port'             => $p->olt_port,
                        'olt_ont_id'           => $p->olt_ont_id,
                        'modem_sn'             => $p->modem_sn,
                        // SN ONU = modem_sn yang dipakai saat sinkronisasi/registrasi OLT → tautkan ke pelanggan.
                        'olt_sn'               => $p->modem_sn,
                        'odp_id'               => $p->odp_id,
                        'vlan'                 => $p->vlan,
                        'billing_date'         => $p->billing_date ?? (int) Setting::get('default_billing_date', 1),
                        'join_date'            => $p->join_date ?? now()->toDateString(),
                        'tax_enabled'          => (bool) $p->tax_enabled,
                        'invoice_due_days'     => $p->invoice_due_days,
                        'status'               => 'active',
                        'created_by'           => auth()->id(),
                    ]);
                }

                $p->update(['status' => 'activated']);

                // Link tiket ke customer agar bisa ditampilkan di halaman pelanggan
                $ticket->update(['customer_id' => $customer->id]);

                // Migrasi transaksi barang yang sebelumnya terkait ke prospek → pelanggan baru.
                \App\Models\InventoryTransaction::where('related_type', \App\Models\ProspectCustomer::class)
                    ->where('related_id', $p->id)
                    ->update([
                        'related_type' => \App\Models\Customer::class,
                        'related_id'   => $customer->id,
                    ]);

                return compact('customer', 'reused', 'isReseller');
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            return back()->with('error', 'Gagal mengaktifkan pelanggan: ' . Customer::friendlyWriteError($e));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('convertToCustomer gagal', ['ticket' => $ticket->id, 'error' => $e->getMessage()]);
            return back()->with('error', 'Gagal mengaktifkan pelanggan: ' . $e->getMessage());
        } finally {
            $lock->release();
        }

        if (!empty($result['already'])) {
            return back()->with('error', 'Pelanggan sudah pernah diaktifkan.');
        }

        /** @var \App\Models\Customer $customer */
        $customer   = $result['customer'];
        $isReseller = $result['isReseller'];
        $reusedMsg  = $result['reused']
            ? ' (Data pelanggan dari percobaan sebelumnya ditautkan — tidak dibuat ganda.)'
            : '';

        // Auto-buat invoice "BARU" dengan jatuh tempo dalam jam (default 3)
        $invoiceMsg = '';
        $customer->load('package');
        // SKIP invoice kalau paket GRATIS (harga 0) — tidak perlu tagihan untuk pelanggan free.
        // Kalau ada addon berbayar, tetap buat invoice (untuk addon-nya).
        $pkgPrice   = (float) ($customer->package?->price ?? 0);
        $addonTotal = !empty($customer->addon_ids)
            ? (float) \App\Models\Addon::whereIn('id', $customer->addon_ids)->sum('price')
            : 0;
        $isFreePkg = $pkgPrice <= 0 && $addonTotal <= 0;

        // Tombol terpisah: keduanya tetap membuat invoice, bedanya notifikasi WA.
        // "Aktifkan Pelanggan"        → invoice dibuat, WA TIDAK dikirim.
        // "Aktifkan & Kirim Invoice"  → invoice dibuat + notifikasi WA dikirim (send_invoice=1).
        $sendWa = $request->boolean('send_invoice');

        if ($isReseller) {
            // Pelanggan reseller: tidak ada invoice saat aktivasi. Invoice bulan depan via cron.
            $invoiceMsg = ' Pelanggan reseller — invoice tidak dibuat sekarang (otomatis bulan berikutnya).';
        } elseif ($result['reused'] && \App\Models\Invoice::where('customer_id', $customer->id)->exists()) {
            $invoiceMsg = ' Invoice sudah ada dari percobaan sebelumnya — tidak dibuat lagi.';
        } elseif ($isFreePkg) {
            $invoiceMsg = ' Paket gratis — tidak ada invoice yang dibuat.';
        } else {
            try {
                $hours = (int) setting('new_customer_due_hours', 3);
                if ($hours < 1) $hours = 3;

                $today      = now()->toDateString();
                $periodStart= $today;
                $periodEnd  = now()->endOfMonth()->toDateString();
                $dueDate    = now()->addHours($hours)->toDateString();

                $invoice = app(\App\Services\InvoiceService::class)->create(
                    $customer->id, $periodStart, $periodEnd, $dueDate,
                    0, 'Aktivasi pelanggan baru via tiket ' . $ticket->ticket_number,
                    $today, true, true, $sendWa
                );
                $invoice->update([
                    'is_new_customer' => true,
                    'due_at'          => now()->addHours($hours),
                ]);
                $waMsg = $sendWa ? ' & notifikasi WA dikirim' : ' (tanpa notifikasi WA)';
                $invoiceMsg = " Invoice {$invoice->invoice_number} dibuat (jatuh tempo {$hours} jam){$waMsg}.";
                // Notifikasi WhatsApp invoice dikirim oleh InvoiceService::create()
                // hanya bila $sendWa = true. Jangan kirim ulang di sini.
            } catch (\Throwable $e) {
                \Log::error('Auto-invoice activation gagal: ' . $e->getMessage());
                $invoiceMsg = " Catatan: gagal membuat invoice otomatis (" . $e->getMessage() . ").";
            }
        }

        $route = $isReseller ? 'kemitraan.customers' : 'customers.index';
        return redirect()->route($route)
            ->with('success', "Pelanggan {$customer->name} berhasil diaktifkan dengan ID {$customer->customer_id}.{$invoiceMsg}{$reusedMsg}");
    }

    public function reportInstallationShow(Ticket $ticket)
    {
        $ticket->load(['prospect.zone', 'prospect.package', 'prospect.odp', 'prospect.sales', 'prospect.createdBy', 'prospect.approvedBy', 'prospect.mikrotikDevice', 'prospect.oltDevice', 'technicians', 'createdBy']);

        $odps = Odp::active()->whereNotNull('latitude')->whereNotNull('longitude')
            ->withCount('customers')
            ->get(['id', 'name', 'latitude', 'longitude', 'capacity'])
            ->map(fn($o) => [
                'id'       => $o->id,
                'name'     => $o->name,
                'lat'      => $o->latitude,
                'lng'      => $o->longitude,
                'capacity' => $o->capacity,
                'used'     => $o->customers_count,
            ]);

        // Barang yang dipasang teknisi untuk tiket ini (sama seperti installationShow).
        $installedItems = \App\Models\InventoryTransaction::with(['item.category', 'creator'])
            ->where('notes', 'like', '%' . $ticket->ticket_number . '%')
            ->where(function ($q) use ($ticket) {
                if ($ticket->customer_id) {
                    $q->orWhere(fn($qq) => $qq->where('related_type', \App\Models\Customer::class)->where('related_id', $ticket->customer_id));
                }
                if ($ticket->prospect_id) {
                    $q->orWhere(fn($qq) => $qq->where('related_type', \App\Models\ProspectCustomer::class)->where('related_id', $ticket->prospect_id));
                }
            })
            ->latest('id')
            ->get();

        return view('reports.installation-show', compact('ticket', 'odps', 'installedItems'));
    }

    /** Admin mengisi/mengoreksi redaman teknisi (dBm) di tiket pemasangan. Kosong = hapus. */
    public function updateTicketRx(Request $request, Ticket $ticket)
    {
        abort_unless($ticket->type === 'pemasangan', 404);
        $request->merge(['technician_rx' => Ticket::normalizeRx($request->input('technician_rx'))]);

        if ($request->input('technician_rx') === null || $request->input('technician_rx') === '') {
            $ticket->update(['technician_rx' => null, 'technician_rx_at' => null, 'technician_rx_by' => null]);
            return back()->with('success', 'Redaman teknisi dikosongkan.');
        }

        $data = $request->validate(['technician_rx' => Ticket::TECHNICIAN_RX_RULE], [
            'technician_rx.between' => 'Redaman harus bernilai negatif, antara -50 dan -1 dBm (contoh: -19.5).',
        ]);
        $ticket->update([
            'technician_rx'    => round((float) $data['technician_rx'], 2),
            'technician_rx_at' => now(),
            'technician_rx_by' => auth()->id(),
        ]);

        return back()->with('success', 'Redaman ' . number_format((float) $data['technician_rx'], 2) . ' dBm tersimpan.');
    }

    public function uploadFieldPhotos(Request $request, Ticket $ticket)
    {
        $request->validate([
            'photo_modem'     => 'nullable|image|max:5120',
            'photo_odp'       => 'nullable|image|max:5120',
            'photo_fo_power'  => 'nullable|image|max:5120',
            'photo_speedtest' => 'nullable|image|max:5120',
        ]);

        $data = [];
        foreach (['photo_modem', 'photo_odp', 'photo_fo_power', 'photo_speedtest'] as $field) {
            if ($request->hasFile($field)) {
                // Delete old file if exists
                if ($ticket->$field) {
                    \Storage::disk('public')->delete($ticket->$field);
                }
                $data[$field] = $this->storeUpload($request->file($field), 'tickets/field-photos');
            }
        }

        if (!empty($data)) {
            $ticket->update($data);
        }

        return back()->with('success', 'Foto data lapangan berhasil disimpan.');
    }

    public function closeInstallation(Ticket $ticket)
    {
        if ($ticket->type !== 'pemasangan') {
            return back()->with('error', 'Hanya tiket pemasangan yang bisa ditutup.');
        }
        if ($ticket->prospect?->status !== 'activated') {
            return back()->with('error', 'Tiket hanya bisa ditutup jika pelanggan sudah aktif.');
        }

        // Admin di portal admin boleh menutup tanpa foto data lapangan lengkap.
        // Kalau ternyata belum lengkap, tetap lanjut tutup tapi sisipkan warning di pesan sukses
        // supaya admin sadar mana foto yang masih kosong (untuk reminder ke teknisi).
        $blockedReason = $this->installationCloseBlockedReason($ticket);

        $ticket->update([
            'closed_at'   => now(),
            'status'      => 'closed',
            'resolved_at' => $ticket->resolved_at ?? now(),
            'resolved_by' => $ticket->resolved_by ?? auth()->id(),
        ]);

        $msg = "Tiket {$ticket->ticket_number} berhasil ditutup dan dipindahkan ke laporan pemasangan.";
        if ($blockedReason) {
            $msg .= ' ' . $blockedReason;
        }
        return back()->with('success', $msg);
    }

    /**
     * Batalkan penyelesaian tiket pemasangan (buka kembali):
     * tiket yang sudah "closed" (di laporan pemasangan) dikembalikan ke daftar
     * tiket pemasangan aktif dengan status Selesai (resolved).
     */
    public function reopenInstallation(Ticket $ticket)
    {
        if ($ticket->type !== 'pemasangan') {
            return back()->with('error', 'Hanya tiket pemasangan yang bisa dibuka kembali di sini.');
        }
        if (!$ticket->closed_at) {
            return back()->with('error', 'Tiket ini belum ditutup, tidak perlu dibuka kembali.');
        }

        $ticket->update([
            'status'    => 'resolved',
            'closed_at' => null,
        ]);

        return back()->with('success', "Tiket {$ticket->ticket_number} dibuka kembali (status Selesai) dan dikembalikan ke daftar tiket pemasangan.");
    }

    /**
     * Cek apakah tiket pemasangan boleh ditutup. Mengembalikan pesan error
     * jika foto lapangan belum lengkap, atau null jika boleh ditutup.
     * Tiket non-pemasangan otomatis lolos (rule ini khusus pemasangan).
     */
    public static function installationCloseBlockedReason(Ticket $ticket): ?string
    {
        if ($ticket->type !== 'pemasangan') return null;

        // SEMUA foto lapangan wajib diupload sebelum tiket pemasangan bisa diselesaikan.
        $missing = [];
        if (!$ticket->photo_progress_1) $missing[] = 'Jalur FO Pelanggan';
        if (!$ticket->photo_modem)      $missing[] = 'Modem/ONT';
        if (!$ticket->photo_odp)        $missing[] = 'ODP';
        if (!$ticket->photo_fo_power)   $missing[] = 'FO/Power';
        if (!$ticket->photo_speedtest)  $missing[] = 'Speedtest';

        if (!empty($missing)) {
            return 'Foto data lapangan belum lengkap. Upload foto berikut dulu: ' . implode(', ', $missing) . '.';
        }

        // Barang terpasang WAJIB minimal 1 sebelum tiket pemasangan bisa diselesaikan.
        // Cek ke Customer (kalau sudah ada) ATAU ProspectCustomer (pemasangan baru,
        // customer belum dibuat sampai aktivasi). DULU hanya cek customer_id → tiket
        // pemasangan prospek bisa ditutup tanpa barang.
        $relType = $ticket->customer_id
            ? \App\Models\Customer::class
            : ($ticket->prospect_id ? \App\Models\ProspectCustomer::class : null);
        $relId = $ticket->customer_id ?: $ticket->prospect_id;
        if ($relType && $relId) {
            $hasItems = \App\Models\InventoryTransaction::where('related_type', $relType)
                ->where('related_id', $relId)
                ->where('type', 'out')
                ->where('notes', 'like', '%' . $ticket->ticket_number . '%')
                ->exists();
            if (!$hasItems) {
                return 'Input minimal 1 Barang Terpasang terlebih dahulu.';
            }
        }

        return null;
    }

    public function reportInstallation(Request $request)
    {
        // `customer` untuk data teknis mode "Technical" (PPPoE + redaman) — lihat ticketTechInfo().
        $q = Ticket::with(['prospect.package', 'prospect.zone', 'technicians', 'createdBy', 'customer'])
            ->where('type', 'pemasangan')
            ->whereNotNull('closed_at')
            ->whereNull('reseller_id')
            ->latest('closed_at');
        \App\Support\Features\Branch\BranchAccess::applyToTickets($q); // MULTI CABANG

        if ($request->filled('search')) {
            $q->where(function ($query) use ($request) {
                $query->where('ticket_number', 'like', "%{$request->search}%")
                      ->orWhereHas('prospect', fn($p) => $p->where('name', 'like', "%{$request->search}%"));
            });
        }
        if ($request->filled('date_from')) $q->whereDate('closed_at', '>=', $request->date_from);
        if ($request->filled('date_to'))   $q->whereDate('closed_at', '<=', $request->date_to);
        if ($request->filled('technician_id')) {
            $q->whereHas('technicians', fn($t) => $t->where('users.id', $request->technician_id));
        }
        if ($request->filled('zone_id')) {
            $q->whereHas('prospect', fn($p) => $p->where('zone_id', $request->zone_id));
        }

        $perPage     = in_array((int)$request->per_page, [10, 25, 50, 100]) ? (int)$request->per_page : 10;
        $tickets     = $q->paginate($perPage)->withQueryString();
        $technicians = User::ispTeknisi(['id', 'name']);
        $zones       = Zone::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $techInfo    = $this->ticketTechInfo($tickets);

        return view('reports.installation', compact('tickets', 'technicians', 'zones', 'techInfo'));
    }

    public function closeTrouble(Ticket $ticket)
    {
        if ($ticket->status !== 'resolved') {
            return back()->with('error', 'Tiket hanya bisa ditutup jika status sudah Resolved.');
        }

        $ticket->update(['closed_at' => now(), 'status' => 'closed']);

        return back()->with('success', "Tiket {$ticket->ticket_number} berhasil ditutup dan dipindahkan ke laporan gangguan.");
    }

    /**
     * Batalkan penyelesaian tiket gangguan (buka kembali):
     * tiket yang sudah "closed" (di laporan gangguan) dikembalikan ke daftar
     * tiket gangguan aktif dengan status Selesai (resolved).
     */
    public function reopenTrouble(Ticket $ticket)
    {
        if ($ticket->type === 'pemasangan') {
            return back()->with('error', 'Gunakan menu tiket pemasangan untuk membuka kembali tiket pemasangan.');
        }
        if (!$ticket->closed_at) {
            return back()->with('error', 'Tiket ini belum ditutup, tidak perlu dibuka kembali.');
        }

        $ticket->update([
            'status'    => 'resolved',
            'closed_at' => null,
        ]);

        return back()->with('success', "Tiket {$ticket->ticket_number} dibuka kembali (status Selesai) dan dikembalikan ke daftar tiket gangguan.");
    }

    public function technicianReport(Request $request)
    {
        $user = auth()->user();
        $isTechnician = $this->developerRoleContext->hasRole($user, 'Teknisi');

        $qComplaint = Ticket::with(['customer', 'complaintType', 'technicians'])
            ->where(fn($q) => $q->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
            ->whereNotNull('closed_at')
            ->latest('closed_at');

        $qInstall = Ticket::with(['prospect.package', 'prospect.zone', 'technicians'])
            ->where('type', 'pemasangan')
            ->whereNotNull('closed_at')
            ->latest('closed_at');
        \App\Support\Features\Branch\BranchAccess::applyToTickets($qComplaint); // MULTI CABANG
        \App\Support\Features\Branch\BranchAccess::applyToTickets($qInstall); // MULTI CABANG

        if ($isTechnician) {
            $qComplaint->whereHas('technicians', fn($t) => $t->where('users.id', $user->id));
            $qInstall->whereHas('technicians',   fn($t) => $t->where('users.id', $user->id));
        }

        if ($request->search) {
            $qComplaint->where(fn($q) => $q
                ->where('ticket_number', 'like', "%{$request->search}%")
                ->orWhere('title', 'like', "%{$request->search}%")
                ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$request->search}%"))
            );
            $qInstall->where(fn($q) => $q
                ->where('ticket_number', 'like', "%{$request->search}%")
                ->orWhereHas('prospect', fn($p) => $p->where('name', 'like', "%{$request->search}%"))
            );
        }

        if ($request->filled('date_from')) {
            $qComplaint->whereDate('closed_at', '>=', $request->date_from);
            $qInstall->whereDate('closed_at',   '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $qComplaint->whereDate('closed_at', '<=', $request->date_to);
            $qInstall->whereDate('closed_at',   '<=', $request->date_to);
        }

        $tab = $request->get('tab', 'complaint');
        $perPage = in_array((int)$request->per_page, [10, 25, 50, 100]) ? (int)$request->per_page : 10;

        $complaintTickets  = ($tab === 'complaint') ? $qComplaint->paginate($perPage)->withQueryString() : collect();
        $installTickets    = ($tab === 'install')   ? $qInstall->paginate($perPage)->withQueryString()   : collect();
        $complaintTotal    = $qComplaint->count();
        $installTotal      = $qInstall->count();

        // Cards: aktif (belum selesai)
        $complaintActive = Ticket::where(fn($q) => $q->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
            ->whereNull('closed_at')->count();
        $installActive = Ticket::where('type', 'pemasangan')
            ->whereNull('closed_at')->count();

        // Cards: bulan ini
        $thisMonth     = now()->month;
        $thisYear      = now()->year;
        $complaintThisMonth = Ticket::whereNull('type')->orWhere('type', '!=', 'pemasangan');
        $complaintThisMonth = Ticket::where(fn($q) => $q->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
            ->whereNotNull('closed_at')
            ->whereYear('closed_at', $thisYear)->whereMonth('closed_at', $thisMonth)->count();
        $installThisMonth = Ticket::where('type', 'pemasangan')
            ->whereNotNull('closed_at')
            ->whereYear('closed_at', $thisYear)->whereMonth('closed_at', $thisMonth)->count();

        // Grafik line 12 bulan terakhir
        $months = collect(range(11, 0))->map(fn($i) => now()->subMonths($i));
        $windowStart = $months->first()->copy()->startOfMonth();

        $rawComplaint = \Illuminate\Support\Facades\DB::table('tickets')
            ->selectRaw('YEAR(closed_at) as yr, MONTH(closed_at) as mo, COUNT(*) as cnt')
            ->where(fn($q) => $q->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
            ->whereNotNull('closed_at')
            ->where('closed_at', '>=', $windowStart)
            ->groupBy('yr', 'mo')->get()
            ->keyBy(fn($r) => $r->yr . '-' . str_pad($r->mo, 2, '0', STR_PAD_LEFT));

        $rawInstall = \Illuminate\Support\Facades\DB::table('tickets')
            ->selectRaw('YEAR(closed_at) as yr, MONTH(closed_at) as mo, COUNT(*) as cnt')
            ->where('type', 'pemasangan')
            ->whereNotNull('closed_at')
            ->where('closed_at', '>=', $windowStart)
            ->groupBy('yr', 'mo')->get()
            ->keyBy(fn($r) => $r->yr . '-' . str_pad($r->mo, 2, '0', STR_PAD_LEFT));

        $chartMonths = $months->map(fn($m) => [
            'label'     => $m->locale('id')->isoFormat('MMM YY'),
            'key'       => $m->format('Y-m'),
        ]);

        $lineChart = [
            'labels'    => $chartMonths->pluck('label')->values()->toArray(),
            'complaint' => $chartMonths->map(fn($m) => (int) ($rawComplaint->get($m['key'])?->cnt ?? 0))->values()->toArray(),
            'install'   => $chartMonths->map(fn($m) => (int) ($rawInstall->get($m['key'])?->cnt ?? 0))->values()->toArray(),
        ];

        // Pie: jenis gangguan (complaint type)
        $pieData = \Illuminate\Support\Facades\DB::table('tickets')
            ->join('complaint_types', 'tickets.complaint_type_id', '=', 'complaint_types.id')
            ->selectRaw('complaint_types.name as label, COUNT(tickets.id) as cnt')
            ->whereNotNull('tickets.closed_at')
            ->groupBy('complaint_types.id', 'complaint_types.name')
            ->orderByDesc('cnt')
            ->get();

        // Tabel performa teknisi
        $technicianStats = \Illuminate\Support\Facades\DB::table('users')
            ->join('ticket_technicians', 'users.id', '=', 'ticket_technicians.user_id')
            ->join('tickets', 'ticket_technicians.ticket_id', '=', 'tickets.id')
            ->whereNotNull('tickets.closed_at')
            ->selectRaw('users.id, users.name,
                SUM(CASE WHEN tickets.type IS NULL OR tickets.type != "pemasangan" THEN 1 ELSE 0 END) as complaint_count,
                SUM(CASE WHEN tickets.type = "pemasangan" THEN 1 ELSE 0 END) as install_count,
                COUNT(*) as total_count')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('total_count')
            ->get();

        return view('tickets.technician-report', compact(
            'complaintTickets', 'installTickets',
            'complaintTotal', 'installTotal',
            'complaintThisMonth', 'installThisMonth',
            'complaintActive', 'installActive',
            'lineChart', 'pieData', 'technicianStats',
            'tab', 'isTechnician'
        ));
    }

    public function reportTrouble(Request $request)
    {
        $q = Ticket::with(['customer', 'technicians', 'complaintType', 'createdBy'])
            ->where(function ($query) {
                $query->whereNull('type')->orWhere('type', '!=', 'pemasangan');
            })
            ->whereNotNull('closed_at')
            ->whereNull('reseller_id')
            ->latest('closed_at');
        \App\Support\Features\Branch\BranchAccess::applyToTickets($q); // MULTI CABANG

        if ($request->filled('search')) {
            $q->where(function ($query) use ($request) {
                $query->where('ticket_number', 'like', "%{$request->search}%")
                      ->orWhere('title', 'like', "%{$request->search}%")
                      ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$request->search}%"));
            });
        }
        if ($request->filled('status'))           $q->where('status', $request->status);
        if ($request->filled('priority'))         $q->where('priority', $request->priority);
        if ($request->filled('complaint_type_id'))$q->where('complaint_type_id', $request->complaint_type_id);
        if ($request->filled('technician_id')) {
            $q->whereHas('technicians', fn($t) => $t->where('users.id', $request->technician_id));
        }
        if ($request->filled('date_from')) $q->whereDate('closed_at', '>=', $request->date_from);
        if ($request->filled('date_to'))   $q->whereDate('closed_at', '<=', $request->date_to);

        $perPage        = in_array((int)$request->per_page, [10, 25, 50, 100]) ? (int)$request->per_page : 10;
        $tickets        = $q->paginate($perPage)->withQueryString();

        // Fallback: kalau eager-load technicians kosong (gotcha koneksi pivot lintas-DB),
        // muat ulang per-tiket via relasi lazy (pakai koneksi tiket → benar). Hanya utk
        // tiket yang relasinya kosong, jadi tak menambah query untuk yang sudah terisi.
        foreach ($tickets as $t) {
            if ($t->relationLoaded('technicians') && $t->technicians->isEmpty()) {
                $fresh = $t->technicians()->get();
                if ($fresh->isNotEmpty()) $t->setRelation('technicians', $fresh);
            }
        }

        $technicians    = User::ispTeknisi(['id', 'name']);
        $complaintTypes = ComplaintType::where('is_active', true)->orderBy('name')->get(['id', 'name', 'color']);

        return view('reports.trouble', compact('tickets', 'technicians', 'complaintTypes'));
    }
}
