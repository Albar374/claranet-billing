<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DismantleTicket;
use App\Models\InventoryItem;
use App\Models\ItemRequest;
use App\Models\ItemRequestItem;
use App\Models\PointLog;
use App\Models\Ticket;
use App\Models\TicketProgress;
use App\Models\UserItemHolding;
use App\Services\ItemFlowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use App\Http\Controllers\Concerns\CompressesImageUpload;

class TeknisiApiController extends Controller
{
    use CompressesImageUpload;

    // ── Auth ──────────────────────────────────────────────────────────────────
    public function login(Request $request)
    {
        // APK lama mengirim `email`; terima juga `login` (username atau email) seperti /api/staff/login.
        $request->validate([
            'email'    => 'required_without:login|nullable|string|max:255',
            'login'    => 'required_without:email|nullable|string|max:255',
            'password' => 'required|string|max:255',
        ]);

        $login = trim((string) ($request->input('login') ?: $request->input('email')));
        $key   = 'teknisi_login_' . sha1($request->ip() . '|' . mb_strtolower($login));
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => ['Terlalu banyak percobaan login. Coba lagi dalam ' . \Illuminate\Support\Facades\RateLimiter::availableIn($key) . ' detik.'],
            ]);
        }

        $field = str_contains($login, '@') ? 'email' : 'username';
        $user  = \App\Models\User::where($field, $login)->first();

        if (!$user || !$user->is_active || !Hash::check($request->password, $user->password)) {
            \Illuminate\Support\Facades\RateLimiter::hit($key, 120);
            throw ValidationException::withMessages([
                'email' => ['Username/email atau password salah.'],
            ]);
        }
        \Illuminate\Support\Facades\RateLimiter::clear($key);

        // Hanya izinkan role Teknisi, Developer, super-admin
        $allowedRoles = ['Teknisi', 'Developer', 'super-admin', 'superadmin'];
        $userRoles    = $user->getRoleNames()->toArray();
        // Case-insensitive: nama role bisa 'teknisi' (seeder) atau 'Teknisi'.
        if (!$user->hasRoleInsensitive($allowedRoles)) {
            return response()->json(['message' => 'Akses ditolak. Hanya teknisi yang dapat login.'], 403);
        }

        $user->tokens()->where('name', 'pandawa-access')->delete();
        $token = $user->createToken('pandawa-access')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user'  => [
                'id'     => $user->id,
                'name'   => $user->name,
                'email'  => $user->email,
                'avatar' => $user->avatar ? url('storage/' . $user->avatar) : null,
                'roles'  => $userRoles,
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Logout berhasil.']);
    }

    // ── Dashboard ─────────────────────────────────────────────────────────────
    public function dashboard(Request $request)
    {
        $user = $request->user();

        // Pivot ticket_technicians ada di kedua DB (mysql + mysql_b).
        // Scan keduanya supaya tiket Co. A maupun Co. B kelihatan di app.
        $ticketIds = fn(string $conn) => DB::connection($conn)
            ->table('ticket_technicians')
            ->where('user_id', $user->id)
            ->pluck('ticket_id');
        // Teknisi mitra: hanya tiket milik reseller-nya (sama dengan portal teknisi web).
        $rid = self::resellerIdOf($user);
        $scope = fn($q) => $q->when($rid !== null, fn($w) => $w->where('reseller_id', $rid));

        $stats = [
            'open_tickets'     => \App\Services\CompanyMerge::sum(fn($conn) =>
                Ticket::on($conn)->whereIn('id', $ticketIds($conn))->tap($scope)->whereNull('closed_at')->count()),
            'closed_tickets'   => \App\Services\CompanyMerge::sum(fn($conn) =>
                Ticket::on($conn)->whereIn('id', $ticketIds($conn))->tap($scope)->whereNotNull('closed_at')->count()),
            'pending_requests' => ItemRequest::where('requester_id', $user->id)->where('status', 'pending')->count(),
            'items_holding'    => (int) UserItemHolding::where('user_id', $user->id)->sum('qty'),
            'total_points'     => PointLog::totalForUser($user->id),
        ];

        $recentTickets = \App\Services\CompanyMerge::collect(fn($conn) =>
            Ticket::on($conn)
                ->whereIn('id', $ticketIds($conn))
                ->tap($scope)
                ->whereNull('closed_at')
                ->latest()->take(5)->get()
        )->sortByDesc('created_at')->take(5);

        // Load relations dari koneksi yang tepat per-tiket
        $this->loadTicketRelations($recentTickets);

        $recentTickets = $recentTickets->map(fn($t) => $this->formatTicket($t))->values();

        $recentPoints = PointLog::where('user_id', $user->id)
            ->latest()->take(5)
            ->get(['id', 'ticket_type', 'points', 'description', 'created_at']);

        return response()->json(compact('stats', 'recentTickets', 'recentPoints'));
    }

    // ── Tickets ───────────────────────────────────────────────────────────────
    public function tickets(Request $request)
    {
        $user    = $request->user();
        $perPage = 15;
        $page    = max(1, (int) $request->input('page', 1));
        $type    = $request->input('type');
        $status  = $request->input('status');
        $search  = $request->input('q');

        // Ambil ID tiket dari kedua DB
        $rid = self::resellerIdOf($user);
        $allTuples = \App\Services\CompanyMerge::collect(function (string $conn) use ($user, $type, $status, $search, $rid) {
            $ticketIds = DB::connection($conn)->table('ticket_technicians')
                ->where('user_id', $user->id)->pluck('ticket_id');

            $q = Ticket::on($conn)->whereIn('id', $ticketIds)
                ->select('id', 'created_at');
            // Teknisi mitra: hanya tiket reseller-nya.
            if ($rid !== null) $q->where('reseller_id', $rid);

            if ($type) $q->where('type', $type);
            if ($status === 'open')   $q->whereNull('closed_at');
            if ($status === 'closed') $q->whereNotNull('closed_at');
            if ($search) {
                $q->where(fn($w) => $w
                    ->where('ticket_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                );
            }
            return $q->orderByDesc('created_at')->get();
        })->sortByDesc('created_at')->values();

        $total   = $allTuples->count();
        $pageIds = $allTuples->forPage($page, $perPage);
        $byCompany = $pageIds->groupBy('_company');

        $pageTickets = collect();
        foreach ($byCompany as $companyId => $items) {
            $conn = (int) $companyId === \App\Services\CompanyContext::COMPANY_B
                ? \App\Services\CompanyContext::CONNECTION_B
                : \App\Services\CompanyContext::CONNECTION_A;
            $ids = $items->pluck('id');
            $batch = Ticket::on($conn)->whereIn('id', $ids)->orderByDesc('created_at')->get();
            foreach ($batch as $t) {
                $t->_company = (int) $companyId;
            }
            $pageTickets = $pageTickets->merge($batch);
        }
        $pageTickets = $pageTickets->sortByDesc('created_at')->values();
        $this->loadTicketRelations($pageTickets);

        return response()->json([
            'data' => $pageTickets->map(fn($t) => $this->formatTicket($t))->values(),
            'meta' => [
                'current_page' => $page,
                'last_page'    => max(1, (int) ceil($total / $perPage)),
                'total'        => $total,
            ],
        ]);
    }

    /**
     * Cari tiket by ID di kedua DB. Return null kalau tidak ada di manapun.
     */
    private function findTicketAcrossDbs(int $id): ?Ticket
    {
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            $t = Ticket::on($conn)->find($id);
            if ($t) return $t;
        }
        return null;
    }

    /**
     * Load relasi customer & complaintType per-ticket sesuai connection ticket.
     * Karena ticket dari mysql_b butuh customer dari mysql_b juga.
     */
    private function loadTicketRelations(\Illuminate\Support\Collection $tickets): void
    {
        $byConn = $tickets->groupBy(fn($t) => $t->getConnectionName());
        foreach ($byConn as $conn => $items) {
            if (!$conn) continue;
            $customerIds = $items->pluck('customer_id')->filter()->unique();
            $compIds     = $items->pluck('complaint_type_id')->filter()->unique();

            $customers = $customerIds->isNotEmpty()
                ? \App\Models\Customer::on($conn)->whereIn('id', $customerIds)
                    ->get(['id', 'name', 'customer_id'])->keyBy('id')
                : collect();
            $complaints = $compIds->isNotEmpty()
                ? \App\Models\ComplaintType::on($conn)->whereIn('id', $compIds)
                    ->get(['id', 'name'])->keyBy('id')
                : collect();

            foreach ($items as $t) {
                $t->setRelation('customer', $customers->get($t->customer_id));
                $t->setRelation('complaintType', $complaints->get($t->complaint_type_id));
            }
        }
    }

    public function ticketDetail(Request $request, $ticket)
    {
        $user = $request->user();
        // Manual route lookup: cari di kedua DB karena tiket Co. B di mysql_b
        $ticket = $this->findTicketAcrossDbs((int) (is_object($ticket) ? $ticket->id : $ticket));
        abort_if(!$ticket, 404, 'Tiket tidak ditemukan.');

        $this->authorizeTicket($ticket, $user);

        $ticket->load([
            'customer:id,name,customer_id,address,whatsapp,phone',
            'customer.package:id,name',
            'complaintType:id,name',
            'repairTypes:id,name,points',
            'technicians:id,name',
            'progresses',
        ]);

        $photoFields = ['photo_progress_1','photo_modem','photo_odp','photo_fo_power','photo_speedtest'];
        $photos = [];
        foreach ($photoFields as $f) {
            if (!empty($ticket->$f)) {
                $photos[$f] = url('storage/' . $ticket->$f);
            }
        }

        return response()->json([
            'id'             => $ticket->id,
            'ticket_number'  => $ticket->ticket_number,
            'type'           => $ticket->type,
            'status'         => $ticket->status,
            'title'          => $ticket->title,
            'description'    => $ticket->description,
            'priority'       => $ticket->priority,
            'closed_at'      => $ticket->closed_at?->toDateTimeString(),
            'created_at'     => $ticket->created_at->toDateTimeString(),
            'customer'       => $ticket->customer ? [
                'id'          => $ticket->customer->id,
                'name'        => $ticket->customer->name,
                'customer_id' => $ticket->customer->customer_id,
                'address'     => $ticket->customer->address,
                'whatsapp'    => $ticket->customer->whatsapp,
                'phone'       => $ticket->customer->phone,
                'package'     => $ticket->customer->package?->name,
            ] : null,
            'complaint_type' => $ticket->complaintType?->name,
            'repair_types'   => $ticket->repairTypes->map(fn($r) => ['id' => $r->id, 'name' => $r->name, 'points' => $r->points]),
            'technicians'    => $ticket->technicians->map(fn($t) => ['id' => $t->id, 'name' => $t->name]),
            'progresses'     => $ticket->progresses->map(fn($p) => [
                'id'         => $p->id,
                'actor_type' => $p->actor_type,
                'actor_name' => $p->actor_name,
                'message'    => $p->message,
                'created_at' => $p->created_at->toDateTimeString(),
            ]),
            'photos' => $photos,
            // Tiket mitra: setelah ditandai selesai teknisi, menunggu mitra menutup.
            'can_close' => !empty($photos) && ($ticket->reseller_id === null || $ticket->resolved_at === null),
        ]);
    }

    public function addProgress(Request $request, $ticket)
    {
        $user = $request->user();
        $ticket = $this->findTicketAcrossDbs((int) (is_object($ticket) ? $ticket->id : $ticket));
        abort_if(!$ticket, 404);
        $conn = $ticket->getConnectionName();
        $this->authorizeTicket($ticket, $user);

        $request->validate(['message' => 'required|string|max:1000']);

        // Tiket mitra: jalankan aksi web portal teknisi (validasi & notifikasi sama persis dengan web).
        if ($ticket->reseller_id !== null) {
            return $this->viaWeb($user, $ticket, 'teknisi.tickets.progress', ['message' => $request->message]);
        }

        // Pakai DB::connection($conn) supaya progress tersimpan di DB yang sama dengan tiket
        DB::connection($conn)->table('ticket_progresses')->insert([
            'ticket_id'  => $ticket->id,
            'actor_type' => 'technician',
            'actor_id'   => $user->id,
            'actor_name' => $user->name,
            'message'    => $request->message,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Insert mentah tak memicu hook model → kabari grup notifikasi manual.
        try {
            \App\Services\GroupNotifier::ticketProgress($ticket, (string) $request->message, $user->name);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['message' => 'Progress berhasil ditambahkan.']);
    }

    public function uploadPhotos(Request $request, $ticket)
    {
        $user = $request->user();
        $ticket = $this->findTicketAcrossDbs((int) (is_object($ticket) ? $ticket->id : $ticket));
        abort_if(!$ticket, 404);
        $conn = $ticket->getConnectionName();
        $this->authorizeTicket($ticket, $user);

        $fields  = ['photo_progress_1','photo_modem','photo_odp','photo_fo_power','photo_speedtest'];
        $updates = [];

        foreach ($fields as $f) {
            if ($request->hasFile($f)) {
                $path      = $this->storeUpload($request->file($f), 'ticket-photos');
                $updates[$f] = $path;
            }
        }

        if ($updates) {
            $ticket->update($updates);
            return response()->json(['message' => 'Foto berhasil disimpan.', 'updated' => count($updates)]);
        }

        return response()->json(['message' => 'Tidak ada foto yang diupload.'], 422);
    }

    public function closeTicket(Request $request, $ticket)
    {
        $user = $request->user();
        $ticket = $this->findTicketAcrossDbs((int) (is_object($ticket) ? $ticket->id : $ticket));
        abort_if(!$ticket, 404);
        $conn = $ticket->getConnectionName();
        $this->authorizeTicket($ticket, $user);

        if ($ticket->status === 'closed') {
            return response()->json(['message' => 'Tiket sudah ditutup.'], 422);
        }

        // Tiket mitra: alur web portal teknisi — teknisi menandai SELESAI (resolved); mitra yang
        // mengaktivasi pelanggan & menutup tiket. Jangan langsung closed (melewati aktivasi mitra).
        if ($ticket->reseller_id !== null) {
            return $this->viaWeb($user, $ticket, 'teknisi.tickets.close');
        }

        $photoFields = ['photo_progress_1','photo_modem','photo_odp','photo_fo_power','photo_speedtest'];
        $hasPhoto    = collect($photoFields)->some(fn($f) => !empty($ticket->$f));

        if (!$hasPhoto) {
            return response()->json(['message' => 'Upload minimal 1 foto lapangan terlebih dahulu.'], 422);
        }

        $ticket->update(['status' => 'closed', 'closed_at' => now()]);

        // Award points
        $gangguanPts = $ticket->type === 'gangguan' ? $ticket->repairTypes->sum('points') : 0;
        foreach ($ticket->technicians as $tech) {
            if ($ticket->type === 'pemasangan') {
                $pts = (int) setting('point_pemasangan', 10);
                PointLog::award($tech, $ticket, 'pemasangan', $pts, "Tiket pemasangan #{$ticket->ticket_number}");
            } elseif ($ticket->type === 'gangguan' && $gangguanPts > 0) {
                PointLog::award($tech, $ticket, 'gangguan', $gangguanPts, "Tiket gangguan #{$ticket->ticket_number}");
            }
        }

        return response()->json(['message' => 'Tiket berhasil ditutup.']);
    }

    // ── My Items ──────────────────────────────────────────────────────────────
    public function myItems(Request $request)
    {
        $user = $request->user();
        $q    = UserItemHolding::with('item.category')->where('user_id', $user->id);

        if ($search = $request->input('q')) {
            $q->whereHas('item', fn($w) => $w->where('name','like',"%{$search}%")->orWhere('code','like',"%{$search}%"));
        }

        $holdings = $q->latest()->paginate(20);
        return response()->json([
            'data' => $holdings->getCollection()->map(fn($h) => [
                'id'       => $h->id,
                'qty'      => $h->qty,
                'item'     => [
                    'id'       => $h->item->id,
                    'name'     => $h->item->name,
                    'code'     => $h->item->code,
                    'unit'     => $h->item->unit,
                    'category' => $h->item->category?->name,
                ],
            ]),
            'meta' => ['total' => $holdings->total(), 'last_page' => $holdings->lastPage(), 'current_page' => $holdings->currentPage()],
        ]);
    }

    // ── Requests ─────────────────────────────────────────────────────────────
    public function requests(Request $request)
    {
        $user = $request->user();
        $reqs = ItemRequest::with(['items.item'])
            ->where('requester_id', $user->id)
            ->latest()->get();

        return response()->json(
            $reqs->map(fn($r) => [
                'id'               => $r->id,
                'reference_number' => $r->reference_number,
                'status'           => $r->status,
                'item_name'        => $r->items->first()?->item?->name ?? '',
                'quantity'         => $r->items->first()?->qty_requested ?? 0,
                'note'             => $r->notes,
                'created_at'       => $r->created_at->toDateTimeString(),
            ])->values()
        );
    }

    public function storeRequest(Request $request)
    {
        // Teknisi mitra menerima barang langsung dari Gudang Mitra (Stok Teknisi), bukan gudang ISP.
        if (self::resellerIdOf($request->user()) !== null) {
            return response()->json(['message' => 'Teknisi mitra tidak meminta barang ke gudang pusat. Barang diserahkan langsung oleh mitra Anda dari Gudang Mitra.'], 422);
        }

        $data = $request->validate([
            // Hanya barang gudang admin (sama dengan portal teknisi web) — barang mitra tidak bisa diminta.
            'item_id'  => ['required', \Illuminate\Validation\Rule::exists('mysql.inventory_items', 'id')->whereNull('reseller_id')],
            'quantity' => 'required|integer|min:1',
            'note'     => 'nullable|string|max:500',
        ]);

        $user = $request->user();

        $req = DB::transaction(function () use ($data, $user) {
            $req = ItemRequest::create([
                'reference_number' => ItemRequest::generateRef(),
                'requester_id'     => $user->id,
                'status'           => 'pending',
                'notes'            => $data['note'] ?? null,
            ]);
            ItemRequestItem::create([
                'item_request_id'   => $req->id,
                'inventory_item_id' => $data['item_id'],
                'qty_requested'     => $data['quantity'],
            ]);
            return $req;
        });

        try { app(ItemFlowService::class)->notifyRequestCreated($req); } catch (\Throwable) {}

        // Notif in-app ke admin
        try {
            app(\App\Services\AppNotificationService::class)->notifyAdminItemRequest(
                $user->name,
                1,
                route('gudang.requests.index')
            );
        } catch (\Throwable) {}

        return response()->json(['message' => 'Permintaan berhasil dikirim.', 'reference_number' => $req->reference_number], 201);
    }

    public function availableItems(Request $request)
    {
        // Barang gudang admin saja (createRequest web); teknisi mitra tidak meminta ke gudang pusat.
        if (self::resellerIdOf($request->user()) !== null) {
            return response()->json([]);
        }
        $items = InventoryItem::active()->whereNull('reseller_id')->orderBy('name')->get(['id', 'name', 'code', 'unit']);
        return response()->json($items);
    }

    // ── Profile + Points ──────────────────────────────────────────────────────
    public function profile(Request $request)
    {
        $user        = $request->user();
        $totalPoints = PointLog::totalForUser($user->id);
        $pointLogs   = PointLog::where('user_id', $user->id)->latest()->take(20)
            ->get(['id', 'ticket_type', 'points', 'description', 'created_at']);

        // Closed tickets dihitung lintas DB (Co. A + Co. B)
        $rid = self::resellerIdOf($user);
        $closedAcrossDbs = \App\Services\CompanyMerge::sum(function (string $conn) use ($user, $rid) {
            $ticketIds = DB::connection($conn)->table('ticket_technicians')
                ->where('user_id', $user->id)->pluck('ticket_id');
            return Ticket::on($conn)->whereIn('id', $ticketIds)
                ->when($rid !== null, fn($q) => $q->where('reseller_id', $rid))
                ->whereNotNull('closed_at')->count();
        });

        $stats = [
            'total_points'   => $totalPoints,
            'closed_tickets' => $closedAcrossDbs,
        ];

        return response()->json([
            'user' => [
                'id'     => $user->id,
                'name'   => $user->name,
                'email'  => $user->email,
                'role'   => $user->getRoleNames()->first() ?? '',
                'avatar' => $user->avatar ? url('storage/' . $user->avatar) : null,
            ],
            'stats'     => $stats,
            'pointLogs' => $pointLogs,
        ]);
    }

    public function updateAvatar(Request $request)
    {
        $request->validate(['avatar' => 'required|image|max:3072']);
        $user = $request->user();

        if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
            Storage::disk('public')->delete($user->avatar);
        }

        $path = $this->storeUpload($request->file('avatar'), 'avatars');
        $user->update(['avatar' => $path]);

        return response()->json(['avatar' => url('storage/' . $path)]);
    }

    // ── Helper ────────────────────────────────────────────────────────────────
    /** reseller_teknisi: id reseller bila teknisi ini milik mitra (null = teknisi ISP). */
    private static function resellerIdOf(\App\Models\User $user): ?int
    {
        // Helper User (cek koneksi default lalu perusahaan lain — teknisi mitra Perusahaan B).
        if (method_exists($user, 'resellerIdAsTeknisi')) return $user->resellerIdAsTeknisi();
        $id = DB::table('reseller_teknisi')->where('user_id', $user->id)->value('reseller_id');
        return $id !== null ? (int) $id : null;
    }

    /**
     * Tiket harus ditugaskan ke teknisi ini; teknisi mitra hanya tiket reseller-nya
     * (TeknisiPortalController::showTicket).
     */
    private function authorizeTicket(Ticket $ticket, \App\Models\User $user): void
    {
        $hasPivot = DB::connection($ticket->getConnectionName())->table('ticket_technicians')
            ->where('ticket_id', $ticket->id)->where('user_id', $user->id)->exists();
        abort_if(!$hasPivot, 403, 'Bukan tiket Anda.');
        $rid = self::resellerIdOf($user);
        abort_if($rid !== null && (int) $ticket->reseller_id !== $rid, 403, 'Bukan tiket Anda.');
    }

    /** Jalankan route web portal teknisi (sub-request) lalu kembalikan hasilnya sebagai JSON. */
    private function viaWeb(\App\Models\User $user, Ticket $ticket, string $route, array $input = [])
    {
        if ($ticket->getConnectionName() === \App\Services\CompanyContext::CONNECTION_B) {
            $input['c'] = 'b';
        }
        $res = \App\AppModules\WebProxy::call($user, $route, [$ticket->id], $input);
        $body = ['message' => $res['message'] ?: ($res['ok'] ? 'Berhasil.' : 'Gagal.')];
        if (!empty($res['errors'])) $body['errors'] = $res['errors'];
        return response()->json($body, $res['ok'] ? 200 : (($res['status'] ?? 0) >= 400 ? $res['status'] : 422));
    }

    private function formatTicket(Ticket $t): array
    {
        return [
            'id'             => $t->id,
            'ticket_number'  => $t->ticket_number,
            'type'           => $t->type,
            'status'         => $t->status,
            'title'          => $t->title,
            'priority'       => $t->priority,
            'closed_at'      => $t->closed_at?->toDateTimeString(),
            'created_at'     => $t->created_at->toDateTimeString(),
            'customer_name'  => $t->customer?->name,
            'customer_id'    => $t->customer?->customer_id,
            'complaint_type' => $t->complaintType?->name,
        ];
    }
}
