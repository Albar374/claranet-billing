<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Http\Controllers\Concerns\DetectsCustomerDuplicates;
use App\Models\Customer;
use App\Models\InstallationRequest;
use App\Models\Package;
use App\Models\ProspectCustomer;
use App\Models\SalesLead;
use App\Services\CompanyContext;
use App\Services\CompanyMerge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class SalesPortalController extends Controller
{
    use CompressesImageUpload;
    use DetectsCustomerDuplicates;
    // ──────────────────────────────────────────
    //  Helpers
    // ──────────────────────────────────────────

    /**
     * Customer IDs yang berasal dari prospect milik sales ini.
     * Untuk shared staff, gabungkan dari kedua DB.
     */
    private function customerIds(): array
    {
        $ctx = app(CompanyContext::class);
        if ($ctx->isSharedStaff()) {
            return CompanyMerge::collect(fn($conn) =>
                ProspectCustomer::on($conn)->where('sales_id', Auth::id())
                    ->whereNotNull('suggested_customer_id')
                    ->pluck('suggested_customer_id')
            )->all();
        }
        return ProspectCustomer::where('sales_id', Auth::id())
            ->whereNotNull('suggested_customer_id')
            ->pluck('suggested_customer_id')
            ->all();
    }

    /** Pastikan user punya sales_token (untuk shareable link). */
    private function ensureSalesToken(): void
    {
        $user = Auth::user();
        if (empty($user->sales_token)) {
            $user->sales_token = \Illuminate\Support\Str::random(20);
            $user->save();
        }
    }

    // ──────────────────────────────────────────
    //  Cek Coverage
    // ──────────────────────────────────────────

    public function coverage()
    {
        return view('sales_portal.coverage', [
            'coveredMeters' => \App\Services\CoverageService::COVERED_METERS,
            'nearbyMeters'  => \App\Services\CoverageService::NEARBY_METERS,
        ]);
    }

    /** JSON: 5 ODP & 10 pelanggan terdekat (nama tersensor) dari satu titik. */
    public function coverageCheck(Request $request, \App\Services\CoverageService $coverage)
    {
        $data = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ], [
            'lat.required' => 'Koordinat belum diisi.',
            'lng.required' => 'Koordinat belum diisi.',
            'lat.between'  => 'Latitude harus antara -90 dan 90.',
            'lng.between'  => 'Longitude harus antara -180 dan 180.',
            '*.numeric'    => 'Koordinat harus berupa angka.',
        ]);

        // Shared staff (sales lintas perusahaan) → pelanggan A+B; selain itu DB aktif saja.
        $ctx   = app(CompanyContext::class);
        $conns = $ctx->isSharedStaff() ? $ctx->allConnections() : [DB::getDefaultConnection()];

        return response()->json($coverage->check((float) $data['lat'], (float) $data['lng'], $conns));
    }

    // ──────────────────────────────────────────
    //  Dashboard
    // ──────────────────────────────────────────

    public function dashboard()
    {
        $this->ensureSalesToken();

        // Dashboard sales diringkas ke 3 metrik dari Request Pemasangan (InstallationRequest)
        // milik sales ini: total pelanggan (terpasang), menunggu pemasangan, & terpasang bulan ini.
        $now = now();

        $leadQuery = fn () => SalesLead::where('created_by', Auth::id());

        $stats = [
            // Total pelanggan sales = request yang sudah terpasang (activated) — sepanjang waktu.
            'total'    => $this->installCount(fn ($q) => $q->where('status', 'activated')),
            // Menunggu pemasangan = belum terpasang & belum ditolak.
            'menunggu' => $this->installCount(fn ($q) => $q->whereIn('status', ['pending', 'processed', 'approved'])),
            // Terpasang bulan ini = activated pada bulan berjalan.
            'terpasang_bulan_ini' => $this->installCount(fn ($q) => $q
                ->where('status', 'activated')
                ->whereYear('updated_at', $now->year)
                ->whereMonth('updated_at', $now->month)),
            // Lead
            'lead_total'  => (int) $leadQuery()->count(),
            'lead_aktif'  => (int) $leadQuery()->whereIn('status', ['baru', 'dihubungi', 'tertarik'])->count(),
            'lead_konversi' => (int) $leadQuery()->where('status', 'konversi')->count(),
            // Total semua request pemasangan (semua status)
            'request_total' => $this->installCount(fn ($q) => $q),
        ];

        return view('sales_portal.dashboard', compact('stats'));
    }

    /**
     * Hitung jumlah InstallationRequest milik sales ini (created_by = user),
     * dengan constraint tambahan. InstallationRequest di-pin ke DB A (sumber
     * tunggal), jadi cukup satu query — JANGAN CompanyMerge (akan dobel).
     */
    private function installCount(callable $constraint): int
    {
        return (int) $constraint(
            InstallationRequest::where('created_by', Auth::id())
        )->count();
    }

    // ──────────────────────────────────────────
    //  Pelanggan
    // ──────────────────────────────────────────

    public function customers(Request $request)
    {
        $ctx    = app(CompanyContext::class);
        $ids    = $this->customerIds();
        $search = $request->input('q');
        $status = $request->input('status');

        // Kartu ringkasan pelanggan milik sales ini (aktif / terpasang baru bulan ini
        // / isolir / off). Hitung lintas-DB untuk shared-staff, satu query untuk single.
        $countStat = function (callable $apply) use ($ctx, $ids) {
            if (empty($ids)) return 0;
            if ($ctx->isSharedStaff()) {
                return CompanyMerge::sum(fn($conn) => $apply(Customer::on($conn)->whereIn('customer_id', $ids))->count());
            }
            return $apply(Customer::whereIn('customer_id', $ids))->count();
        };
        $stats = [
            'active'        => $countStat(fn($q) => $q->where('status', 'active')),
            'new_installed' => $countStat(fn($q) => $q->whereMonth('join_date', now()->month)->whereYear('join_date', now()->year)),
            'isolir'        => $countStat(fn($q) => $q->where('service_status', 'isolir')),
            'off'           => $countStat(fn($q) => $q->whereIn('status', ['inactive', 'off_sementara'])),
        ];

        if ($ctx->isSharedStaff()) {
            $all = CompanyMerge::collect(fn($conn) => Customer::on($conn)
                ->with(['package', 'zone'])
                ->whereIn('customer_id', $ids)
                ->when($search, fn($q) => $q->where(function ($w) use ($search) {
                    $w->where('name', 'like', "%{$search}%")
                      ->orWhere('customer_id', 'like', "%{$search}%")
                      ->orWhere('whatsapp', 'like', "%{$search}%");
                }))
                ->when($status, fn($q) => $q->where('status', $status))
                ->orderByDesc('join_date')->get()
            )->sortByDesc('join_date')->values();

            $page = (int) $request->get('page', 1);
            $customers = new \Illuminate\Pagination\LengthAwarePaginator(
                $all->forPage($page, 10)->values(), $all->count(), 10, $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
            return view('sales_portal.customers', compact('customers', 'stats'));
        }

        $q = Customer::with(['package', 'zone'])->whereIn('customer_id', $ids);
        if ($search) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_id', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }
        if ($status) $q->where('status', $status);

        $customers = $q->orderByDesc('join_date')->paginate(10)->withQueryString();
        return view('sales_portal.customers', compact('customers', 'stats'));
    }

    // ──────────────────────────────────────────
    //  Laporan Pelanggan Terpasang
    // ──────────────────────────────────────────

    public function report(Request $request)
    {
        $user   = Auth::user();
        $ctx    = app(CompanyContext::class);
        $search = $request->input('q');
        $month  = $request->input('month');

        if ($ctx->isSharedStaff()) {
            $all = CompanyMerge::collect(fn($conn) => ProspectCustomer::on($conn)
                ->with(['package', 'zone'])
                ->where('sales_id', $user->id)
                ->whereNotNull('suggested_customer_id')
                ->where('status', 'activated')
                ->when($search, fn($q) => $q->where(function ($w) use ($search) {
                    $w->where('name', 'like', "%{$search}%")
                      ->orWhere('whatsapp', 'like', "%{$search}%")
                      ->orWhere('address', 'like', "%{$search}%");
                }))
                ->when($month, fn($q) => $q
                    ->whereMonth('approved_at', date('m', strtotime($month)))
                    ->whereYear('approved_at', date('Y', strtotime($month))))
                ->orderByDesc('approved_at')->get()
            )->sortByDesc('approved_at')->values();

            $page = (int) $request->get('page', 1);
            $prospects = new \Illuminate\Pagination\LengthAwarePaginator(
                $all->forPage($page, 10)->values(), $all->count(), 10, $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );

            $monthly = [];
            for ($i = 5; $i >= 0; $i--) {
                $mo = now()->subMonths($i);
                $monthly[] = [
                    'label' => $mo->translatedFormat('M Y'),
                    'count' => CompanyMerge::sum(fn($conn) =>
                        ProspectCustomer::on($conn)->where('sales_id', $user->id)
                            ->whereNotNull('suggested_customer_id')
                            ->whereYear('approved_at', $mo->year)
                            ->whereMonth('approved_at', $mo->month)->count()),
                ];
            }
            return view('sales_portal.report', compact('prospects', 'monthly'));
        }

        $q = ProspectCustomer::with(['package', 'zone'])
            ->where('sales_id', $user->id)
            ->whereNotNull('suggested_customer_id')
            ->where('status', 'activated');
        if ($search) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }
        if ($month) {
            $q->whereMonth('approved_at', date('m', strtotime($month)))
              ->whereYear('approved_at', date('Y', strtotime($month)));
        }
        $prospects = $q->orderByDesc('approved_at')->paginate(10)->withQueryString();

        $monthly = [];
        for ($i = 5; $i >= 0; $i--) {
            $mo = now()->subMonths($i);
            $monthly[] = [
                'label' => $mo->translatedFormat('M Y'),
                'count' => ProspectCustomer::where('sales_id', $user->id)
                    ->whereNotNull('suggested_customer_id')
                    ->whereYear('approved_at', $mo->year)
                    ->whereMonth('approved_at', $mo->month)
                    ->count(),
            ];
        }
        return view('sales_portal.report', compact('prospects', 'monthly'));
    }

    // ──────────────────────────────────────────
    //  Riwayat Request Pemasangan
    // ──────────────────────────────────────────

    public function requests(Request $request)
    {
        $user   = Auth::user();
        $ctx    = app(CompanyContext::class);
        $search = $request->input('q');
        $status = $request->input('status');

        if ($ctx->isSharedStaff()) {
            $all = CompanyMerge::collect(fn($conn) => ProspectCustomer::on($conn)
                ->with(['package', 'zone'])
                ->where('sales_id', $user->id)
                ->when($search, fn($q) => $q->where(function ($w) use ($search) {
                    $w->where('name', 'like', "%{$search}%")
                      ->orWhere('whatsapp', 'like', "%{$search}%")
                      ->orWhere('address', 'like', "%{$search}%");
                }))
                ->when($status, fn($q) => $q->where('status', $status))
                ->orderByDesc('created_at')->get()
            )->sortByDesc('created_at')->values();

            $page = (int) $request->get('page', 1);
            $requests = new \Illuminate\Pagination\LengthAwarePaginator(
                $all->forPage($page, 10)->values(), $all->count(), 10, $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
            return view('sales_portal.requests', compact('requests'));
        }

        $q = ProspectCustomer::with(['package', 'zone'])->where('sales_id', $user->id);
        if ($search) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }
        if ($status) $q->where('status', $status);

        $requests = $q->orderByDesc('created_at')->paginate(10)->withQueryString();
        return view('sales_portal.requests', compact('requests'));
    }

    // ──────────────────────────────────────────
    //  Request Pemasangan (InstallationRequest)
    // ──────────────────────────────────────────

    public function installRequests(Request $request)
    {
        $search = $request->input('q');
        $status = $request->input('status');
        $month  = $request->input('month');

        // InstallationRequest di-pin ke DB A (sumber tunggal) → satu query saja,
        // JANGAN CompanyMerge (akan dobel).
        $q = InstallationRequest::with('package')->where('created_by', Auth::id())->latest();
        if ($search) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }
        if ($status === 'menunggu') {
            // Grup "Menunggu Pemasangan" (sama dengan kartu dashboard)
            $q->whereIn('status', ['pending', 'processed', 'approved']);
        } elseif ($status) {
            $q->where('status', $status);
        }
        if ($activatedMonth = $request->input('activated_month')) {
            // "Terpasang Bulan Ini" di dashboard: activated & updated_at pada bulan tsb.
            $ts = strtotime($activatedMonth . '-01') ?: time();
            $q->where('status', 'activated')
              ->whereYear('updated_at', date('Y', $ts))
              ->whereMonth('updated_at', date('m', $ts));
        }
        if ($month) {
            $q->whereYear('created_at', date('Y', strtotime($month)))
              ->whereMonth('created_at', date('m', strtotime($month)));
        }

        $requests = $q->paginate((int) $request->input('per_page', 10) ?: 10)->withQueryString();
        $this->attachProcessStatus($requests);

        // Link form registrasi publik KHUSUS sales ini — setiap submit lewat link ini
        // otomatis tercatat atas nama sales (created_by = user id) via publicSalesStore.
        $this->ensureSalesToken();
        $publicFormUrl = route('public.sales.form', Auth::user()->sales_token);

        return view('sales_portal.install-requests', compact('requests', 'publicFormUrl'));
    }

    public function installRequestShow(InstallationRequest $installationRequest)
    {
        abort_if($installationRequest->created_by !== Auth::id(), 403);
        $installationRequest->load('package');
        $installationRequest->status_view = $this->deriveRequestStatus($installationRequest, $this->findProspectFor($installationRequest));
        return view('sales_portal.install-request-show', ['req' => $installationRequest]);
    }

    /**
     * Status yang DITAMPILKAN ke sales mengikuti proses nyata:
     * pending → Menunggu, processed → (lihat prospect: Diproses/Disetujui/Proses Pemasangan/Terpasang),
     * rejected → Ditolak. InstallationRequest sendiri hanya punya pending/processed/rejected.
     */
    private function deriveRequestStatus(InstallationRequest $req, $prospect = null): array
    {
        if ($req->status === 'rejected') return ['Ditolak', 'bg-red-100', 'text-red-600'];
        if ($req->status === 'pending')  return ['Menunggu', 'bg-amber-100', 'text-amber-700'];

        // processed → cerminkan status prospect/pelanggan hasil pemrosesan admin
        if ($prospect) {
            if ($prospect->suggested_customer_id || $prospect->status === 'activated') {
                return ['Terpasang', 'bg-green-100', 'text-green-700'];
            }
            return match ($prospect->status) {
                'ticketed' => ['Proses Pemasangan', 'bg-indigo-100', 'text-indigo-700'],
                'approved' => ['Disetujui',         'bg-blue-100',   'text-blue-700'],
                default    => ['Diproses',          'bg-sky-100',    'text-sky-700'],
            };
        }
        return ['Diproses', 'bg-sky-100', 'text-sky-700'];
    }

    /** Ambil prospect untuk 1 request (dari DB perusahaan tujuan). */
    private function findProspectFor(InstallationRequest $req)
    {
        if ($req->status !== 'processed') return null;
        $conn = $req->assigned_company === 'b' ? 'mysql_b' : 'mysql';
        $p = null;
        if ($req->prospect_id) {
            $p = ProspectCustomer::on($conn)->find($req->prospect_id, ['id', 'status', 'suggested_customer_id']);
        }
        if (!$p && $req->whatsapp) { // fallback data lama tanpa prospect_id
            $p = ProspectCustomer::on($conn)->where('whatsapp', $req->whatsapp)
                ->latest('id')->first(['id', 'status', 'suggested_customer_id']);
        }
        return $p;
    }

    /** Lampirkan status_view (batch) ke koleksi request di halaman daftar. */
    private function attachProcessStatus($requests): void
    {
        $items     = $requests->getCollection();
        $processed = $items->where('status', 'processed');
        $map = [];
        if ($processed->isNotEmpty()) {
            foreach ($processed->groupBy(fn($r) => $r->assigned_company === 'b' ? 'mysql_b' : 'mysql') as $conn => $reqs) {
                $ids = $reqs->pluck('prospect_id')->filter()->unique()->all();
                $was = $reqs->whereNull('prospect_id')->pluck('whatsapp')->filter()->unique()->all();
                if (empty($ids) && empty($was)) continue;
                $rows = ProspectCustomer::on($conn)
                    ->where(function ($q) use ($ids, $was) {
                        if ($ids) $q->whereIn('id', $ids);
                        if ($was) $q->orWhereIn('whatsapp', $was);
                    })
                    ->get(['id', 'whatsapp', 'status', 'suggested_customer_id']);
                foreach ($rows as $p) {
                    $map["$conn:id:{$p->id}"] = $p;
                    if ($p->whatsapp) $map["$conn:wa:{$p->whatsapp}"] = $p;
                }
            }
        }
        foreach ($items as $r) {
            $prospect = null;
            if ($r->status === 'processed') {
                $conn = $r->assigned_company === 'b' ? 'mysql_b' : 'mysql';
                $prospect = $map["$conn:id:{$r->prospect_id}"]
                    ?? ($r->whatsapp ? ($map["$conn:wa:{$r->whatsapp}"] ?? null) : null);
            }
            $r->status_view = $this->deriveRequestStatus($r, $prospect);
        }
    }

    public function installRequestCreate(Request $request)
    {
        // Sales TIDAK boleh menawarkan paket gratis (harga 0) → dikecualikan dari pilihan.
        $packages = Package::where('is_active', true)->whereNull('reseller_id')->where('price', '>', 0)->orderBy('name')->get();

        // Prefill dari lead saat konversi (?lead=ID). Hanya lead milik sales ini & belum dikonversi.
        $lead = null;
        if ($leadId = $request->query('lead')) {
            $lead = SalesLead::where('created_by', Auth::id())->find($leadId);
            if ($lead && $lead->isConverted()) $lead = null;
        }

        return view('sales_portal.install-request-create', compact('packages', 'lead'));
    }

    public function installRequestStore(Request $request)
    {
        if ($msg = $this->detectFileUploadError($request, ['id_card_photo', 'house_photo'])) {
            return back()->withInput()->with('error', $msg);
        }

        $data = $request->validate([
            'name'          => 'required|string|max:150',
            'whatsapp'      => 'required|string|max:30|regex:/^[0-9+\-\s]{8,}$/',
            'nik'           => 'nullable|string|max:20|regex:/^[0-9]{6,20}$/',
            'email'         => 'nullable|email|max:150',
            'address'       => 'required|string|max:500',
            // Paket wajib & TIDAK boleh paket gratis (harga 0).
            'package_id'    => ['required', Rule::exists('packages', 'id')->where(fn($q) => $q->whereNull('reseller_id')->where('price', '>', 0))],
            'latitude'      => 'required|numeric|between:-90,90',
            'longitude'     => 'required|numeric|between:-180,180',
            'house_photo'   => 'nullable|image|max:5120',
            'id_card_photo' => 'nullable|image|max:5120',
            'notes'         => 'nullable|string|max:500',
        ], [
            'whatsapp.regex'         => 'Nomor WhatsApp harus berisi minimal 8 digit angka (boleh dengan +, -, atau spasi).',
            'nik.regex'              => 'NIK harus berupa angka, panjang 6–20 digit.',
            'latitude.required'      => 'Pin lokasi di peta wajib diisi.',
            'longitude.required'     => 'Pin lokasi di peta wajib diisi.',
            'package_id.required'    => 'Paket internet wajib dipilih.',
            'package_id.exists'      => 'Paket tidak valid atau paket gratis tidak boleh dipilih.',
            'house_photo.required'   => 'Foto rumah wajib diupload.',
            'id_card_photo.required' => 'Foto KTP wajib diupload.',
        ]);

        // Normalisasi WA: strip non-digit → leading 0 jadi 62
        $data['whatsapp'] = preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $data['whatsapp']));

        // Tolak jika nomor/NIK sudah masuk data (kecuali lead sumber yang sedang dikonversi)
        if ($issues = $this->duplicateIssues($data['whatsapp'], $data['nik'] ?? null, exceptLeadId: $request->input('lead_id') ?: null)) {
            return back()->withInput()->with('dup_errors', $issues);
        }

        // Gabung lat/lng → maps_pin
        $data['maps_pin'] = $data['latitude'] . ',' . $data['longitude'];
        unset($data['latitude'], $data['longitude']);

        // Reset photo keys sebelum upload
        unset($data['house_photo'], $data['id_card_photo']);

        if ($request->hasFile('house_photo')) {
            try {
                $data['house_photo'] = $this->storeUpload($request->file('house_photo'), 'prospects/rumah', 'public');
            } catch (\Throwable $e) {
                Log::warning('SalesPortal house_photo upload gagal: ' . $e->getMessage());
            }
        }
        if ($request->hasFile('id_card_photo')) {
            try {
                $data['id_card_photo'] = $this->storeUpload($request->file('id_card_photo'), 'prospects/ktp', 'public');
            } catch (\Throwable $e) {
                Log::warning('SalesPortal id_card_photo upload gagal: ' . $e->getMessage());
            }
        }

        $data['status']     = 'pending';
        $data['created_by'] = Auth::id();

        $req = InstallationRequest::create($data);

        // Konversi lead → tandai lead ini sudah jadi request pemasangan.
        if ($leadId = $request->input('lead_id')) {
            $lead = SalesLead::where('created_by', Auth::id())->find($leadId);
            if ($lead && !$lead->isConverted()) {
                $lead->update(['status' => 'konversi', 'converted_request_id' => $req->id]);
            }
        }

        if (setting('whatsapp_enabled')) {
            try {
                app(\App\Services\WhatsappService::class)->sendInstallationRequestReceived($req);
            } catch (\Throwable $e) {
                Log::warning('WA installation_request_received gagal: ' . $e->getMessage(), ['req_id' => $req->id]);
            }
        }

        return redirect()->route('salesportal.install-requests.index')
            ->with('success', "Request pemasangan untuk {$data['name']} berhasil dikirim.");
    }

    // ──────────────────────────────────────────
    //  Request Pemasangan — Edit / Batal (hanya saat status masih 'pending')
    // ──────────────────────────────────────────

    /** Guard: request hanya bisa diedit/dihapus oleh pemiliknya & saat masih 'pending'. */
    private function assertRequestEditable(InstallationRequest $req): void
    {
        abort_if($req->created_by !== Auth::id(), 403);
        abort_if($req->status !== 'pending', 422, 'Request sudah diproses admin — tidak bisa diedit atau dibatalkan.');
    }

    public function installRequestEdit(InstallationRequest $installationRequest)
    {
        $this->assertRequestEditable($installationRequest);
        // Sales TIDAK boleh menawarkan paket gratis (harga 0) → dikecualikan dari pilihan.
        $packages = Package::where('is_active', true)->whereNull('reseller_id')->where('price', '>', 0)->orderBy('name')->get();
        return view('sales_portal.install-request-edit', ['req' => $installationRequest, 'packages' => $packages]);
    }

    public function installRequestUpdate(Request $request, InstallationRequest $installationRequest)
    {
        $this->assertRequestEditable($installationRequest);

        if ($msg = $this->detectFileUploadError($request, ['id_card_photo', 'house_photo'])) {
            return back()->withInput()->with('error', $msg);
        }

        $data = $request->validate([
            'name'          => 'required|string|max:150',
            'whatsapp'      => 'required|string|max:30|regex:/^[0-9+\-\s]{8,}$/',
            'nik'           => 'nullable|string|max:20|regex:/^[0-9]{6,20}$/',
            'email'         => 'nullable|email|max:150',
            'address'       => 'required|string|max:500',
            'package_id'    => ['required', Rule::exists('packages', 'id')->where(fn($q) => $q->whereNull('reseller_id')->where('price', '>', 0))],
            'latitude'      => 'required|numeric|between:-90,90',
            'longitude'     => 'required|numeric|between:-180,180',
            'house_photo'   => 'nullable|image|max:5120',
            'id_card_photo' => 'nullable|image|max:5120',
            'notes'         => 'nullable|string|max:500',
        ], [
            'whatsapp.regex' => 'Nomor WhatsApp harus berisi minimal 8 digit angka.',
            'nik.regex'      => 'NIK harus berupa angka, panjang 6–20 digit.',
            'package_id.exists' => 'Paket tidak valid atau paket gratis tidak boleh dipilih.',
        ]);

        $data['whatsapp'] = preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $data['whatsapp']));
        $data['maps_pin'] = $data['latitude'] . ',' . $data['longitude'];
        unset($data['latitude'], $data['longitude']);

        // Foto: hanya ganti bila di-upload ulang; kalau tidak, pertahankan yang lama.
        unset($data['house_photo'], $data['id_card_photo']);
        if ($request->hasFile('house_photo')) {
            try { $data['house_photo'] = $this->storeUpload($request->file('house_photo'), 'prospects/rumah', 'public'); }
            catch (\Throwable $e) { Log::warning('SalesPortal update house_photo gagal: ' . $e->getMessage()); }
        }
        if ($request->hasFile('id_card_photo')) {
            try { $data['id_card_photo'] = $this->storeUpload($request->file('id_card_photo'), 'prospects/ktp', 'public'); }
            catch (\Throwable $e) { Log::warning('SalesPortal update id_card_photo gagal: ' . $e->getMessage()); }
        }

        $installationRequest->update($data);

        return redirect()->route('salesportal.install-requests.index')
            ->with('success', "Request pemasangan {$data['name']} berhasil diperbarui.");
    }

    public function installRequestDestroy(InstallationRequest $installationRequest)
    {
        $this->assertRequestEditable($installationRequest);
        $installationRequest->delete();
        return back()->with('success', 'Request pemasangan berhasil dibatalkan.');
    }

    public function installRequestBulkDestroy(Request $request)
    {
        $ids = (array) $request->input('ids', []);
        // Hanya milik sales ini & masih 'pending' yang boleh dihapus.
        $deleted = InstallationRequest::where('created_by', Auth::id())
            ->where('status', 'pending')
            ->whereIn('id', $ids)
            ->delete();

        return back()->with('success', "$deleted request pemasangan dibatalkan.");
    }

    // ──────────────────────────────────────────
    //  Lead Management
    // ──────────────────────────────────────────

    public function leads(Request $request)
    {
        $search = $request->input('q');
        $status = $request->input('status');

        // SalesLead di-pin ke DB A (sumber tunggal) → satu query, jangan CompanyMerge.
        $q = SalesLead::with('package')->where('created_by', Auth::id())->latest();
        if ($search) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }
        if ($status === 'aktif') {
            // Grup "Lead Aktif" (sama dengan kartu dashboard)
            $q->whereIn('status', ['baru', 'dihubungi', 'tertarik']);
        } elseif ($status) {
            $q->where('status', $status);
        }

        $perPage = (int) $request->input('per_page', 10);
        $leads   = $q->paginate(in_array($perPage, [10, 25, 50]) ? $perPage : 10)->withQueryString();

        return view('sales_portal.leads', compact('leads'));
    }

    public function leadCreate()
    {
        // Sales TIDAK boleh menawarkan paket gratis (harga 0) → dikecualikan dari pilihan.
        $packages = Package::where('is_active', true)->whereNull('reseller_id')->where('price', '>', 0)->orderBy('name')->get();
        return view('sales_portal.lead-form', ['lead' => new SalesLead(['status' => 'baru']), 'packages' => $packages]);
    }

    public function leadStore(Request $request)
    {
        $data = $this->validateLead($request);

        if ($issues = $this->duplicateIssues($data['whatsapp'], $data['nik'] ?? null)) {
            return back()->withInput()->with('dup_errors', $issues);
        }

        $data = $this->normalizeLeadType($this->applyLeadMaps($data));
        $data['whatsapp']   = $this->normalizeWa($data['whatsapp']);
        $data['status']     = $data['status'] ?? 'baru';
        $data['created_by'] = Auth::id();
        unset($data['remove_photos']);
        $data['photos']     = $this->resolveLeadPhotos($request) ?: null;
        SalesLead::create($data);

        return redirect()->route('salesportal.leads.index')
            ->with('success', "Lead {$data['name']} berhasil ditambahkan.");
    }

    public function leadShow(SalesLead $lead)
    {
        abort_if($lead->created_by !== Auth::id(), 403);
        $lead->load('package', 'creator', 'progress.creator');
        // Bila lead sudah dikonversi, ambil request-nya untuk menampilkan foto rumah/KTP.
        $convReq = $lead->converted_request_id ? InstallationRequest::find($lead->converted_request_id) : null;
        return view('sales_portal.lead-show', compact('lead', 'convReq'));
    }

    /** Tambah catatan progres follow-up ke lead (opsional ubah status lead sekalian). */
    public function leadProgressStore(Request $request, SalesLead $lead)
    {
        abort_if($lead->created_by !== Auth::id(), 403);
        $data = $request->validate([
            'note'   => 'required|string|max:1000',
            'status' => 'nullable|in:baru,dihubungi,tertarik,batal',
        ]);

        \App\Models\SalesLeadProgress::create([
            'sales_lead_id' => $lead->id,
            'status'        => $data['status'] ?? $lead->status,
            'note'          => $data['note'],
            'created_by'    => Auth::id(),
        ]);

        // Bila status dipilih & beda → perbarui status lead sekalian.
        if (!empty($data['status']) && $data['status'] !== $lead->status && !$lead->isConverted()) {
            $lead->update(['status' => $data['status']]);
        }

        return back()->with('success', 'Progres lead berhasil dicatat.');
    }

    public function leadEdit(SalesLead $lead)
    {
        abort_if($lead->created_by !== Auth::id(), 403);
        abort_if($lead->isConverted(), 422, 'Lead sudah dikonversi jadi request pemasangan — tidak bisa diedit.');
        // Sales TIDAK boleh menawarkan paket gratis (harga 0) → dikecualikan dari pilihan.
        $packages = Package::where('is_active', true)->whereNull('reseller_id')->where('price', '>', 0)->orderBy('name')->get();
        return view('sales_portal.lead-form', compact('lead', 'packages'));
    }

    public function leadUpdate(Request $request, SalesLead $lead)
    {
        abort_if($lead->created_by !== Auth::id(), 403);
        abort_if($lead->isConverted(), 422, 'Lead sudah dikonversi — tidak bisa diedit.');
        $data = $this->validateLead($request);

        if ($issues = $this->duplicateIssues($data['whatsapp'], $data['nik'] ?? null, exceptLeadId: $lead->id)) {
            return back()->withInput()->with('dup_errors', $issues);
        }

        $data = $this->normalizeLeadType($this->applyLeadMaps($data));
        $data['whatsapp'] = $this->normalizeWa($data['whatsapp']);
        unset($data['remove_photos']);
        $data['photos']   = $this->resolveLeadPhotos($request, $lead) ?: null;
        $lead->update($data);

        return redirect()->route('salesportal.leads.index')
            ->with('success', "Lead {$data['name']} berhasil diperbarui.");
    }

    public function leadDestroy(SalesLead $lead)
    {
        abort_if($lead->created_by !== Auth::id(), 403);
        $lead->delete();
        return back()->with('success', 'Lead berhasil dihapus.');
    }

    public function leadBulkDestroy(Request $request)
    {
        $ids = (array) $request->input('ids', []);
        $deleted = SalesLead::where('created_by', Auth::id())->whereIn('id', $ids)->delete();
        return back()->with('success', "$deleted lead dihapus.");
    }

    /** Konversi lead → arahkan ke form request pemasangan yang sudah terisi (?lead=ID). */
    public function leadConvert(SalesLead $lead)
    {
        abort_if($lead->created_by !== Auth::id(), 403);
        abort_if($lead->isConverted(), 422, 'Lead ini sudah dikonversi.');
        return redirect()->route('salesportal.install-requests.create', ['lead' => $lead->id]);
    }

    private function validateLead(Request $request): array
    {
        return $request->validate([
            'name'         => 'required|string|max:150',
            'whatsapp'     => 'required|string|max:30',
            'address'      => 'nullable|string|max:500',
            'email'        => 'nullable|email|max:150',
            'nik'          => 'nullable|string|max:30',
            'lead_type'    => 'nullable|in:home,dedicated',
            // Paket lead TIDAK boleh paket gratis (harga 0).
            'package_id'   => ['nullable', Rule::exists('packages', 'id')->where(fn($q) => $q->whereNull('reseller_id')->where('price', '>', 0))],
            'service'      => 'nullable|string|max:200',
            'existing_isp' => 'nullable|string|max:150',
            'existing_fee' => 'nullable|integer|min:0|max:1000000000',
            'latitude'     => 'nullable|numeric|between:-90,90',
            'longitude'    => 'nullable|numeric|between:-180,180',
            'maps_pin'     => 'nullable|string|max:500',
            'notes'        => 'nullable|string|max:500',
            'status'       => 'nullable|in:baru,dihubungi,tertarik,batal',
            // Foto dokumentasi (opsional, maks 5).
            'photos'       => 'nullable|array|max:5',
            'photos.*'     => 'image|max:5120',
            'remove_photos'   => 'nullable|array',
            'remove_photos.*' => 'string',
        ], [
            'package_id.exists' => 'Paket tidak valid atau paket gratis tidak boleh dipilih.',
            'photos.max'   => 'Maksimal 5 foto dokumentasi.',
            'photos.*.image' => 'File dokumentasi harus berupa gambar.',
            'photos.*.max'   => 'Ukuran tiap foto maksimal 5MB.',
        ]);
    }

    /**
     * Resolusi final array path foto dokumentasi lead: pertahankan foto lama (minus
     * yang dihapus), tambah upload baru, dibatasi 5 total. Foto lama yang dihapus
     * juga dibersihkan dari storage. $existing = SalesLead saat edit (null = create).
     */
    private function resolveLeadPhotos(Request $request, ?SalesLead $existing = null): array
    {
        $kept = collect($existing?->photos ?? []);

        // Hapus foto lama yang dicentang untuk dihapus.
        $remove = (array) $request->input('remove_photos', []);
        if ($remove) {
            foreach ($kept as $path) {
                if (in_array($path, $remove, true)) {
                    try { \Illuminate\Support\Facades\Storage::disk('public')->delete($path); } catch (\Throwable) {}
                }
            }
            $kept = $kept->reject(fn($p) => in_array($p, $remove, true));
        }

        // Tambah upload baru sampai total maksimal 5.
        $photos = $kept->values()->all();
        if ($request->hasFile('photos')) {
            foreach ($request->file('photos') as $file) {
                if (count($photos) >= 5) break;
                if (!$file || !$file->isValid()) continue;
                try {
                    $photos[] = $this->storeUpload($file, 'sales-leads/dokumentasi', 'public');
                } catch (\Throwable $e) {
                    \Log::warning('SalesLead photo upload gagal: ' . $e->getMessage());
                }
            }
        }
        return $photos;
    }

    /** Home → hanya paket (buang service); Dedicated → hanya service (buang paket). */
    private function normalizeLeadType(array $data): array
    {
        $type = $data['lead_type'] ?? 'home';
        if ($type === 'dedicated') {
            $data['package_id'] = null;
        } else {
            $data['service'] = null;
        }
        return $data;
    }

    /** Gabung latitude/longitude → maps_pin bila diisi; buang lat/lng dari data. */
    private function applyLeadMaps(array $data): array
    {
        $lat = $data['latitude'] ?? null;
        $lng = $data['longitude'] ?? null;
        if ($lat !== null && $lat !== '' && $lng !== null && $lng !== '') {
            $data['maps_pin'] = $lat . ',' . $lng;
        }
        unset($data['latitude'], $data['longitude']);
        return $data;
    }

    // Deteksi duplikat (normalizeWa/duplicateIssues/dupHit/dupMsg) → trait DetectsCustomerDuplicates.

    private function detectFileUploadError(Request $request, array $fields): ?string
    {
        if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $max = ini_get('post_max_size');
            return "Total ukuran data melebihi batas server (post_max_size = {$max}). Kompres foto lalu coba lagi.";
        }
        foreach ($fields as $field) {
            $errCode = $_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE;
            if ($errCode === UPLOAD_ERR_NO_FILE || $errCode === UPLOAD_ERR_OK) continue;
            $limit = ini_get('upload_max_filesize');
            return match ($errCode) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE
                    => "Ukuran file '{$field}' melebihi batas server (upload_max_filesize = {$limit}). Kompres foto dulu lalu coba lagi.",
                UPLOAD_ERR_PARTIAL => "Upload '{$field}' terhenti di tengah jalan. Coba ulangi.",
                default => "Upload '{$field}' gagal (kode error {$errCode}).",
            };
        }
        return null;
    }
}
