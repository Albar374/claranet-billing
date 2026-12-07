<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Models\MikrotikDevice;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\Zone;
use App\Models\RelocationTicket;
use App\Models\User;
use App\Models\Vlan;
use App\Services\MikrotikService;
use App\Services\OltService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RelocationTicketController extends Controller
{
    use CompressesImageUpload;

    public function index(Request $request)
    {
        $q = RelocationTicket::with(['customer', 'technician'])
            ->join('customers', 'customers.id', '=', 'relocation_tickets.customer_id')
            ->select('relocation_tickets.*', 'customers.name as customer_name');
        \App\Support\Features\Branch\BranchAccess::applyToCustomers($q); // MULTI CABANG

        if ($search = $request->search) {
            $q->where(function ($w) use ($search) {
                $w->where('customers.name', 'like', "%$search%")
                  ->orWhere('customers.customer_id', 'like', "%$search%")
                  ->orWhere('relocation_tickets.ticket_number', 'like', "%$search%");
            });
        }

        if ($status = $request->status) {
            $q->where('relocation_tickets.status', $status);
        }

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 20;
        $tickets = $q->orderByDesc('relocation_tickets.created_at')->paginate($perPage)->withQueryString();

        $stats = [
            'pending'     => RelocationTicket::where('status', 'pending')->count(),
            'in_progress' => RelocationTicket::where('status', 'in_progress')->count(),
            'done'        => RelocationTicket::where('status', 'done')->count(),
            'cancelled'   => RelocationTicket::where('status', 'cancelled')->count(),
        ];

        $technicians = User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return view('tickets.relocation.index', compact('tickets', 'stats', 'technicians'));
    }

    public function customerSearch(Request $request)
    {
        $q = $request->input('q', '');
        $sz = safe_zone_ids(); $sr = safe_reseller_ids();
        $customers = \App\Support\Features\Branch\BranchAccess::applyToCustomers(Customer::whereIn('status', ['active','inactive','off_sementara'])) // MULTI CABANG
            ->when($sz !== null, fn($q) => $q->where(fn($q) =>
                $q->where(fn($i) => $i->whereNull('reseller_id')->whereIn('zone_id', $sz))
                  ->orWhere(fn($i) => $i->whereNotNull('reseller_id')->whereIn('reseller_id', $sr))
            ))
            ->where(function ($w) use ($q) {
                $w->where('name', 'like', "%$q%")
                  ->orWhere('customer_id', 'like', "%$q%")
                  ->orWhere('whatsapp', 'like', "%$q%");
            })
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'customer_id', 'name', 'whatsapp', 'address', 'latitude', 'longitude',
                   'olt_device_id', 'olt_port', 'olt_ont_id', 'olt_sn', 'odp_id',
                   'mikrotik_device_id', 'pppoe_username', 'pppoe_password', 'ip_address',
                   'photo_house']);

        return response()->json($customers->map(function ($c) {
            $arr = $c->toArray();
            $arr['photo_house_url'] = $c->photo_house ? asset('storage/' . $c->photo_house) : null;
            return $arr;
        }));
    }

    public function create()
    {
        $technicians     = User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        // Data teknis tujuan (opsional) — bisa di-preset admin saat membuat tiket.
        $zones           = Zone::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get(['id', 'name']);
        $oltDevices      = OltDevice::where('is_active', true)->orderBy('name')->get(['id', 'name', 'device_type']);
        $odps            = Odp::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $mikrotikDevices = MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get(['id', 'name']);
        return view('tickets.relocation.create', compact('technicians', 'zones', 'oltDevices', 'odps', 'mikrotikDevices'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'customer_id'      => 'required|exists:customers,id',
            'technician_ids'   => 'nullable|array',
            'technician_ids.*' => 'exists:users,id',
            'new_address'      => 'required|string',
            'new_latitude'     => 'required|numeric',
            'new_longitude'    => 'required|numeric',
            'old_latitude'     => 'nullable|numeric|between:-90,90',
            'old_longitude'    => 'nullable|numeric|between:-180,180',
            'new_house_photo'  => 'nullable|image|max:5120',
            'notes'            => 'nullable|string|max:1000',
            // Data teknis tujuan (opsional, preset) — detail OLT (port/ONT/config)
            // tetap dilengkapi teknisi saat aktivasi di lapangan.
            'move_zone'              => 'nullable|boolean',
            'new_zone_id'            => 'nullable|exists:zones,id',
            'move_odp'               => 'nullable|boolean',
            'new_odp_id'             => 'nullable|exists:odps,id',
            'move_olt'               => 'nullable|boolean',
            'new_olt_device_id'      => 'nullable|exists:olt_devices,id',
            'new_olt_category'       => 'nullable|in:gpon,epon',
            'move_mikrotik'          => 'nullable|boolean',
            'new_mikrotik_device_id' => 'nullable|exists:mikrotik_devices,id',
        ]);

        $customer  = Customer::findOrFail($request->customer_id);
        // Lokasi saat ini: pakai koordinat dari form (bisa di-set/perbaiki via link Maps),
        // fallback ke koordinat pelanggan bila form kosong.
        $oldLat = $request->filled('old_latitude')  ? $request->old_latitude  : $customer->latitude;
        $oldLng = $request->filled('old_longitude') ? $request->old_longitude : $customer->longitude;
        $techIds   = array_values(array_filter($request->input('technician_ids', [])));
        $primaryId = $techIds[0] ?? null;

        $housePhotoPath = null;
        if ($request->hasFile('new_house_photo')) {
            $housePhotoPath = $this->storeUpload($request->file('new_house_photo'), 'relocation/house-photos');
        }

        // Preset data teknis tujuan (opsional) — hanya disimpan bila toggle-nya aktif.
        $moveZone     = $request->boolean('move_zone');
        $moveOdp      = $request->boolean('move_odp');
        $moveOlt      = $request->boolean('move_olt');
        $moveMikrotik = $request->boolean('move_mikrotik');

        $ticket = RelocationTicket::create([
            'customer_id'    => $customer->id,
            'ticket_number'  => RelocationTicket::generateNumber(),
            'technician_id'  => $primaryId,
            'technician_ids' => $techIds ?: null,
            'created_by'     => Auth::id(),
            'status'         => 'pending',
            'old_address'    => $customer->address,
            'old_latitude'   => $oldLat,
            'old_longitude'  => $oldLng,
            'new_address'    => $request->new_address,
            'new_latitude'   => $request->new_latitude,
            'new_longitude'  => $request->new_longitude,
            'new_house_photo'=> $housePhotoPath,
            'notes'          => $request->notes,
            // Data teknis tujuan (preset)
            'move_zone'              => $moveZone,
            'new_zone_id'            => $moveZone ? $request->new_zone_id : null,
            'move_odp'               => $moveOdp,
            'new_odp_id'             => $moveOdp ? $request->new_odp_id : null,
            'move_olt'               => $moveOlt,
            'new_olt_device_id'      => $moveOlt ? $request->new_olt_device_id : null,
            'new_olt_category'       => $moveOlt ? $request->new_olt_category : null,
            'move_mikrotik'          => $moveMikrotik,
            'new_mikrotik_device_id' => $moveMikrotik ? $request->new_mikrotik_device_id : null,
        ]);

        // Opt-in: tombol "Buat & Kirim Notifikasi" (send_notification=1) → WA ke teknisi
        // + pelanggan, sama seperti tiket gangguan/pemasangan.
        $notif = '';
        if ($request->boolean('send_notification')) {
            $notif = setting('whatsapp_enabled')
                ? ' ' . $this->sendNotifications($ticket, true, true)[0]
                : ' (Notifikasi WhatsApp tidak dikirim: WhatsApp sedang dinonaktifkan di pengaturan.)';
        }

        return redirect()->route('relocation-tickets.show', $ticket)
                         ->with('success', 'Tiket relokasi #' . $ticket->ticket_number . ' berhasil dibuat.' . $notif);
    }

    /** Kirim / kirim ulang notifikasi WhatsApp tiket relokasi ke teknisi. */
    public function notifyTech(RelocationTicket $relocationTicket)
    {
        if (!$relocationTicket->technician_ids && !$relocationTicket->technician_id) {
            return back()->with('error', 'Belum ada teknisi ditugaskan pada tiket ini.');
        }
        return $this->notifyResponse($relocationTicket, true, false);
    }

    /** Kirim / kirim ulang notifikasi WhatsApp tiket relokasi ke pelanggan. */
    public function notifyCustomer(RelocationTicket $relocationTicket)
    {
        if (!$relocationTicket->customer?->whatsapp_number) {
            return back()->with('error', 'Pelanggan belum punya nomor WhatsApp.');
        }
        return $this->notifyResponse($relocationTicket, false, true);
    }

    private function notifyResponse(RelocationTicket $ticket, bool $tech, bool $customer)
    {
        [$msg, $ok] = $this->sendNotifications($ticket, $tech, $customer);
        return back()->with($ok ? 'success' : 'error', $msg);
    }

    /**
     * Kirim WA tiket relokasi.
     * @return array{0: string, 1: bool} [ringkasan untuk pesan flash, semua tujuan terkirim?]
     */
    private function sendNotifications(RelocationTicket $ticket, bool $tech, bool $customer): array
    {
        $wa    = app(\App\Services\WhatsappService::class);
        $parts = [];
        $ok    = true;
        try {
            if ($tech) {
                $n = $wa->sendRelocationTicketTechNotification($ticket);
                $ok = $ok && $n > 0;
                $parts[] = $n > 0 ? "WA ke {$n} teknisi terkirim" : 'WA ke teknisi tidak terkirim (nomor HP teknisi kosong, channel/template nonaktif, atau gateway gagal)';
            }
            if ($customer) {
                $sent = $wa->sendRelocationTicketCustomerNotification($ticket);
                $ok = $ok && $sent;
                $parts[] = $sent
                    ? 'WA ke pelanggan terkirim'
                    : 'WA ke pelanggan tidak terkirim (nomor kosong, channel/template nonaktif, atau gateway gagal)';
            }
        } catch (\Throwable $e) {
            Log::warning('Relocation ticket WA notif gagal: ' . $e->getMessage(), ['relocation_ticket_id' => $ticket->id]);
            $parts[] = 'Kirim WhatsApp gagal: ' . $e->getMessage();
            $ok = false;
        }
        return [implode('; ', $parts) . '.', $ok];
    }

    public function show(RelocationTicket $relocationTicket)
    {
        $relocationTicket->load([
            'customer.oltDevice', 'customer.mikrotikDevice', 'customer.package', 'customer.odp', 'customer.zone',
            'technician', 'creator', 'newOltDevice', 'newOdp', 'newMikrotik', 'newZone',
        ]);
        $technicians     = User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $oltDevices      = OltDevice::where('is_active', true)->orderBy('name')->get(['id', 'name', 'device_type']);
        $odps            = Odp::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $mikrotikDevices = MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get(['id', 'name']);
        $zones           = Zone::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get(['id', 'name']);

        $customerInventory = \App\Models\InventoryTransaction::with('item')
            ->where('related_type', Customer::class)
            ->where('related_id', $relocationTicket->customer_id)
            ->where('type', 'out')
            ->whereNull('returned_at')
            ->whereNotNull('approved_at')
            ->latest()
            ->get(['id', 'inventory_item_id', 'quantity', 'sn', 'notes', 'created_at']);

        $vlans = Vlan::orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);

        return view('tickets.relocation.show', compact('relocationTicket', 'technicians', 'oltDevices', 'odps', 'mikrotikDevices', 'zones', 'customerInventory', 'vlans'));
    }

    public function assign(Request $request, RelocationTicket $relocationTicket)
    {
        $request->validate([
            'technician_ids'   => 'nullable|array',
            'technician_ids.*' => 'exists:users,id',
        ]);

        $techIds   = array_values(array_filter($request->input('technician_ids', [])));
        $primaryId = $techIds[0] ?? null;

        $relocationTicket->update([
            'technician_id'  => $primaryId,
            'technician_ids' => $techIds ?: null,
            'status'         => $relocationTicket->status === 'pending' ? 'in_progress' : $relocationTicket->status,
        ]);

        return back()->with('success', 'Teknisi berhasil ditetapkan.');
    }

    public function activate(Request $request, RelocationTicket $relocationTicket)
    {
        if ($relocationTicket->status === 'done') {
            return back()->with('error', 'Tiket sudah selesai.');
        }

        $request->validate([
            'move_olt'               => 'nullable|boolean',
            'new_olt_device_id'      => 'nullable|exists:olt_devices,id',
            'new_olt_category'       => 'nullable|in:gpon,epon',
            'new_olt_port'           => 'nullable|string|max:50',
            'new_olt_ont_id'         => 'nullable|string|max:50',
            'new_olt_sn'             => 'nullable|string|max:100',
            'new_olt_type'           => 'nullable|string|max:100',
            'new_onu_name'           => 'nullable|string|max:100',
            'new_olt_gemport'        => 'nullable|integer|min:0',
            'new_olt_tcont'          => 'nullable|integer|min:0',
            'new_olt_service_port'   => 'nullable|integer|min:0',
            'new_olt_vport'          => 'nullable|integer|min:0',
            'new_olt_service'        => 'nullable|integer|min:0',
            'new_olt_vlan'           => 'nullable|integer|min:0',
            'new_olt_user_vlan'      => 'nullable|integer|min:0',
            'new_olt_profile'        => 'nullable|string|max:100',
            'move_odp'               => 'nullable|boolean',
            'new_odp_id'             => 'nullable|exists:odps,id',
            'move_zone'              => 'nullable|boolean',
            'new_zone_id'            => 'nullable|exists:zones,id',
            'move_mikrotik'          => 'nullable|boolean',
            'new_mikrotik_device_id' => 'nullable|exists:mikrotik_devices,id',
            'new_pppoe_username'     => 'nullable|string|max:100',
            'new_pppoe_password'     => 'nullable|string|max:100',
            'new_ip_address'         => 'nullable|string|max:50',
            'new_pppoe_profile'      => 'nullable|string|max:100',
        ]);

        $moveOlt      = $request->boolean('move_olt');
        $moveOdp      = $request->boolean('move_odp');
        $moveZone     = $request->boolean('move_zone');
        $moveMikrotik = $request->boolean('move_mikrotik');

        $oltConfig = $moveOlt ? [
            'onu_name'     => $request->new_onu_name,
            'gemport'      => $request->new_olt_gemport      ? (int) $request->new_olt_gemport      : null,
            'tcont'        => $request->new_olt_tcont        ? (int) $request->new_olt_tcont        : null,
            'service_port' => $request->new_olt_service_port ? (int) $request->new_olt_service_port : null,
            'vport'        => $request->new_olt_vport        ? (int) $request->new_olt_vport        : null,
            'service'      => $request->new_olt_service      ? (int) $request->new_olt_service      : null,
            'vlan'         => $request->new_olt_vlan         ? (int) $request->new_olt_vlan         : null,
            'user_vlan'    => $request->new_olt_user_vlan    ? (int) $request->new_olt_user_vlan    : null,
            'profile'      => $request->new_olt_profile,
        ] : null;

        $relocationTicket->update([
            'move_olt'               => $moveOlt,
            'new_olt_device_id'      => $moveOlt ? $request->new_olt_device_id   : null,
            'new_olt_category'       => $moveOlt ? $request->new_olt_category     : null,
            'new_olt_port'           => $moveOlt ? $request->new_olt_port         : null,
            'new_olt_ont_id'         => $moveOlt ? $request->new_olt_ont_id       : null,
            'new_olt_sn'             => $moveOlt ? $request->new_olt_sn           : null,
            'new_olt_type'           => $moveOlt ? $request->new_olt_type         : null,
            'new_olt_config'         => $oltConfig,
            // ODP kini toggle mandiri — bisa diubah tanpa Pindah OLT.
            'move_odp'               => $moveOdp,
            'new_odp_id'             => $moveOdp ? $request->new_odp_id           : null,
            // Zona toggle mandiri.
            'move_zone'              => $moveZone,
            'new_zone_id'            => $moveZone ? $request->new_zone_id         : null,
            'move_mikrotik'          => $moveMikrotik,
            'new_mikrotik_device_id' => $moveMikrotik ? $request->new_mikrotik_device_id : null,
            'new_pppoe_username'     => $moveMikrotik ? $request->new_pppoe_username      : null,
            'new_pppoe_password'     => $moveMikrotik ? $request->new_pppoe_password      : null,
            'new_ip_address'         => $moveMikrotik ? $request->new_ip_address          : null,
            'new_pppoe_profile'      => $moveMikrotik ? $request->new_pppoe_profile       : null,
        ]);

        return back()->with('success', 'Data aktivasi ulang berhasil disimpan.');
    }

    public function uploadFieldPhotos(Request $request, RelocationTicket $relocationTicket)
    {
        $types = ['rumah', 'modem', 'odp', 'fo_power', 'speedtest'];
        $rules = [];
        foreach ($types as $type) {
            $rules['field_photo_' . $type] = 'nullable|image|max:5120';
        }
        $request->validate($rules);

        $existing = $relocationTicket->field_photos ?? [];
        $changed  = false;
        foreach ($types as $type) {
            $key = 'field_photo_' . $type;
            if ($request->hasFile($key)) {
                if (!empty($existing[$type])) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($existing[$type]);
                }
                $existing[$type] = $this->storeUpload($request->file($key), 'relocation/field-photos');
                $changed = true;
            }
        }

        if (!$changed) return back()->with('error', 'Tidak ada foto yang dipilih.');
        $relocationTicket->update(['field_photos' => $existing]);
        return back()->with('success', 'Foto lapangan berhasil disimpan.');
    }

    public function deleteFieldPhoto(Request $request, RelocationTicket $relocationTicket)
    {
        $type   = $request->input('type');
        $photos = $relocationTicket->field_photos ?? [];
        if ($type && isset($photos[$type])) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($photos[$type]);
            unset($photos[$type]);
            $relocationTicket->update(['field_photos' => array_filter($photos)]);
        }
        return back()->with('success', 'Foto berhasil dihapus.');
    }

    public function provisionOlt(Request $request, RelocationTicket $relocationTicket)
    {
        if (!$relocationTicket->move_olt || !$relocationTicket->new_olt_device_id) {
            return response()->json(['success' => false, 'message' => 'Data OLT belum diisi.']);
        }
        if (!$relocationTicket->new_olt_sn) {
            return response()->json(['success' => false, 'message' => 'Serial Number ONT belum diisi.']);
        }
        if (!$relocationTicket->new_olt_port) {
            return response()->json(['success' => false, 'message' => 'Port OLT belum diisi.']);
        }
        if (!$relocationTicket->new_olt_type) {
            return response()->json(['success' => false, 'message' => 'Tipe ONU belum diisi di form Aktivasi.']);
        }

        $oltDevice = OltDevice::find($relocationTicket->new_olt_device_id);
        if (!$oltDevice) {
            return response()->json(['success' => false, 'message' => 'Perangkat OLT tidak ditemukan.']);
        }

        try {
            $service = new OltService();
            if (!$service->connect($oltDevice)) {
                return response()->json(['success' => false, 'message' => 'Gagal koneksi ke OLT: ' . $service->getLastError()]);
            }

            $cfg    = $relocationTicket->new_olt_config ?? [];
            $ontId  = $relocationTicket->new_olt_ont_id ?? '1';
            $result = $service->registerOnt(
                port:           $relocationTicket->new_olt_port,
                ontId:          $ontId,
                sn:             $relocationTicket->new_olt_sn,
                type:           $relocationTicket->new_olt_type,
                name:           $cfg['onu_name'] ?? $relocationTicket->customer->name ?? '',
                gemport:        isset($cfg['gemport'])      ? (int) $cfg['gemport']      : null,
                servicePort:    isset($cfg['service_port']) ? (int) $cfg['service_port'] : null,
                vport:          isset($cfg['vport'])        ? (int) $cfg['vport']        : null,
                vlan:           isset($cfg['vlan'])         ? (int) $cfg['vlan']         : null,
                userVlan:       isset($cfg['user_vlan'])    ? (int) $cfg['user_vlan']    : null,
                tcont:          isset($cfg['tcont'])        ? (int) $cfg['tcont']        : null,
                profile:        $cfg['profile'] ?? '',
                service:        isset($cfg['service'])      ? (int) $cfg['service']      : null,
                pppoeUsername:  $relocationTicket->customer->pppoe_username ?? '',
                pppoePassword:  $relocationTicket->customer->pppoe_password ?? '',
            );

            $service->disconnect();

            if ($result['success']) {
                $relocationTicket->update(['olt_provisioned_at' => now()]);
                Log::info('OLT provisioning success', ['ticket' => $relocationTicket->ticket_number, 'output' => $result['output'] ?? '']);
                return response()->json(['success' => true, 'message' => $result['message'], 'output' => $result['output'] ?? '']);
            }

            return response()->json(['success' => false, 'message' => $result['message'], 'output' => $result['output'] ?? '']);
        } catch (\Throwable $e) {
            Log::error('OLT provisioning error', ['ticket' => $relocationTicket->ticket_number, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }
    }

    public function provisionMikrotik(Request $request, RelocationTicket $relocationTicket)
    {
        if (!$relocationTicket->move_mikrotik || !$relocationTicket->new_mikrotik_device_id) {
            return response()->json(['success' => false, 'message' => 'Data Mikrotik belum diisi.']);
        }

        $customer = $relocationTicket->customer;
        $username = $relocationTicket->new_pppoe_username ?: $customer->pppoe_username;
        $password = $relocationTicket->new_pppoe_password ?: $customer->pppoe_password;
        $profile  = $relocationTicket->new_pppoe_profile  ?: 'default';

        if (!$username || !$password) {
            return response()->json(['success' => false, 'message' => 'Username / Password PPPoE belum diisi.']);
        }

        $mikrotikDevice = MikrotikDevice::find($relocationTicket->new_mikrotik_device_id);
        if (!$mikrotikDevice) {
            return response()->json(['success' => false, 'message' => 'Perangkat Mikrotik tidak ditemukan.']);
        }

        try {
            $service = new MikrotikService();
            if (!$service->connect($mikrotikDevice)) {
                return response()->json(['success' => false, 'message' => 'Gagal koneksi ke Mikrotik.']);
            }

            $ok = $service->addPPPoEUser(
                username: $username,
                password: $password,
                profile:  $profile,
                service:  'pppoe',
                comment:  'Relokasi ' . $relocationTicket->ticket_number,
            );

            $service->disconnect();

            if ($ok) {
                $relocationTicket->update(['mikrotik_provisioned_at' => now()]);
                Log::info('Mikrotik provisioning success', ['ticket' => $relocationTicket->ticket_number]);
                return response()->json(['success' => true, 'message' => "User PPPoE '{$username}' berhasil ditambahkan ke " . $mikrotikDevice->name . '.']);
            }

            return response()->json(['success' => false, 'message' => 'Gagal menambahkan user PPPoE ke Mikrotik.']);
        } catch (\Throwable $e) {
            Log::error('Mikrotik provisioning error', ['ticket' => $relocationTicket->ticket_number, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }
    }

    public function oltPorts(Request $request)
    {
        $oltDeviceId = $request->input('olt_device_id');
        if (!$oltDeviceId) {
            return response()->json(['used_ports' => []]);
        }

        $usedPorts = \App\Models\Customer::where('olt_device_id', $oltDeviceId)
            ->whereNotNull('olt_port')
            ->whereIn('status', ['active','off_sementara'])
            ->pluck('olt_port')
            ->unique()
            ->sort()
            ->values();

        return response()->json(['used_ports' => $usedPorts]);
    }

    public function complete(Request $request, RelocationTicket $relocationTicket)
    {
        if ($relocationTicket->status === 'done') {
            return back()->with('error', 'Tiket sudah selesai.');
        }

        $request->validate([
            'new_address'  => 'required|string',
            'new_latitude' => 'required|numeric',
            'new_longitude'=> 'required|numeric',
        ]);

        DB::transaction(function () use ($request, $relocationTicket) {
            $relocationTicket->update([
                'status'      => 'done',
                'new_address' => $request->new_address,
                'new_latitude'=> $request->new_latitude,
                'new_longitude'=> $request->new_longitude,
                'completed_at'=> now(),
            ]);

            $customerUpdate = [
                'address'   => $request->new_address,
                'latitude'  => $request->new_latitude,
                'longitude' => $request->new_longitude,
            ];

            if ($relocationTicket->move_olt) {
                if ($relocationTicket->new_olt_device_id)  $customerUpdate['olt_device_id'] = $relocationTicket->new_olt_device_id;
                if ($relocationTicket->new_olt_port)       $customerUpdate['olt_port']      = $relocationTicket->new_olt_port;
                if ($relocationTicket->new_olt_ont_id)     $customerUpdate['olt_ont_id']    = $relocationTicket->new_olt_ont_id;
                if ($relocationTicket->new_olt_sn)         $customerUpdate['olt_sn']        = $relocationTicket->new_olt_sn;
            }

            // ODP diterapkan lewat toggle mandiri move_odp (lepas dari move_olt).
            if ($relocationTicket->move_odp && $relocationTicket->new_odp_id) {
                $customerUpdate['odp_id'] = $relocationTicket->new_odp_id;
            }

            // Zona diterapkan lewat toggle mandiri move_zone.
            if ($relocationTicket->move_zone && $relocationTicket->new_zone_id) {
                $customerUpdate['zone_id'] = $relocationTicket->new_zone_id;
            }

            if ($relocationTicket->move_mikrotik) {
                if ($relocationTicket->new_mikrotik_device_id) $customerUpdate['mikrotik_device_id'] = $relocationTicket->new_mikrotik_device_id;
                if ($relocationTicket->new_pppoe_username)     $customerUpdate['pppoe_username']      = $relocationTicket->new_pppoe_username;
                if ($relocationTicket->new_pppoe_password)     $customerUpdate['pppoe_password']      = $relocationTicket->new_pppoe_password;
                if ($relocationTicket->new_ip_address)         $customerUpdate['ip_address']          = $relocationTicket->new_ip_address;
            }

            $relocationTicket->customer->update($customerUpdate);
        });

        return back()->with('success', 'Tiket relokasi berhasil diselesaikan dan data pelanggan telah diperbarui.');
    }

    public function cancel(RelocationTicket $relocationTicket)
    {
        if ($relocationTicket->status === 'done') {
            return back()->with('error', 'Tiket sudah selesai, tidak bisa dibatalkan.');
        }
        $relocationTicket->update(['status' => 'cancelled']);
        return back()->with('success', 'Tiket relokasi dibatalkan.');
    }

    public function destroy(RelocationTicket $relocationTicket)
    {
        if ($relocationTicket->status === 'done') {
            return back()->with('error', 'Tiket yang sudah selesai tidak bisa dihapus.');
        }
        $relocationTicket->delete();
        return redirect()->route('relocation-tickets.index')->with('success', 'Tiket relokasi dihapus.');
    }

    public function bulkDelete(Request $request)
    {
        $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer|exists:relocation_tickets,id',
        ]);

        $tickets = RelocationTicket::whereIn('id', $request->ids)->get();
        $skipped = 0;
        $deleted = 0;

        foreach ($tickets as $ticket) {
            if ($ticket->status === 'done') { $skipped++; continue; }
            $ticket->delete();
            $deleted++;
        }

        $msg = "Berhasil menghapus {$deleted} tiket relokasi.";
        if ($skipped > 0) $msg .= " {$skipped} tiket dilewati karena sudah selesai.";

        return redirect()->route('relocation-tickets.index')->with('success', $msg);
    }

    public function edit(RelocationTicket $relocationTicket)
    {
        if ($relocationTicket->status === 'done') {
            return redirect()->route('relocation-tickets.show', $relocationTicket)
                             ->with('error', 'Tiket yang sudah selesai tidak bisa diedit.');
        }

        $relocationTicket->load(['customer', 'technician']);
        $technicians = User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return view('tickets.relocation.edit', compact('relocationTicket', 'technicians'));
    }

    public function update(Request $request, RelocationTicket $relocationTicket)
    {
        if ($relocationTicket->status === 'done') {
            return back()->with('error', 'Tiket yang sudah selesai tidak bisa diedit.');
        }

        $request->validate([
            'technician_ids'   => 'nullable|array',
            'technician_ids.*' => 'exists:users,id',
            'new_address'      => 'required|string',
            'new_latitude'     => 'required|numeric|between:-90,90',
            'new_longitude'    => 'required|numeric|between:-180,180',
            'new_house_photo'  => 'nullable|image|max:5120',
            'notes'            => 'nullable|string|max:1000',
            'status'           => 'nullable|in:pending,in_progress,cancelled',
        ]);

        $techIds   = array_values(array_filter($request->input('technician_ids', [])));
        $primaryId = $techIds[0] ?? null;

        $payload = [
            'technician_id'  => $primaryId,
            'technician_ids' => $techIds ?: null,
            'new_address'    => $request->new_address,
            'new_latitude'   => $request->new_latitude,
            'new_longitude'  => $request->new_longitude,
            'notes'          => $request->notes,
        ];

        if ($request->filled('status')) {
            $payload['status'] = $request->status;
        }

        if ($request->hasFile('new_house_photo')) {
            if ($relocationTicket->new_house_photo) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($relocationTicket->new_house_photo);
            }
            $payload['new_house_photo'] = $this->storeUpload($request->file('new_house_photo'), 'relocation/house-photos');
        }

        $relocationTicket->update($payload);

        return redirect()->route('relocation-tickets.show', $relocationTicket)
                         ->with('success', 'Tiket relokasi #' . $relocationTicket->ticket_number . ' berhasil diperbarui.');
    }
}
