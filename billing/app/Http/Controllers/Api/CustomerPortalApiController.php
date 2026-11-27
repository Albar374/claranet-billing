<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\ComplaintType;
use App\Models\Customer;
use App\Models\CustomerFcmToken;
use App\Models\CustomerNotification;
use App\Models\CustomerOtp;
use App\Models\CustomerUsage;
use App\Models\Invoice;
use App\Models\LandingSlide;
use App\Models\Ticket;
use App\Models\TicketProgress;
use App\Services\AppNotificationService;
use App\Services\DokuService;
use App\Services\GenieacsService;
use App\Services\MikrotikService;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class CustomerPortalApiController extends Controller
{
    // ── Request OTP ──────────────────────────────────────────────────────────
    public function requestOtp(Request $request)
    {
        $request->validate([
            'whatsapp' => 'required|string|min:9|max:20',
        ]);

        $phone = preg_replace('/\D/', '', $request->whatsapp);
        if (str_starts_with($phone, '0')) {
            $phone = '62' . substr($phone, 1);
        }

        // Rate limit: max 3 per 10 menit per IP
        $key = 'api_otp_request_' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $seconds = RateLimiter::availableIn($key);
            return response()->json([
                'success' => false,
                'message' => "Terlalu banyak permintaan. Coba lagi dalam {$seconds} detik.",
            ], 429);
        }
        RateLimiter::hit($key, 600);

        // Cari customer di kedua DB (Perusahaan A + B) — supaya satu app Android
        // bisa login untuk pelanggan dari kedua perusahaan.
        $found = Customer::findByPhoneAcrossCompanies($phone);
        $customer   = $found['customer'];
        $otpCompany = $found['company'];

        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor WhatsApp tidak terdaftar sebagai pelanggan.',
            ], 404);
        }

        $otp = CustomerOtp::generate($phone);

        try {
            $vars = [
                'nama_pelanggan' => $customer->name,
                'kode_otp'       => $otp->otp,
                'nama_isp'       => setting('company_name', config('app.name')),
            ];
            $template = \App\Models\WhatsappTemplate::getByType('otp_login');
            $message  = $template
                ? $template->render($vars)
                : "🔐 Kode OTP Anda: *{$otp->otp}*\nBerlaku 5 menit. Jangan bagikan ke siapapun.";
            $gateway = \App\Models\NotificationChannel::gatewayFor('otp_login');
            // Skip kalau channel otp_login dimatikan oleh admin (gateway = null)
            if ($gateway) {
                app(WhatsappService::class)->send($phone, $message, $gateway, 'otp_login', $vars);
            }
        } catch (\Throwable $e) {
            // OTP tetap disimpan meski kirim WA gagal
        }

        return response()->json([
            'success' => true,
            'message' => 'Kode OTP telah dikirim ke WhatsApp Anda.',
            'phone'   => $phone,
        ]);
    }

    // ── Login Langsung (Nomor HP + Password) ─────────────────────────────
    public function loginDirect(Request $request)
    {
        $request->validate([
            'phone'    => 'required|string|min:9|max:20',
            'password' => 'required|string',
        ]);

        $key = 'api_direct_login_' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            return response()->json([
                'success' => false,
                'message' => "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik.",
            ], 429);
        }
        RateLimiter::hit($key, 600);

        // Cari semua customer yang cocok nomor HP dari KEDUA DB (Perusahaan A + B).
        $customers = Customer::findManyByPhoneAcrossCompanies($request->phone);
        $matched   = $customers->first(fn($c) => $c->checkPortalPassword($request->password));

        if (!$matched) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor HP atau password tidak sesuai.',
            ], 401);
        }

        RateLimiter::clear($key);

        $company = (int) ($matched->_company ?? 1);

        // Switch default DB ke perusahaan customer ini supaya relasi (package, zone, dll)
        // dan Sanctum token tersimpan di DB yang benar.
        if ($company === 2) {
            \DB::setDefaultConnection('mysql_b');
            config(['database.default' => 'mysql_b']);
        }

        $matched->load(['package', 'zone']);
        // Token name di-tag dengan company supaya middleware bisa identify DB tanpa
        // header tambahan. Format: "mobile-a" atau "mobile-b".
        $tokenName = 'mobile-' . ($company === 2 ? 'b' : 'a');

        // Bersihkan token lama di KEDUA DB (handle kasus token stale pre-fix yang
        // mungkin tersimpan di DB yang salah → cegah Sanctum resolve token lama).
        $this->purgeOldMobileTokens($matched->id);

        $token = $matched->createToken($tokenName)->plainTextToken;

        // Log Tracking: catat login pelanggan via aplikasi Android + lokasi.
        \App\Services\ActivityLogger::logLogin($matched, 'Login aplikasi pelanggan (Android)', ['user_role' => 'Pelanggan']);

        CustomerFcmToken::where('customer_id', $matched->id)
            ->update(['last_login_at' => now(), 'ip_address' => $request->ip()]);

        // Kirim daftar linked accounts (nomor WA sama, beda customer; bisa lintas DB)
        $linked = $customers->map(fn($c) => [
            'id'          => $c->id,
            'customer_id' => $c->customer_id,
            'name'        => $c->name,
            'company'     => (int) ($c->_company ?? 1),
        ])->values();

        return response()->json([
            'success'         => true,
            'message'         => 'Login berhasil.',
            'token'           => $token,
            'company'         => $company === 2 ? 'b' : 'a',
            'customer'        => $this->formatCustomer($matched),
            'linked_accounts' => $linked,
        ]);
    }

    // ── Switch Akun (multi-akun satu nomor WA) ────────────────────────────────
    /**
     * Beralih ke akun lain bernomor HP/WA sama — lintas perusahaan (mysql / mysql_b), dicari
     * persis seperti `linked_accounts` saat verifyOtp/loginDirect (findManyByPhoneAcrossCompanies).
     * Body: `customer_id` (wajib) + `company` opsional (1|2 atau a|b) untuk membedakan id yang
     * sama di dua DB. Token baru dibuat di DB akun tujuan; balasan memuat `company` seperti login.
     */
    public function switchAccount(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|integer',
            'company'     => 'nullable|in:1,2,a,b,A,B',
        ]);

        $current        = $request->user('customer');
        $currentCompany = ($current->getConnectionName() ?: \DB::getDefaultConnection()) === \App\Services\CompanyContext::CONNECTION_B ? 2 : 1;
        $targetId       = (int) $request->customer_id;
        $wantCompany    = match (strtolower((string) $request->input('company', ''))) {
            '1', 'a' => 1,
            '2', 'b' => 2,
            default  => null,
        };

        // Semua akun bernomor sama dengan akun aktif (whatsapp & phone), dari KEDUA DB.
        $shared = collect();
        foreach (array_unique(array_filter([(string) $current->whatsapp, (string) $current->phone])) as $phone) {
            foreach (Customer::findManyByPhoneAcrossCompanies($phone) as $c) {
                $key = ($c->_company ?? 1) . ':' . $c->id;
                if (!$shared->has($key)) $shared->put($key, $c);
            }
        }
        $shared = $shared->values();

        $candidates = $shared->filter(fn($c) => (int) $c->id === $targetId
            && ($wantCompany === null || (int) ($c->_company ?? 1) === $wantCompany));
        // Id sama di dua DB tanpa `company` → utamakan akun selain akun aktif.
        $target = $candidates->first(fn($c) => !((int) $c->id === (int) $current->id && (int) ($c->_company ?? 1) === $currentCompany))
            ?? $candidates->first();

        if (!$target) {
            return response()->json(['success' => false, 'message' => 'Akun tidak ditemukan atau tidak terhubung.'], 403);
        }

        $company = (int) ($target->_company ?? 1);
        $conn    = $company === 2 ? \App\Services\CompanyContext::CONNECTION_B : \App\Services\CompanyContext::CONNECTION_A;

        // Cabut token akun aktif (token lama aplikasi lama bernama 'mobile' juga).
        $currentToken = $current->currentAccessToken();
        if ($currentToken instanceof \Laravel\Sanctum\PersonalAccessToken) {
            $currentToken->delete();
        }
        $current->tokens()->where('name', 'mobile')->delete();

        // Token & relasi akun tujuan di DB perusahaannya.
        \DB::setDefaultConnection($conn);
        config(['database.default' => $conn]);
        app(\App\Services\CompanyContext::class)->set($company);

        $target->setConnection($conn);
        $target->load(['package', 'zone']);
        $token = $target->createToken('mobile-' . ($company === 2 ? 'b' : 'a'))->plainTextToken;

        $linked = $shared->map(fn($c) => [
            'id'          => $c->id,
            'customer_id' => $c->customer_id,
            'name'        => $c->name,
            'company'     => (int) ($c->_company ?? 1),
        ])->values();

        return response()->json([
            'success'         => true,
            'message'         => 'Beralih ke akun ' . $target->name . '.',
            'token'           => $token,
            'company'         => $company === 2 ? 'b' : 'a',
            'customer'        => $this->formatCustomer($target),
            'linked_accounts' => $linked,
        ]);
    }

    // ── Ubah Password ──────────────────────────────────────────────────────────
    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|string',
            'new_password'     => 'required|string|min:6',
        ]);

        $customer = $request->user('customer');

        if (!$customer->checkPortalPassword($request->current_password)) {
            return response()->json(['success' => false, 'message' => 'Password saat ini tidak sesuai.'], 422);
        }

        $customer->update(['portal_password' => $request->new_password]);

        return response()->json(['success' => true, 'message' => 'Password berhasil diubah.']);
    }

    // ── Verify OTP & Issue Token ──────────────────────────────────────────────
    public function verifyOtp(Request $request)
    {
        $request->validate([
            'phone' => 'required|string',
            'otp'   => 'required|string|size:6',
        ]);

        $phone = preg_replace('/\D/', '', (string) $request->phone);

        // Rate limit per IP
        $ipKey = 'api_otp_verify_ip_' . $request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 5)) {
            return response()->json([
                'success' => false,
                'message' => 'Terlalu banyak percobaan. Coba lagi nanti.',
            ], 429);
        }

        // Rate limit per nomor HP — cegah brute force OTP 6-digit dengan IP rotation
        $phoneKey = 'api_otp_verify_phone_' . sha1($phone);
        if (RateLimiter::tooManyAttempts($phoneKey, 5)) {
            // Invalidate OTP yang masih aktif untuk nomor ini supaya attacker tidak bisa lanjut
            CustomerOtp::where('phone', $phone)->where('used', false)->update(['used' => true]);
            return response()->json([
                'success' => false,
                'message' => 'Terlalu banyak percobaan untuk nomor ini. Minta kode OTP baru.',
            ], 429);
        }

        RateLimiter::hit($ipKey, 600);
        RateLimiter::hit($phoneKey, 900); // 15 menit per phone

        $otpRecord = CustomerOtp::where('phone', $phone)
            ->where('otp', $request->otp)
            ->where('used', false)
            ->first();

        if (!$otpRecord || !$otpRecord->isValid()) {
            return response()->json([
                'success' => false,
                'message' => 'Kode OTP tidak valid atau sudah kedaluwarsa.',
            ], 422);
        }

        $otpRecord->update(['used' => true]);
        RateLimiter::clear($ipKey);
        RateLimiter::clear($phoneKey);

        // Cari semua customer dengan nomor ini di KEDUA DB (Perusahaan A + B)
        $customers = Customer::findManyByPhoneAcrossCompanies($phone);
        $customer  = $customers->first();

        if (!$customer) {
            return response()->json(['success' => false, 'message' => 'Pelanggan tidak ditemukan.'], 404);
        }

        $company = (int) ($customer->_company ?? 1);

        // Switch default DB ke perusahaan customer ini supaya token Sanctum tersimpan
        // di DB yang benar (mysql atau mysql_b).
        if ($company === 2) {
            \DB::setDefaultConnection('mysql_b');
            config(['database.default' => 'mysql_b']);
        }

        $customer->load(['package', 'zone']);
        $tokenName = 'mobile-' . ($company === 2 ? 'b' : 'a');
        $this->purgeOldMobileTokens($customer->id);
        $token = $customer->createToken($tokenName)->plainTextToken;

        CustomerFcmToken::where('customer_id', $customer->id)
            ->update(['last_login_at' => now(), 'ip_address' => $request->ip()]);

        $linked = $customers->map(fn($c) => [
            'id'          => $c->id,
            'customer_id' => $c->customer_id,
            'name'        => $c->name,
            'company'     => (int) ($c->_company ?? 1),
        ])->values();

        return response()->json([
            'success'         => true,
            'message'         => 'Login berhasil.',
            'token'           => $token,
            'company'         => $company === 2 ? 'b' : 'a',
            'customer'        => $this->formatCustomer($customer),
            'linked_accounts' => $linked,
        ]);
    }

    // ── Logout ────────────────────────────────────────────────────────────────
    public function logout(Request $request)
    {
        $request->user('customer')->currentAccessToken()->delete();
        return response()->json(['success' => true, 'message' => 'Logout berhasil.']);
    }

    // ── Dashboard ─────────────────────────────────────────────────────────────
    public function dashboard(Request $request)
    {
        $customer = $request->user('customer')->load(['package', 'zone']);

        $invoiceCounts = Invoice::where('customer_id', $customer->id)
            ->selectRaw("
                SUM(CASE WHEN status IN ('unpaid','overdue') THEN 1 ELSE 0 END) AS unpaid,
                SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) AS paid
            ")->first();

        $stats = [
            'unpaid'  => (int) ($invoiceCounts->unpaid ?? 0),
            'paid'    => (int) ($invoiceCounts->paid ?? 0),
            'tickets' => Ticket::where('customer_id', $customer->id)->whereNull('closed_at')->count(),
        ];

        $activeTickets = Ticket::with('complaintType')
            ->where('customer_id', $customer->id)
            ->whereNull('closed_at')->latest()->take(3)->get();

        // Take enough invoices so Flutter can find the latest unpaid one
        $recentInvoices = Invoice::where('customer_id', $customer->id)
            ->latest()->take(10)->get();

        return response()->json([
            'success'        => true,
            'customer'       => $this->formatCustomer($customer),
            'stats'          => $stats,
            'active_tickets' => $activeTickets->map(fn($t) => $this->formatTicket($t)),
            'recent_invoices'=> $recentInvoices->map(fn($i) => $this->formatInvoice($i)),
        ]);
    }

    // ── Tagihan ───────────────────────────────────────────────────────────────
    public function invoices(Request $request)
    {
        $customer = $request->user('customer');

        $q = Invoice::where('customer_id', $customer->id)->latest();

        if ($status = $request->input('status')) {
            if ($status === 'paid') {
                $q->where('status', 'paid');
            } elseif ($status === 'unpaid') {
                $q->whereIn('status', ['unpaid', 'overdue']);
            }
        }

        $invoices = $q->paginate(10);

        return response()->json([
            'success' => true,
            'data'    => $invoices->map(fn($i) => $this->formatInvoice($i)),
            'meta'    => [
                'current_page' => $invoices->currentPage(),
                'last_page'    => $invoices->lastPage(),
                'total'        => $invoices->total(),
                'per_page'     => $invoices->perPage(),
            ],
        ]);
    }

    // ── Detail Tagihan ────────────────────────────────────────────────────────
    public function invoiceDetail(Request $request, int $id)
    {
        $customer = $request->user('customer');
        $invoice  = Invoice::where('customer_id', $customer->id)->findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => $this->formatInvoice($invoice, true),
        ]);
    }

    // ── Tiket ─────────────────────────────────────────────────────────────────
    public function tickets(Request $request)
    {
        $customer = $request->user('customer');

        $q = Ticket::where('customer_id', $customer->id)->with(['complaintType'])->latest();

        if ($status = $request->input('status')) {
            if ($status === 'open')   $q->whereNull('closed_at');
            if ($status === 'closed') $q->whereNotNull('closed_at');
        }

        $tickets = $q->paginate(10);

        return response()->json([
            'success' => true,
            'data'    => $tickets->map(fn($t) => $this->formatTicket($t)),
            'meta'    => [
                'current_page' => $tickets->currentPage(),
                'last_page'    => $tickets->lastPage(),
                'total'        => $tickets->total(),
                'per_page'     => $tickets->perPage(),
            ],
        ]);
    }

    // ── Detail Tiket ──────────────────────────────────────────────────────────
    public function ticketDetail(Request $request, int $id)
    {
        $customer = $request->user('customer');
        $ticket   = Ticket::where('customer_id', $customer->id)
            ->with(['complaintType', 'technicians', 'progresses'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => $this->formatTicket($ticket, true),
        ]);
    }

    // ── Buat Tiket ────────────────────────────────────────────────────────────
    public function storeTicket(Request $request)
    {
        $customer = $request->user('customer');

        $data = $request->validate([
            'complaint_type_id' => 'nullable|exists:complaint_types,id',
            'title'             => 'required|string|max:200',
            'description'       => 'nullable|string|max:2000',
            'priority'          => 'nullable|in:low,medium,high,critical',
        ]);

        $ticket = Ticket::create([
            'ticket_number'     => Ticket::generateNumber(),
            'type'              => 'gangguan',
            'customer_id'       => $customer->id,
            'complaint_type_id' => $data['complaint_type_id'] ?? null,
            'title'             => $data['title'],
            'description'       => $data['description'] ?? null,
            'priority'          => $data['priority'] ?? 'medium',
            'status'            => 'open',
        ]);
        \App\Support\Features\Dispatch\SmartDispatch::autoAssign($ticket); // SMART DISPATCH (dispatch_auto_assign, aman bila gagal)

        try {
            $url = route('tickets.index');
            app(AppNotificationService::class)->notifyStaffNewTicket($ticket, $url);
        } catch (\Throwable) {}

        return response()->json([
            'success' => true,
            'message' => 'Tiket berhasil dibuat.',
            'data'    => $this->formatTicket($ticket),
        ], 201);
    }

    // ── Tambah Progress ───────────────────────────────────────────────────────
    public function addProgress(Request $request, int $id)
    {
        $customer = $request->user('customer');
        $ticket   = Ticket::where('customer_id', $customer->id)->findOrFail($id);

        $request->validate(['message' => 'required|string|max:1000']);

        TicketProgress::create([
            'ticket_id'  => $ticket->id,
            'actor_type' => 'customer',
            'actor_id'   => $customer->id,
            'actor_name' => $customer->name,
            'message'    => $request->message,
        ]);

        try {
            $url = route('tickets.index');
            app(AppNotificationService::class)->notifyStaffProgress($ticket, $customer->name, $url);
        } catch (\Throwable) {}

        return response()->json(['success' => true, 'message' => 'Progress berhasil ditambahkan.']);
    }

    // ── Tipe Keluhan ──────────────────────────────────────────────────────────
    public function complaintTypes()
    {
        $types = ComplaintType::where('is_active', true)->where('show_in_app', true)->orderBy('name')->get(['id', 'name']);
        return response()->json(['success' => true, 'data' => $types]);
    }

    // ── Profil ────────────────────────────────────────────────────────────────
    public function profile(Request $request)
    {
        $customer = $request->user('customer')->load(['package', 'zone']);
        return response()->json([
            'success' => true,
            'data'    => $this->formatCustomer($customer),
        ]);
    }

    // ── Usage API ─────────────────────────────────────────────────────────────
    public function usage(Request $request)
    {
        $customer = $request->user('customer')->load(['mikrotikDevice']);
        $saved    = CustomerUsage::where('customer_id', $customer->id)->first();

        if (!$customer->pppoe_username) {
            return response()->json($this->offlinePayload($saved, 'no_pppoe'));
        }

        // 1) Sumber utama: RADIUS accounting (radacct) bila pelanggan di-handle RADIUS.
        //    Status online & download/upload diambil dari server RADIUS, bukan MikroTik.
        $radius = app(\App\Services\RadiusService::class);
        if ($radius->appliesTo($customer)) {
            $r = $radius->liveUsage($customer->pppoe_username);
            if (!empty($r['available'])) {
                if (empty($r['online'])) {
                    return response()->json($this->offlinePayload($saved, 'no_session'));
                }
                $usage = CustomerUsage::accumulate(
                    $customer->id,
                    (int) ($r['bytes_in']  ?? 0),
                    (int) ($r['bytes_out'] ?? 0),
                    [
                        'uptime'     => $r['uptime']  ?? null,
                        'ip_address' => $r['address'] ?? null,
                        'caller_id'  => $r['caller']  ?? null,
                    ]
                );
                return response()->json([
                    'success'    => true,
                    'online'     => true,
                    'source'     => 'radius',
                    'uptime'     => $usage->uptime      ?? '-',
                    'bytes_in'   => $usage->bytes_in,
                    'bytes_out'  => $usage->bytes_out,
                    'ip'         => $usage->ip_address  ?? '-',
                    'caller_id'  => $usage->caller_id   ?? '-',
                    'recorded_at'=> now()->toIso8601String(),
                ]);
            }
            // RADIUS tak tersedia (server mati/off) → lanjut fallback MikroTik di bawah.
        }

        // 2) Fallback: query langsung ke MikroTik (pelanggan non-RADIUS / RADIUS mati).
        if (!$customer->mikrotik_device_id) {
            return response()->json($this->offlinePayload($saved, 'no_device'));
        }

        $device = $customer->mikrotikDevice;
        if (!$device || !$device->is_active) {
            return response()->json($this->offlinePayload($saved, 'no_device'));
        }

        try {
            $svc = new MikrotikService();
            if (!$svc->connect($device)) {
                return response()->json($this->offlinePayload($saved, 'connect_failed'));
            }
            $session = $svc->getActivePppoeSession($customer->pppoe_username);
            $svc->disconnect();

            if (!$session) {
                return response()->json($this->offlinePayload($saved, 'no_session'));
            }

            // Akumulasi pemakaian bulanan (tahan reconnect & reset tiap bulan).
            $usage = CustomerUsage::accumulate(
                $customer->id,
                (int) ($session['bytes-in']  ?? 0),
                (int) ($session['bytes-out'] ?? 0),
                [
                    'uptime'     => $session['uptime']    ?? null,
                    'ip_address' => $session['address']   ?? null,
                    'caller_id'  => $session['caller-id'] ?? null,
                ]
            );

            return response()->json([
                'success'    => true,
                'online'     => true,
                'source'     => 'mikrotik',
                'uptime'     => $usage->uptime      ?? '-',
                'bytes_in'   => $usage->bytes_in,
                'bytes_out'  => $usage->bytes_out,
                'ip'         => $usage->ip_address  ?? '-',
                'caller_id'  => $usage->caller_id   ?? '-',
                'recorded_at'=> now()->toIso8601String(),
            ]);
        } catch (\Throwable $e) {
            return response()->json($this->offlinePayload($saved, 'error'));
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────
    private function offlinePayload(?CustomerUsage $saved, string $reason): array
    {
        $base = ['success' => true, 'online' => false, 'reason' => $reason];
        if ($saved) {
            return array_merge($base, [
                'bytes_in'    => $saved->bytes_in,
                'bytes_out'   => $saved->bytes_out,
                'uptime'      => $saved->uptime,
                'ip'          => $saved->ip_address,
                'caller_id'   => $saved->caller_id,
                'recorded_at' => $saved->recorded_at?->toIso8601String(),
                'has_saved'   => true,
            ]);
        }
        return array_merge($base, ['has_saved' => false]);
    }

    private function formatCustomer(Customer $c): array
    {
        return [
            'id'           => $c->id,
            'customer_id'  => $c->customer_id,
            'name'         => $c->name,
            'email'        => $c->email,
            'phone'        => $c->phone,
            'whatsapp'     => $c->whatsapp,
            'address'      => $c->address,
            'status'       => $c->status,
            'join_date'    => $c->join_date?->format('Y-m-d'),
            'billing_date' => $c->billing_date,
            'zone'         => $c->zone ? ['id' => $c->zone->id, 'name' => $c->zone->name] : null,
            'package'      => $c->package ? [
                'id'    => $c->package->id,
                'name'  => $c->package->name,
                'price' => $c->package->price,
                'speed' => $c->package->speed ?? null,
            ] : null,
            'points'       => (int) $c->points()->sum('points'),
        ];
    }

    private function formatInvoice(Invoice $inv, bool $detail = false): array
    {
        $data = [
            'id'                  => $inv->id,
            'invoice_number'      => $inv->invoice_number,
            'status'              => $inv->status,
            'period_start'        => $inv->period_start?->format('Y-m-d'),
            'period_end'          => $inv->period_end?->format('Y-m-d'),
            'due_date'            => $inv->due_date?->format('Y-m-d'),
            'subtotal'            => (float) ($inv->subtotal ?? $inv->total_amount),
            'tax_percent'         => (float) ($inv->tax_percent ?? 0),
            'tax_amount'          => (float) ($inv->tax_amount ?? 0),
            'discount_amount'     => (float) ($inv->discount_amount ?? 0),
            'admin_fee'           => (float) ($inv->admin_fee ?? 0),
            'total_amount'        => (float) $inv->total_amount,
            'paid_amount'         => (float) $inv->paid_amount,
            'paid_at'             => $inv->paid_at?->toIso8601String(),
            'created_at'          => $inv->created_at->toIso8601String(),
            'payment_method'      => $inv->payment_method ?? null,
            'payment_gateway'     => $inv->payment_gateway ?? null,
            'gateway_payment_url' => $inv->gateway_payment_url ?? null,
            'gateway_va_number'   => $inv->gateway_va_number ?? null,
        ];

        if ($detail) {
            $data['notes'] = $inv->notes ?? null;
        }

        return $data;
    }

    private function formatTicket(Ticket $t, bool $detail = false): array
    {
        $data = [
            'id'            => $t->id,
            'ticket_number' => $t->ticket_number,
            'title'         => $t->title,
            'status'        => $t->status,
            'priority'      => $t->priority,
            'complaint_type'=> $t->complaintType ? $t->complaintType->name : null,
            'closed_at'     => $t->closed_at?->toIso8601String(),
            'created_at'    => $t->created_at->toIso8601String(),
        ];

        if ($detail) {
            $data['description'] = $t->description;
            $data['technicians'] = $t->technicians?->map(fn($u) => ['id' => $u->id, 'name' => $u->name]);
            $data['technician']  = \App\Support\Features\Dispatch\SmartDispatch::technicianInfo($t); // SMART DISPATCH (C4)
            $data['progresses']  = $t->progresses?->map(fn($p) => [
                'id'         => $p->id,
                'actor_name' => $p->actor_name,
                'actor_type' => $p->actor_type,
                'message'    => $p->message,
                'created_at' => $p->created_at->toIso8601String(),
            ]);
        }

        return $data;
    }

    // ── FCM Token Registration ────────────────────────────────────────────────
    public function registerFcmToken(Request $request)
    {
        $request->validate(['token' => 'required|string|min:10', 'platform' => 'nullable|in:android,ios']);
        $customer = $request->user('customer');

        $extra = array_filter([
            'device_name'     => $request->input('device_name'),
            'device_brand'    => $request->input('device_brand'),
            'device_model'    => $request->input('device_model'),
            'android_version' => $request->input('android_version'),
            'app_version'     => $request->input('app_version'),
            'app_build'       => $request->input('app_build'),
            'ip_address'      => $request->ip(),
            'latitude'        => $request->input('latitude') ? (float) $request->input('latitude') : null,
            'longitude'       => $request->input('longitude') ? (float) $request->input('longitude') : null,
        ], fn($v) => $v !== null && $v !== '');

        // Izin perangkat (dikirim sebagai boolean/0/1)
        if ($request->has('perm_camera'))  $extra['perm_camera']  = (bool) $request->input('perm_camera');
        if ($request->has('perm_storage')) $extra['perm_storage'] = (bool) $request->input('perm_storage');

        CustomerFcmToken::upsertToken($customer->id, $request->token, $request->platform ?? 'android', $extra);
        return response()->json(['success' => true]);
    }

    // ── Notifications ─────────────────────────────────────────────────────────
    public function notifications(Request $request)
    {
        $customer = $request->user('customer');
        $notifs   = CustomerNotification::where('customer_id', $customer->id)
            ->latest()->paginate(20);

        return response()->json([
            'success'      => true,
            'unread_count' => CustomerNotification::unreadCount($customer->id),
            'data'         => $notifs->map(fn($n) => [
                'id'       => $n->id,
                'type'     => $n->type,
                'title'    => $n->title,
                'body'     => $n->body,
                'url'      => $n->url,
                'read_at'  => $n->read_at?->toIso8601String(),
                'created_at'=> $n->created_at->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $notifs->currentPage(),
                'last_page'    => $notifs->lastPage(),
            ],
        ]);
    }

    public function markNotificationRead(Request $request, int $id)
    {
        $customer = $request->user('customer');
        CustomerNotification::where('customer_id', $customer->id)
            ->where('id', $id)->whereNull('read_at')
            ->update(['read_at' => now()]);
        return response()->json(['success' => true]);
    }

    public function markAllNotificationsRead(Request $request)
    {
        $customer = $request->user('customer');
        CustomerNotification::where('customer_id', $customer->id)
            ->whereNull('read_at')->update(['read_at' => now()]);
        return response()->json(['success' => true]);
    }

    // ── Slides / Banner ───────────────────────────────────────────────────────
    public function slides()
    {
        $slides = LandingSlide::active()->where('show_in_app', true)->get()->map(fn($s) => [
            'id'          => $s->id,
            'title'       => $s->title,
            'subtitle'    => $s->subtitle,
            'button_text' => $s->button_text,
            'button_url'  => $s->button_url,
            'image_url'   => $s->image ? storage_url($s->image) : null,
            'bg_color'    => $s->bg_color,
        ]);
        return response()->json(['success' => true, 'data' => $slides]);
    }

    // ── Announcements ─────────────────────────────────────────────────────────
    public function announcements()
    {
        $items = Announcement::active()->latest()->take(20)->get()->map(fn($a) => [
            'id'           => $a->id,
            'title'        => $a->title,
            'body'         => $a->body,
            'type'         => $a->type,
            'image_url'    => $a->image ? storage_url($a->image) : null,
            'published_at' => $a->published_at?->toIso8601String() ?? $a->created_at->toIso8601String(),
        ]);
        return response()->json(['success' => true, 'data' => $items]);
    }

    // ── Device (GenieACS) ─────────────────────────────────────────────────────
    public function device(Request $request)
    {
        $customer = $request->user('customer');

        // Kontrak C2: hosts ([] bila tak ada) & optical (null bila tak ada) di level atas DAN di dalam "device".
        $none = ['hosts' => [], 'optical' => null];
        if (!$customer->genieacs_device_id) {
            return response()->json(['success' => true, 'device' => null, 'reason' => 'no_device'] + $none);
        }

        try {
            $svc = app(GenieacsService::class);
            $raw = $svc->getDevice($customer->genieacs_device_id);
            if (!$raw) {
                return response()->json(['success' => true, 'device' => null, 'reason' => 'not_found'] + $none);
            }

            $device = $this->mapDeviceForApi($raw);
            $extra = $none;
            try {
                $extra = [
                    'hosts'   => \App\Support\Features\Device\DeviceInsights::hosts($raw),
                    'optical' => \App\Support\Features\Device\DeviceInsights::optical($raw),
                ];
            } catch (\Throwable) {}
            return response()->json(['success' => true, 'device' => $device + $extra] + $extra);
        } catch (\Throwable $e) {
            return response()->json(['success' => true, 'device' => null, 'reason' => 'error', 'message' => 'Tidak dapat terhubung ke server perangkat.'] + $none);
        }
    }

    private function mapDeviceForApi(array $d): array
    {
        $p = fn(...$paths) => collect($paths)
            ->map(fn($path) => GenieacsService::param($d, $path))
            ->first(fn($v) => $v !== null && $v !== '');

        $rxRaw   = $p('VirtualParameters.RXPower',
            'InternetGatewayDevice.WANDevice.1.X_CT-COM_GponInterfaceConfig.RXPower',
            'InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPONLinkConfig.RXPower');
        $rxPower = '-';
        if ($rxRaw !== null) {
            $val     = (float) $rxRaw;
            $rxPower = ($val > -100 && $val < 100) ? round($val, 2) . ' dBm' : round($val * 0.1 - 30, 2) . ' dBm';
        }

        return [
            'manufacturer' => $p('InternetGatewayDevice.DeviceInfo.Manufacturer', 'Device.DeviceInfo.Manufacturer') ?? '-',
            'model'        => $p('InternetGatewayDevice.DeviceInfo.ModelName', 'Device.DeviceInfo.ModelName') ?? '-',
            'serial'       => $p('VirtualParameters.getSerialNumber', 'InternetGatewayDevice.DeviceInfo.SerialNumber') ?? '-',
            'firmware'     => $p('InternetGatewayDevice.DeviceInfo.SoftwareVersion', 'Device.DeviceInfo.SoftwareVersion') ?? '-',
            'ip_wan'       => $p('InternetGatewayDevice.WANDevice.1.WANConnectionDevice.1.WANPPPConnection.1.ExternalIPAddress') ?? '-',
            'rx_power'     => $rxPower,
            'ssid'         => $p('InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID', 'Device.WiFi.SSID.1.SSID') ?? '-',
            'last_inform'  => isset($d['_lastInform']) ? date('d M Y H:i', strtotime($d['_lastInform'])) : '-',
            'temperature'  => (($t = $p('VirtualParameters.gettemp')) !== null) ? $t . ' °C' : '-',
            'uptime'       => $p('InternetGatewayDevice.DeviceInfo.UpTime', 'Device.DeviceInfo.UpTime') ?? '-',
        ];
    }

    // ── Device: Update WiFi ───────────────────────────────────────────────────
    public function updateWifi(Request $request)
    {
        $customer = $request->user('customer');

        $request->validate([
            'ssid'     => 'nullable|string|max:32',
            'password' => 'nullable|string|min:8|max:64',
        ]);

        if (!$customer->genieacs_device_id) {
            return response()->json(['success' => false, 'message' => 'Perangkat tidak terdaftar.'], 422);
        }

        $ssid     = $request->input('ssid');
        $password = $request->input('password');

        if (empty($ssid) && empty($password)) {
            return response()->json(['success' => false, 'message' => 'Isi SSID atau password.'], 422);
        }

        try {
            $svc    = new GenieacsService();
            $device = $svc->getDevice($customer->genieacs_device_id);

            if (!$device) {
                return response()->json(['success' => false, 'message' => 'Perangkat tidak ditemukan di sistem manajemen (GenieACS). Pastikan perangkat sudah terdaftar.'], 422);
            }

            // Deteksi data model (IGD = TR-098, Device = TR-181)
            $isIgd    = isset($device['InternetGatewayDevice']);
            $isTr181  = isset($device['Device']);

            $params = [];

            if (!empty($ssid)) {
                if ($isIgd) {
                    $params[] = ['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID', $ssid, 'xsd:string'];
                }
                if ($isTr181) {
                    $params[] = ['Device.WiFi.SSID.1.SSID', $ssid, 'xsd:string'];
                }
                // Fallback jika tidak terdeteksi
                if (!$isIgd && !$isTr181) {
                    $params[] = ['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.SSID', $ssid, 'xsd:string'];
                }
            }

            if (!empty($password)) {
                if ($isIgd) {
                    $params[] = ['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.KeyPassphrase', $password, 'xsd:string'];
                    $params[] = ['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.PreSharedKey', $password, 'xsd:string'];
                }
                if ($isTr181) {
                    $params[] = ['Device.WiFi.AccessPoint.1.Security.KeyPassphrase', $password, 'xsd:string'];
                }
                if (!$isIgd && !$isTr181) {
                    $params[] = ['InternetGatewayDevice.LANDevice.1.WLANConfiguration.1.KeyPassphrase', $password, 'xsd:string'];
                }
            }

            if (empty($params)) {
                return response()->json(['success' => false, 'message' => 'Tidak ada parameter yang dapat diatur.'], 422);
            }

            // Buat task di GenieACS (tanpa connection_request — task akan dieksekusi saat perangkat check-in berikutnya)
            $result = $svc->setParameter($customer->genieacs_device_id, $params);

            if (!$result['ok']) {
                $errMsg = $result['error'] ?? "HTTP {$result['code']}";
                return response()->json(['success' => false, 'message' => "Gagal membuat task di GenieACS: $errMsg"], 422);
            }

            // Coba wakeup perangkat (best-effort — tidak gagal jika perangkat di balik NAT)
            try {
                $svc->sendConnectionRequest($customer->genieacs_device_id);
            } catch (\Throwable) {
                // Abaikan error wakeup
            }

            return response()->json([
                'success' => true,
                'message' => 'Perubahan WiFi berhasil diantrekan. Perangkat akan menerapkan perubahan saat terhubung ke server (biasanya dalam 1–5 menit).',
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        }
    }

    // ── Device: Reboot ───────────────────────────────────────────────────────
    public function rebootDevice(Request $request)
    {
        $customer = $request->user('customer');

        if (!$customer->genieacs_device_id) {
            return response()->json(['success' => false, 'message' => 'Perangkat tidak terdaftar.'], 422);
        }

        try {
            $svc = new GenieacsService();
            $ok  = $svc->reboot($customer->genieacs_device_id);

            if (!$ok) {
                return response()->json(['success' => false, 'message' => 'Gagal mengirim perintah restart ke perangkat.'], 422);
            }

            return response()->json([
                'success' => true,
                'message' => 'Perintah restart berhasil dikirim. Perangkat akan restart dalam beberapa detik.',
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        }
    }

    // ── DOKU Payment ──────────────────────────────────────────────────────────
    public function initiatePayment(Request $request, int $invoiceId)
    {
        $customer = $request->user('customer');

        $request->validate([
            'method'    => 'required|in:checkout,va,qris',
            'bank_code' => 'required_if:method,va|nullable|in:BCA,BNI,BRI,MANDIRI,CIMB,PERMATA,BSI',
        ]);

        $doku = app(DokuService::class);
        if (!$doku->isEnabled()) {
            return response()->json(['success' => false, 'message' => 'Payment gateway belum dikonfigurasi.'], 422);
        }

        // ── Cek cepat tanpa lock: jika URL masih aktif, kembalikan langsung ──
        $invoice = Invoice::where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->findOrFail($invoiceId);

        $bankCode = $request->method === 'va' ? strtoupper($request->bank_code) : null;
        $existing = $doku->getActivePaymentUrl($invoice, $request->method, $bankCode);
        if ($existing) {
            return $this->buildPaymentResponse($request->method, $existing, $bankCode, (int) $invoice->total_amount);
        }

        // ── Perlu membuat order baru — gunakan lock untuk cegah double create ──
        // Lock per invoice selama 60 detik. Jika request lain sedang proses, tolak.
        $lockKey = 'payment_init_' . $invoiceId;
        $lock    = Cache::lock($lockKey, 60);

        if (!$lock->get()) {
            return response()->json(['success' => false, 'message' => 'Sedang memproses pembayaran, coba lagi sebentar.'], 429);
        }

        try {
            // Re-fetch terbaru setelah mendapat lock
            $invoice = Invoice::where('customer_id', $customer->id)
                ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                ->findOrFail($invoiceId);

            // Re-cek URL setelah lock (mungkin request lain sudah buat lebih dulu)
            $existing = $doku->getActivePaymentUrl($invoice, $request->method, $bankCode);
            if ($existing) {
                return $this->buildPaymentResponse($request->method, $existing, $bankCode, (int) $invoice->total_amount);
            }

            switch ($request->method) {
                case 'checkout':
                    $result = $doku->createPayment($invoice);
                    $url    = $result['response']['payment']['url'] ?? $result['payment']['url'] ?? null;
                    if (!$url) throw new \RuntimeException('URL pembayaran tidak ditemukan.');
                    $updates = [
                        'payment_method'      => 'checkout',
                        'payment_gateway'     => 'doku',
                        'gateway_payment_url' => $url,
                    ];
                    if (empty($result['_reused'])) {
                        $updates['gateway_expires_at'] = now()->addMinutes($doku->expiryMinutes());
                    }
                    $invoice->update($updates);
                    return response()->json(['success' => true, 'method' => 'checkout', 'payment_url' => $url]);

                case 'va':
                    $result = $doku->createVirtualAccount($invoice, $bankCode);
                    return response()->json(['success' => true, 'method' => 'va', 'bank_code' => $bankCode, 'payment_url' => $result['payment_url'], 'amount' => (int) $invoice->total_amount]);

                case 'qris':
                    try {
                        $result = $doku->generateSnapQris($invoice);
                        return response()->json([
                            'success'              => true,
                            'method'               => 'qris_snap',
                            'qr_content'           => $result['qr_content'],
                            'reference_no'         => $result['reference_no'],
                            'partner_reference_no' => $result['partner_reference_no'],
                            'validity_period'      => $result['validity_period'],
                            'amount'               => $result['amount'],
                        ]);
                    } catch (\Throwable $snapErr) {
                        \Illuminate\Support\Facades\Log::warning('[QRIS] SNAP fallback: ' . $snapErr->getMessage());
                        $result = $doku->createQris($invoice);
                        return response()->json(['success' => true, 'method' => 'qris_checkout', 'payment_url' => $result['payment_url'], 'amount' => (int) $invoice->total_amount]);
                    }
            }
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } finally {
            $lock->release();
        }

        return response()->json(['success' => false, 'message' => 'Metode tidak valid.'], 422);
    }

    /** Helper: bangun response JSON untuk URL pembayaran yang sudah ada. */
    private function buildPaymentResponse(string $method, string $url, ?string $bankCode, int $amount): \Illuminate\Http\JsonResponse
    {
        return match ($method) {
            'va'   => response()->json(['success' => true, 'method' => 'va',       'bank_code' => $bankCode, 'payment_url' => $url, 'amount' => $amount]),
            'qris' => response()->json(['success' => true, 'method' => 'qris_checkout', 'payment_url' => $url, 'amount' => $amount]),
            default => response()->json(['success' => true, 'method' => 'checkout', 'payment_url' => $url]),
        };
    }

    // ── Cek status pembayaran (polling dari app setelah bayar via browser) ────
    public function checkPaymentStatus(Request $request, int $invoiceId)
    {
        $customer = $request->user('customer');
        $invoice  = Invoice::where('customer_id', $customer->id)->findOrFail($invoiceId);

        return response()->json([
            'success' => true,
            'status'  => $invoice->status,
            'paid'    => $invoice->status === 'paid',
        ]);
    }

    // ── Sync status pembayaran langsung dari DOKU ─────────────────────────────
    public function syncDokuStatus(Request $request, int $invoiceId)
    {
        $customer = $request->user('customer');
        $invoice  = Invoice::where('customer_id', $customer->id)->findOrFail($invoiceId);

        // Sudah lunas di DB — tidak perlu tanya DOKU
        if ($invoice->status === 'paid') {
            return response()->json(['success' => true, 'paid' => true]);
        }

        $doku = app(DokuService::class);
        if (!$doku->isEnabled()) {
            return response()->json(['success' => true, 'paid' => false]);
        }

        // Belum pernah buat order ke DOKU dan tidak punya invoice_number — skip
        if (empty($invoice->gateway_order_id) && empty($invoice->invoice_number)) {
            return response()->json(['success' => true, 'paid' => false]);
        }

        // Jika belum pernah buat URL pembayaran DOKU sama sekali, skip
        if (empty($invoice->gateway_payment_url) && empty($invoice->gateway_order_id)) {
            return response()->json(['success' => true, 'paid' => false]);
        }

        try {
            $status = $doku->checkStatus($invoice);

            if (!$status) {
                return response()->json([
                    'success' => true,
                    'paid'    => false,
                    'message' => 'Status belum dapat dikonfirmasi dari DOKU.',
                ]);
            }

            if (!$doku->isPaidStatus($status)) {
                $txnStatus   = $status['transaction']['status'] ?? '-';
                $orderStatus = $status['order']['status'] ?? '-';
                return response()->json([
                    'success'      => true,
                    'paid'         => false,
                    'doku_status'  => $txnStatus,
                    'order_status' => $orderStatus,
                ]);
            }

            $extracted = $doku->extractTransactionData($status);
            $txnId     = $extracted['txn_id'];
            $amount    = $extracted['amount'];
            $acquirer  = $extracted['acquirer'];

            // Cegah duplikat: cek apakah transaksi sudah diproses di KEDUA DB
            if ($txnId) {
                foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $c) {
                    try {
                        if (\App\Models\Payment::on($c)->where('gateway_transaction_id', $txnId)->exists()) {
                            // Transaksi sudah ada — perbaiki status invoice kalau belum
                            if ($invoice->status !== 'paid') {
                                $invoice->update(['status' => 'paid', 'paid_at' => now()]);
                            }
                            return response()->json(['success' => true, 'paid' => true]);
                        }
                    } catch (\Throwable) {}
                }
            }

            $payAmount = $amount > 0 ? $amount : (float) $invoice->total_amount;
            $notes     = $doku->formatPaymentNotes($extracted, '(manual sync)');
            $payerRef  = trim(trim(($extracted['payer_name'] ?? '') . ' / ' . ($extracted['payer_account'] ?? ''), ' /'));

            DB::transaction(function () use ($invoice, $payAmount, $acquirer, $txnId, $notes, $payerRef, $status) {
                app(\App\Services\InvoiceService::class)->pay(
                    $invoice,
                    $payAmount,
                    'doku',
                    $notes,
                    $acquirer,
                    $txnId,
                    $payerRef,
                    $status
                );
            });

            \Illuminate\Support\Facades\Log::info('[DokuSync] Paid via manual sync', [
                'invoice' => $invoice->invoice_number,
                'txn'     => $txnId,
                'amount'  => $payAmount,
            ]);

            return response()->json(['success' => true, 'paid' => true]);

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[DokuSync] checkStatus failed', [
                'invoice' => $invoice->invoice_number,
                'error'   => $e->getMessage(),
            ]);
            // Jangan error ke client — fallback ke cek lokal
            return response()->json([
                'success' => true,
                'paid'    => $invoice->fresh()->status === 'paid',
            ]);
        }
    }

    // ── QRIS Status Poll ──────────────────────────────────────────────────────
    public function queryQris(Request $request, int $invoiceId)
    {
        $customer = $request->user('customer');
        $invoice  = Invoice::where('customer_id', $customer->id)->findOrFail($invoiceId);

        $request->validate([
            'partner_reference_no' => 'required|string',
            'reference_no'         => 'required|string',
        ]);

        $doku = app(DokuService::class);

        try {
            $status = $doku->querySnapQris(
                $request->input('partner_reference_no'),
                $request->input('reference_no')
            );

            // Jika sudah dibayar, tandai invoice
            if ($status['paid']) {
                $invoice->markAsPaid('qris', 'doku');
            }

            return response()->json([
                'success'    => true,
                'paid'       => $status['paid'],
                'status_code'=> $status['status_code'],
                'paid_time'  => $status['paid_time'],
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    // ── Hubungi Kami ──────────────────────────────────────────────────────────
    public function contact()
    {
        return response()->json([
            'success' => true,
            'data'    => [
                'company_name'     => setting('company_name', config('app.name')),
                'cs_name'          => setting('contact_cs_name', 'Customer Service'),
                'cs_whatsapp'      => setting('contact_cs_whatsapp', ''),
                'cs_phone'         => setting('contact_cs_phone', ''),
                'payment_name'     => setting('contact_payment_name', 'Admin Pembayaran'),
                'payment_whatsapp' => setting('contact_payment_whatsapp', ''),
                'payment_phone'    => setting('contact_payment_phone', ''),
                'email'            => setting('contact_email', setting('company_email', '')),
                'address'          => setting('contact_address', setting('company_address', '')),
                'hours'            => setting('contact_hours', 'Senin – Sabtu, 08.00 – 17.00'),
            ],
        ]);
    }

    // ── App Version (public) ──────────────────────────────────────────────────
    /**
     * Info versi APK. Default (tanpa `app`) = aplikasi pelanggan LAMA (MyPandawa,
     * setting `app_*`) — tetap seperti dulu demi kompatibilitas.
     * `?app=pelanggan` = aplikasi pelanggan BARU (native), setting `customer_app_*`;
     * belum diatur → version_code 0 = tidak ada pembaruan (APK lama tidak pernah ditawarkan).
     */
    public function appVersion(Request $request)
    {
        if (strtolower((string) $request->query('app', '')) === 'pelanggan') {
            $latestCode = (int) setting('customer_app_version_code', 0);
            $minCode    = (int) setting('customer_app_min_version_code', 0);
            $apkUrl     = \App\Http\Controllers\CustomerAppController::absoluteApkUrl(setting('customer_app_apk_url', ''));

            return response()->json([
                'success'              => true,
                'app'                  => 'pelanggan',
                'latest_version'       => (string) setting('customer_app_version', ''),
                'latest_version_code'  => $latestCode,
                'min_version_code'     => $minCode,
                'apk_url'              => $latestCode > 0 ? (string) $apkUrl : '',
                'release_notes'        => (string) setting('customer_app_notes', ''),
                'force_update'         => $latestCode > 0 && $minCode > 0,
            ]);
        }

        $latestCode = (int) setting('app_latest_version_code', 0);
        $minCode    = (int) setting('app_min_version_code', 0);
        $apkUrl     = setting('app_apk_url', '');

        // Build absolute URL if it's a storage path
        if ($apkUrl && !str_starts_with($apkUrl, 'http')) {
            $apkUrl = url('storage/' . $apkUrl);
        }

        return response()->json([
            'success'              => true,
            'latest_version'       => setting('app_latest_version', '1.0.0'),
            'latest_version_code'  => $latestCode,
            'min_version_code'     => $minCode,
            'apk_url'              => $apkUrl,
            'release_notes'        => setting('app_release_notes', ''),
            'force_update'         => $latestCode > 0 && $minCode > 0,
        ]);
    }

    /**
     * Hapus token mobile lama untuk customer ini di KEDUA DB.
     * Penting saat customer login ulang — token stale pre-fix yang tersimpan
     * di DB yang salah harus dihapus agar tidak collision.
     */
    private function purgeOldMobileTokens(int $customerId): void
    {
        $morphType = Customer::class;
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                \DB::connection($conn)->table('personal_access_tokens')
                    ->where('tokenable_type', $morphType)
                    ->where('tokenable_id', $customerId)
                    ->where('name', 'like', 'mobile%')
                    ->delete();
            } catch (\Throwable) {
                // skip kalau koneksi tidak tersedia
            }
        }
    }
}
