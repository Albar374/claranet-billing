<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Models\CustomerDismantle;
use App\Models\DismantleTicket;
use App\Models\InventoryItem;
use App\Models\ItemRequest;
use App\Models\ItemRequestItem;
use App\Models\MikrotikDevice;
use App\Models\OltDevice;
use App\Models\PointLog;
use App\Models\ProjectTicket;
use App\Models\RelocationTicket;
use App\Models\Ticket;
use App\Models\InventoryTransaction;
use App\Models\User;
use App\Models\UserItemHolding;
use App\Services\AppNotificationService;
use App\Services\CompanyContext;
use App\Services\CompanyMerge;
use App\Services\ItemFlowService;
use App\Services\MikrotikService;
use App\Services\OltService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TeknisiPortalController extends Controller
{
    use CompressesImageUpload;

    /** Cache per-request hasil lookup reseller_teknisi (dipanggil di banyak aksi). */
    private bool $resellerIdLoaded = false;
    private ?int $resellerIdCache  = null;

    // Reseller ID jika teknisi ini milik reseller (teknisi mitra), null jika teknisi ISP.
    private function getResellerId(): ?int
    {
        if (!$this->resellerIdLoaded) {
            // Sumber tunggal: User::resellerIdAsTeknisi() (cek pivot reseller_teknisi di semua koneksi perusahaan).
            $user = Auth::user();
            $rid  = $user && method_exists($user, 'resellerIdAsTeknisi')
                ? $user->resellerIdAsTeknisi()
                : DB::table('reseller_teknisi')->where('user_id', Auth::id())->value('reseller_id');
            $this->resellerIdCache  = $rid !== null ? (int) $rid : null;
            $this->resellerIdLoaded = true;
        }
        return $this->resellerIdCache;
    }

    /**
     * Otorisasi aksi tiket: user wajib teknisi yang ditugaskan, DAN teknisi mitra
     * hanya boleh mengakses tiket milik reseller-nya (bukan tiket ISP / mitra lain).
     * Perbandingan int-cast: reseller_id dari DB bisa datang sebagai string.
     */
    private function authorizeTicket(Ticket $ticket): void
    {
        abort_if(!$ticket->technicians->contains('id', Auth::id()), 403);
        $rid = $this->getResellerId();
        if ($rid !== null) {
            abort_if((int) $ticket->reseller_id !== $rid, 403, 'Tiket ini bukan milik mitra Anda.');
        }
    }

    /**
     * Scope reseller untuk data pendukung tiket (ODP, VLAN, barang, MikroTik):
     * teknisi mitra -> reseller-nya; tiket milik reseller -> reseller tsb;
     * tiket ISP oleh teknisi ISP -> null (perilaku lama, tidak berubah).
     */
    private function ticketResellerId(Ticket $ticket): ?int
    {
        return $this->getResellerId() ?? ((int) $ticket->reseller_id ?: null);
    }

    /** ID tiket di koneksi $conn yang ditugaskan ke $userId (teknisi mitra: hanya tiket reseller-nya). */
    private function assignedTicketIds(string $conn, int $userId)
    {
        $rid = $this->getResellerId();
        return DB::connection($conn)->table('ticket_technicians')
            ->where('ticket_technicians.user_id', $userId)
            ->when($rid !== null, fn($q) => $q
                ->join('tickets', 'tickets.id', '=', 'ticket_technicians.ticket_id')
                ->where('tickets.reseller_id', $rid))
            ->pluck('ticket_technicians.ticket_id');
    }

    /** URL detail tiket di portal reseller (untuk notifikasi ke pemilik mitra). */
    private function resellerTicketUrl(Ticket $ticket): string
    {
        try {
            return $ticket->type === 'pemasangan'
                ? route('reseller.installation.show', $ticket->id)
                : route('reseller.tickets.show', $ticket->id);
        } catch (\Throwable) {
            return '#';
        }
    }

    /** Notif in-app ke pemilik mitra bila tiket milik reseller (gagal notif tidak menggagalkan aksi). */
    private function notifyTicketReseller(Ticket $ticket, string $type, string $title, string $body): void
    {
        if (!$ticket->reseller_id) return;
        try {
            app(AppNotificationService::class)->notifyReseller(
                (int) $ticket->reseller_id, $type, $title, $body, $this->resellerTicketUrl($ticket)
            );
        } catch (\Throwable $e) {
            Log::warning('Notif reseller (teknisi portal) gagal: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);
        }
    }

    /** Redirect untuk fitur gudang ISP yang tidak berlaku bagi teknisi mitra. */
    private function mitraStockBlocked()
    {
        return redirect()->route('teknisi.my-items')->with('error',
            'Barang teknisi mitra dikelola oleh mitra Anda (Gudang Mitra). Hubungi mitra untuk penambahan, pengembalian, atau barang rusak.');
    }

    public function dashboard()
    {
        $user       = Auth::user();
        $ctx        = app(CompanyContext::class);
        $resellerId = $this->getResellerId();

        // SELALU pakai multi-DB scan: tiket bisa dibuat di Co. A maupun Co. B,
        // pivot ticket_technicians ada di masing-masing DB. Teknisi (regardless
        // company_id) bisa di-assign ke tiket dari KEDUA perusahaan.
        return $this->dashboardSharedStaff($user);
    }

    private function dashboardSharedStaff(User $user): \Illuminate\Http\Response|\Illuminate\Contracts\View\View
    {
        // Helper: ambil ticket_id dari satu koneksi berdasarkan user_id
        $ticketIds = fn(string $conn) => $this->assignedTicketIds($conn, (int) $user->id);

        $stats = [
            'open_tickets'   => CompanyMerge::sum(fn($conn) =>
                Ticket::on($conn)->whereIn('id', $ticketIds($conn))->whereNull('closed_at')->count()),
            'closed_tickets' => CompanyMerge::sum(fn($conn) =>
                Ticket::on($conn)->whereIn('id', $ticketIds($conn))->whereNotNull('closed_at')->count()),
            'pending_requests' => ItemRequest::where('requester_id', $user->id)->where('status', 'pending')->count(),
            'items_holding'  => UserItemHolding::where('user_id', $user->id)->sum('qty'),
            'total_points'   => PointLog::totalForUser($user->id),
        ];

        // Recent active tickets dari kedua DB
        $recentTickets = CompanyMerge::collect(fn($conn) =>
            Ticket::on($conn)
                ->whereIn('id', $ticketIds($conn))
                ->whereNull('closed_at')
                ->select('id', 'ticket_number', 'title', 'type', 'status', 'customer_id', 'closed_at', 'resolved_at', 'created_at')
                ->latest()->take(5)->get()
        )->sortByDesc('created_at')->take(5);

        // Load customer dari koneksi yang tepat (group by company)
        $this->loadCustomerRelations($recentTickets);

        // 6-month chart dari kedua DB
        $from = now()->copy()->subMonths(5)->startOfMonth();
        $allRows = CompanyMerge::collect(fn($conn) =>
            Ticket::on($conn)
                ->whereIn('id', $ticketIds($conn))
                ->whereNotNull('closed_at')
                ->where('closed_at', '>=', $from)
                ->selectRaw("type, DATE_FORMAT(closed_at, '%Y-%m') as ym, COUNT(*) as c")
                ->groupBy('type', 'ym')->get()
        );

        $pemasangan = $allRows->where('type', 'pemasangan')
            ->groupBy('ym')->map(fn($g) => $g->sum('c'));
        $gangguan   = $allRows->where('type', 'gangguan')
            ->groupBy('ym')->map(fn($g) => $g->sum('c'));

        $labels = []; $pemasanganData = []; $gangguanData = [];
        for ($i = 5; $i >= 0; $i--) {
            $m   = now()->copy()->subMonths($i)->startOfMonth();
            $key = $m->format('Y-m');
            $labels[]         = $m->locale('id')->isoFormat('MMM YY');
            $pemasanganData[] = (int) ($pemasangan[$key] ?? 0);
            $gangguanData[]   = (int) ($gangguan[$key]   ?? 0);
        }
        $chart = ['labels' => $labels, 'pemasangan' => $pemasanganData, 'gangguan' => $gangguanData];

        return view('teknisi.dashboard', compact('user', 'stats', 'recentTickets', 'chart'));
    }

    /**
     * Muat relasi customer dari koneksi yang sesuai (berdasarkan _company).
     */
    private function loadCustomerRelations(\Illuminate\Support\Collection $tickets): void
    {
        $byCompany = $tickets->groupBy('_company');
        foreach ($byCompany as $companyId => $group) {
            $conn        = (int) $companyId === CompanyContext::COMPANY_B
                ? CompanyContext::CONNECTION_B
                : CompanyContext::CONNECTION_A;
            $customerIds = $group->pluck('customer_id')->filter()->unique();
            if ($customerIds->isNotEmpty()) {
                $customers = Customer::on($conn)->whereIn('id', $customerIds)->get()->keyBy('id');
                foreach ($group as $t) {
                    $t->setRelation('customer', $customers->get($t->customer_id));
                }
            }
            // Tiket pemasangan: pelanggan belum dibuat → nama ada di prospect.
            $prospectIds = $group->pluck('prospect_id')->filter()->unique();
            if ($prospectIds->isNotEmpty()) {
                $prospects = \App\Models\ProspectCustomer::on($conn)->whereIn('id', $prospectIds)->get()->keyBy('id');
                foreach ($group as $t) {
                    if ($t->prospect_id) $t->setRelation('prospect', $prospects->get($t->prospect_id));
                }
            }
        }
    }

    public function tickets(Request $request)
    {
        return $this->listTickets($request, null);
    }

    public function installationTickets(Request $request)
    {
        return $this->listTickets($request, 'pemasangan', 'open');
    }

    public function installationTicketsDone(Request $request)
    {
        return $this->listTickets($request, 'pemasangan', 'closed');
    }

    public function complaintTickets(Request $request)
    {
        return $this->listTickets($request, 'gangguan', 'open');
    }

    public function complaintTicketsDone(Request $request)
    {
        return $this->listTickets($request, 'gangguan', 'closed');
    }

    public function surveyTickets(Request $request)
    {
        return $this->listTickets($request, 'survei', 'open');
    }

    private function listTickets(Request $request, ?string $type, ?string $defaultStatus = null)
    {
        $user       = Auth::user();
        $ctx        = app(CompanyContext::class);
        $resellerId = $this->getResellerId();

        $titles = [
            'pemasangan-open'   => 'Tiket Pemasangan',
            'pemasangan-closed' => 'Tiket Pemasangan Selesai',
            'gangguan-open'     => 'Tiket Gangguan',
            'gangguan-closed'   => 'Tiket Gangguan Selesai',
            'survei-open'       => 'Tiket Survei',
            'survei-closed'     => 'Tiket Survei Selesai',
        ];
        $status   = $defaultStatus ?? $request->input('status');
        $titleKey = ($type ?? 'all') . '-' . ($status ?? 'all');

        // SELALU pakai multi-DB scan untuk teknisi: tiket bisa dibuat di mysql atau
        // mysql_b. Pivot ticket_technicians ada di kedua DB sesuai parent Ticket.
        return $this->listTicketsSharedStaff($request, $user, $type, $defaultStatus, $titles, $titleKey);
    }

    private function listTicketsSharedStaff(
        Request $request,
        User $user,
        ?string $type,
        ?string $defaultStatus,
        array $titles,
        string $titleKey
    ): \Illuminate\Contracts\View\View {
        $status  = $defaultStatus ?? $request->input('status');
        $search  = $request->input('q');
        $perPage = 15;
        $page    = (int) $request->get('page', 1);

        // Ambil semua ID + created_at dari kedua DB (untuk pengurutan + paginasi)
        $allTuples = CompanyMerge::collect(function (string $conn) use ($user, $type, $request, $status, $search) {
            $ticketIds = $this->assignedTicketIds($conn, (int) $user->id);

            $q = Ticket::on($conn)->whereIn('id', $ticketIds)
                ->select('id', 'created_at');

            if ($type) {
                $q->where('type', $type);
            } elseif ($t = $request->input('type')) {
                $q->where('type', $t);
            }
            if ($status === 'open')   $q->whereNull('closed_at');
            if ($status === 'closed') $q->whereNotNull('closed_at');
            if ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('ticket_number', 'like', "%{$search}%")
                      ->orWhere('title', 'like', "%{$search}%");
                });
            }

            return $q->orderByDesc('created_at')->get();
        })->sortByDesc('created_at')->values();

        $total = $allTuples->count();

        // Ambil data lengkap hanya untuk halaman saat ini
        $pageIds = $allTuples->forPage($page, $perPage);
        $byCompany = $pageIds->groupBy('_company');

        $pageTickets = collect();
        foreach ($byCompany as $companyId => $items) {
            $conn = (int) $companyId === CompanyContext::COMPANY_B
                ? CompanyContext::CONNECTION_B
                : CompanyContext::CONNECTION_A;
            $ids = $items->pluck('id');
            $batch = Ticket::on($conn)->whereIn('id', $ids)->orderByDesc('created_at')->get();
            foreach ($batch as $t) {
                $t->_company = (int) $companyId;
            }
            $pageTickets = $pageTickets->merge($batch);
        }
        $pageTickets = $pageTickets->sortByDesc('created_at')->values();
        $this->loadCustomerRelations($pageTickets);

        $tickets = new \Illuminate\Pagination\LengthAwarePaginator(
            $pageTickets,
            $total,
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // Recap & chart untuk closed + type
        $recap = null;
        $chart = null;
        if ($defaultStatus === 'closed' && $type) {
            $ticketIdsForConn = fn(string $conn) => $this->assignedTicketIds($conn, (int) $user->id);

            $makeBase = fn(string $conn) => Ticket::on($conn)
                ->whereIn('id', $ticketIdsForConn($conn))
                ->where('type', $type)->whereNotNull('closed_at');

            $recap = [
                'total'      => CompanyMerge::sum(fn($conn) => $makeBase($conn)->count()),
                'this_month' => CompanyMerge::sum(fn($conn) => $makeBase($conn)->where('closed_at', '>=', now()->startOfMonth())->count()),
                'this_week'  => CompanyMerge::sum(fn($conn) => $makeBase($conn)->where('closed_at', '>=', now()->startOfWeek())->count()),
                'today'      => CompanyMerge::sum(fn($conn) => $makeBase($conn)->whereDate('closed_at', today())->count()),
                'label_this_month' => now()->locale('id')->isoFormat('MMMM YYYY'),
            ];

            $from    = now()->copy()->subMonths(5)->startOfMonth();
            $allRows = CompanyMerge::collect(fn($conn) =>
                $makeBase($conn)->where('closed_at', '>=', $from)
                    ->selectRaw("DATE_FORMAT(closed_at, '%Y-%m') as ym, COUNT(*) as c")
                    ->groupBy('ym')->get()
            );
            $byYm = $allRows->groupBy('ym')->map(fn($g) => $g->sum('c'));

            $labels = []; $values = [];
            for ($i = 5; $i >= 0; $i--) {
                $m = now()->copy()->subMonths($i)->startOfMonth();
                $labels[] = $m->locale('id')->isoFormat('MMM YYYY');
                $values[] = (int) ($byYm[$m->format('Y-m')] ?? 0);
            }
            $chart = ['labels' => $labels, 'values' => $values];
        }

        return view('teknisi.tickets', [
            'tickets'     => $tickets,
            'mode'        => $type ?? 'all',
            'fixedStatus' => $defaultStatus,
            'pageTitle'   => $titles[$titleKey] ?? 'Tiket Saya',
            'recap'       => $recap,
            'chart'       => $chart,
            'ticketType'  => $type,
            'isShared'    => true,
        ]);
    }

    public function showTicket(Ticket $ticket)
    {
        $user       = Auth::user();
        $resellerId = $this->getResellerId();
        $this->authorizeTicket($ticket); // termasuk: teknisi mitra hanya tiket reseller-nya

        $ticket->load([
            'customer.package', 'customer.odp', 'customer.oltDevice', 'customer.zone',
            // Untuk tiket pemasangan, data ada di prospect (customer belum dibuat sebelum tiket close)
            'prospect.package', 'prospect.zone', 'prospect.odp', 'prospect.oltDevice', 'prospect.mikrotikDevice',
            'complaintType', 'repairType', 'repairTypes', 'technicians', 'progresses',
        ]);

        // Stok yang dipegang teknisi ini
        $holdings = UserItemHolding::with('item.category')->where('user_id', $user->id)->get();

        // Perangkat yang saat ini dipegang pelanggan (transaksi type=out ke customer, belum returned)
        $customerDevices = collect();
        if ($ticket->customer_id) {
            $customerDevices = InventoryTransaction::with('item.category')
                ->where('type', 'out')
                ->where('related_type', \App\Models\Customer::class)
                ->where('related_id', $ticket->customer_id)
                ->whereNull('returned_at')
                ->latest()->get();
        }

        $repairTypes = \App\Models\RepairType::active()->orderBy('name')->get();

        // Barang yang sudah diinput untuk tiket ini (dari inventory_transactions yang notes mengandung ticket ref).
        // Bisa terkait Customer (gangguan/perbaikan) atau ProspectCustomer (pemasangan, customer belum dibuat).
        $ticketItems = InventoryTransaction::with('item')
            ->where('notes', 'like', '%' . $ticket->ticket_number . '%')
            ->where(function ($q) use ($ticket) {
                if ($ticket->customer_id) {
                    $q->orWhere(function ($qq) use ($ticket) {
                        $qq->where('related_type', \App\Models\Customer::class)
                           ->where('related_id', $ticket->customer_id);
                    });
                }
                if ($ticket->prospect_id) {
                    $q->orWhere(function ($qq) use ($ticket) {
                        $qq->where('related_type', \App\Models\ProspectCustomer::class)
                           ->where('related_id', $ticket->prospect_id);
                    });
                }
            })
            ->get();

        // Scope reseller: teknisi mitra / tiket milik reseller -> data reseller tsb; tiket ISP -> perilaku lama.
        $resellerId = $this->ticketResellerId($ticket);
        // ODP dipakai di kartu ODP untuk pemasangan, DAN untuk gangguan (set/ubah ODP pelanggan).
        $needOdps = $ticket->type === 'pemasangan' || ($ticket->type === 'gangguan' && $ticket->customer_id);
        $odps = $needOdps
            ? \App\Models\Odp::where('is_active', true)
                ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
                ->orderBy('name')->get()
            : collect();

        // VLAN lookup: vlan_id (int) => name, dipakai di view Data Teknis untuk format "100 — Internet"
        $vlanLookup = \App\Models\Vlan::orderBy('vlan_id')
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->pluck('name', 'vlan_id')
            ->toArray();

        // Apakah tiket ini hidup di DB B? Kalau ya, semua form pada halaman ini
        // perlu carry ?c=b / input c=b supaya SetCompanyContext switch ke mysql_b
        // saat POST datang (jika tidak, route-model binding cari di mysql → 404).
        $companyQuery = $ticket->getConnectionName() === CompanyContext::CONNECTION_B ? '?c=b' : '';
        $companyFlag  = $ticket->getConnectionName() === CompanyContext::CONNECTION_B ? 'b' : '';

        // Barang terpasang MANUAL (khusus gangguan) + daftar jenis dari gudang.
        $manualItems = \App\Models\TicketManualItem::on($ticket->getConnectionName())
            ->where('ticket_id', $ticket->id)->orderBy('id')->get();
        $inventoryCategories = \App\Models\InventoryCategory::active()
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId), fn($q) => $q->whereNull('reseller_id'))
            ->orderBy('name')->get(['id', 'name']);
        // Nama barang gudang untuk dropdown "Nama perangkat" pada input manual (searchable).
        // Sertakan nama kategori supaya jenis bisa terisi otomatis saat barang dipilih.
        $inventoryItems = \App\Models\InventoryItem::with('category:id,name')
            ->where('is_active', true)
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId), fn($q) => $q->whereNull('reseller_id'))
            ->orderBy('name')->get(['id', 'name', 'inventory_category_id'])
            ->unique('name')->values();

        // Riwayat tiket pelanggan ini (untuk tombol "Riwayat Tiket" di tiket gangguan).
        $customerTickets = collect();
        if ($ticket->customer_id) {
            $customerTickets = \App\Models\Ticket::on($ticket->getConnectionName())
                ->where('customer_id', $ticket->customer_id)
                ->with(['complaintType', 'repairTypes', 'technicians'])
                ->latest()->limit(20)->get();
        }

        return view('teknisi.ticket-show', compact('ticket', 'holdings', 'customerDevices', 'repairTypes', 'ticketItems', 'odps', 'vlanLookup', 'companyQuery', 'companyFlag', 'manualItems', 'inventoryCategories', 'inventoryItems', 'customerTickets'));
    }

    /**
     * Cek status PPPoE pelanggan (online/offline) di MikroTik untuk kartu Data Teknis.
     * Dipanggil async dari halaman detail tiket agar tidak memperlambat load halaman.
     * Sumber username/perangkat: customer (gangguan) atau prospect (pemasangan).
     */
    public function ticketPppoeStatus(Ticket $ticket)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);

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

        $service = new \App\Services\MikrotikService();
        $deviceId = $entity->mikrotik_device_id ?? null;
        // Tiket mitra: hanya MikroTik milik reseller tsb (jangan scan router ISP / mitra lain).
        $scopeRid = $this->ticketResellerId($ticket);
        $devices = \App\Models\MikrotikDevice::where('is_active', true)
            ->when($deviceId, fn($q) => $q->where('id', $deviceId))
            ->when($scopeRid !== null, fn($q) => $q->where('reseller_id', $scopeRid))
            ->get();

        foreach ($devices as $device) {
            try {
                if (!$service->connect($device)) continue;
                $s      = $service->getActivePppoeSession($username);
                $secret = $service->getPppSecretInfo($username);
                $service->disconnect();

                if ($s) {
                    return response()->json([
                        'online'  => true,
                        'available' => true,
                        'address' => $s['address'] ?? null,
                        'uptime'  => $s['uptime']  ?? null,
                        'caller'  => $s['caller-id'] ?? null,
                    ]);
                }
                if ($secret) {
                    return response()->json([
                        'online' => false,
                        'available' => true,
                        'last_disconnect_reason' => $secret['last_disconnect_reason'] ?? null,
                        'last_logged_out'        => $secret['last_logged_out'] ?? null,
                    ]);
                }
            } catch (\Throwable) {}
        }

        return response()->json(['online' => false, 'available' => false]);
    }

    /** Teknisi menginput redaman (dBm) hasil ukur di lokasi pemasangan. */
    public function saveTicketRx(Request $request, Ticket $ticket)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);
        abort_unless($ticket->type === 'pemasangan', 404);
        $request->merge(['technician_rx' => Ticket::normalizeRx($request->input('technician_rx'))]);

        $data = $request->validate(['technician_rx' => Ticket::TECHNICIAN_RX_RULE], [
            'technician_rx.between' => 'Redaman harus bernilai negatif, antara -50 dan -1 dBm (contoh: -19.5).',
        ]);
        $ticket->update([
            'technician_rx'    => round((float) $data['technician_rx'], 2),
            'technician_rx_at' => now(),
            'technician_rx_by' => $user->id,
        ]);

        return back()->with('success', 'Redaman ' . number_format((float) $data['technician_rx'], 2) . ' dBm tersimpan.');
    }

    public function uploadFieldPhotos(Request $request, Ticket $ticket)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);

        $request->validate([
            'photos.*' => 'nullable|image|max:5120',
        ]);

        $fields = ['photo_progress_1','photo_modem','photo_odp','photo_fo_power','photo_speedtest'];
        $updates = [];
        foreach ($fields as $field) {
            if ($request->hasFile($field)) {
                $path = $this->storeUpload($request->file($field), 'ticket-photos');
                $updates[$field] = $path;
            }
        }

        if ($updates) {
            $ticket->update($updates);
            return back()->with('success', 'Foto lapangan berhasil disimpan.');
        }

        return back()->with('info', 'Tidak ada foto yang diupload.');
    }

    /**
     * Detail Tiket Survei (teknisi) — form isi hasil survei lapangan.
     */
    public function showSurveyTicket(Ticket $ticket)
    {
        $user       = Auth::user();
        $resellerId = $this->getResellerId();
        abort_unless($ticket->type === 'survei', 404);
        $this->authorizeTicket($ticket);

        $ticket->load(['prospect.package', 'prospect.zone', 'prospect.odp', 'technicians']);
        $companyQuery = $ticket->getConnectionName() === CompanyContext::CONNECTION_B ? '?c=b' : '';

        return view('teknisi.survey-show', compact('ticket', 'companyQuery'));
    }

    /**
     * Simpan hasil survei lapangan dari teknisi (foto ODP/Jalur/Rumah/Output ODP + kendala).
     */
    public function uploadSurveyResult(Request $request, Ticket $ticket)
    {
        $user = Auth::user();
        abort_unless($ticket->type === 'survei', 404);
        $this->authorizeTicket($ticket);

        $request->validate([
            'survey_photo_odp'        => 'nullable|image|max:5120',
            'survey_photo_jalur'      => 'nullable|image|max:5120',
            'survey_photo_rumah'      => 'nullable|image|max:5120',
            'survey_photo_output_odp' => 'nullable|image|max:5120',
            'survey_notes'            => 'nullable|string|max:2000',
        ]);

        $updates = [];
        foreach (['survey_photo_odp', 'survey_photo_jalur', 'survey_photo_rumah', 'survey_photo_output_odp'] as $field) {
            if ($request->hasFile($field)) {
                if ($ticket->$field) {
                    try { \Storage::disk('public')->delete($ticket->$field); } catch (\Throwable) {}
                }
                $updates[$field] = $this->storeUpload($request->file($field), 'tickets/survey');
            }
        }
        if ($request->has('survey_notes')) {
            $updates['survey_notes'] = $request->input('survey_notes');
        }

        // Tandai survei selesai (menunggu admin untuk masukkan ke antrian pelanggan baru).
        $updates['surveyed_at'] = $ticket->surveyed_at ?? now();
        if ($ticket->status === 'open') {
            $updates['status']      = 'resolved';
            $updates['resolved_at'] = now();
            $updates['resolved_by'] = $user->id;
        }

        $ticket->update($updates);

        return back()->with('success', 'Hasil survei berhasil disimpan.');
    }

    /**
     * Update foto data lapangan PELANGGAN (Speedtest / Power FO) dari tiket gangguan.
     * Memperbarui foto yang tersimpan saat pemasangan (kolom di tabel customers),
     * mis. saat teknisi memperbaiki & speedtest ulang.
     */
    public function updateCustomerPhotos(Request $request, Ticket $ticket)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);
        abort_if(!$ticket->customer_id, 422, 'Tiket ini belum terhubung ke pelanggan.');

        $request->validate([
            'photo_speedtest' => 'nullable|image|max:10240',
            'photo_fo_power'  => 'nullable|image|max:10240',
        ]);

        $customer = \App\Models\Customer::findOrFail($ticket->customer_id);
        $updates  = [];
        foreach (['photo_speedtest', 'photo_fo_power'] as $field) {
            if ($request->hasFile($field)) {
                if ($customer->$field) {
                    try { \Storage::disk('public')->delete($customer->$field); } catch (\Throwable) {}
                }
                $updates[$field] = $this->storeUpload($request->file($field), 'customers/field-photos');
            }
        }

        if ($updates) {
            $customer->update($updates);
            return back()->with('success', 'Foto data lapangan pelanggan diperbarui.');
        }
        return back()->with('info', 'Tidak ada foto yang diupload.');
    }

    public function submitTicketItems(Request $request, Ticket $ticket)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);

        // Pemasangan: customer belum ada, pakai prospect sebagai related entity.
        // Tipe lain (gangguan/relokasi): wajib sudah ada customer.
        $isPemasanganProspect = $ticket->type === 'pemasangan' && !$ticket->customer_id && $ticket->prospect_id;
        if (!$ticket->customer_id && !$isPemasanganProspect) {
            abort(422, 'Tiket belum memiliki pelanggan atau calon pelanggan.');
        }

        // Validasi exists wajib pakai koneksi mysql (canonical inventory),
        // bukan default connection request — karena dari portal Perusahaan B
        // default = mysql_b yang isinya mirror, bisa belum tersinkron sempurna.
        $data = $request->validate([
            'items'          => 'required|array|min:1',
            'items.*.id'     => 'required|exists:mysql.inventory_items,id',
            'items.*.qty'    => 'required|integer|min:1',
            'items.*.sn'     => 'nullable|string|max:2000',
            'notes'          => 'nullable|string|max:500',
        ]);

        // Batas: satu pemasangan = satu unit ONT. Hitung ONT pada submission ini
        // + ONT yang sudah pernah diinput untuk tiket ini, tolak bila total > 1.
        if ($ticket->type === 'pemasangan') {
            $newOntUnits = 0;
            foreach ($data['items'] as $row) {
                $it = InventoryItem::with('category')->find($row['id']);
                if ($it && strtoupper($it->category?->name ?? '') === 'ONT') {
                    $newOntUnits += (int) $row['qty'];
                }
            }
            $existingOntUnits = (int) InventoryTransaction::where('notes', 'like', '%' . $ticket->ticket_number . '%')
                ->where('type', 'out')
                ->when($ticket->customer_id, fn($q) => $q->where(fn($qq) => $qq
                    ->where('related_type', \App\Models\Customer::class)->where('related_id', $ticket->customer_id)))
                ->when($isPemasanganProspect, fn($q) => $q->where(fn($qq) => $qq
                    ->where('related_type', \App\Models\ProspectCustomer::class)->where('related_id', $ticket->prospect_id)))
                ->whereHas('item.category', fn($q) => $q->where('name', 'ONT'))
                ->sum('quantity');

            if ($newOntUnits + $existingOntUnits > 1) {
                return back()->with('error', 'Hanya boleh satu unit ONT per pemasangan. ONT sudah/akan melebihi 1.');
            }
        }

        $flow     = app(ItemFlowService::class);
        $noteRef  = "Via tiket {$ticket->ticket_number}" . (!empty($data['notes']) ? "\n{$data['notes']}" : '');

        $customer = $ticket->customer_id ? \App\Models\Customer::findOrFail($ticket->customer_id) : null;
        $prospect = $isPemasanganProspect ? \App\Models\ProspectCustomer::findOrFail($ticket->prospect_id) : null;

        try {
            $mitraRid = $this->getResellerId();
            foreach ($data['items'] as $row) {
                $item   = InventoryItem::with('category')->findOrFail($row['id']);
                // Teknisi mitra hanya boleh memakai barang dari gudang reseller-nya.
                if ($mitraRid !== null && (int) $item->reseller_id !== $mitraRid) {
                    throw new \RuntimeException("{$item->name} bukan barang gudang mitra Anda.");
                }
                $isOnt  = strtoupper($item->category?->name ?? '') === 'ONT';
                $qty    = (int) $row['qty'];
                $snList = !empty($row['sn']) ? array_values(array_filter(array_map('trim', explode(',', $row['sn'])))) : [];

                if ($isOnt) {
                    if (count($snList) !== $qty) {
                        throw new \RuntimeException("SN untuk {$item->name} harus sejumlah qty (dipilih " . count($snList) . ", butuh {$qty}).");
                    }
                }

                // SN dibawa langsung ke transaksi out (bukan tambal last-trx).
                $snStr = $snList ? implode(',', $snList) : null;
                if ($customer) {
                    $flow->handOverToCustomer($item, $user, $customer, $qty, $noteRef, $snStr);
                } else {
                    $flow->handOverToProspect($item, $user, $prospect, $qty, $noteRef, $snStr);
                }
            }
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal: ' . $e->getMessage());
        }

        return back()->with('success', 'Barang berhasil diinput dan dicatat ke ' . ($customer ? 'data pelanggan' : 'calon pelanggan') . '.');
    }

    /**
     * Hapus 1 barang terpasang (InventoryTransaction 'out') dari tiket — mengembalikan
     * qty ke stok teknisi. SN otomatis kembali (SN teknisi dihitung dari transaksi).
     * Hanya boleh saat tiket BELUM selesai/closed & oleh teknisi tiket.
     */
    public function deleteTicketItem(Request $request, Ticket $ticket, InventoryTransaction $transaction)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);
        abort_if(in_array($ticket->status, ['closed', 'done', 'selesai'], true), 422,
            'Tiket sudah selesai — barang tidak bisa dihapus.');

        // Transaksi wajib milik tiket ini (notes memuat nomor tiket) + entity tiket + tipe out.
        $belongsToTicket = $transaction->type === 'out'
            && str_contains((string) $transaction->notes, $ticket->ticket_number)
            && (
                ($ticket->customer_id && $transaction->related_type === \App\Models\Customer::class && (int) $transaction->related_id === (int) $ticket->customer_id)
                || ($ticket->prospect_id && $transaction->related_type === \App\Models\ProspectCustomer::class && (int) $transaction->related_id === (int) $ticket->prospect_id)
            );
        abort_if(!$belongsToTicket, 404, 'Barang tidak ditemukan pada tiket ini.');

        try {
            DB::transaction(function () use ($transaction, $user) {
                // Kembalikan qty ke holding teknisi (buat baru bila sudah 0/terhapus).
                $holding = \App\Models\UserItemHolding::firstOrNew([
                    'user_id'           => $user->id,
                    'inventory_item_id' => $transaction->inventory_item_id,
                ]);
                $holding->qty = (int) $holding->qty + (int) $transaction->quantity;
                $holding->save();

                // Hapus transaksi 'out' → SN (kalau ada) otomatis kembali dihitung sbg stok teknisi.
                $transaction->delete();
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal menghapus barang: ' . $e->getMessage());
        }

        return back()->with('success', 'Barang dihapus dari tiket & dikembalikan ke stok Anda.');
    }

    /**
     * Simpan barang terpasang MANUAL pada tiket gangguan: nama bebas + jenis
     * (kategori gudang) + qty + SN (bila jenis ONT). Tidak memotong stok.
     */
    public function submitManualItems(Request $request, Ticket $ticket)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);
        abort_if(in_array($ticket->status, ['closed', 'done', 'selesai'], true), 422,
            'Tiket sudah selesai — barang tidak bisa ditambah.');

        $data = $request->validate([
            'items'            => 'required|array|min:1',
            'items.*.name'     => 'required|string|max:150',
            'items.*.category' => 'nullable|string|max:100',
            'items.*.qty'      => 'required|integer|min:1|max:9999',
            'items.*.sn'       => 'nullable|string|max:150',
        ], [
            'items.required'        => 'Isi minimal satu barang.',
            'items.*.name.required' => 'Nama barang wajib diisi.',
            'items.*.qty.required'  => 'Jumlah wajib diisi.',
        ]);

        $count = 0;
        foreach ($data['items'] as $it) {
            $name = trim($it['name'] ?? '');
            if ($name === '') continue;
            $category = trim($it['category'] ?? '');
            \App\Models\TicketManualItem::create([
                'ticket_id'  => $ticket->id,
                'name'       => $name,
                'category'   => $category !== '' ? $category : null,
                'quantity'   => (int) ($it['qty'] ?? 1),
                // SN hanya relevan bila jenis ONT.
                'sn'         => strtoupper($category) === 'ONT' ? (trim($it['sn'] ?? '') ?: null) : null,
                'created_by' => $user->id,
            ]);
            $count++;
        }

        return back()->with('success', "{$count} barang terpasang manual disimpan.");
    }

    /** Hapus 1 barang terpasang manual dari tiket (selama tiket belum selesai). */
    public function deleteManualItem(Request $request, Ticket $ticket, \App\Models\TicketManualItem $manualItem)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);
        abort_if((int) $manualItem->ticket_id !== (int) $ticket->id, 404);
        abort_if(in_array($ticket->status, ['closed', 'done', 'selesai'], true), 422,
            'Tiket sudah selesai — barang tidak bisa dihapus.');

        $manualItem->delete();
        return back()->with('success', 'Barang manual dihapus dari tiket.');
    }

    public function submitDeviceSwap(Request $request, Ticket $ticket)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);
        abort_if(!$ticket->customer_id, 422, 'Tiket belum memiliki pelanggan.');

        $data = $request->validate([
            'repair_type_id'    => 'required|exists:repair_types,id',
            'old_device_trx_id' => 'required|exists:mysql.inventory_transactions,id',
            'new_device_id'     => 'required|exists:mysql.inventory_items,id',
            // Ganti modem: kuantitas selalu 1 — satu perangkat pengganti per swap.
            'new_device_qty'    => 'required|integer|in:1',
            // SN tunggal saja (tidak boleh berisi koma sebagai pemisah multi-SN).
            'new_device_sn'     => ['nullable', 'string', 'max:200', 'not_regex:/,/'],
            'old_device_status' => 'required|in:check,damaged',
            'notes'             => 'nullable|string|max:500',
        ], [
            'new_device_qty.in'        => 'Ganti perangkat hanya boleh 1 unit per transaksi.',
            'new_device_sn.not_regex'  => 'SN perangkat baru hanya boleh satu (tanpa koma).',
        ]);

        $customer = \App\Models\Customer::findOrFail($ticket->customer_id);
        $flow     = app(ItemFlowService::class);

        try {
            DB::transaction(function () use ($data, $ticket, $user, $customer, $flow) {
                // 1) Old device: tandai returned & buat transaksi balik ke teknisi sebagai pending check/damaged
                $oldTrx = InventoryTransaction::findOrFail($data['old_device_trx_id']);
                abort_if((int) $oldTrx->related_id !== (int) $customer->id, 422, 'Perangkat bukan milik pelanggan ini.');
                $oldTrx->update(['returned_at' => now()]);

                InventoryTransaction::create([
                    'reference_number'  => InventoryTransaction::generateRef(),
                    'inventory_item_id' => $oldTrx->inventory_item_id,
                    'type'              => $data['old_device_status'],
                    'quantity'          => $oldTrx->quantity,
                    'stock_before'      => 0,
                    'stock_after'       => 0,
                    'reason'            => 'Perangkat lama dari ganti perangkat · tiket ' . $ticket->ticket_number,
                    'related_type'      => User::class,
                    'related_id'        => $user->id,
                    'sn'                => $oldTrx->sn,
                    'notes'             => 'Diambil dari pelanggan saat perbaikan. Ref tiket: ' . $ticket->ticket_number,
                    'created_by'        => $user->id,
                    'approved_at'       => null,
                    'approved_by'       => null,
                ]);

                // 2) New device: transfer 1 unit dari teknisi ke pelanggan
                $newItem = InventoryItem::with('category')->findOrFail($data['new_device_id']);
                $mitraRid = $this->getResellerId();
                if ($mitraRid !== null && (int) $newItem->reseller_id !== $mitraRid) {
                    throw new \RuntimeException("{$newItem->name} bukan barang gudang mitra Anda.");
                }
                $isOnt   = strtoupper($newItem->category?->name ?? '') === 'ONT';
                $newSn   = !empty($data['new_device_sn']) ? trim($data['new_device_sn']) : null;
                if ($isOnt && !$newSn) {
                    throw new \RuntimeException('SN perangkat baru wajib diisi (kategori ONT).');
                }

                $flow->handOverToCustomer($newItem, $user, $customer, 1,
                    'Ganti perangkat via tiket ' . $ticket->ticket_number . ($data['notes'] ? "\n" . $data['notes'] : ''),
                    $newSn);

                // 3) Simpan referensi ke tiket
                $ticket->update([
                    'repair_type_id'   => $data['repair_type_id'],
                    'old_device_trx_id'=> $oldTrx->id,
                ]);
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal: ' . $e->getMessage());
        }

        return back()->with('success', 'Ganti perangkat berhasil dicatat. Perangkat lama menunggu approval gudang.');
    }

    public function setRepairType(Request $request, Ticket $ticket)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);

        $data = $request->validate([
            'repair_type_ids'   => 'nullable|array',
            'repair_type_ids.*' => 'nullable|integer|exists:repair_types,id|distinct',
        ]);

        $ids = array_values(array_unique(array_filter($data['repair_type_ids'] ?? [], fn ($v) => $v !== null && $v !== '')));

        $ticket->repairTypes()->sync($ids);
        // Keep legacy single column in sync with the first selected type for backward compat
        $ticket->update(['repair_type_id' => $ids[0] ?? null]);

        return back()->with('success', 'Jenis perbaikan disimpan.');
    }

    public function salesRequests(Request $request)
    {
        $user = Auth::user();

        // Pastikan user punya sales_token (untuk shareable link)
        if (empty($user->sales_token)) {
            $user->sales_token = \Illuminate\Support\Str::random(20);
            $user->save();
        }

        // Scope per user yang login (admin/teknisi sama saja — masing-masing punya sales activity sendiri)
        $q = \App\Models\InstallationRequest::with('package')
            ->where('created_by', $user->id)
            ->latest();

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }
        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }

        $requests = $q->paginate(15)->withQueryString();

        // Pilih view sesuai context — view dedicated tiap portal, no conditional layout
        $view = $this->isAdminContext() ? 'sales.requests-index' : 'teknisi.sales-requests';
        return view($view, compact('requests'));
    }

    public function salesRequestCreate()
    {
        if (!$this->isAdminContext() && $this->getResellerId() !== null) {
            return redirect()->route('teknisi.dashboard')->with('error', 'Fitur Sales hanya untuk teknisi ISP.');
        }
        $packages = \App\Models\Package::where('is_active', true)->orderBy('name')->get();
        return view('teknisi.sales-request-create', compact('packages') + $this->salesViewContext());
    }

    /**
     * Helper: kembalikan flag context (layout + prefix route) untuk view sales.
     * Dipakai supaya sidebar & link internal stabil per URL.
     */
    private function salesViewContext(): array
    {
        $admin = $this->isAdminContext();
        return [
            'layoutPortal' => $admin ? null : 'teknisi',     // null → layouts.app
            'salesRoute'   => $admin ? 'sales.requests' : 'teknisi.sales.requests',
        ];
    }

    private function isAdminContext(): bool
    {
        $routeName = request()->route()?->getName() ?? '';
        return !str_starts_with($routeName, 'teknisi.');
    }

    /**
     * Deteksi error upload di tingkat PHP (sebelum sampai ke $request->file()).
     * Biasanya terjadi saat file > upload_max_filesize: tanpa cek ini, foto besar
     * akan diam-diam tidak ter-upload dan user menyangka berhasil.
     */
    private function detectFileUploadError(Request $request, array $fields): ?string
    {
        // Total POST exceeded → semua isi POST kosong / hilang
        if (
            empty($_POST)
            && empty($_FILES)
            && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
        ) {
            $max = ini_get('post_max_size');
            return "Total ukuran data yang dikirim melebihi batas server (post_max_size = {$max}). Kompres atau kurangi jumlah foto sebelum simpan.";
        }
        foreach ($fields as $field) {
            $errCode = $_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE;
            if ($errCode === UPLOAD_ERR_NO_FILE || $errCode === UPLOAD_ERR_OK) continue;
            $limit = ini_get('upload_max_filesize');
            return match ($errCode) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE
                    => "Ukuran file '{$field}' melebihi batas server (upload_max_filesize = {$limit}). Kompres foto dulu lalu coba lagi.",
                UPLOAD_ERR_PARTIAL => "Upload '{$field}' terhenti di tengah jalan. Coba ulangi.",
                UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION
                    => "Server gagal menyimpan file '{$field}'. Hubungi admin.",
                default => "Upload '{$field}' gagal (kode error {$errCode}).",
            };
        }
        return null;
    }

    public function salesRequestStore(Request $request)
    {
        if (!$this->isAdminContext() && $this->getResellerId() !== null) {
            return redirect()->route('teknisi.dashboard')->with('error', 'Fitur Sales hanya untuk teknisi ISP.');
        }
        if ($msg = $this->detectFileUploadError($request, ['id_card_photo', 'house_photo'])) {
            return back()->withInput()->with('error', $msg);
        }

        $data = $request->validate([
            'name'          => 'required|string|max:150',
            'whatsapp'      => 'required|string|max:30|regex:/^[0-9+\-\s]{8,}$/',
            'nik'           => 'required|string|max:20|regex:/^[0-9]{6,20}$/',
            'email'         => 'required|email|max:150',
            'address'       => 'required|string|max:500',
            'package_id'    => 'required|exists:packages,id',
            'latitude'      => 'required|numeric|between:-90,90',
            'longitude'     => 'required|numeric|between:-180,180',
            'house_photo'   => 'nullable|image|max:5120',
            'id_card_photo' => 'nullable|image|max:5120',
            'notes'         => 'nullable|string|max:500',
        ], [
            'whatsapp.regex' => 'Nomor WhatsApp harus berisi minimal 8 digit angka (boleh dengan +, -, atau spasi).',
            'nik.regex'      => 'NIK harus berupa angka, panjang 6–20 digit.',
            'latitude.required'  => 'Pin lokasi di peta wajib diisi.',
            'longitude.required' => 'Pin lokasi di peta wajib diisi.',
            'package_id.required'=> 'Paket internet wajib dipilih.',
        ]);

        $req = $this->saveSalesRequest($data, $request, Auth::id());

        // Notifikasi WA konfirmasi ke calon pelanggan.
        if (setting('whatsapp_enabled')) {
            try {
                app(\App\Services\WhatsappService::class)->sendInstallationRequestReceived($req);
            } catch (\Throwable $e) {
                \Log::warning('WA installation_request_received gagal: ' . $e->getMessage(), ['req_id' => $req->id]);
            }
        }

        // Redirect ke index sesuai context route — admin tetap di /sales/..., teknisi tetap di /teknisi/sales/...
        $indexRoute = $this->isAdminContext() ? 'sales.requests.index' : 'teknisi.sales.requests.index';
        return redirect()->route($indexRoute)
            ->with('success', "Request pelanggan {$data['name']} berhasil dikirim dan akan muncul di Request Pemasangan admin.");
    }

    /**
     * Public form (shareable link). No auth.
     */
    public function publicSalesForm(string $token)
    {
        $sales = User::where('sales_token', $token)->firstOrFail();
        // Paket gratis (harga 0) tidak boleh ditawarkan dari form publik.
        $packages = \App\Models\Package::where('is_active', true)->where('price', '>', 0)->orderBy('name')->get();

        return view('teknisi.sales-public-form', compact('sales', 'packages'));
    }

    public function publicSalesStore(Request $request, string $token)
    {
        $sales = User::where('sales_token', $token)->firstOrFail();

        // Deteksi upload gagal di tingkat PHP (sebelum sampai ke $request->file())
        // — biasanya karena file > upload_max_filesize. Tanpa cek ini, foto besar
        // akan diam-diam tidak ter-upload dan user menyangka berhasil.
        if ($msg = $this->detectFileUploadError($request, ['id_card_photo', 'house_photo'])) {
            return back()->withInput()->with('error', $msg);
        }

        $data = $request->validate([
            'name'          => 'required|string|max:150',
            'whatsapp'      => 'required|string|max:30|regex:/^[0-9+\-\s]{8,}$/',
            'nik'           => 'nullable|string|max:20|regex:/^[0-9]{6,20}$/',
            'email'         => 'required|email|max:150',
            'address'       => 'required|string|max:500',
            'package_id'    => ['required', \Illuminate\Validation\Rule::exists('packages', 'id')->where(fn($q) => $q->where('price', '>', 0))],
            'latitude'      => 'required|numeric|between:-90,90',
            'longitude'     => 'required|numeric|between:-180,180',
            'house_photo'   => 'nullable|image|max:5120',
            'id_card_photo' => 'nullable|image|max:5120',
            'notes'         => 'nullable|string|max:500',
        ], [
            'whatsapp.regex' => 'Nomor WhatsApp harus berisi minimal 8 digit angka (boleh dengan +, -, atau spasi).',
            'nik.regex'      => 'NIK harus berupa angka, panjang 6–20 digit.',
            'latitude.required'  => 'Pin lokasi di peta wajib diisi.',
            'longitude.required' => 'Pin lokasi di peta wajib diisi.',
            'package_id.required'=> 'Paket internet wajib dipilih.',
            'package_id.exists'  => 'Paket tidak valid atau paket gratis tidak boleh dipilih.',
        ]);

        $req = $this->saveSalesRequest($data, $request, $sales->id);

        // Notifikasi WA konfirmasi ke calon pelanggan bahwa request-nya diterima.
        // Kalau gateway/template belum di-set, fail silent (success page tetap muncul).
        if (setting('whatsapp_enabled')) {
            try {
                app(\App\Services\WhatsappService::class)->sendInstallationRequestReceived($req);
            } catch (\Throwable $e) {
                \Log::warning('WA installation_request_received gagal: ' . $e->getMessage(), ['req_id' => $req->id]);
            }
        }

        return back()->with('success', "Terima kasih {$data['name']}! Request Anda telah kami terima. Tim akan segera menghubungi Anda.");
    }

    private function saveSalesRequest(array $data, Request $request, int $createdBy): \App\Models\InstallationRequest
    {
        // Normalisasi WA: strip non-digit → leading 0 jadi 62
        $data['whatsapp'] = preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $data['whatsapp']));

        // Combine lat/lng → maps_pin (format CSV "lat,lng")
        $data['maps_pin'] = (!empty($data['latitude']) && !empty($data['longitude']))
            ? $data['latitude'] . ',' . $data['longitude']
            : null;
        unset($data['latitude'], $data['longitude']);

        // Reset photo keys — validator mungkin set value sebagai UploadedFile instance
        // yang akan gagal saat Eloquent::create($data). Hanya isi ulang setelah upload sukses.
        unset($data['house_photo'], $data['id_card_photo']);

        // Photo uploads — KTP & rumah pelanggan = data sensitif → private disk
        if ($request->hasFile('house_photo')) {
            try {
                $data['house_photo'] = $this->storeUpload($request->file('house_photo'), 'prospects/rumah', 'public');
            } catch (\Throwable $e) {
                \Log::warning('saveSalesRequest house_photo upload gagal: ' . $e->getMessage());
            }
        }
        if ($request->hasFile('id_card_photo')) {
            try {
                $data['id_card_photo'] = $this->storeUpload($request->file('id_card_photo'), 'prospects/ktp', 'public');
            } catch (\Throwable $e) {
                \Log::warning('saveSalesRequest id_card_photo upload gagal: ' . $e->getMessage());
            }
        }

        $data['status']     = 'pending';
        $data['created_by'] = $createdBy;

        return \App\Models\InstallationRequest::create($data);
    }

    public function itemHistory(Request $request)
    {
        $user = Auth::user();
        $kind = $request->input('kind', 'all'); // all | request | return | damaged | check | customer
        $search = trim((string) $request->input('q', ''));

        // Filter bulan — default bulan ini (format YYYY-MM)
        $month = $request->input('month', now()->format('Y-m'));
        try {
            $monthStart = \Carbon\Carbon::createFromFormat('Y-m', $month)->startOfMonth();
            $monthEnd   = (clone $monthStart)->endOfMonth();
        } catch (\Throwable) {
            $month = now()->format('Y-m');
            $monthStart = now()->startOfMonth();
            $monthEnd   = now()->endOfMonth();
        }

        // Stats (ringkasan) — scoped by selected month
        $stats = [
            'from_gudang'  => \App\Models\ItemRequestItem::whereHas('request', fn($q) =>
                                $q->where('requester_id', $user->id)
                                  ->where('status', 'approved')
                                  ->whereBetween('approved_at', [$monthStart, $monthEnd]))
                                ->sum(DB::raw('COALESCE(qty_approved, qty_requested)')),
            'to_gudang'    => InventoryTransaction::where('related_type', User::class)->where('related_id', $user->id)
                                ->where('type', 'in')->where('reason', 'like', '%teknisi%')
                                ->whereBetween('approved_at', [$monthStart, $monthEnd])->sum('quantity'),
            'to_customer'  => InventoryTransaction::where('related_type', \App\Models\Customer::class)
                                ->where('type', 'out')->where('created_by', $user->id)
                                ->whereBetween('created_at', [$monthStart, $monthEnd])->sum('quantity'),
            'damaged'      => InventoryTransaction::where('related_type', User::class)->where('related_id', $user->id)
                                ->where('type', 'damaged')
                                ->whereBetween('approved_at', [$monthStart, $monthEnd])->sum('quantity'),
            'check'        => InventoryTransaction::where('related_type', User::class)->where('related_id', $user->id)
                                ->where('type', 'check')
                                ->whereBetween('approved_at', [$monthStart, $monthEnd])->sum('quantity'),
            'holding'      => UserItemHolding::where('user_id', $user->id)->sum('qty'),
        ];

        $items = collect();

        // 1) Item requests (approved)
        if (in_array($kind, ['all', 'request'], true)) {
            $reqQuery = ItemRequest::with(['items.item.category', 'approver'])
                ->where('requester_id', $user->id)
                ->where('status', 'approved')
                ->whereBetween('approved_at', [$monthStart, $monthEnd]);
            if ($search !== '') {
                $reqQuery->where(function ($w) use ($search) {
                    $w->where('reference_number', 'like', "%{$search}%")
                      ->orWhereHas('items.item', fn($i) => $i->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
                });
            }
            foreach ($reqQuery->get() as $r) {
                foreach ($r->items as $ri) {
                    $items->push((object) [
                        'type'       => 'request',
                        'type_label' => 'Permintaan',
                        'type_class' => 'bg-indigo-100 text-indigo-700',
                        'type_icon'  => 'fa-paper-plane',
                        'date'       => $r->approved_at ?? $r->updated_at,
                        'ref'        => $r->reference_number,
                        'item'       => $ri->item,
                        'qty'        => $ri->qty_approved ?? $ri->qty_requested,
                        'sn'         => null,
                        'notes'      => $r->notes,
                        'approver'   => $r->approver?->name,
                    ]);
                }
            }
        }

        // 2) Submissions — damaged / check / return ('in' + teknisi)
        $submissionTypes = [];
        if ($kind === 'all')      $submissionTypes = ['damaged', 'check', 'in'];
        elseif ($kind === 'damaged') $submissionTypes = ['damaged'];
        elseif ($kind === 'check')   $submissionTypes = ['check'];
        elseif ($kind === 'return')  $submissionTypes = ['in'];

        if ($submissionTypes) {
            $subQ = InventoryTransaction::with(['item.category', 'approver'])
                ->whereIn('type', $submissionTypes)
                ->where('related_type', User::class)
                ->where('related_id', $user->id)
                ->where(function ($w) {
                    $w->whereIn('type', ['damaged', 'check'])
                      ->orWhere(fn ($ww) => $ww->where('type', 'in')->where('reason', 'like', '%teknisi%'));
                })
                ->whereNotNull('approved_at')
                ->whereBetween('approved_at', [$monthStart, $monthEnd]);

            if ($search !== '') {
                $subQ->where(function ($w) use ($search) {
                    $w->where('reference_number', 'like', "%{$search}%")
                      ->orWhere('sn', 'like', "%{$search}%")
                      ->orWhereHas('item', fn($i) => $i->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
                });
            }
            foreach ($subQ->get() as $s) {
                [$label, $cls, $ico, $typeKey] = match ($s->type) {
                    'damaged' => ['Rusak',      'bg-red-100 text-red-700',         'fa-triangle-exclamation', 'damaged'],
                    'check'   => ['Perlu Cek',  'bg-amber-100 text-amber-700',     'fa-magnifying-glass',     'check'],
                    'in'      => ['Kembalikan', 'bg-emerald-100 text-emerald-700', 'fa-rotate-left',          'return'],
                };
                $items->push((object) [
                    'type'       => $typeKey,
                    'type_label' => $label,
                    'type_class' => $cls,
                    'type_icon'  => $ico,
                    'date'       => $s->approved_at,
                    'ref'        => $s->reference_number,
                    'item'       => $s->item,
                    'qty'        => $s->quantity,
                    'sn'         => $s->sn,
                    'notes'      => $s->notes,
                    'approver'   => $s->approver?->name,
                ]);
            }
        }

        // 3) Barang terpasang di pelanggan (tidak perlu approval)
        if (in_array($kind, ['all', 'customer'], true)) {
            $custQ = InventoryTransaction::with(['item.category', 'related'])
                ->where('type', 'out')
                ->where('related_type', \App\Models\Customer::class)
                ->where('created_by', $user->id)
                ->whereBetween('created_at', [$monthStart, $monthEnd]);
            if ($search !== '') {
                $custQ->where(function ($w) use ($search) {
                    $w->where('reference_number', 'like', "%{$search}%")
                      ->orWhere('sn', 'like', "%{$search}%")
                      ->orWhereHas('item', fn($i) => $i->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
                });
            }
            foreach ($custQ->get() as $c) {
                $items->push((object) [
                    'type'       => 'customer',
                    'type_label' => 'Ke Pelanggan',
                    'type_class' => 'bg-blue-100 text-blue-700',
                    'type_icon'  => 'fa-user',
                    'date'       => $c->created_at,
                    'ref'        => $c->reference_number,
                    'item'       => $c->item,
                    'qty'        => $c->quantity,
                    'sn'         => $c->sn,
                    'notes'      => ($c->related?->name ? 'Pelanggan: ' . $c->related->name . ($c->notes ? "\n" . $c->notes : '') : $c->notes),
                    'approver'   => null,
                ]);
            }
        }

        // Sort by date desc and paginate manually (default 10 data per halaman)
        $sorted = $items->sortByDesc('date')->values();
        $page   = (int) $request->get('page', 1);
        $perPage = in_array((int) $request->input('per_page'), [10, 25, 50]) ? (int) $request->input('per_page') : 10;
        $history = new \Illuminate\Pagination\LengthAwarePaginator(
            $sorted->forPage($page, $perPage)->values(),
            $sorted->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('teknisi.item-history', [
            'history' => $history,
            'kind'    => $kind,
            'search'  => $search,
            'stats'   => $stats,
            'month'   => $month,
            'monthLabel' => $monthStart->locale('id')->isoFormat('MMMM YYYY'),
        ]);
    }

    public function addProgress(Request $request, Ticket $ticket)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);

        $request->validate([
            'message' => 'required|string|max:1000',
        ], ['message.required' => 'Isi progress wajib diisi.']);

        \App\Models\TicketProgress::create([
            'ticket_id'  => $ticket->id,
            'actor_type' => 'technician',
            'actor_id'   => $user->id,
            'actor_name' => $user->name,
            'message'    => $request->message,
        ]);

        // Tiket mitra: kabari pemilik mitra ada update dari teknisi.
        $this->notifyTicketReseller($ticket, 'reseller_ticket_progress',
            'Update Progress ' . $ticket->ticket_number,
            "{$user->name}: " . \Illuminate\Support\Str::limit((string) $request->message, 120));

        return back()->with('success', 'Progress berhasil ditambahkan.');
    }

    /**
     * Teknisi mulai mengerjakan / menuju lokasi -> status in_progress + catatan progress.
     * Hanya untuk tiket milik mitra (alur ISP tidak berubah). Pemilik mitra dinotifikasi.
     */
    public function startTicket(Ticket $ticket)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);
        abort_unless($ticket->reseller_id, 422, 'Aksi ini hanya untuk tiket mitra.');
        abort_if($ticket->status !== 'open', 422, 'Tiket sudah dikerjakan atau selesai.');

        $ticket->update(['status' => 'in_progress']);
        \App\Models\TicketProgress::create([
            'ticket_id'  => $ticket->id,
            'actor_type' => 'technician',
            'actor_id'   => $user->id,
            'actor_name' => $user->name,
            'message'    => 'Teknisi mulai mengerjakan tiket (menuju lokasi).',
        ]);

        $this->notifyTicketReseller($ticket, 'reseller_ticket_progress',
            'Tiket ' . $ticket->ticket_number . ' Mulai Dikerjakan',
            "{$user->name} mulai mengerjakan tiket {$ticket->ticket_number}.");

        return back()->with('success', 'Tiket ditandai sedang dikerjakan.');
    }

    public function setOdp(Request $request, Ticket $ticket)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);
        abort_if($ticket->status === 'closed', 422);
        abort_if(!in_array($ticket->type, ['pemasangan', 'gangguan'], true), 422);

        $resellerId = $this->ticketResellerId($ticket);
        $request->validate(['odp_id' => 'nullable|exists:odps,id']);

        if ($request->input('odp_id') && $resellerId !== null) {
            abort_unless(
                \App\Models\Odp::where('id', $request->input('odp_id'))->where('reseller_id', $resellerId)->exists(),
                403
            );
        }

        $odpId = $request->input('odp_id') ?: null;

        if ($ticket->type === 'gangguan') {
            // Untuk gangguan, ODP menempel di PELANGGAN (bukan tiket).
            abort_if(!$ticket->customer_id, 422, 'Tiket belum memiliki pelanggan.');
            $customer = \App\Models\Customer::on($ticket->getConnectionName())->find($ticket->customer_id);
            $customer?->update(['odp_id' => $odpId]);
        } else {
            $ticket->update(['odp_id' => $odpId]);
        }

        return back()->with('success', 'ODP berhasil disimpan.');
    }

    /**
     * Cari ODP terdekat dari lokasi pelanggan/calon pelanggan tiket (haversine).
     * Return list 5 ODP terdekat + jarak (km). Scope reseller bila teknisi reseller.
     */
    public function nearestOdp(Ticket $ticket)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);

        $entity = $ticket->customer ?? $ticket->prospect;
        $lat = $entity?->latitude;
        $lng = $entity?->longitude;
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return response()->json(['error' => 'Koordinat pelanggan belum tersedia. Set pin lokasi pelanggan dulu.'], 422);
        }
        $lat = (float) $lat; $lng = (float) $lng;

        $resellerId = $this->ticketResellerId($ticket);
        $odps = \App\Models\Odp::selectRaw('
                odps.id, odps.name, odps.latitude, odps.longitude, odps.capacity,
                ROUND(6371 * acos(
                    cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) +
                    sin(radians(?)) * sin(radians(latitude))
                ), 2) as distance', [$lat, $lng, $lat])
            ->withCount('customers')
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->where('is_active', true)
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->orderBy('distance')
            ->limit(5)
            ->get();

        if ($odps->isEmpty()) {
            return response()->json(['error' => 'Tidak ada ODP ber-koordinat yang ditemukan.'], 422);
        }

        return response()->json([
            'center' => ['lat' => $lat, 'lng' => $lng, 'name' => $entity?->name ?? 'Pelanggan'],
            'odps'   => $odps->map(fn($o) => [
                'id'       => $o->id,
                'name'     => $o->name,
                'lat'      => (float) $o->latitude,
                'lng'      => (float) $o->longitude,
                'distance' => $o->distance,
                'used'     => $o->customers_count ?? 0,
                'capacity' => $o->capacity,
            ])->values(),
        ]);
    }

    /**
     * Teknisi "menyelesaikan" tiket — set status RESOLVED (bukan closed).
     * Aturan baru: tiket pemasangan hanya bisa ditutup (status=closed + closed_at) oleh admin.
     * Selama belum ditutup admin, tiket tidak pindah ke laporan "Pemasangan Selesai".
     */
    public function closeTicket(Ticket $ticket)
    {
        $user = Auth::user();
        $this->authorizeTicket($ticket);
        abort_if($ticket->status === 'closed', 422, 'Tiket sudah ditutup admin.');
        abort_if($ticket->resolved_at !== null, 422, 'Tiket sudah ditandai selesai. Menunggu admin untuk menutup.');

        if ($ticket->type === 'pemasangan') {
            if ($msg = \App\Http\Controllers\TicketController::installationCloseBlockedReason($ticket)) {
                return back()->with('error', $msg);
            }
            // Redaman hasil ukur WAJIB diisi teknisi (khusus penyelesaian dari portal
            // teknisi — admin tetap bisa menutup tiket lama yang belum punya nilai).
            if ($ticket->technician_rx === null) {
                return back()->with('error', 'Tidak dapat diselesaikan. Isi Redaman (dBm) di kartu Foto Lapangan terlebih dahulu.');
            }
        } else {
            // Tiket GANGGUAN: foto lapangan tiket TIDAK wajib. Yang wajib adalah foto
            // data lapangan PELANGGAN (Speedtest & Power FO) yang diperbarui via kartu
            // "Update Foto Data Lapangan Pelanggan".
            if ($ticket->customer_id) {
                $cust = $ticket->customer;
                $custPhotoLabels = ['photo_speedtest' => 'Speedtest', 'photo_fo_power' => 'Power FO'];
                $missing = collect($custPhotoLabels)->filter(fn($lbl, $f) => empty($cust?->$f))->values();
                if ($missing->isNotEmpty()) {
                    return back()->with('error', 'Tidak dapat diselesaikan. Update foto pelanggan dulu (kurang: ' . $missing->implode(', ') . ').');
                }
            }
        }

        if ($ticket->type === 'gangguan' && empty($ticket->complaint_type_id)) {
            return back()->with('error', 'Tidak dapat diselesaikan. Tentukan jenis gangguan terlebih dahulu.');
        }

        // Teknisi hanya menandai RESOLVED (selesai dari sisi lapangan).
        // Admin yang akan menutup (closed_at) sehingga tiket pindah ke laporan "Pemasangan Selesai".
        $ticket->update(['status' => 'resolved', 'resolved_at' => now(), 'resolved_by' => $user->id]);

        // Sync odp_id to customer (kalau sudah ada customer_id) saat resolved
        if ($ticket->type === 'pemasangan' && $ticket->customer_id && $ticket->odp_id) {
            $ticket->customer()->update(['odp_id' => $ticket->odp_id]);
        }

        // Award points to all technicians saat resolved (kerja teknisi sudah selesai)
        $gangguanPts = $ticket->type === 'gangguan'
            ? $ticket->repairTypes->sum('points')
            : 0;
        foreach ($ticket->technicians as $tech) {
            if ($ticket->type === 'pemasangan') {
                $pts = (int) setting('point_pemasangan', 10);
                PointLog::award($tech, $ticket, 'pemasangan', $pts, "Tiket pemasangan #{$ticket->ticket_number}");
            } elseif ($ticket->type === 'gangguan' && $gangguanPts > 0) {
                PointLog::award($tech, $ticket, 'gangguan', $gangguanPts, "Tiket gangguan #{$ticket->ticket_number}");
            }
        }

        if ($ticket->reseller_id) {
            $this->notifyTicketReseller($ticket, 'reseller_ticket_resolved',
                'Tiket ' . $ticket->ticket_number . ' Selesai Dikerjakan',
                "{$user->name} menandai tiket {$ticket->ticket_number} selesai. Silakan cek & tutup tiket.");
            return back()->with('success', 'Tiket berhasil ditandai selesai. Menunggu mitra untuk menutup tiket.');
        }

        return back()->with('success', 'Tiket berhasil ditandai selesai. Menunggu admin untuk menutup tiket.');
    }

    // ── KONTRAK DIGITAL di lapangan (routes/features/field_integration.php) ──────────
    /**
     * Pelanggan tiket pemasangan untuk aksi kontrak: tiket harus ditugaskan ke teknisi ini,
     * bertipe pemasangan, sudah punya pelanggan (aktivasi), dan fitur kontrak aktif.
     */
    private function contractCustomer(Ticket $ticket): Customer
    {
        $ticket->loadMissing('technicians');
        $this->authorizeTicket($ticket);
        abort_unless(\App\Support\Features\FieldIntegration::contractsEnabled(), 404, 'Fitur kontrak digital belum aktif.');
        abort_unless($ticket->type === 'pemasangan', 422, 'Kontrak hanya untuk tiket pemasangan.');
        $customer = $ticket->customer;
        abort_unless($customer !== null, 422, 'Pelanggan belum dibuat (aktivasi belum selesai).');
        return $customer;
    }

    /**
     * "Tanda tangan sekarang": siapkan kontrak (pakai yang masih terbuka, atau buat baru tanpa WA)
     * lalu arahkan ke halaman tanda tangan publik — dibuka di tab baru di HP teknisi.
     */
    public function contractOpen(Request $request, Ticket $ticket)
    {
        $customer = $this->contractCustomer($ticket);
        try {
            $contract = \App\Support\Features\FieldIntegration::ensureContract($customer, Auth::id());
            $url = \App\Support\Features\FieldIntegration::signUrl($contract);
        } catch (\Throwable $e) {
            Log::warning('Teknisi contractOpen gagal', ['ticket' => $ticket->id, 'error' => $e->getMessage()]);
            return $request->expectsJson()
                ? response()->json(['message' => 'Gagal menyiapkan kontrak: ' . $e->getMessage()], 422)
                : back()->with('error', 'Gagal menyiapkan kontrak: ' . $e->getMessage());
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Kontrak siap ditandatangani. Buka "Link Tanda Tangan" di detail tiket.', 'url' => $url]);
        }
        if ((string) $contract->status === 'signed') {
            return back()->with('success', 'Kontrak pelanggan ini sudah ditandatangani.');
        }

        return $url ? redirect()->away($url) : back()->with('error', 'Link tanda tangan tidak tersedia.');
    }

    /** "Kirim link via WA": buat/kirim ulang link tanda tangan ke WhatsApp pelanggan. */
    public function contractSend(Request $request, Ticket $ticket)
    {
        $customer = $this->contractCustomer($ticket);
        try {
            \App\Support\Features\FieldIntegration::sendContract($customer, Auth::id());
        } catch (\Throwable $e) {
            Log::warning('Teknisi contractSend gagal', ['ticket' => $ticket->id, 'error' => $e->getMessage()]);
            return $request->expectsJson()
                ? response()->json(['message' => 'Gagal mengirim kontrak: ' . $e->getMessage()], 422)
                : back()->with('error', 'Gagal mengirim kontrak: ' . $e->getMessage());
        }
        $msg = 'Link tanda tangan kontrak dikirim ke WhatsApp ' . ($customer->whatsapp ?: 'pelanggan') . '.';

        return $request->expectsJson() ? response()->json(['message' => $msg]) : back()->with('success', $msg);
    }

    public function myItems(Request $request)
    {
        $user = Auth::user();
        $q = UserItemHolding::with('item.category')->where('user_id', $user->id);

        if ($search = $request->input('q')) {
            $q->whereHas('item', fn($w) => $w->where('name','like',"%{$search}%")->orWhere('code','like',"%{$search}%"));
        }
        if ($catId = $request->input('category')) {
            $q->whereHas('item', fn($w) => $w->where('inventory_category_id', $catId));
        }

        $holdings   = $q->latest()->paginate(15)->withQueryString();
        $rid        = $this->getResellerId();
        $categories = \App\Models\InventoryCategory::active()
            ->when($rid !== null, fn($q) => $q->where('reseller_id', $rid))
            ->orderBy('name')->get();
        $isMitra    = $rid !== null;

        return view('teknisi.my-items', compact('holdings', 'categories', 'isMitra'));
    }

    public function myItemDetail(InventoryItem $item)
    {
        $user = Auth::user();
        $item->load('category');
        $isOnt = strtoupper($item->category?->name ?? '') === 'ONT';

        $holding = UserItemHolding::where('user_id', $user->id)
            ->where('inventory_item_id', $item->id)
            ->first();
        abort_if(!$holding, 404, 'Anda tidak memegang barang ini.');

        // Find SNs currently held by this teknisi
        $snsHeld = collect();
        if ($isOnt) {
            $allTrx = $item->transactions()
                ->whereNotNull('sn')->where('sn', '!=', '')
                ->orderBy('created_at', 'asc')->orderBy('id', 'asc')
                ->get();

            $current = [];
            foreach ($allTrx as $trx) {
                if (!$trx->countsForSnState()) continue; // abaikan pending/ditolak
                foreach (explode(',', $trx->sn) as $sn) {
                    $sn = trim($sn);
                    if ($sn === '') continue;
                    if ($trx->type === 'out' && $trx->related_type === User::class && (int) $trx->related_id === (int) $user->id) {
                        $current[$sn] = ['trx' => $trx, 'held' => true];
                    } elseif (isset($current[$sn]) && $current[$sn]['held']) {
                        if (in_array($trx->type, ['out','damaged','check','in'], true)) {
                            $current[$sn]['held'] = false;
                        }
                    }
                }
            }
            $snsHeld = collect($current)->filter(fn($s) => $s['held'])
                ->map(fn($s, $sn) => ['sn' => $sn, 'trx' => $s['trx']])->values();
        }

        $history = InventoryTransaction::where('inventory_item_id', $item->id)
            ->where('related_type', User::class)
            ->where('related_id', $user->id)
            ->latest()->get();

        return view('teknisi.my-item-detail', compact('item', 'isOnt', 'holding', 'snsHeld', 'history'));
    }

    public function requests(Request $request)
    {
        $user = Auth::user();

        $q = ItemRequest::with(['items.item', 'approver'])
            ->where('requester_id', $user->id)
            ->latest();

        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }
        // Cari berdasarkan nomor referensi atau nama/kode barang di dalam request.
        if ($search = trim((string) $request->input('q', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('reference_number', 'like', "%{$search}%")
                  ->orWhereHas('items.item', fn($i) => $i->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
            });
        }
        // Filter rentang tanggal (created_at).
        if ($from = $request->input('date_from')) $q->whereDate('created_at', '>=', $from);
        if ($to = $request->input('date_to'))     $q->whereDate('created_at', '<=', $to);

        $perPage  = in_array((int) $request->input('per_page'), [10, 25, 50]) ? (int) $request->input('per_page') : 10;
        $requests = $q->paginate($perPage)->withQueryString();
        $isMitra  = $this->getResellerId() !== null;
        return view('teknisi.requests', compact('requests', 'isMitra'));
    }

    public function createRequest()
    {
        // Teknisi mitra: stok dari Gudang Mitra (diserahkan mitra), bukan permintaan ke gudang ISP.
        if ($this->getResellerId() !== null) return $this->mitraStockBlocked();
        // Hanya barang gudang admin — barang gudang reseller tak bisa diminta teknisi.
        $items = InventoryItem::active()->whereNull('reseller_id')->orderBy('name')->get();
        return view('teknisi.request-create', compact('items'));
    }

    public function storeRequest(Request $request)
    {
        if ($this->getResellerId() !== null) return $this->mitraStockBlocked();
        $data = $request->validate([
            'notes'        => 'nullable|string|max:500',
            'items'        => 'required|array|min:1',
            'items.*.id'   => 'required|exists:mysql.inventory_items,id',
            'items.*.qty'  => 'required|integer|min:1',
        ]);

        // Qty request tidak boleh melebihi stok gudang. Jumlahkan per barang dulu
        // (kalau barang sama muncul di beberapa baris), lalu bandingkan ke stock_current.
        $qtyPerItem = [];
        foreach ($data['items'] as $row) {
            $id = (int) $row['id'];
            $qtyPerItem[$id] = ($qtyPerItem[$id] ?? 0) + (int) $row['qty'];
        }
        $stockItems = InventoryItem::whereIn('id', array_keys($qtyPerItem))
            ->whereNull('reseller_id') // barang reseller tidak boleh diminta lewat gudang admin
            ->get(['id', 'name', 'stock_current']);
        if ($stockItems->count() !== count($qtyPerItem)) {
            return back()->withInput()->with('error', 'Ada barang yang tidak tersedia di gudang. Muat ulang halaman lalu pilih kembali.');
        }
        $overErrors = [];
        foreach ($stockItems as $it) {
            $reqQty = $qtyPerItem[$it->id] ?? 0;
            if ($reqQty > (int) $it->stock_current) {
                $overErrors[] = "{$it->name}: diminta {$reqQty}, stok tersedia {$it->stock_current}";
            }
        }
        if ($overErrors) {
            return back()->withInput()
                ->with('error', 'Jumlah permintaan melebihi stok gudang — ' . implode('; ', $overErrors) . '.');
        }

        $user = Auth::user();

        // ── Anti double-submit ──────────────────────────────────────────────
        // Bug: kadang teknisi klik "Kirim" sekali tapi request tercatat 2x
        // (double-click / re-submit karena respons lambat). Kunci singkat per
        // teknisi supaya 2 POST beruntun tidak membuat 2 record kembar.
        $lock = \Illuminate\Support\Facades\Cache::lock('item-request:store:' . $user->id, 10);
        if (! $lock->get()) {
            return redirect()->route('teknisi.requests.index')
                ->with('success', 'Permintaan barang berhasil dikirim. Menunggu persetujuan gudang.');
        }

        try {
            // Cek duplikat: request pending identik (barang+qty sama) dari teknisi
            // yang sama dalam 30 detik terakhir → anggap kiriman ganda, jangan buat lagi.
            $signature = collect($data['items'])
                ->map(fn ($r) => (int) $r['id'] . 'x' . (int) $r['qty'])
                ->sort()->implode('|');
            $recentDup = ItemRequest::where('requester_id', $user->id)
                ->where('status', 'pending')
                ->where('created_at', '>=', now()->subSeconds(30))
                ->with('items')
                ->get()
                ->first(function ($r) use ($signature) {
                    $sig = $r->items
                        ->map(fn ($i) => (int) $i->inventory_item_id . 'x' . (int) $i->qty_requested)
                        ->sort()->implode('|');
                    return $sig === $signature;
                });
            if ($recentDup) {
                return redirect()->route('teknisi.requests.index')
                    ->with('success', 'Permintaan barang berhasil dikirim. Menunggu persetujuan gudang.');
            }

            $req = DB::transaction(function () use ($data, $user) {
                $req = ItemRequest::create([
                    'reference_number' => ItemRequest::generateRef(),
                    'requester_id'     => $user->id,
                    'status'           => 'pending',
                    'notes'            => $data['notes'] ?? null,
                ]);

                foreach ($data['items'] as $row) {
                    ItemRequestItem::create([
                        'item_request_id'   => $req->id,
                        'inventory_item_id' => $row['id'],
                        'qty_requested'     => $row['qty'],
                    ]);
                }
                return $req;
            });
        } finally {
            $lock->release();
        }

        try { app(ItemFlowService::class)->notifyRequestCreated($req); } catch (\Throwable $e) {
            \Log::warning('Notify gudang failed: ' . $e->getMessage());
        }

        // Notif in-app ke admin: ada request barang baru menunggu approval
        $req->loadMissing('items');
        app(AppNotificationService::class)->notifyAdminItemRequest(
            $user->name,
            $req->items->count(),
            route('gudang.requests.index')
        );

        return redirect()->route('teknisi.requests.index')
            ->with('success', 'Permintaan barang berhasil dikirim. Menunggu persetujuan gudang.');
    }

    /**
     * Teknisi membatalkan permintaan barang miliknya sendiri.
     * Hanya boleh saat masih 'pending' (belum diproses gudang).
     */
    public function cancelRequest(Request $request, ItemRequest $itemRequest)
    {
        $user = Auth::user();
        abort_if((int) $itemRequest->requester_id !== (int) $user->id, 403, 'Bukan permintaan Anda.');

        // Kunci baris & cek ulang status di dalam transaksi: tanpa ini teknisi bisa
        // membatalkan permintaan yang sedang disetujui gudang pada saat bersamaan →
        // barang sudah pindah ke teknisi tapi permintaan tercatat "Dibatalkan".
        $done = DB::transaction(function () use ($itemRequest) {
            $lockedReq = ItemRequest::whereKey($itemRequest->id)->lockForUpdate()->first(['id', 'status']);
            if (!$lockedReq || $lockedReq->status !== 'pending') return false;
            $itemRequest->update([
                'status'      => 'cancelled',
                'rejected_at' => now(),
            ]);
            return true;
        });

        if (!$done) {
            return redirect()->route('teknisi.requests.index')
                ->with('error', 'Permintaan tidak bisa dibatalkan karena sudah diproses gudang.');
        }

        return redirect()->route('teknisi.requests.index')
            ->with('success', 'Permintaan barang dibatalkan.');
    }

    // ── Tiket Project ───────────────────────────────────────────────────────
    // Teknisi hanya melihat project yang ditugaskan padanya; bisa input barang
    // dari "Stok Saya" untuk project tersebut.

    public function projectTickets(Request $request)
    {
        $user = Auth::user();
        $q = ProjectTicket::with(['technicians', 'createdBy'])
            ->whereHas('technicians', fn ($t) => $t->where('users.id', $user->id))
            ->latest();

        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }
        if ($search = trim((string) $request->input('q', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('project_number', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('client_name', 'like', "%{$search}%");
            });
        }

        $projects = $q->paginate(10)->withQueryString();
        return view('teknisi.project-tickets', compact('projects'));
    }

    public function projectTicketShow(ProjectTicket $projectTicket)
    {
        $user = Auth::user();
        abort_unless($projectTicket->technicians->contains('id', $user->id), 403, 'Bukan project Anda.');

        $projectTicket->load(['technicians', 'createdBy', 'plannedItems.item', 'items.item.category', 'items.creator']);

        // Barang yang dipegang teknisi (untuk dipilih saat input barang project).
        $holdings = UserItemHolding::with('item.category')
            ->where('user_id', $user->id)
            ->whereHas('item')
            ->get()
            ->filter(fn ($h) => $h->qty > 0)
            ->values();

        return view('teknisi.project-ticket-show', ['project' => $projectTicket, 'holdings' => $holdings]);
    }

    public function projectSubmitItems(Request $request, ProjectTicket $projectTicket)
    {
        $user = Auth::user();
        abort_unless($projectTicket->technicians->contains('id', $user->id), 403, 'Bukan project Anda.');
        abort_if(in_array($projectTicket->status, ['done', 'cancelled'], true), 422, 'Project sudah selesai/dibatalkan.');

        $data = $request->validate([
            'items'       => 'required|array|min:1',
            'items.*.id'  => 'required|exists:mysql.inventory_items,id',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.sn'  => 'nullable|string|max:2000',
            'notes'       => 'nullable|string|max:500',
        ]);

        $flow    = app(ItemFlowService::class);
        $noteRef = "Project {$projectTicket->project_number}" . (!empty($data['notes']) ? "\n{$data['notes']}" : '');

        try {
            foreach ($data['items'] as $row) {
                $item   = InventoryItem::with('category')->findOrFail($row['id']);
                $isOnt  = strtoupper($item->category?->name ?? '') === 'ONT';
                $qty    = (int) $row['qty'];
                $snList = !empty($row['sn']) ? array_values(array_filter(array_map('trim', explode(',', $row['sn'])))) : [];

                if ($isOnt && count($snList) !== $qty) {
                    throw new \RuntimeException("SN untuk {$item->name} harus sejumlah qty (dipilih " . count($snList) . ", butuh {$qty}).");
                }

                $flow->useForProject($item, $user, $projectTicket, $qty, $noteRef, $snList ? implode(',', $snList) : null);
            }
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal: ' . $e->getMessage());
        }

        return back()->with('success', 'Barang berhasil diinput ke project.');
    }

    /**
     * Teknisi MENYELESAIKAN project (status → done). WAJIB: minimal 1 barang diinput
     * & minimal 1 foto. Teknisi tidak bisa "close" (itu wewenang admin).
     */
    public function projectComplete(ProjectTicket $projectTicket)
    {
        $user = Auth::user();
        abort_unless($projectTicket->technicians->contains('id', $user->id), 403, 'Bukan project Anda.');

        if (in_array($projectTicket->status, ['done', 'closed', 'cancelled'], true)) {
            return back()->with('error', 'Project sudah selesai/ditutup/dibatalkan.');
        }

        $itemCount = $projectTicket->items()->count();
        if ($itemCount < 1) {
            return back()->with('error', 'Wajib input minimal 1 barang sebelum menyelesaikan project.');
        }
        if ($projectTicket->photoCount() < 1) {
            return back()->with('error', 'Wajib upload minimal 1 foto sebelum menyelesaikan project.');
        }

        $projectTicket->update([
            'status'       => 'done',
            'completed_at' => $projectTicket->completed_at ?? now(),
        ]);

        return back()->with('success', 'Project berhasil diselesaikan. Menunggu admin untuk menutup (close) tiket.');
    }

    /**
     * Hapus 1 barang yang dipakai project → kembalikan qty ke stok teknisi.
     * Hanya barang yang dia sendiri input & project belum selesai/dibatalkan.
     */
    public function projectDeleteItem(Request $request, ProjectTicket $projectTicket, InventoryTransaction $transaction)
    {
        $user = Auth::user();
        abort_unless($projectTicket->technicians->contains('id', $user->id), 403, 'Bukan project Anda.');
        abort_if(in_array($projectTicket->status, ['done', 'cancelled'], true), 422, 'Project sudah selesai/dibatalkan.');
        abort_if(
            $transaction->related_type !== ProjectTicket::class
            || (int) $transaction->related_id !== (int) $projectTicket->id
            || $transaction->type !== 'out',
            404, 'Transaksi tidak ditemukan untuk project ini.'
        );
        abort_if((int) $transaction->created_by !== (int) $user->id, 403, 'Hanya barang yang Anda input yang bisa dihapus.');

        DB::transaction(function () use ($transaction, $user) {
            $holding = UserItemHolding::firstOrNew([
                'user_id'           => $user->id,
                'inventory_item_id' => $transaction->inventory_item_id,
            ]);
            $holding->qty = ($holding->qty ?? 0) + (int) $transaction->quantity;
            $holding->save();

            $transaction->delete();
        });

        return back()->with('success', 'Barang dikembalikan ke stok Anda.');
    }

    /**
     * Upload foto project (maks 5, opsional). Mengisi slot photo_1..photo_5 yang kosong;
     * bila slot dikirim eksplisit (photo_1 dst.) akan menimpa slot itu.
     */
    public function projectUploadPhotos(Request $request, ProjectTicket $projectTicket)
    {
        $user = Auth::user();
        abort_unless($projectTicket->technicians->contains('id', $user->id), 403, 'Bukan project Anda.');

        $data = $request->validate([
            'slot'     => 'nullable|in:photo_1,photo_2,photo_3,photo_4,photo_5',
            'photo'    => 'nullable|image|max:10240',
            'photos'   => 'nullable|array|max:5',
            'photos.*' => 'nullable|image|max:10240',
        ]);

        // Mode per-slot (kolom terpisah): 1 foto → slot tertentu (timpa foto lama slot itu).
        if ($request->hasFile('photo') && !empty($data['slot'])) {
            $slot = $data['slot'];
            if ($projectTicket->{$slot}) {
                try { \Storage::disk('public')->delete($projectTicket->{$slot}); } catch (\Throwable) {}
            }
            $projectTicket->update([$slot => $this->storeUpload($request->file('photo'), 'project-tickets')]);
            return back()->with('success', 'Foto project berhasil diupload.');
        }

        // Mode lama (multi-file): isi slot kosong berurutan.
        $files = array_values(array_filter((array) $request->file('photos', [])));
        if (empty($files)) {
            return back()->with('info', 'Tidak ada foto yang diupload.');
        }

        // Cari slot foto yang masih kosong.
        $freeSlots = array_values(array_filter(
            ProjectTicket::PHOTO_COLUMNS,
            fn ($col) => empty($projectTicket->{$col})
        ));

        if (empty($freeSlots)) {
            return back()->with('error', 'Slot foto sudah penuh (maks 5). Hapus salah satu dulu.');
        }

        $updates = [];
        foreach ($files as $file) {
            if (empty($freeSlots)) break;
            $slot = array_shift($freeSlots);
            $updates[$slot] = $this->storeUpload($file, 'project-tickets');
        }

        $projectTicket->update($updates);
        return back()->with('success', count($updates) . ' foto project berhasil diupload.');
    }

    public function projectDeletePhoto(Request $request, ProjectTicket $projectTicket, string $slot)
    {
        $user = Auth::user();
        abort_unless($projectTicket->technicians->contains('id', $user->id), 403, 'Bukan project Anda.');
        abort_unless(in_array($slot, ProjectTicket::PHOTO_COLUMNS, true), 404, 'Slot foto tidak valid.');
        // Foto hanya bisa dihapus selama project BELUM selesai/dibatalkan.
        abort_if(in_array($projectTicket->status, ['done', 'cancelled'], true), 422, 'Project sudah selesai — foto tidak bisa dihapus.');

        if ($projectTicket->{$slot}) {
            try { \Storage::disk('public')->delete($projectTicket->{$slot}); } catch (\Throwable) {}
            $projectTicket->update([$slot => null]);
        }

        return back()->with('success', 'Foto project dihapus.');
    }

    public function transferToCustomerForm(InventoryItem $item)
    {
        $user = Auth::user();
        $holding = UserItemHolding::where('user_id', $user->id)
            ->where('inventory_item_id', $item->id)->first();
        abort_if(!$holding || $holding->qty < 1, 403, 'Anda tidak memegang barang ini.');

        $resellerId = $this->getResellerId();
        $customers = Customer::orderBy('name')
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->get(['id', 'name', 'customer_id']);
        return view('teknisi.transfer-customer', compact('item', 'holding', 'customers'));
    }

    public function availableHeldSns(InventoryItem $item)
    {
        $user = Auth::user();

        // Sumber kebenaran tunggal (InventoryItem::snStateMap). Versi lama memutar
        // ulang transaksi sendiri dan tidak menangani tipe 'adjustment', sehingga
        // bisa menawarkan SN yang kemudian DITOLAK oleh validasi submitToGudang.
        $held = $item->technicianHeldSns((int) $user->id);

        // Buang SN yang sudah diajukan & menunggu konfirmasi gudang. Peta state SN
        // sengaja mengabaikan transaksi pending, jadi tanpa ini SN yang baru saja
        // diserahkan MASIH ditawarkan dan bisa diajukan dua kali.
        $pending = $this->pendingSubmittedSns($item, (int) $user->id);

        return response()->json(array_values(array_diff($held, $pending)));
    }

    /**
     * SN barang ini yang sudah diajukan teknisi tsb ke gudang dan masih
     * menunggu persetujuan (approved_at & rejected_at masih NULL).
     */
    private function pendingSubmittedSns(InventoryItem $item, int $userId): array
    {
        $rows = $item->transactions()
            ->whereNull('approved_at')->whereNull('rejected_at')
            ->where('related_type', User::class)->where('related_id', $userId)
            ->whereNotNull('sn')->where('sn', '!=', '')
            ->pluck('sn');

        $out = [];
        foreach ($rows as $raw) {
            foreach (explode(',', (string) $raw) as $sn) {
                $sn = trim($sn);
                if ($sn !== '') $out[$sn] = true;
            }
        }
        return array_keys($out);
    }

    public function submitToGudang(Request $request, InventoryItem $item)
    {
        // Penyerahan diproses gudang ISP -- barang mitra dikembalikan lewat mitra (Tarik dari Teknisi).
        if ($this->getResellerId() !== null) return $this->mitraStockBlocked();
        $data = $request->validate([
            'kind'     => 'required|in:damaged,check,return',
            'qty'      => 'required|integer|min:1',
            'sn'       => 'nullable|string|max:2000',
            'notes'    => 'nullable|string|max:500',
            'location' => 'nullable|string|max:100',
        ]);

        $user  = Auth::user();
        $isOnt = strtoupper($item->category?->name ?? $item->loadMissing('category')->category?->name ?? '') === 'ONT';

        if ($isOnt && empty($data['sn'])) {
            return back()->with('error', 'Barang ONT wajib memilih SN yang diserahkan.');
        }

        // `sn` nullable → key bisa tak ada di $data saat non-ONT tanpa SN (jangan
        // akses langsung; sebelumnya menyebabkan "Undefined array key sn" → 500).
        $snRaw  = $data['sn'] ?? null;
        $snList = $snRaw ? array_values(array_filter(array_map('trim', explode(',', $snRaw)))) : [];
        $qty    = $isOnt ? count($snList) : (int) $data['qty'];

        // Validasi SN di server — form hanya menawarkan SN yang benar, tapi request
        // bisa dikirim ulang/dimodifikasi dari browser.
        if ($snList) {
            if (count($snList) !== count(array_unique($snList))) {
                return back()->with('error', 'Ada SN duplikat pada input.');
            }
            // SN wajib benar-benar tercatat sedang dipegang teknisi ini.
            $invalid = array_values(array_diff($snList, $item->technicianHeldSns((int) $user->id)));
            if ($invalid) {
                return back()->with('error', 'SN berikut tidak tercatat sebagai barang yang Anda pegang: ' . implode(', ', $invalid));
            }
            // Cegah SN yang sama diajukan dua kali. Peta state SN mengabaikan
            // transaksi pending, jadi SN yang sudah diajukan masih tampak "dipegang";
            // tanpa cek ini satu ONT bisa diajukan 2x dan stok gudang bertambah
            // dobel saat kedua pengajuan di-approve (SN lain ikut nyangkut).
            $dup = array_values(array_intersect($snList, $this->pendingSubmittedSns($item, (int) $user->id)));
            if ($dup) {
                return back()->with('error', 'SN berikut sudah Anda ajukan dan menunggu konfirmasi gudang: ' . implode(', ', $dup));
            }
        }

        // Tipe transaksi di DB:
        // damaged/check tetap sebagai damaged/check
        // return dibuat sebagai 'in' pending (baru diterapkan ke stok saat approve)
        $trxType = $data['kind'] === 'return' ? 'in' : $data['kind'];
        $reason  = match ($data['kind']) {
            'damaged' => 'Dilaporkan rusak oleh teknisi',
            'check'   => 'Perlu pengecekan (dari teknisi)',
            'return'  => 'Pengembalian ke gudang dari teknisi',
        };

        // Untuk return: simpan gudang tujuan di notes sebagai prefix [Tujuan: X]
        $finalNotes = $data['notes'] ?? null;
        if ($data['kind'] === 'return' && !empty($data['location'])) {
            $finalNotes = '[Tujuan Gudang: ' . $data['location'] . ']' . ($finalNotes ? "\n" . $finalNotes : '');
        }

        try {
            DB::transaction(function () use ($user, $item, $trxType, $reason, $qty, $snList, $finalNotes) {
                $holding = UserItemHolding::where('user_id', $user->id)
                    ->where('inventory_item_id', $item->id)
                    ->lockForUpdate()->first();

                if (!$holding || $holding->qty < $qty) {
                    throw new \RuntimeException('Qty yang diserahkan melebihi yang Anda pegang.');
                }

                $holding->decrement('qty', $qty);
                if ($holding->qty <= 0) $holding->delete();

                InventoryTransaction::create([
                    'reference_number'  => InventoryTransaction::generateRef(),
                    'inventory_item_id' => $item->id,
                    'type'              => $trxType,
                    'quantity'          => $qty,
                    'stock_before'      => $item->stock_current,
                    'stock_after'       => $item->stock_current,
                    'reason'            => $reason,
                    'related_type'      => User::class,
                    'related_id'        => $user->id,
                    'sn'                => $snList ? implode(',', $snList) : null,
                    'notes'             => $finalNotes,
                    'created_by'        => $user->id,
                    'approved_at'       => null,
                    'approved_by'       => null,
                ]);
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal: ' . $e->getMessage());
        }

        $label = match ($data['kind']) {
            'damaged' => 'ditandai rusak',
            'check'   => 'ditandai perlu dicek',
            'return'  => 'dikembalikan ke gudang',
        };
        return back()->with('success', "Barang {$label}. Menunggu konfirmasi admin gudang.");
    }

    public function submissions(Request $request)
    {
        $user = Auth::user();
        $q = InventoryTransaction::with(['item.category', 'approver'])
            ->whereIn('type', ['damaged', 'check', 'in'])
            ->where('related_type', User::class)
            ->where('related_id', $user->id)
            ->whereNull('approved_at') // yang sudah di-approve pindah ke Riwayat Barang
            ->where(function ($w) {
                // Hanya "in" yang berasal dari pengembalian teknisi
                $w->whereIn('type', ['damaged', 'check'])
                  ->orWhere(function ($ww) {
                      $ww->where('type', 'in')
                         ->where('reason', 'like', '%teknisi%');
                  });
            });

        if ($kind = $request->input('kind')) {
            if ($kind === 'return') $q->where('type', 'in');
            else $q->where('type', $kind);
        }
        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->whereHas('item', fn($i) => $i->where('name','like',"%{$search}%")->orWhere('code','like',"%{$search}%"))
                  ->orWhere('sn', 'like', "%{$search}%")
                  ->orWhere('reference_number', 'like', "%{$search}%");
            });
        }

        $submissions = $q->latest()->paginate(15)->withQueryString();

        // Preload customer names for device-swap rows (notes contain "Ref tiket: TKT-...")
        $ticketNums = [];
        foreach ($submissions->items() as $trx) {
            if (preg_match('/Ref tiket:\s*(TKT-[\w-]+)/i', (string) $trx->notes, $m)) {
                $ticketNums[] = $m[1];
            }
        }
        $customerByTicket = collect();
        if ($ticketNums) {
            $customerByTicket = \App\Models\Ticket::with('customer')
                ->whereIn('ticket_number', array_unique($ticketNums))
                ->get()->keyBy('ticket_number');
        }

        // For the "Tambah Penyerahan" popup
        $holdings   = UserItemHolding::with('item.category')
            ->where('user_id', Auth::id())->where('qty', '>', 0)
            ->get();

        return view('teknisi.submissions', compact('submissions', 'customerByTicket', 'holdings'));
    }

    public function transferToCustomer(Request $request, InventoryItem $item)
    {
        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'qty'         => 'required|integer|min:1',
            'notes'       => 'nullable|string|max:500',
        ]);

        $user     = Auth::user();
        $customer = Customer::findOrFail($data['customer_id']);
        $rid      = $this->getResellerId();
        if ($rid !== null) {
            abort_if((int) $customer->reseller_id !== $rid, 403, 'Pelanggan bukan milik mitra Anda.');
            abort_if((int) $item->reseller_id !== $rid, 403, 'Barang bukan milik gudang mitra Anda.');
        }

        try {
            app(ItemFlowService::class)->handOverToCustomer(
                $item, $user, $customer, (int) $data['qty'], $data['notes'] ?? null
            );
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('teknisi.my-items')
            ->with('success', "Barang berhasil diserahkan ke pelanggan {$customer->name}.");
    }

    // ── Dismantle Tickets ─────────────────────────────────────────────────────

    private function isTechOnTicket(DismantleTicket $ticket): bool
    {
        $uid = Auth::id();
        $ids = $ticket->technician_ids ?? [];
        return in_array($uid, $ids) || $ticket->technician_id === $uid;
    }

    public function dismantleTickets()
    {
        $user = Auth::user();

        $activeStatuses = ['pending', 'in_progress', 'taking', 'pending_return'];

        $tickets = DismantleTicket::with(['dismantle.customer'])
            ->where(function ($q) use ($user) {
                $q->where('technician_id', $user->id)
                  ->orWhereJsonContains('technician_ids', $user->id);
            })
            ->whereIn('status', ['pending', 'in_progress', 'taking', 'pending_return'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        $done = DismantleTicket::with(['dismantle.customer'])
            ->where(function ($q) use ($user) {
                $q->where('technician_id', $user->id)
                  ->orWhereJsonContains('technician_ids', $user->id);
            })
            ->where('status', 'done')
            ->orderBy('completed_at', 'desc')
            ->limit(20)
            ->get();

        return view('teknisi.dismantle-tickets', compact('tickets', 'done'));
    }

    public function pickupDismantleTicket(Request $request, DismantleTicket $ticket)
    {
        abort_unless($this->isTechOnTicket($ticket), 403);
        abort_unless($ticket->status === 'in_progress', 422, 'Status tiket tidak valid untuk aksi ini.');

        $ticket->update([
            'status'    => 'taking',
            'pickup_at' => now(),
        ]);

        return back()->with('success', 'Alat sedang dalam proses pengambilan. Pilih tindakan selanjutnya.');
    }

    public function dismantleStok(Request $request, DismantleTicket $ticket)
    {
        abort_unless($this->isTechOnTicket($ticket), 403);
        abort_unless($ticket->status === 'taking', 422, 'Status tiket tidak valid.');

        $request->validate(['pickup_notes' => 'nullable|string|max:500']);

        $ticket->update([
            'status'        => 'done',
            'pickup_action' => 'stok_saya',
            'pickup_notes'  => $request->pickup_notes,
            'completed_at'  => now(),
        ]);

        // Award dismantle points to all technicians on this ticket
        $pts = (int) setting('point_dismantle', 2);
        $techIds = $ticket->technician_ids ?? ($ticket->technician_id ? [$ticket->technician_id] : []);
        foreach ($techIds as $tid) {
            $tech = \App\Models\User::find($tid);
            if ($tech && $pts > 0) {
                PointLog::award($tech, $ticket, 'dismantle', $pts, "Tiket dismantle #{$ticket->ticket_number}");
            }
        }

        $allDone = DismantleTicket::where('customer_dismantle_id', $ticket->customer_dismantle_id)
            ->where('id', '!=', $ticket->id)
            ->whereNotIn('status', ['done', 'cancelled'])
            ->doesntExist();

        if ($allDone) {
            $ticket->dismantle->update(['equipment_status' => 'taken', 'taken_at' => now()]);
        }

        return back()->with('success', 'Alat berhasil masuk ke stok Anda.');
    }

    public function dismantleReturn(Request $request, DismantleTicket $ticket)
    {
        abort_unless($this->isTechOnTicket($ticket), 403);
        abort_unless($ticket->status === 'taking', 422, 'Status tiket tidak valid.');

        $request->validate(['pickup_notes' => 'nullable|string|max:500']);

        $ticket->update([
            'status'        => 'pending_return',
            'pickup_action' => 'kembalikan_gudang',
            'pickup_notes'  => $request->pickup_notes,
        ]);

        return back()->with('success', 'Permintaan pengembalian alat ke gudang dikirim. Menunggu konfirmasi gudang.');
    }

    public function completeDismantleTicket(Request $request, DismantleTicket $ticket)
    {
        abort_unless($this->isTechOnTicket($ticket), 403);

        if ($ticket->status === 'done') {
            return back()->with('error', 'Tiket sudah selesai.');
        }

        $ticket->update([
            'status'       => 'done',
            'completed_at' => now(),
            'notes'        => $request->notes ?: $ticket->notes,
        ]);

        $allDone = DismantleTicket::where('customer_dismantle_id', $ticket->customer_dismantle_id)
            ->where('id', '!=', $ticket->id)
            ->whereNotIn('status', ['done', 'cancelled'])
            ->doesntExist();

        if ($allDone) {
            $ticket->dismantle->update(['equipment_status' => 'taken', 'taken_at' => now()]);
        }

        return back()->with('success', 'Pengambilan alat ditandai selesai.');
    }

    public function dismantleReport()
    {
        $user  = Auth::user();
        $from  = now()->subMonths(5)->startOfMonth();

        $byMonth = DismantleTicket::where(function ($q) use ($user) {
                $q->where('technician_id', $user->id)
                  ->orWhereJsonContains('technician_ids', $user->id);
            })
            ->where('created_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(created_at,'%Y-%m') as ym, COUNT(*) as c")
            ->groupBy('ym')->pluck('c', 'ym');

        $doneByMonth = DismantleTicket::where(function ($q) use ($user) {
                $q->where('technician_id', $user->id)
                  ->orWhereJsonContains('technician_ids', $user->id);
            })
            ->where('status', 'done')
            ->where('completed_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(completed_at,'%Y-%m') as ym, COUNT(*) as c")
            ->groupBy('ym')->pluck('c', 'ym');

        $labels = []; $created = []; $done = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = now()->subMonths($i)->startOfMonth();
            $key = $m->format('Y-m');
            $labels[]  = $m->locale('id')->isoFormat('MMM YYYY');
            $created[] = (int) ($byMonth[$key] ?? 0);
            $done[]    = (int) ($doneByMonth[$key] ?? 0);
        }

        $myTickets = DismantleTicket::with(['dismantle.customer'])
            ->where(function ($q) use ($user) {
                $q->where('technician_id', $user->id)
                  ->orWhereJsonContains('technician_ids', $user->id);
            })
            ->orderBy('created_at', 'desc')
            ->limit(50)->get();

        $stats = [
            'total'       => $myTickets->count(),
            'in_progress' => $myTickets->whereIn('status', ['in_progress', 'taking'])->count(),
            'done'        => $myTickets->where('status', 'done')->count(),
            'cancelled'   => $myTickets->where('status', 'cancelled')->count(),
        ];

        $chart = compact('labels', 'created', 'done');

        return view('teknisi.dismantle-report', compact('stats', 'chart', 'myTickets'));
    }

    public function salesRequestShow(\App\Models\InstallationRequest $request)
    {
        $user = Auth::user();
        abort_unless($request->created_by === $user->id, 403);
        $request->load(['package', 'creator']);
        return view('teknisi.sales-request-show', compact('request') + $this->salesViewContext());
    }

    /**
     * Daftar pelanggan yang berasal dari sales activity user yang login.
     * Link: InstallationRequest.created_by → ProspectCustomer.sales_id → Customer (via suggested_customer_id).
     */
    public function salesCustomers(Request $request)
    {
        $user = Auth::user();

        // Pastikan punya sales_token (untuk shareable link)
        if (empty($user->sales_token)) {
            $user->sales_token = \Illuminate\Support\Str::random(20);
            $user->save();
        }

        // ProspectCustomer dengan sales_id = user ini, status apapun (track lifecycle).
        $prospectIds = \App\Models\ProspectCustomer::where('sales_id', $user->id)->pluck('id');
        $suggestedIds = \App\Models\ProspectCustomer::where('sales_id', $user->id)
            ->whereNotNull('suggested_customer_id')
            ->pluck('suggested_customer_id');

        // Customer yang sudah ter-activate (match suggested_customer_id)
        $customers = \App\Models\Customer::with(['package', 'zone'])
            ->whereIn('customer_id', $suggestedIds);

        if ($search = $request->input('q')) {
            $customers->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_id', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%");
            });
        }
        $customers = $customers->latest('created_at')->paginate(15)->withQueryString();

        // Prospect yang BELUM jadi customer (pending/approved/ticketed/activated tapi suggested_id belum match)
        // Sederhananya: prospect aktif yang sales-nya user ini.
        $prospects = \App\Models\ProspectCustomer::with(['package', 'zone'])
            ->where('sales_id', $user->id)
            ->whereNotIn('status', ['rejected'])
            ->latest()
            ->limit(50)
            ->get();

        // Hanya teknisi yang punya menu List Pelanggan (admin route sudah dihapus).
        return view('teknisi.sales-customers', compact('customers', 'prospects'));
    }

    public function relocationTickets(Request $request)
    {
        $user = Auth::user();

        $q = RelocationTicket::with(['customer'])
            ->where(function ($w) use ($user) {
                $w->where('technician_id', $user->id)
                  ->orWhereJsonContains('technician_ids', $user->id);
            })
            ->whereIn('status', ['pending', 'in_progress']);

        if ($search = $request->search) {
            $q->where(function ($w) use ($search) {
                $w->whereHas('customer', fn($c) => $c->where('name', 'like', "%$search%")
                                                       ->orWhere('customer_id', 'like', "%$search%"))
                  ->orWhere('ticket_number', 'like', "%$search%");
            });
        }

        $tickets = $q->orderByDesc('created_at')->paginate(20)->withQueryString();

        return view('teknisi.relocation-tickets', compact('tickets'));
    }

    private function authorizeRelocationTicket(RelocationTicket $ticket): void
    {
        $user = Auth::user();
        $ids  = $ticket->technician_ids ?? [];
        abort_if($ticket->technician_id !== $user->id && !in_array($user->id, $ids), 403);
    }

    public function showRelocationTicket(RelocationTicket $ticket)
    {
        $this->authorizeRelocationTicket($ticket);
        $ticket->load([
            'customer.oltDevice', 'customer.mikrotikDevice', 'customer.package', 'customer.odp', 'customer.zone',
            'newOltDevice', 'newOdp', 'newMikrotik', 'newZone', 'creator',
        ]);
        $resellerId      = $this->getResellerId();
        $oltDevices      = OltDevice::where('is_active', true)
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->orderBy('name')->get(['id', 'name', 'device_type']);
        $odps            = \App\Models\Odp::where('is_active', true)
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->orderBy('name')->get(['id', 'name']);
        $mikrotikDevices = MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get(['id', 'name']);
        $zones           = \App\Models\Zone::where('is_active', true)
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId), fn($q) => $q->whereNull('reseller_id'))
            ->orderBy('name')->get(['id', 'name']);
        $customerInventory = \App\Models\InventoryTransaction::with('item')
            ->where('related_type', Customer::class)
            ->where('related_id', $ticket->customer_id)
            ->where('type', 'out')
            ->whereNull('returned_at')
            ->whereNotNull('approved_at')
            ->latest()
            ->get(['id', 'inventory_item_id', 'quantity', 'sn', 'notes', 'created_at']);
        $vlans = \App\Models\Vlan::orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);
        return view('teknisi.relocation-ticket-show', compact('ticket', 'oltDevices', 'odps', 'mikrotikDevices', 'zones', 'customerInventory', 'vlans'));
    }

    public function completeRelocationTicket(Request $request, RelocationTicket $ticket)
    {
        $this->authorizeRelocationTicket($ticket);
        abort_if($ticket->status === 'done', 422, 'Tiket sudah selesai.');

        $request->validate([
            'new_address'  => 'required|string',
            'new_latitude' => 'required|numeric',
            'new_longitude'=> 'required|numeric',
        ]);

        DB::transaction(function () use ($request, $ticket) {
            $ticket->update([
                'status'       => 'done',
                'new_address'  => $request->new_address,
                'new_latitude' => $request->new_latitude,
                'new_longitude'=> $request->new_longitude,
                'completed_at' => now(),
            ]);

            $customerUpdate = [
                'address'   => $request->new_address,
                'latitude'  => $request->new_latitude,
                'longitude' => $request->new_longitude,
            ];

            if ($ticket->move_olt) {
                if ($ticket->new_olt_device_id)  $customerUpdate['olt_device_id'] = $ticket->new_olt_device_id;
                if ($ticket->new_olt_port)        $customerUpdate['olt_port']      = $ticket->new_olt_port;
                if ($ticket->new_olt_ont_id)      $customerUpdate['olt_ont_id']    = $ticket->new_olt_ont_id;
                if ($ticket->new_olt_sn)          $customerUpdate['olt_sn']        = $ticket->new_olt_sn;
            }

            // ODP diterapkan lewat toggle mandiri move_odp (lepas dari move_olt).
            if ($ticket->move_odp && $ticket->new_odp_id) {
                $customerUpdate['odp_id'] = $ticket->new_odp_id;
            }

            // Zona diterapkan lewat toggle mandiri move_zone.
            if ($ticket->move_zone && $ticket->new_zone_id) {
                $customerUpdate['zone_id'] = $ticket->new_zone_id;
            }

            if ($ticket->move_mikrotik) {
                if ($ticket->new_mikrotik_device_id) $customerUpdate['mikrotik_device_id'] = $ticket->new_mikrotik_device_id;
                if ($ticket->new_pppoe_username)  $customerUpdate['pppoe_username'] = $ticket->new_pppoe_username;
                if ($ticket->new_pppoe_password)  $customerUpdate['pppoe_password'] = $ticket->new_pppoe_password;
                if ($ticket->new_ip_address)      $customerUpdate['ip_address']     = $ticket->new_ip_address;
            }

            $ticket->customer->update($customerUpdate);
        });

        return back()->with('success', 'Tiket relokasi berhasil diselesaikan dan data pelanggan diperbarui.');
    }

    public function activateRelocationTicket(Request $request, RelocationTicket $ticket)
    {
        $this->authorizeRelocationTicket($ticket);
        abort_if($ticket->status === 'done', 422, 'Tiket sudah selesai.');

        $request->validate([
            'move_olt'               => 'nullable|boolean',
            'new_olt_device_id'      => 'nullable|exists:olt_devices,id',
            'new_olt_port'           => 'nullable|string|max:50',
            'new_olt_ont_id'         => 'nullable|string|max:50',
            'new_olt_sn'             => 'nullable|string|max:100',
            'new_olt_type'           => 'nullable|string|max:100',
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

        $ticket->update([
            'move_olt'               => $moveOlt,
            'new_olt_device_id'      => $moveOlt ? $request->new_olt_device_id : null,
            'new_olt_port'           => $moveOlt ? $request->new_olt_port       : null,
            'new_olt_ont_id'         => $moveOlt ? $request->new_olt_ont_id     : null,
            'new_olt_sn'             => $moveOlt ? $request->new_olt_sn         : null,
            'new_olt_type'           => $moveOlt ? $request->new_olt_type       : null,
            // ODP toggle mandiri — bisa diubah tanpa Pindah OLT.
            'move_odp'               => $moveOdp,
            'new_odp_id'             => $moveOdp ? $request->new_odp_id         : null,
            // Zona toggle mandiri.
            'move_zone'              => $moveZone,
            'new_zone_id'            => $moveZone ? $request->new_zone_id       : null,
            'move_mikrotik'          => $moveMikrotik,
            'new_mikrotik_device_id' => $moveMikrotik ? $request->new_mikrotik_device_id : null,
            'new_pppoe_username'     => $moveMikrotik ? $request->new_pppoe_username      : null,
            'new_pppoe_password'     => $moveMikrotik ? $request->new_pppoe_password      : null,
            'new_ip_address'         => $moveMikrotik ? $request->new_ip_address           : null,
            'new_pppoe_profile'      => $moveMikrotik ? $request->new_pppoe_profile        : null,
        ]);

        return back()->with('success', 'Data aktivasi ulang berhasil disimpan.');
    }

    public function uploadFieldPhotosRelocation(Request $request, RelocationTicket $ticket)
    {
        $this->authorizeRelocationTicket($ticket);
        $request->validate([
            'field_photos'   => 'required|array|min:1',
            'field_photos.*' => 'image|max:5120',
        ]);

        $existing = $ticket->field_photos ?? [];
        foreach ($request->file('field_photos') as $file) {
            $existing[] = $file->store('relocation/field-photos', 'public');
        }

        $ticket->update(['field_photos' => $existing]);
        return back()->with('success', 'Foto lapangan berhasil diunggah.');
    }

    public function deleteFieldPhotoRelocation(Request $request, RelocationTicket $ticket)
    {
        $this->authorizeRelocationTicket($ticket);
        $index  = (int) $request->input('index', -1);
        $photos = $ticket->field_photos ?? [];
        if (isset($photos[$index])) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($photos[$index]);
            array_splice($photos, $index, 1);
            $ticket->update(['field_photos' => array_values($photos)]);
        }
        return back()->with('success', 'Foto berhasil dihapus.');
    }

    public function provisionOltRelocation(Request $request, RelocationTicket $ticket)
    {
        $this->authorizeRelocationTicket($ticket);

        if (!$ticket->move_olt || !$ticket->new_olt_device_id) {
            return response()->json(['success' => false, 'message' => 'Data OLT belum diisi.']);
        }
        if (!$ticket->new_olt_sn) {
            return response()->json(['success' => false, 'message' => 'Serial Number ONT belum diisi.']);
        }
        if (!$ticket->new_olt_port) {
            return response()->json(['success' => false, 'message' => 'Port OLT belum diisi.']);
        }
        if (!$ticket->new_olt_type) {
            return response()->json(['success' => false, 'message' => 'Tipe ONU belum diisi di form Aktivasi.']);
        }

        $oltDevice = OltDevice::find($ticket->new_olt_device_id);
        if (!$oltDevice) {
            return response()->json(['success' => false, 'message' => 'Perangkat OLT tidak ditemukan.']);
        }

        try {
            $service = new OltService();
            if (!$service->connect($oltDevice)) {
                return response()->json(['success' => false, 'message' => 'Gagal koneksi ke OLT: ' . $service->getLastError()]);
            }

            $result = $service->registerOnt(
                port:           $ticket->new_olt_port,
                ontId:          $ticket->new_olt_ont_id ?? '1',
                sn:             $ticket->new_olt_sn,
                type:           $ticket->new_olt_type,
                name:           $ticket->customer->name ?? '',
                pppoeUsername:  $ticket->customer->pppoe_username ?? '',
                pppoePassword:  $ticket->customer->pppoe_password ?? '',
            );

            $service->disconnect();

            if ($result['success']) {
                $ticket->update(['olt_provisioned_at' => now()]);
                return response()->json(['success' => true, 'message' => $result['message'], 'output' => $result['output'] ?? '']);
            }

            return response()->json(['success' => false, 'message' => $result['message'], 'output' => $result['output'] ?? '']);
        } catch (\Throwable $e) {
            Log::error('OLT provisioning error (teknisi)', ['ticket' => $ticket->ticket_number, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }
    }

    public function provisionMikrotikRelocation(Request $request, RelocationTicket $ticket)
    {
        $this->authorizeRelocationTicket($ticket);

        if (!$ticket->move_mikrotik || !$ticket->new_mikrotik_device_id) {
            return response()->json(['success' => false, 'message' => 'Data Mikrotik belum diisi.']);
        }

        $customer = $ticket->customer;
        $username = $ticket->new_pppoe_username ?: $customer->pppoe_username;
        $password = $ticket->new_pppoe_password ?: $customer->pppoe_password;
        $profile  = $ticket->new_pppoe_profile  ?: 'default';

        if (!$username || !$password) {
            return response()->json(['success' => false, 'message' => 'Username / Password PPPoE belum diisi.']);
        }

        $mikrotikDevice = MikrotikDevice::find($ticket->new_mikrotik_device_id);
        if (!$mikrotikDevice) {
            return response()->json(['success' => false, 'message' => 'Perangkat Mikrotik tidak ditemukan.']);
        }

        // MikroTik use_radius → secret dikelola RADIUS; jangan push /ppp/secret (bentrok).
        if ($mikrotikDevice->use_radius) {
            return response()->json(['success' => true, 'message' => "MikroTik {$mikrotikDevice->name} memakai RADIUS — secret dikelola RADIUS, tidak perlu push ke MikroTik."]);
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
                comment:  'Relokasi ' . $ticket->ticket_number,
            );

            $service->disconnect();

            if ($ok) {
                $ticket->update(['mikrotik_provisioned_at' => now()]);
                return response()->json(['success' => true, 'message' => "User PPPoE '{$username}' berhasil ditambahkan ke " . $mikrotikDevice->name . '.']);
            }

            return response()->json(['success' => false, 'message' => 'Gagal menambahkan user PPPoE ke Mikrotik.']);
        } catch (\Throwable $e) {
            Log::error('Mikrotik provisioning error (teknisi)', ['ticket' => $ticket->ticket_number, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }
    }
}
