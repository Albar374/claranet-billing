<?php
namespace App\Http\Controllers;

use App\Models\ComplaintType;
use App\Models\CustomerPointLog;
use App\Models\LandingSlide;
use App\Models\LpBlog;
use App\Models\LpClient;
use App\Models\LpTestimonial;
use App\Models\Package;
use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\CustomerOtp;
use App\Models\CustomerUsage;
use App\Models\Invoice;
use App\Models\Ticket;
use App\Models\TicketProgress;
use App\Services\AppNotificationService;
use App\Services\MikrotikService;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class CustomerPortalController extends Controller
{
    use \App\Http\Controllers\Concerns\VerifiesTurnstile;

    // ── Landing Page ──────────────────────────────────────────────────────
    public function landing()
    {
        $slides       = LandingSlide::active()->get();
        $packages     = Package::where('is_active', true)->where('show_on_landing', true)->orderBy('price')->get();
        $clients      = LpClient::active()->get();
        $testimonials = LpTestimonial::active()->get();
        $blogs        = LpBlog::published()->take(3)->get();
        return view('portal.landing', compact('slides', 'packages', 'clients', 'testimonials', 'blogs'));
    }

    // ── Customer Login Page ───────────────────────────────────────────────
    public function loginForm()
    {
        if (session()->has('customer_portal_id')) {
            return redirect()->route('pelanggan.dashboard');
        }
        $turnstileEnabled = $this->isTurnstileEnabled();
        $turnstileSiteKey = $turnstileEnabled ? $this->turnstileSiteKey() : '';
        return view('portal.login', compact('turnstileEnabled', 'turnstileSiteKey'));
    }

    // ── Request OTP ──────────────────────────────────────────────────────
    public function requestOtp(Request $request)
    {
        $turnstileEnabled = $this->isTurnstileEnabled();

        if ($turnstileEnabled) {
            $request->validate([
                'whatsapp'              => 'required|string|min:9|max:20',
                'cf-turnstile-response' => 'required|string',
            ], [
                'cf-turnstile-response.required' => 'Verifikasi Turnstile wajib diselesaikan.',
            ]);
            if (!$this->verifyTurnstile($request->input('cf-turnstile-response'), $request->ip())) {
                return back()->withInput()->with('error', 'Verifikasi Turnstile gagal. Silakan coba lagi.');
            }
        } else {
            $request->validate([
                'whatsapp'       => 'required|string|min:9|max:20',
                'captcha_answer' => 'required|integer',
            ], [
                'captcha_answer.required' => 'Jawaban verifikasi wajib diisi.',
                'captcha_answer.integer'  => 'Jawaban harus berupa angka.',
            ]);
            // Verifikasi captcha math
            $capA = session('captcha_a', 0);
            $capB = session('captcha_b', 0);
            if ((int) $request->captcha_answer !== ($capA + $capB)) {
                session(['captcha_a' => rand(1, 20), 'captcha_b' => rand(1, 20)]);
                return back()->withInput()->with('error', 'Jawaban verifikasi salah. Coba lagi.');
            }
            session(['captcha_a' => rand(1, 20), 'captcha_b' => rand(1, 20)]);
        }

        $phone = preg_replace('/\D/', '', $request->whatsapp);
        if (str_starts_with($phone, '0')) {
            $phone = '62' . substr($phone, 1);
        }

        // Rate limit: max 3 permintaan per 10 menit per IP
        $key = 'otp_request_' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $seconds = RateLimiter::availableIn($key);
            return back()->with('error', "Terlalu banyak permintaan. Coba lagi dalam {$seconds} detik.");
        }
        RateLimiter::hit($key, 600);

        // Cari di DB A dulu, lalu DB B jika tidak ditemukan
        $customer = $this->findOneByPhone($phone, 'mysql');
        $otpCompany = 1;
        if (!$customer) {
            $customer   = $this->findOneByPhone($phone, 'mysql_b');
            $otpCompany = 2;
        }

        if (!$customer) {
            return back()->with('error', 'Nomor WhatsApp tidak terdaftar sebagai pelanggan.');
        }

        // Generate OTP
        $otp = CustomerOtp::generate($phone);

        // Kirim via WhatsApp menggunakan template & gateway dari channel otp_login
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
            // Log tapi jangan gagalkan proses — OTP tetap disimpan
        }

        session(['otp_phone' => $phone, 'otp_name' => $customer->name, 'otp_company' => $otpCompany]);

        return redirect()->route('pelanggan.verify')
            ->with('success', 'Kode OTP telah dikirim ke WhatsApp Anda.');
    }

    // ── Login Langsung (Nomor HP + Password) ─────────────────────────────
    public function loginDirect(Request $request)
    {
        $turnstileEnabled = $this->isTurnstileEnabled();

        if ($turnstileEnabled) {
            $request->validate([
                'phone'                 => 'required|string|min:9|max:20',
                'password'              => 'required|string',
                'cf-turnstile-response' => 'required|string',
            ], [
                'phone.required'                 => 'Nomor HP wajib diisi.',
                'password.required'              => 'Password wajib diisi.',
                'cf-turnstile-response.required' => 'Verifikasi Turnstile wajib diselesaikan.',
            ]);
            if (!$this->verifyTurnstile($request->input('cf-turnstile-response'), $request->ip())) {
                return back()->withInput()->with('error', 'Verifikasi Turnstile gagal. Silakan coba lagi.');
            }
        } else {
            $request->validate([
                'phone'    => 'required|string|min:9|max:20',
                'password' => 'required|string',
            ], [
                'phone.required'    => 'Nomor HP wajib diisi.',
                'password.required' => 'Password wajib diisi.',
            ]);
        }

        // Rate limit: max 5 percobaan per 10 menit per IP
        $key = 'direct_login_' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            return back()->withInput()->with('error', "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik.");
        }
        RateLimiter::hit($key, 600);

        // Cari di DB A dulu, lalu DB B jika tidak ada yang cocok
        $customers = Customer::findByPhone($request->phone);
        $company   = 1;
        if ($customers->isEmpty()) {
            $customers = $this->findManyByPhone($request->phone, 'mysql_b');
            $company   = 2;
        }

        $matched = $customers->first(fn($c) => $c->checkPortalPassword($request->password));

        if (!$matched) {
            return back()->withInput()->with('error', 'Nomor HP atau password tidak sesuai.');
        }

        RateLimiter::clear($key);

        // Jika ada lebih dari 1 customer dengan nomor HP yang sama → simpan daftar untuk switch
        $linkedIds = $customers->filter(fn($c) => $c->checkPortalPassword($request->password))->pluck('id')->all();

        session([
            'customer_portal_id'       => $matched->id,
            'customer_portal_name'     => $matched->name,
            'customer_portal_company'  => $company,
            'customer_portal_login_at' => time(),
            'customer_linked_ids'      => $linkedIds,
        ]);

        // Log Tracking: catat login pelanggan + lokasi (via ActivityLogger).
        \App\Services\ActivityLogger::logLogin($matched, 'Login portal pelanggan', ['user_role' => 'Pelanggan']);

        return redirect()->route('pelanggan.dashboard')
            ->with('success', 'Login berhasil. Selamat datang, ' . $matched->name . '!');
    }

    // ── Switch Akun (untuk nomor WA yang dipakai beberapa pelanggan) ──────
    public function switchAccount(Request $request)
    {
        $linkedIds = session('customer_linked_ids', []);
        $targetId  = (int) $request->input('customer_id');

        if (!in_array($targetId, $linkedIds)) {
            return back()->with('error', 'Akun tidak ditemukan atau tidak diizinkan.');
        }

        $customer = Customer::findOrFail($targetId);
        session([
            'customer_portal_id'   => $customer->id,
            'customer_portal_name' => $customer->name,
        ]);

        return redirect()->route('pelanggan.dashboard')
            ->with('success', 'Beralih ke akun ' . $customer->name . '.');
    }

    // ── Ubah Password (dari Portal) ───────────────────────────────────────
    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|string',
            'new_password'     => 'required|string|min:6|confirmed',
        ], [
            'new_password.min'       => 'Password baru minimal 6 karakter.',
            'new_password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        $customer = $this->getCustomer();

        if (!$customer->checkPortalPassword($request->current_password)) {
            return back()->with('error', 'Password saat ini tidak sesuai.');
        }

        $customer->update(['portal_password' => $request->new_password]);

        // Revoke semua Sanctum token milik customer (mobile app dll) — paksa login ulang
        if (method_exists($customer, 'tokens')) {
            $customer->tokens()->delete();
        }
        $request->session()->regenerate();

        return back()->with('success', 'Password berhasil diubah. Anda perlu login ulang di perangkat lain.');
    }

    // ── OTP Verification Page ─────────────────────────────────────────────
    public function verifyForm()
    {
        if (!session()->has('otp_phone')) {
            return redirect()->route('pelanggan.login');
        }
        return view('portal.verify');
    }

    // ── Verify OTP ────────────────────────────────────────────────────────
    public function verifyOtp(Request $request)
    {
        $request->validate(['otp' => 'required|string|size:6']);

        $phone = session('otp_phone');
        if (!$phone) {
            return redirect()->route('pelanggan.login');
        }

        // Rate limit: max 5 percobaan per 10 menit per IP
        $key = 'otp_verify_' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->with('error', 'Terlalu banyak percobaan. Coba lagi nanti.');
        }
        RateLimiter::hit($key, 600);

        $otpRecord = CustomerOtp::where('phone', $phone)
            ->where('otp', $request->otp)
            ->where('used', false)
            ->first();

        if (!$otpRecord || !$otpRecord->isValid()) {
            return back()->with('error', 'Kode OTP tidak valid atau sudah kedaluwarsa.');
        }

        // Tandai OTP sebagai sudah digunakan
        $otpRecord->update(['used' => true]);
        RateLimiter::clear($key);

        // Ambil company dari session OTP, lalu cari customer di DB yang sesuai
        $company   = (int) session('otp_company', 1);
        $customers = $company === 2
            ? $this->findManyByPhone($phone, 'mysql_b')
            : Customer::findByPhone($phone);
        $customer  = $customers->first();

        if (!$customer) {
            return back()->with('error', 'Pelanggan tidak ditemukan.');
        }

        session()->forget(['otp_phone', 'otp_name', 'otp_company']);
        session([
            'customer_portal_id'       => $customer->id,
            'customer_portal_name'     => $customer->name,
            'customer_portal_company'  => $company,
            'customer_portal_login_at' => time(),
            'customer_linked_ids'      => $customers->pluck('id')->all(),
        ]);

        return redirect()->route('pelanggan.dashboard')
            ->with('success', 'Login berhasil. Selamat datang, ' . $customer->name . '!');
    }

    // ── Dashboard ─────────────────────────────────────────────────────────
    public function dashboard()
    {
        $customer = $this->getCustomer();

        $stats = [
            'unpaid'  => Invoice::where('customer_id', $customer->id)
                ->whereIn('status', ['unpaid', 'overdue'])->count(),
            'paid'    => Invoice::where('customer_id', $customer->id)
                ->where('status', 'paid')->count(),
            'tickets' => Ticket::where('customer_id', $customer->id)
                ->whereNull('closed_at')->count(),
        ];

        $latestInvoice = Invoice::where('customer_id', $customer->id)
            ->latest()->first();

        $activeTickets = Ticket::where('customer_id', $customer->id)
            ->whereNull('closed_at')
            ->latest()->take(2)->get();

        $recentInvoices = Invoice::where('customer_id', $customer->id)
            ->latest()->take(2)->get();

        $totalPoints  = CustomerPointLog::totalForCustomer($customer->id);
        $recentPoints = CustomerPointLog::where('customer_id', $customer->id)
            ->latest()->take(3)->get();

        return view('portal.dashboard', compact(
            'customer', 'stats', 'latestInvoice', 'activeTickets', 'recentInvoices',
            'totalPoints', 'recentPoints'
        ));
    }

    // ── Riwayat Poin ──────────────────────────────────────────────────────
    public function points()
    {
        $customer    = $this->getCustomer();
        $totalPoints = CustomerPointLog::totalForCustomer($customer->id);
        $history     = CustomerPointLog::where('customer_id', $customer->id)
            ->latest()->paginate(20)->withQueryString();

        return view('portal.points', compact('customer', 'totalPoints', 'history'));
    }

    // ── Tagihan ───────────────────────────────────────────────────────────
    public function invoices(Request $request)
    {
        $customer = $this->getCustomer();

        $q = Invoice::where('customer_id', $customer->id)->latest();

        if ($status = $request->input('status')) {
            // 'belum_lunas' = unpaid + overdue (sama dengan kartu "Belum Lunas" di dashboard)
            if ($status === 'belum_lunas') {
                $q->whereIn('status', ['unpaid', 'overdue']);
            } else {
                $q->where('status', $status);
            }
        }

        $invoices = $q->paginate(10)->withQueryString();

        return view('portal.invoices', compact('customer', 'invoices'));
    }

    // ── Tiket ─────────────────────────────────────────────────────────────
    public function tickets(Request $request)
    {
        $customer = $this->getCustomer();

        $q = Ticket::where('customer_id', $customer->id)->latest();

        if ($status = $request->input('status')) {
            if ($status === 'open') $q->whereNull('closed_at');
            if ($status === 'closed') $q->whereNotNull('closed_at');
        }

        $tickets = $q->paginate(10)->withQueryString();

        return view('portal.tickets', compact('customer', 'tickets'));
    }

    // ── Buat Tiket ────────────────────────────────────────────────────────
    public function createTicket()
    {
        $customer      = $this->getCustomer();
        $complaintTypes = ComplaintType::where('is_active', true)->where('show_in_app', true)->orderBy('name')->get();
        return view('portal.tickets-create', compact('customer', 'complaintTypes'));
    }

    public function storeTicket(Request $request)
    {
        $customer = $this->getCustomer();

        $data = $request->validate([
            'complaint_type_id' => 'nullable|exists:complaint_types,id',
            'title'             => 'required|string|max:200',
            'description'       => 'nullable|string|max:2000',
            'priority'          => 'required|in:low,medium,high,critical',
        ], [
            'title.required'  => 'Judul tiket wajib diisi.',
            'title.max'       => 'Judul maksimal 200 karakter.',
            'priority.required' => 'Prioritas wajib dipilih.',
        ]);

        $ticket = Ticket::create([
            'ticket_number'     => Ticket::generateNumber(),
            'type'              => 'gangguan',
            'customer_id'       => $customer->id,
            'complaint_type_id' => $data['complaint_type_id'] ?? null,
            'title'             => $data['title'],
            'description'       => $data['description'] ?? null,
            'priority'          => $data['priority'],
            'status'            => 'open',
        ]);
        \App\Support\Features\Dispatch\SmartDispatch::autoAssign($ticket); // SMART DISPATCH (dispatch_auto_assign, aman bila gagal)

        try {
            $url = route('tickets.index');
            app(AppNotificationService::class)->notifyStaffNewTicket($ticket, $url);

            // Jika pelanggan milik reseller, notify reseller juga
            if ($customer->reseller_id) {
                app(AppNotificationService::class)->notifyResellerCustomerTicket(
                    $customer->reseller_id,
                    $ticket->ticket_number,
                    $customer->name,
                    $url
                );
            }
        } catch (\Throwable) {}

        return redirect()->route('pelanggan.tickets.show', $ticket->id)
            ->with('success', 'Tiket berhasil dibuat. Tim kami akan segera menindaklanjuti.');
    }

    // ── Detail Tiket ──────────────────────────────────────────────────────
    public function showTicket(Ticket $ticket)
    {
        $customer = $this->getCustomer();
        abort_if($ticket->customer_id !== $customer->id, 403);

        $ticket->load(['complaintType', 'technicians', 'progresses']);
        return view('portal.tickets-show', compact('customer', 'ticket'));
    }

    // ── Tambah Progress Tiket (Pelanggan) ─────────────────────────────────
    public function addProgress(Request $request, Ticket $ticket)
    {
        $customer = $this->getCustomer();
        abort_if($ticket->customer_id !== $customer->id, 403);

        $request->validate([
            'message' => 'required|string|max:1000',
        ], ['message.required' => 'Isi progress wajib diisi.']);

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

        return back()->with('success', 'Progress berhasil ditambahkan.');
    }

    // ── Profil ────────────────────────────────────────────────────────────
    public function profile()
    {
        $customer = $this->getCustomer();
        return view('portal.profile', compact('customer'));
    }

    // ── Notification API ──────────────────────────────────────────────────
    public function notifApi()
    {
        $customerId = session('customer_portal_id');
        $items = CustomerNotification::where('customer_id', $customerId)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['id','type','title','body','url','read_at','created_at']);

        return response()->json([
            'unread' => $items->whereNull('read_at')->count(),
            'items'  => $items,
        ]);
    }

    public function notifRead(int $id)
    {
        $customerId = session('customer_portal_id');
        CustomerNotification::where('id', $id)->where('customer_id', $customerId)
            ->update(['read_at' => now()]);
        return response()->json(['ok' => true]);
    }

    public function notifReadAll()
    {
        $customerId = session('customer_portal_id');
        CustomerNotification::where('customer_id', $customerId)
            ->whereNull('read_at')->update(['read_at' => now()]);
        return response()->json(['ok' => true]);
    }

    // ── Usage API (AJAX) ──────────────────────────────────────────────────
    public function usageApi()
    {
        $customer = $this->getCustomer();

        // Ambil data tersimpan (fallback jika offline)
        $saved = CustomerUsage::where('customer_id', $customer->id)->first();

        if (!$customer->pppoe_username || !$customer->mikrotik_device_id) {
            return response()->json($this->offlinePayload($saved, 'no_pppoe'));
        }

        $device = $customer->mikrotikDevice;
        if (!$device || !$device->is_active) {
            return response()->json($this->offlinePayload($saved, 'no_device'));
        }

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
            'online'      => true,
            'uptime'      => $usage->uptime      ?? '-',
            'bytes_in'    => $usage->bytes_in,
            'bytes_out'   => $usage->bytes_out,
            'ip'          => $usage->ip_address  ?? '-',
            'caller_id'   => $usage->caller_id   ?? '-',
            'recorded_at' => now()->toIso8601String(),
        ]);
    }

    private function offlinePayload(?CustomerUsage $saved, string $reason): array
    {
        if ($saved) {
            return [
                'online'      => false,
                'reason'      => $reason,
                'bytes_in'    => $saved->bytes_in,
                'bytes_out'   => $saved->bytes_out,
                'uptime'      => $saved->uptime,
                'ip'          => $saved->ip_address,
                'caller_id'   => $saved->caller_id,
                'recorded_at' => $saved->recorded_at?->toIso8601String(),
                'has_saved'   => true,
            ];
        }
        return ['online' => false, 'reason' => $reason, 'has_saved' => false];
    }

    // ── Logout ────────────────────────────────────────────────────────────
    public function logout()
    {
        // Log Tracking: catat logout pelanggan sebelum sesi dihapus.
        $cid = session('customer_portal_id');
        if ($cid && ($c = Customer::find($cid))) {
            \App\Services\ActivityLogger::logLogout($c, ['user_role' => 'Pelanggan']);
        }
        session()->forget(['customer_portal_id', 'customer_portal_name', 'customer_portal_company', 'customer_portal_login_at', 'customer_linked_ids']);
        return redirect()->route('pelanggan.login')
            ->with('success', 'Anda telah keluar.');
    }

    // ── Helper ────────────────────────────────────────────────────────────
    private function getCustomer(): Customer
    {
        $id = session('customer_portal_id');
        return Customer::with(['package', 'zone'])->findOrFail($id);
    }

    /** Cari satu customer berdasarkan nomor HP di koneksi tertentu. */
    private function findOneByPhone(string $phone, string $conn): ?Customer
    {
        $variants = Customer::phoneVariants($phone);
        return Customer::on($conn)->where(function ($q) use ($variants) {
            foreach ($variants as $v) {
                $q->orWhere('whatsapp', $v)->orWhere('phone', $v);
            }
        })->first();
    }

    /** Cari semua customer berdasarkan nomor HP di koneksi tertentu. */
    private function findManyByPhone(string $phone, string $conn): \Illuminate\Database\Eloquent\Collection
    {
        $variants = Customer::phoneVariants($phone);
        return Customer::on($conn)->where(function ($q) use ($variants) {
            foreach ($variants as $v) {
                $q->orWhere('whatsapp', $v)->orWhere('phone', $v);
            }
        })->get();
    }
}
