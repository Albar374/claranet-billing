<?php
namespace App\Http\Controllers;

use App\Imports\CustomerImport;
use App\Imports\VlanImport;
use App\Imports\ZoneImport;
use App\Imports\ComplaintTypeImport;
use App\Models\CommissionDeduction;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Reseller;
use App\Models\ResellerImportRequest;
use App\Models\ResellerWithdrawal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Http\Controllers\Concerns\CompressesImageUpload;

class KemitraanController extends Controller
{
    use CompressesImageUpload;

    // ── Reseller CRUD ─────────────────────────────────────────────────────────

    public function resellers(Request $request)
    {
        $q = Reseller::safeMode()->withCount('customers');
        if ($search = trim((string) $request->input('q', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }
        if (($status = $request->input('status')) !== null && $status !== '') {
            $q->where('is_active', $status === 'active' ? 1 : 0);
        }
        $perPage   = in_array((int) $request->input('per_page'), [10, 15, 25, 50, 100]) ? (int) $request->input('per_page') : 15;
        $resellers = $q->orderBy('name')->paginate($perPage)->withQueryString();
        return view('kemitraan.resellers', compact('resellers', 'search', 'perPage'));
    }

    public function resellerCreate()
    {
        // Hanya paket admin (resmi) yang bisa dilampirkan ke reseller via pivot reseller_packages.
        $packages = Package::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get();
        return view('kemitraan.reseller-form', [
            'reseller' => null, 'packages' => $packages,
        ]);
    }

    public function resellerStore(Request $request)
    {
        $data = $this->validateResellerData($request, null);
        $data['is_active'] = $request->boolean('is_active', true);

        // Upload KTP & NPWP (kalau ada)
        $data = array_merge($data, $this->handleLegalUploads($request, null));

        $configs = $this->extractConfigs($request);
        $reseller = Reseller::create(array_merge($data, $configs));

        $this->syncPackages($reseller, $request->input('packages', []));
        $this->syncCredentials($reseller, $request);

        // Auto-buat user login jika belum ada (tidak diisi manual)
        if (!$reseller->user_id) {
            [$username, $password] = $this->autoCreateResellerUser($reseller);
            session()->flash('new_reseller_credentials', [
                'name'     => $reseller->name,
                'username' => $username,
                'password' => $password,
            ]);
        }

        return redirect()->route('kemitraan.resellers')
            ->with('success', "Reseller {$reseller->name} berhasil ditambahkan.");
    }

    private function autoCreateResellerUser(Reseller $reseller): array
    {
        // Buat username dari email atau nama
        $base = $reseller->email
            ? Str::before($reseller->email, '@')
            : Str::slug($reseller->name, '_');
        $base = strtolower(preg_replace('/[^a-z0-9_]/', '_', $base));
        $base = trim($base, '_');
        if (strlen($base) < 3) $base = 'reseller' . $reseller->id;

        $username = $base;
        $i = 1;
        while (\App\Models\User::where('username', $username)->exists()) {
            $username = $base . $i;
            $i++;
        }

        $password = Str::random(8) . rand(10, 99); // min 10 char, ada angka

        $user = \App\Models\User::create([
            'name'      => $reseller->name,
            'username'  => $username,
            'email'     => $reseller->email ?: ($username . '@reseller.local'),
            'password'  => $password,
            'is_active' => true,
        ]);

        if (!$user->hasRole('Reseller')) {
            \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Reseller', 'guard_name' => 'web']);
            $user->assignRole('Reseller');
        }

        $reseller->update(['user_id' => $user->id]);

        return [$username, $password];
    }

    public function resellerShow(Request $request, Reseller $reseller)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($reseller->id, $sr), 404);
        $month = $request->input('month', now()->format('Y-m'));
        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m', $month)->startOfMonth();
            $end   = (clone $start)->endOfMonth();
        } catch (\Throwable) {
            $month = now()->format('Y-m');
            $start = now()->startOfMonth();
            $end   = now()->endOfMonth();
        }

        $reseller->loadCount('customers')->load('deductions', 'mikrotikDevices');
        $allDeductions  = CommissionDeduction::orderBy('sort_order')->orderBy('id')->get();
        $selectedIds    = $reseller->deductions->pluck('id')->all();

        // Total pemasukan mitra hanya untuk Developer — nominal tidak dihitung/dikirim untuk role lain.
        $canSeeRevenue  = can_see_mitra_revenue();
        $invoiceBase    = Invoice::whereHas('customer', fn($q) => $q->where('reseller_id', $reseller->id));
        $customerBase   = $reseller->customers();
        $stats = [
            'total_invoice'        => (clone $invoiceBase)->count(),
            'total_invoice_amount' => $canSeeRevenue ? (clone $invoiceBase)->sum('total_amount') : null,
            'paid_invoice'         => (clone $invoiceBase)->where('status', 'paid')->count(),
            'paid_invoice_amount'  => $canSeeRevenue ? (clone $invoiceBase)->where('status', 'paid')->sum('total_amount') : null,
            'unpaid_invoice'       => (clone $invoiceBase)->whereIn('status', ['unpaid', 'overdue'])->count(),
            'unpaid_invoice_amount'=> (clone $invoiceBase)->whereIn('status', ['unpaid', 'overdue'])->sum('total_amount'),
            'active_customer'      => (clone $customerBase)->where('status', 'active')->count(),
            'isolir_customer'      => (clone $customerBase)->where('service_status', 'isolir')->count(),
            'inactive_customer'    => (clone $customerBase)->where('status', 'inactive')->count(),
            'off_sementara'        => (clone $customerBase)->where('status', 'off_sementara')->count(),
        ];

        // Hanya invoice yang dibayar saat mode Bagi Hasil (periode Setoran ke ISP tidak menambah komisi).
        $revenue    = !$canSeeRevenue ? 0.0 : (float) \App\Support\ResellerSetoran::scopePaidInMode(
                Invoice::where('status', 'paid')
                    ->whereHas('customer', fn($q) => $q->where('reseller_id', $reseller->id))
                    ->whereBetween('paid_at', [$start, $end]),
                $reseller, Reseller::MODE_BAGI_HASIL
            )
            ->sum(DB::raw('total_amount - COALESCE(admin_fee, 0)'));

        // Full cascade: PPN → Beban Pemerintah (USO/BHP/PPh 25) → Beban reseller → Net
        $appliedDeds  = $allDeductions->whereIn('id', $selectedIds);
        $breakdown    = \App\Support\ResellerRevenue::breakdown($revenue, $appliedDeds);
        $ppnPercent   = $breakdown['ppn_percent'];
        $ppnAmount    = $breakdown['ppn'];
        $afterPpn     = $breakdown['after_ppn'];
        $govLines     = $breakdown['gov_lines'];
        $govTotal     = $breakdown['gov_total'];
        $govPercent   = $breakdown['gov_percent'];
        $afterGov     = $breakdown['after_gov'];
        $bebanLines   = $breakdown['beban_lines'];
        $bebanTotal   = $breakdown['beban_total'];
        $netRevenue   = $breakdown['net'];
        $pph21Percent = (float) setting('pph21_percent', 2.5);

        // Sistem kemitraan: Bagi Hasil ⇄ Setoran ke ISP
        $modeHistories = $reseller->modeHistories()->orderByDesc('effective_at')->orderByDesc('id')->get();
        $historyUsers  = \App\Models\User::whereIn('id', $modeHistories->pluck('changed_by')->filter()->unique()->all())
            ->pluck('name', 'id');
        $everSetoran   = $reseller->isSetoran() || $modeHistories->contains('to_mode', Reseller::MODE_SETORAN);
        $setoran       = null;
        if ($everSetoran) {
            $setoran = [
                'current'     => \App\Support\ResellerSetoran::periodSummary($reseller, now()->format('Y-m')),
                'outstanding' => \App\Support\ResellerSetoran::outstandingTotal($reseller),
                'pending'     => \App\Support\ResellerSetoran::pendingTotal($reseller),
            ];
        }

        return view('kemitraan.reseller-show', compact(
            'reseller', 'allDeductions', 'selectedIds',
            'revenue', 'month', 'start', 'end',
            'ppnPercent', 'ppnAmount', 'afterPpn',
            'govLines', 'govTotal', 'govPercent', 'afterGov',
            'bebanLines', 'bebanTotal', 'netRevenue', 'pph21Percent',
            'stats', 'modeHistories', 'historyUsers', 'setoran', 'canSeeRevenue'
        ));
    }

    public function resellerSaldo(Request $request, Reseller $reseller)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($reseller->id, $sr), 404);
        $reseller->load('deductions');
        $allDeductions  = CommissionDeduction::orderBy('sort_order')->orderBy('id')->get();
        $selectedIds    = $reseller->deductions->pluck('id')->all();

        $ppnPercent     = \App\Support\ResellerRevenue::PPN_PERCENT;
        // Saldo bagi hasil hanya dari invoice yang dibayar saat mode Bagi Hasil.
        $totalRevenue   = (float) \App\Support\ResellerSetoran::scopePaidInMode(
                Invoice::where('status', 'paid')
                    ->whereHas('customer', fn($q) => $q->where('reseller_id', $reseller->id)),
                $reseller, Reseller::MODE_BAGI_HASIL
            )
            ->sum(DB::raw('total_amount - COALESCE(admin_fee, 0)'));

        $appliedDeds    = $allDeductions->whereIn('id', $selectedIds);
        $bd             = \App\Support\ResellerRevenue::breakdown($totalRevenue, $appliedDeds);

        $totalPpn       = $bd['ppn'];
        $afterPpnFull   = $bd['after_ppn'];
        $govLines       = $bd['gov_lines'];
        $govTotal       = $bd['gov_total'];
        $afterGov       = $bd['after_gov'];
        $totalBeban     = $bd['beban_total'];
        $netRevenueFull = $bd['net'];

        $totalWithdrawn = (float) ResellerWithdrawal::where('reseller_id', $reseller->id)
            ->where('status', 'completed')->sum('amount');

        $pph21Pct      = (float) setting('pph21_percent', 2.5);
        // Saldo BOLEH minus: bila invoice dibatalkan setelah reseller mencairkan dana, net komisi turun
        // di bawah total yang sudah dicairkan → saldo negatif menandakan kelebihan pencairan (tanggungan reseller).
        $saldo         = $netRevenueFull - $totalWithdrawn;
        // PPh 21 dipotong saat pencairan — info berikut hanya estimasi kalau seluruh saldo dicairkan (hanya saat saldo positif).
        $pph21Amount   = $saldo > 0 ? round($saldo * $pph21Pct / 100, 2) : 0;
        $saldoAfterPph = $saldo - $pph21Amount;

        $withdrawals   = ResellerWithdrawal::where('reseller_id', $reseller->id)
            ->with('creator', 'approver')->latest()->get();

        // Pendapatan & saldo (dibangun dari pemasukan) hanya untuk Developer — jangan kirim nominalnya.
        $canSeeRevenue = can_see_mitra_revenue();
        if (!$canSeeRevenue) {
            $totalRevenue = $totalPpn = $afterPpnFull = $govTotal = $afterGov = $totalBeban = 0.0;
            $netRevenueFull = $saldo = $pph21Amount = $saldoAfterPph = 0.0;
            $govLines = [];
        }

        return view('kemitraan.reseller-saldo', compact(
            'reseller', 'ppnPercent',
            'totalRevenue', 'totalPpn', 'afterPpnFull',
            'govLines', 'govTotal', 'afterGov',
            'totalBeban', 'netRevenueFull',
            'totalWithdrawn', 'saldo', 'pph21Amount', 'saldoAfterPph',
            'withdrawals', 'canSeeRevenue'
        ));
    }

    public function resellerEdit(Reseller $reseller)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($reseller->id, $sr), 404);
        // Hanya paket admin (resmi) yang bisa dilampirkan ke reseller.
        $packages   = Package::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get();
        $reseller->load(['packages', 'user']);
        $assigned   = $reseller->packages->mapWithKeys(fn($p) => [$p->id => $p->pivot->price])->all();
        return view('kemitraan.reseller-form', compact('reseller', 'packages', 'assigned'));
    }

    public function resellerUpdate(Request $request, Reseller $reseller)
    {
        $data = $this->validateResellerData($request, $reseller);
        $data['is_active'] = $request->boolean('is_active', true);

        // Upload KTP & NPWP (kalau ada — pertahankan file lama jika tidak upload baru)
        $data = array_merge($data, $this->handleLegalUploads($request, $reseller));

        $reseller->update($data);

        $this->syncPackages($reseller, $request->input('packages', []));
        $this->syncCredentials($reseller, $request);

        return redirect()->route('kemitraan.resellers')
            ->with('success', "Reseller {$reseller->name} berhasil diperbarui.");
    }

    private function validateResellerData(Request $request, ?Reseller $reseller): array
    {
        $data = $request->validate([
            'name'         => 'required|string|max:150',
            'owner_name'   => 'nullable|string|max:150',
            'nik'          => 'nullable|string|max:20',
            'npwp'         => 'nullable|string|max:30',
            'phone'        => 'nullable|string|max:30',
            'email'        => 'nullable|email|max:150',
            'address'      => 'nullable|string|max:500',
            'bank_name'    => 'nullable|string|max:100',
            'bank_account' => 'nullable|string|max:100',
            'ktp_file'     => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'npwp_file'    => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'notes'        => 'nullable|string|max:1000',
            'is_active'            => 'nullable|boolean',
            'commission_percent'   => 'nullable|numeric|min:0|max:100',
            'packages'             => 'nullable|array',
            'packages.*.id'        => 'nullable|integer|exists:packages,id',
            'packages.*.price'     => 'nullable|numeric|min:0',
            // Credentials
            'login_username' => [
                'nullable', 'string', 'max:100',
                \Illuminate\Validation\Rule::unique('users', 'username')->ignore($reseller?->user_id),
            ],
            'login_password' => 'nullable|string|min:6|max:100',
            // Gateway configs (flat fields, will be packed into JSON)
            'pg_provider' => 'nullable|string|max:50',
            'pg_api_key'  => 'nullable|string|max:255',
            'pg_secret'   => 'nullable|string|max:255',
            'wa_provider' => 'nullable|string|max:50',
            'wa_token'    => 'nullable|string|max:255',
            'wa_sender'   => 'nullable|string|max:50',
            // Pengaturan Setoran ke ISP (dipakai saat mode reseller = setoran)
            'setoran_basis'       => 'nullable|in:' . Reseller::BASIS_PERCENT . ',' . Reseller::BASIS_PER_INVOICE,
            'setoran_percent'     => 'nullable|numeric|min:0|max:100',
            'setoran_flat_amount' => 'nullable|numeric|min:0',
            'setoran_due_day'     => 'nullable|integer|min:1|max:31',
        ]);

        if (array_key_exists('setoran_basis', $data)) {
            $data['setoran_basis'] = $data['setoran_basis'] ?: Reseller::BASIS_PERCENT;
        }
        if (array_key_exists('setoran_due_day', $data)) {
            $data['setoran_due_day'] = (int) ($data['setoran_due_day'] ?: 10);
        }

        return $data;
    }

    /**
     * Simpan file KTP & NPWP ke storage/app/public/resellers/legal.
     * Hapus file lama saat di-replace. Return array partial untuk merge ke data.
     */
    private function handleLegalUploads(Request $request, ?Reseller $reseller): array
    {
        $out = [];
        foreach (['ktp_file', 'npwp_file'] as $field) {
            if (!$request->hasFile($field)) continue;
            // Hapus file lama
            if ($reseller?->$field) {
                try { \Storage::disk('public')->delete($reseller->$field); } catch (\Throwable) {}
            }
            $out[$field] = $this->storeUpload($request->file($field), 'resellers/legal');
        }
        return $out;
    }

    private function extractConfigs(Request $request): array
    {
        $pg = array_filter([
            'provider' => $request->input('pg_provider'),
            'api_key'  => $request->input('pg_api_key'),
            'secret'   => $request->input('pg_secret'),
        ], fn($v) => $v !== null && $v !== '');
        $wa = array_filter([
            'provider' => $request->input('wa_provider'),
            'token'    => $request->input('wa_token'),
            'sender'   => $request->input('wa_sender'),
        ], fn($v) => $v !== null && $v !== '');

        return [
            'payment_gateway_config'  => empty($pg) ? null : $pg,
            'whatsapp_gateway_config' => empty($wa) ? null : $wa,
        ];
    }

    private function syncCredentials(Reseller $reseller, Request $request): void
    {
        $username = trim((string) $request->input('login_username', ''));
        $password = (string) $request->input('login_password', '');

        if ($username === '' && !$reseller->user_id) {
            return; // tidak buat akun login
        }

        $user = $reseller->user;
        if (!$user && $username !== '') {
            $user = \App\Models\User::create([
                'name'      => $reseller->name,
                'username'  => $username,
                'email'     => $reseller->email ?: ($username . '@reseller.local'),
                'password'  => $password ?: \Illuminate\Support\Str::random(12),
                'is_active' => true,
            ]);
            $reseller->update(['user_id' => $user->id]);
        } elseif ($user) {
            $update = ['name' => $reseller->name];
            if ($username !== '') $update['username'] = $username;
            if ($password !== '') $update['password'] = $password;
            if ($reseller->email) $update['email']    = $reseller->email;
            $user->update($update);
        }

        if ($user && !$user->hasRole('Reseller')) {
            \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Reseller', 'guard_name' => 'web']);
            $user->assignRole('Reseller');
        }
    }

    public function resellerDestroy(\Illuminate\Http\Request $request, Reseller $reseller)
    {
        $force = $request->boolean('force');
        $count = $reseller->customers()->count();

        if ($count > 0 && !$force) {
            return back()->with('error',
                "Reseller {$reseller->name} masih punya {$count} pelanggan. " .
                "Pindahkan pelanggan dulu, atau pakai opsi 'Hapus Paksa' untuk lepas hubungan pelanggan dan tetap hapus reseller."
            );
        }

        try {
            $name = $reseller->name;

            \Illuminate\Support\Facades\DB::transaction(function () use ($reseller, $force) {
                if ($force) {
                    // Lepas customer dari reseller ini (FK ON DELETE SET NULL juga akan
                    // melakukan ini saat reseller dihapus, tapi explicit lebih aman).
                    \App\Models\Customer::where('reseller_id', $reseller->id)
                        ->update(['reseller_id' => null]);
                }
                $reseller->delete();
            });

            return back()->with('success', "Reseller {$name} dihapus" . ($force && $count > 0 ? " (& {$count} pelanggan dilepas)" : '') . '.');
        } catch (\Throwable $e) {
            \Log::warning('Reseller destroy failed', ['id' => $reseller->id, 'error' => $e->getMessage()]);
            return back()->with('error', 'Gagal hapus reseller: ' . $e->getMessage());
        }
    }

    public function resellerBulkDestroy(\Illuminate\Http\Request $request)
    {
        $ids   = array_filter((array) $request->input('ids', []), 'is_numeric');
        $force = $request->boolean('force');

        if (empty($ids)) {
            return back()->with('error', 'Pilih minimal satu reseller untuk dihapus.');
        }

        $resellers = Reseller::withCount('customers')->whereIn('id', $ids)->get();
        if ($resellers->isEmpty()) {
            return back()->with('error', 'Tidak ada reseller yang cocok untuk dihapus.');
        }

        $deleted = 0;
        $blocked = 0;
        $blockedNames = [];
        $failed = 0;
        $errors = [];

        foreach ($resellers as $r) {
            if ($r->customers_count > 0 && !$force) {
                $blocked++;
                $blockedNames[] = "{$r->name} ({$r->customers_count} plg)";
                continue;
            }
            try {
                $name = $r->name;
                \Illuminate\Support\Facades\DB::transaction(function () use ($r, $force) {
                    if ($force) {
                        \App\Models\Customer::where('reseller_id', $r->id)->update(['reseller_id' => null]);
                    }
                    $r->delete();
                });
                $deleted++;
            } catch (\Throwable $e) {
                $failed++;
                $errors[] = "{$r->name}: " . $e->getMessage();
                \Log::warning('Reseller bulk-destroy failed', ['id' => $r->id, 'error' => $e->getMessage()]);
            }
        }

        $msg = "{$deleted} reseller dihapus.";
        if ($blocked > 0) {
            $msg .= " {$blocked} dilewati karena masih punya pelanggan: " . implode(', ', array_slice($blockedNames, 0, 3));
            if ($blocked > 3) $msg .= ', dan ' . ($blocked - 3) . ' lainnya';
            $msg .= '. Pakai opsi Hapus Paksa untuk lepas pelanggan dan tetap hapus.';
        }
        if ($failed > 0) $msg .= " {$failed} gagal: " . implode('; ', array_slice($errors, 0, 2));

        return back()->with($deleted > 0 ? 'success' : 'error', $msg);
    }

    private function syncPackages(Reseller $reseller, array $packages): void
    {
        $sync = [];
        foreach ($packages as $row) {
            if (!empty($row['id'])) {
                $sync[(int) $row['id']] = ['price' => $row['price'] ?? null];
            }
        }
        $reseller->packages()->sync($sync);
    }

    // ── Pelanggan Reseller ────────────────────────────────────────────────────

    public function customers(Request $request)
    {
        $sr = safe_reseller_ids();
        $q = Customer::with(['package', 'reseller', 'zone'])
            ->whereNotNull('reseller_id')
            ->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))
            ->latest();

        if ($search = trim((string) $request->input('search', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_id', 'like', "%{$search}%")
                  ->orWhere('pppoe_username', 'like', "%{$search}%");
                $numOnly = preg_replace('/\D/', '', $search);
                if (strlen($numOnly) >= 5) {
                    foreach (Customer::phoneVariants($numOnly) as $v) {
                        $w->orWhere('whatsapp', 'like', "%{$v}%")
                          ->orWhere('phone', 'like', "%{$v}%");
                    }
                }
            });
        }
        if ($rid = $request->input('reseller_id'))     $q->where('reseller_id', $rid);
        if ($status = $request->input('status')) {
            if ($status === 'isolir') {
                $q->where('service_status', 'isolir');
            } else {
                $q->where('status', $status);
            }
        }
        if ($zoneId = $request->input('zone_id'))      $q->where('zone_id', $zoneId);
        if ($pkgId  = $request->input('package_id'))   $q->where('package_id', $pkgId);
        // Filter "data belum lengkap" — dropdown pilih field tertentu / 'any'
        if ($request->filled('incomplete')) $q->incomplete($request->input('incomplete'));
        // Filter widget dashboard kemitraan (free / join_month / off_month / isolir_month).
        \App\Http\Controllers\CustomerController::applyDashboardFilters($q, $request);

        $perPage         = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 10;
        $customers       = $q->paginate($perPage)->withQueryString();
        $zones           = \App\Models\Zone::active()->safeMode()->orderBy('name')->get();
        $packages        = \App\Models\Package::active()->orderBy('name')->get();
        $resellers       = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);
        // VLAN untuk dropdown Bulk Edit (di-scope ke reseller yang boleh dilihat).
        $vlans           = \App\Models\Vlan::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))
                            ->orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);
        $allAddons       = \App\Models\Addon::orderBy('sort_order')->orderBy('name')->get()->keyBy('id');
        $mikrotikDevices = \App\Models\MikrotikDevice::where('is_active', true)->orderBy('name')->get(['id', 'name', 'host']);

        $base = Customer::whereNotNull('reseller_id')->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr));
        $stats = [
            'active'          => (clone $base)->where('status', 'active')->count(),
            'suspended'       => (clone $base)->where('service_status', 'isolir')->count(),
            'off_sementara'   => (clone $base)->where('status', 'off_sementara')->count(),
            'inactive'        => (clone $base)->where('status', 'inactive')->count(),
            'incomplete'      => (clone $base)->incomplete()->count(),
        ];

        $mikrotikDevices = \App\Models\MikrotikDevice::orderBy('name')->get(['id', 'name', 'host']);

        $regionals = collect(); // Regional khusus pelanggan ISP — tidak dipakai di portal kemitraan.

        return view('customers.index', compact('customers', 'zones', 'packages', 'regionals', 'stats', 'resellers', 'allAddons', 'mikrotikDevices', 'vlans') + [
            'kemitraanMode' => true,
        ]);
    }

    /**
     * Export Excel daftar pelanggan RESELLER sesuai filter aktif di halaman
     * kemitraan/pelanggan (search, reseller, status, zona, paket, belum lengkap).
     */
    public function customersExport(Request $request)
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $sr = safe_reseller_ids();
        $q = Customer::with(['package', 'reseller', 'zone'])
            ->whereNotNull('reseller_id')
            ->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))
            ->latest();

        if ($search = trim((string) $request->input('search', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_id', 'like', "%{$search}%")
                  ->orWhere('pppoe_username', 'like', "%{$search}%");
                $numOnly = preg_replace('/\D/', '', $search);
                if (strlen($numOnly) >= 5) {
                    foreach (Customer::phoneVariants($numOnly) as $v) {
                        $w->orWhere('whatsapp', 'like', "%{$v}%")->orWhere('phone', 'like', "%{$v}%");
                    }
                }
            });
        }
        if ($rid = $request->input('reseller_id'))   $q->where('reseller_id', $rid);
        if ($status = $request->input('status')) {
            $status === 'isolir' ? $q->where('service_status', 'isolir') : $q->where('status', $status);
        }
        if ($zoneId = $request->input('zone_id'))    $q->where('zone_id', $zoneId);
        if ($pkgId  = $request->input('package_id')) $q->where('package_id', $pkgId);
        if ($request->filled('incomplete')) $q->incomplete($request->input('incomplete'));
        // Filter widget dashboard kemitraan (free / join_month / off_month / isolir_month).
        \App\Http\Controllers\CustomerController::applyDashboardFilters($q, $request);

        $total = (clone $q)->count();
        $fileName = 'pelanggan-reseller-' . now()->format('Ymd-Hi') . '.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\CustomerExport($q, 'Daftar Pelanggan Reseller', true, $total),
            $fileName
        );
    }

    /**
     * Form tambah pelanggan untuk reseller tertentu (dari halaman /kemitraan/pelanggan).
     * Reseller di-lock dari URL — admin tidak bisa ganti di form.
     * Submit ke route `customers.store` (CustomerController@store) — logic reuse.
     */
    public function customerCreate(Reseller $reseller)
    {
        $lockedReseller = $reseller;

        // Paket yang dapat ditawarkan reseller ini: paket official admin (is_official)
        // + paket milik reseller sendiri. Sama persis dengan yang dilihat reseller di portalnya.
        $officialPackages = Package::whereNull('reseller_id')->where('is_official', true)->where('is_active', true)->get();
        $ownPackages      = Package::where('reseller_id', $reseller->id)->where('is_active', true)->get();
        $packages         = $officialPackages->merge($ownPackages)->unique('id')->sortBy('price')->values();

        // Semua resource lain di-scope HANYA milik reseller terpilih.
        $zones           = \App\Models\Zone::where('reseller_id', $reseller->id)->where('is_active', true)->orderBy('name')->get();
        $oltDevices      = \App\Models\OltDevice::where('reseller_id', $reseller->id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'device_type']);
        $mikrotikDevices = \App\Models\MikrotikDevice::where('reseller_id', $reseller->id)->where('is_active', true)->orderBy('name')->get();
        $odps            = \App\Models\Odp::with('zone')->withCount('customers')
                            ->where('reseller_id', $reseller->id)->where('is_active', true)->orderBy('name')->get();
        $vlans           = \App\Models\Vlan::where('reseller_id', $reseller->id)->orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);
        $addons          = \App\Models\Addon::active()->where('reseller_id', $reseller->id)->orderBy('sort_order')->orderBy('name')->get();

        $resellers       = collect(); // tidak dipakai (reseller terkunci), disediakan agar blade aman
        $packagePivotMap = [];        // idem — tidak ada filter client-side di halaman ini

        $prospectData = ['reseller_id' => $reseller->id];
        $generatedId  = Customer::generateId();
        $pppoe        = Customer::generatePppoe($generatedId, $reseller->id);
        $addonsList   = $addons->map(fn ($a) => [
            'id'          => $a->id,
            'name'        => $a->name,
            'description' => $a->description,
            'price'       => number_format($a->price, 0, ',', '.'),
        ])->values();

        return view('kemitraan.customer-create', compact(
            'lockedReseller', 'packages', 'resellers', 'packagePivotMap',
            'zones', 'oltDevices', 'mikrotikDevices', 'pppoe', 'generatedId',
            'odps', 'vlans', 'prospectData', 'addons', 'addonsList'
        ));
    }

    public function customerShow(Customer $customer)
    {
        abort_if(!$customer->reseller_id, 404);
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($customer->reseller_id, $sr), 404);
        $customer->load(['package', 'zone', 'oltDevice', 'odp', 'mikrotikDevice', 'usage', 'reseller']);
        $pointsHistory       = $customer->points()->with('invoice')->latest()->take(20)->get();
        $invoices            = $customer->invoices()->with('package')->latest()->limit(12)->get();
        $payments            = $customer->payments()->with('invoice')->latest()->limit(10)->get();
        $oltDevices          = \App\Models\OltDevice::active()->orderBy('name')->get(['id','name','device_type']);
        $mikrotikDevices     = \App\Models\MikrotikDevice::orderBy('name')->get(['id','name','host']);
        $odps                = \App\Models\Odp::with('zone')->withCount('customers')->orderBy('name')->get();
        // Hanya kategori gudang utama — kategori milik gudang reseller jangan ikut (sama seperti CustomerController::show)
        $inventoryCategories = \App\Models\InventoryCategory::active()->whereNull('reseller_id')->orderBy('name')->get(['id','name']);
        $installationTicket  = \App\Models\Ticket::where('type', 'pemasangan')
                                    ->where('customer_id', $customer->id)
                                    ->with(['technicians', 'prospect'])
                                    ->latest()->first();
        $customerAddons = !empty($customer->addon_ids)
            ? \App\Models\Addon::whereIn('id', $customer->addon_ids)->orderBy('sort_order')->orderBy('name')->get()
            : collect();
        // VLAN list untuk dropdown + lookup nama (sama seperti CustomerController::show)
        $vlans    = \App\Models\Vlan::orderBy('vlan_id')->get(['id', 'vlan_id', 'name']);
        $vlanName = $customer->vlan !== null && $customer->vlan !== ''
            ? $vlans->firstWhere('vlan_id', $customer->vlan)?->name
            : null;
        return view('customers.show', compact(
            'customer', 'invoices', 'payments', 'oltDevices', 'mikrotikDevices',
            'odps', 'inventoryCategories', 'installationTicket', 'pointsHistory',
            'customerAddons', 'vlans', 'vlanName'
        ) + ['kemitraanMode' => true]);
    }

    /**
     * Laporan Invoice Reseller — total/lunas/belum lunas per reseller + grafik bulanan
     * + breakdown jenis pembayaran. Bisa difilter per reseller.
     */
    public function invoiceReport(Request $request)
    {
        $defaultMonth = now()->format('Y-m');
        $monthFrom    = $request->input('month_from', $defaultMonth);
        $monthTo      = $request->input('month_to',   $defaultMonth);
        $resellerId   = $request->input('reseller_id') ?: null;

        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m', $monthFrom)->startOfMonth();
            $end   = \Carbon\Carbon::createFromFormat('Y-m', $monthTo)->endOfMonth();
            if ($start->gt($end)) { [$start, $end] = [$end->copy()->startOfMonth(), $start->copy()->endOfMonth()]; }
        } catch (\Throwable) {
            $monthFrom = $monthTo = $defaultMonth;
            $start = now()->startOfMonth();
            $end   = now()->endOfMonth();
        }

        $sr        = safe_reseller_ids();
        $resellers = Reseller::safeMode()->orderBy('name')->get(['id','name']);

        // List reseller yang dihitung (semua atau spesifik)
        $resellerList = $resellerId
            ? $resellers->where('id', (int) $resellerId)->values()
            : $resellers;

        // Per-reseller aggregation
        $rows = [];
        foreach ($resellerList as $r) {
            $base = \App\Models\Invoice::whereHas('customer', fn($q) => $q->where('reseller_id', $r->id))
                ->where('period_start', '>=', $start->toDateString())
                ->where('period_start', '<=', $end->toDateString());

            $total        = (clone $base)->count();
            $totalAmount  = (clone $base)->sum('total_amount');
            $paid         = (clone $base)->where('status', 'paid')->count();
            $paidAmount   = (clone $base)->where('status', 'paid')->sum('total_amount');
            $unpaid       = (clone $base)->whereIn('status', ['unpaid','overdue','partial'])->count();
            $unpaidAmount = (clone $base)->whereIn('status', ['unpaid','overdue','partial'])->sum('total_amount');

            $rows[] = [
                'id'             => $r->id,
                'name'           => $r->name,
                'total'          => $total,
                'total_amount'   => (float) $totalAmount,
                'paid'           => $paid,
                'paid_amount'    => (float) $paidAmount,
                'unpaid'         => $unpaid,
                'unpaid_amount'  => (float) $unpaidAmount,
                'paid_pct'       => $total > 0 ? round(($paid / $total) * 100, 1) : 0,
            ];
        }

        // Total pemasukan mitra (tagihan & lunas) hanya untuk Developer — role lain hanya jumlah invoice.
        $canSeeRevenue = can_see_mitra_revenue();

        // Sort: terbesar paid_amount duluan (tanpa akses pemasukan: jumlah invoice lunas terbanyak)
        $sortKey = $canSeeRevenue ? 'paid_amount' : 'paid';
        usort($rows, fn($a, $b) => $b[$sortKey] <=> $a[$sortKey]);
        if (!$canSeeRevenue) {
            foreach ($rows as &$row) { $row['total_amount'] = null; $row['paid_amount'] = null; }
            unset($row);
        }

        // Totals
        $stats = [
            'total'          => array_sum(array_column($rows, 'total')),
            'total_amount'   => array_sum(array_column($rows, 'total_amount')),
            'paid'           => array_sum(array_column($rows, 'paid')),
            'paid_amount'    => array_sum(array_column($rows, 'paid_amount')),
            'unpaid'         => array_sum(array_column($rows, 'unpaid')),
            'unpaid_amount'  => array_sum(array_column($rows, 'unpaid_amount')),
        ];
        $stats['paid_pct'] = $stats['total'] > 0 ? round(($stats['paid'] / $stats['total']) * 100, 1) : 0;
        if (!$canSeeRevenue) { $stats['total_amount'] = null; $stats['paid_amount'] = null; }

        // Breakdown jenis pembayaran — dari tabel payments di periode terpilih
        $resellerIdsScope = $resellerList->pluck('id')->all();
        $methodLabels = [
            'cash'     => 'Tunai',
            'transfer' => 'Transfer Bank',
            'doku'     => 'DOKU',
            'midtrans' => 'Midtrans',
            'xendit'   => 'Xendit',
        ];
        $paymentsByMethod = \App\Models\Payment::query()
            ->whereHas('invoice.customer', fn($q) => $q->whereIn('reseller_id', $resellerIdsScope))
            ->where('paid_at', '>=', $start->toDateTimeString())
            ->where('paid_at', '<=', $end->copy()->endOfDay()->toDateTimeString())
            ->selectRaw('COALESCE(method, "lainnya") as method, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('method')
            ->get()
            ->map(fn($p) => [
                'method' => $p->method,
                'label'  => $methodLabels[$p->method] ?? ucfirst($p->method ?: 'Lainnya'),
                'count'  => (int) $p->count,
                'total'  => (float) $p->total,
            ])
            ->sortByDesc('total')
            ->values()
            ->all();
        $paymentsTotal = array_sum(array_column($paymentsByMethod, 'total'));
        if (!$canSeeRevenue) {
            // Pembayaran diterima = pemasukan mitra → kirim jumlah transaksi saja.
            $paymentsByMethod = collect($paymentsByMethod)->sortByDesc('count')->values()
                ->map(fn ($p) => array_merge($p, ['total' => null]))->all();
            $paymentsTotal = null;
        }

        // Grafik bulanan (12 bulan terakhir) — invoice per bulan, paid vs unpaid
        // Honor reseller filter
        $chartStart = now()->subMonths(11)->startOfMonth();
        $monthlyData = [];
        for ($i = 0; $i < 12; $i++) {
            $m         = $chartStart->copy()->addMonths($i);
            $monthStart = $m->copy()->startOfMonth()->toDateString();
            $monthEnd   = $m->copy()->endOfMonth()->toDateString();

            $bm = \App\Models\Invoice::whereHas('customer', function ($q) use ($resellerId) {
                    $q->whereNotNull('reseller_id');
                    if ($resellerId) $q->where('reseller_id', (int) $resellerId);
                })
                ->where('period_start', '>=', $monthStart)
                ->where('period_start', '<=', $monthEnd);

            $monthlyData[] = $canSeeRevenue ? [
                'label'         => $m->isoFormat('MMM YY'),
                'paid_amount'   => (float) (clone $bm)->where('status', 'paid')->sum('total_amount'),
                'unpaid_amount' => (float) (clone $bm)->whereIn('status', ['unpaid','overdue','partial'])->sum('total_amount'),
                'total'         => (clone $bm)->count(),
            ] : [
                // Tanpa akses pemasukan mitra: grafik memakai jumlah invoice, bukan nominal.
                'label'         => $m->isoFormat('MMM YY'),
                'paid_amount'   => (clone $bm)->where('status', 'paid')->count(),
                'unpaid_amount' => (clone $bm)->whereIn('status', ['unpaid','overdue','partial'])->count(),
                'total'         => (clone $bm)->count(),
            ];
        }

        return view('kemitraan.invoice-report', compact(
            'rows', 'stats', 'monthlyData', 'monthFrom', 'monthTo', 'resellers',
            'resellerId', 'paymentsByMethod', 'paymentsTotal', 'canSeeRevenue'
        ));
    }

    /**
     * Rekap pelanggan FREE (paket gratis, harga 0) — milik ISP/admin maupun reseller.
     * Filter scope: 'admin' (ISP saja), id reseller tertentu, atau semua.
     */
    public function freeCustomerReport(Request $request)
    {
        $scope  = (string) $request->input('reseller_id', ''); // '' atau id reseller
        $search = trim((string) $request->input('search', ''));

        $resellers = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);

        // Base: pelanggan FREE (paket harga 0) milik reseller saja — pelanggan ISP/admin
        // punya laporannya sendiri di menu Laporan admin.
        $base = Customer::whereNotNull('reseller_id')
            ->whereHas('package', fn ($q) => $q->where('price', 0));

        // Rekap per reseller — sebelum filter scope/search supaya kartu rekap tetap utuh.
        $grouped = (clone $base)
            ->selectRaw('reseller_id, COUNT(*) AS total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS active', ['active'])
            ->groupBy('reseller_id')
            ->get()
            ->keyBy('reseller_id');

        $recap = [];
        foreach ($resellers as $r) {
            $g = $grouped->get($r->id);
            $recap[] = [
                'key'    => (string) $r->id,
                'name'   => $r->name,
                'total'  => (int) ($g->total ?? 0),
                'active' => (int) ($g->active ?? 0),
            ];
        }

        $stats = [
            'total'  => array_sum(array_column($recap, 'total')),
            'active' => array_sum(array_column($recap, 'active')),
        ];

        // Detail list (terfilter scope + search)
        $list = (clone $base)->with(['package:id,name,price', 'reseller:id,name', 'zone:id,name']);
        if ($scope !== '') {
            $list->where('reseller_id', (int) $scope);
        }
        if ($search) {
            $list->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_id', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%");
            });
        }

        $customers = $list->orderBy('name')->paginate(25)->withQueryString();

        return view('kemitraan.free-customer-report', compact(
            'recap', 'stats', 'customers', 'resellers', 'scope', 'search'
        ));
    }

    public function commissionReport(Request $request)
    {
        // Seluruh laporan berisi pemasukan & komisi mitra → hanya Developer.
        if (!can_see_mitra_revenue()) {
            return view('kemitraan.revenue-locked', ['title' => 'Laporan Bagi Hasil']);
        }
        $defaultMonth = now()->format('Y-m');
        $monthFrom = $request->input('month_from', $defaultMonth);
        $monthTo   = $request->input('month_to',   $defaultMonth);

        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m', $monthFrom)->startOfMonth();
            $end   = \Carbon\Carbon::createFromFormat('Y-m', $monthTo)->endOfMonth();
            if ($start->gt($end)) { [$start, $end] = [$end->copy()->startOfMonth(), $start->copy()->endOfMonth()]; }
        } catch (\Throwable) {
            $monthFrom = $monthTo = $defaultMonth;
            $start = now()->startOfMonth();
            $end   = now()->endOfMonth();
        }

        $ppnPercent    = 11;
        $pph21Percent  = (float) setting('pph21_percent', 2.5);
        $allDeductions = CommissionDeduction::active()->orderBy('sort_order')->orderBy('id')->get();

        $resellerId = $request->input('reseller_id');
        $resellers  = Reseller::with(['deductions'])->safeMode()->orderBy('name')
            ->when($resellerId, fn($q) => $q->where('id', $resellerId))
            ->get();
        $allResellers = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);

        $rows = $resellers->map(function ($reseller) use ($start, $end, $pph21Percent, $allDeductions) {
            $invoiceBase = Invoice::where('status', 'paid')
                ->whereHas('customer', fn($q) => $q->where('reseller_id', $reseller->id))
                ->whereBetween('paid_at', [$start, $end]);
            \App\Support\ResellerSetoran::scopePaidInMode($invoiceBase, $reseller, Reseller::MODE_BAGI_HASIL);

            $invoiceCount = (clone $invoiceBase)->count();
            $revenue      = (float) (clone $invoiceBase)->sum(DB::raw('total_amount - COALESCE(admin_fee, 0)'));

            $resellerDedIds = $reseller->deductions->pluck('id')->all();
            $appliedDeds    = $allDeductions->whereIn('id', $resellerDedIds);
            $bd             = \App\Support\ResellerRevenue::breakdown($revenue, $appliedDeds);

            // Lookup per-id agar view bisa render kolom tiap deduction.
            $deductionAmounts = [];
            $bebanById = collect($bd['beban_lines'])->keyBy('id');
            foreach ($allDeductions as $ded) {
                $deductionAmounts[$ded->id] = in_array($ded->id, $resellerDedIds)
                    ? (float) ($bebanById[$ded->id]['amount'] ?? 0)
                    : null;
            }

            $netAfterDeduction = $bd['net'];
            $pph21Amount       = round($netAfterDeduction * $pph21Percent / 100, 2);
            $finalNet          = max(0, $netAfterDeduction - $pph21Amount);

            $withdrawals = ResellerWithdrawal::where('reseller_id', $reseller->id)
                ->where('status', 'completed')
                ->whereBetween('approved_at', [$start, $end])
                ->orderBy('approved_at')
                ->get(['id', 'amount', 'approved_at', 'notes']);

            return (object) [
                'id'                  => $reseller->id,
                'name'                => $reseller->name,
                'is_active'           => $reseller->is_active,
                'invoice_count'       => $invoiceCount,
                'revenue'             => $revenue,
                'ppn_amount'          => $bd['ppn'],
                'after_ppn'           => $bd['after_ppn'],
                'gov_total'           => $bd['gov_total'],
                'gov_lines'           => $bd['gov_lines'],
                'after_gov'           => $bd['after_gov'],
                'deduction_amounts'   => $deductionAmounts,
                'total_deduction'     => $bd['beban_total'],
                'net_after_deduction' => $netAfterDeduction,
                'pph21_amount'        => $pph21Amount,
                'final_net'           => $finalNet,
                'withdrawals'         => $withdrawals,
                'total_withdrawn'     => $withdrawals->sum('amount'),
            ];
        });

        $totals = [
            'invoices'            => $rows->sum('invoice_count'),
            'revenue'             => $rows->sum('revenue'),
            'ppn'                 => $rows->sum('ppn_amount'),
            'after_ppn'           => $rows->sum('after_ppn'),
            'gov_total'           => $rows->sum('gov_total'),
            'after_gov'           => $rows->sum('after_gov'),
            'total_deduction'     => $rows->sum('total_deduction'),
            'net_after_deduction' => $rows->sum('net_after_deduction'),
            'pph21'               => $rows->sum('pph21_amount'),
            'final_net'           => $rows->sum('final_net'),
            'total_withdrawn'     => $rows->sum('total_withdrawn'),
        ];

        $govDeductions = \App\Support\ResellerRevenue::GOV_DEDUCTIONS;
        return view('kemitraan.commission-report', compact(
            'rows', 'totals', 'start', 'end',
            'monthFrom', 'monthTo',
            'allDeductions', 'ppnPercent', 'pph21Percent', 'govDeductions',
            'allResellers', 'resellerId'
        ));
    }

    /**
     * Laporan Pendapatan — ringkasan bagi hasil dari sudut pandang Pandawa.
     *
     * Air terjun (per reseller, dijumlah jadi total):
     *   Total Pendapatan Reseller (bruto invoice lunas)
     *     − Potongan Pajak  (PPN 11% + beban pemerintah USO/BHP/PPh25)
     *     − PPh 21          (dipotong dari komisi reseller saat pencairan)
     *     − Bagian Reseller (komisi bersih setelah PPh 21 yang diterima reseller)
     *     = Hasil Bersih ke Pandawa (beban reseller / commission deductions)
     *
     * Identitas: Pendapatan = Pajak + PPh21 + Bagian Reseller + Hasil ke Pandawa.
     */
    public function revenueReport(Request $request)
    {
        // Seluruh laporan berisi pemasukan mitra → hanya Developer.
        if (!can_see_mitra_revenue()) {
            return view('kemitraan.revenue-locked', ['title' => 'Laporan Pendapatan']);
        }
        $defaultMonth = now()->format('Y-m');
        $monthFrom = $request->input('month_from', $defaultMonth);
        $monthTo   = $request->input('month_to',   $defaultMonth);

        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m', $monthFrom)->startOfMonth();
            $end   = \Carbon\Carbon::createFromFormat('Y-m', $monthTo)->endOfMonth();
            if ($start->gt($end)) { [$start, $end] = [$end->copy()->startOfMonth(), $start->copy()->endOfMonth()]; }
        } catch (\Throwable) {
            $monthFrom = $monthTo = $defaultMonth;
            $start = now()->startOfMonth();
            $end   = now()->endOfMonth();
        }

        $pph21Percent  = (float) setting('pph21_percent', 2.5);
        $allDeductions = CommissionDeduction::active()->orderBy('sort_order')->orderBy('id')->get();

        $resellerId   = $request->input('reseller_id');
        $resellers    = Reseller::with(['deductions'])->safeMode()->orderBy('name')
            ->when($resellerId, fn($q) => $q->where('id', $resellerId))
            ->get();
        $allResellers = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);

        $rows = $resellers->map(function ($reseller) use ($start, $end, $pph21Percent, $allDeductions) {
            $invoiceBase = Invoice::where('status', 'paid')
                ->whereHas('customer', fn($q) => $q->where('reseller_id', $reseller->id))
                ->whereBetween('paid_at', [$start, $end]);
            \App\Support\ResellerSetoran::scopePaidInMode($invoiceBase, $reseller, Reseller::MODE_BAGI_HASIL);

            $invoiceCount = (clone $invoiceBase)->count();
            $revenue      = (float) (clone $invoiceBase)->sum(DB::raw('total_amount - COALESCE(admin_fee, 0)'));

            $resellerDedIds = $reseller->deductions->pluck('id')->all();
            $appliedDeds    = $allDeductions->whereIn('id', $resellerDedIds);
            $bd             = \App\Support\ResellerRevenue::breakdown($revenue, $appliedDeds);

            $netAfterDeduction = $bd['net'];                                        // komisi bersih sebelum PPh 21
            $pph21Amount       = round($netAfterDeduction * $pph21Percent / 100, 2);
            $resellerShare     = max(0, $netAfterDeduction - $pph21Amount);         // bagian reseller
            $taxTotal          = $bd['ppn'] + $bd['gov_total'];                     // potongan pajak
            $pandawaNet        = $bd['beban_total'];                                // hasil bersih ke Pandawa

            return (object) [
                'id'             => $reseller->id,
                'name'           => $reseller->name,
                'is_active'      => $reseller->is_active,
                'invoice_count'  => $invoiceCount,
                'revenue'        => $revenue,
                'tax_total'      => $taxTotal,
                'pph21_amount'   => $pph21Amount,
                'reseller_share' => $resellerShare,
                'pandawa_net'    => $pandawaNet,
            ];
        })->sortByDesc('pandawa_net')->values();

        $totals = [
            'resellers'      => $rows->where('invoice_count', '>', 0)->count(),
            'invoices'       => $rows->sum('invoice_count'),
            'revenue'        => $rows->sum('revenue'),
            'tax_total'      => $rows->sum('tax_total'),
            'pph21'          => $rows->sum('pph21_amount'),
            'reseller_share' => $rows->sum('reseller_share'),
            'pandawa_net'    => $rows->sum('pandawa_net'),
        ];

        return view('kemitraan.revenue-report', compact(
            'rows', 'totals', 'start', 'end',
            'monthFrom', 'monthTo', 'pph21Percent',
            'allResellers', 'resellerId'
        ));
    }

    public function bulkGenerateInvoices(Request $request)
    {
        $data = $request->validate([
            'month'        => 'required|regex:/^\d{4}-\d{2}$/',
            'reseller_id'  => 'nullable|exists:resellers,id',
            'invoice_date' => 'nullable|date',
            'send_wa'      => 'nullable|boolean',
        ]);

        $resellerId = $data['reseller_id'] ?? null;
        $sendWa     = (bool) ($data['send_wa'] ?? true);

        $service = app(\App\Services\InvoiceService::class);
        $count   = $service->bulkGenerate(
            $data['month'],
            $data['invoice_date'] ?? null,
            $resellerId,
            false,
            $sendWa
        );

        $label = $resellerId
            ? Reseller::find($resellerId)?->name ?? 'reseller terpilih'
            : 'semua reseller';

        $waInfo = $sendWa ? ' Notifikasi WA dikirim di latar belakang.' : ' (tanpa kirim WA)';
        $skipInfo = $service->skippedOverdueCount > 0
            ? " {$service->skippedOverdueCount} pelanggan dilewati karena masih ada tagihan jatuh tempo (belum lunas)."
            : '';
        $joinInfo = $service->skippedNewJoinCount > 0
            ? " {$service->skippedNewJoinCount} pelanggan dilewati karena baru bergabung bulan ini."
            : '';

        return back()->with('success', "{$count} invoice berhasil dibuat untuk {$label} bulan {$data['month']}.{$skipInfo}{$joinInfo}{$waInfo}");
    }

    /**
     * Export Excel tagihan reseller sesuai filter aktif di halaman Kemitraan ›
     * Tagihan — search, reseller, status, month, year, zona, metode bayar.
     */
    public function invoicesExport(Request $request)
    {
        // Export memuat nominal terbayar seluruh pelanggan reseller (= pemasukan mitra) → hanya Developer.
        if (!can_see_mitra_revenue()) {
            $msg = 'Export tagihan reseller berisi pemasukan mitra dan hanya dapat diakses oleh Developer.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg], 403);
            }
            return redirect()->back(fallback: route('kemitraan.invoices'))->with('error', $msg);
        }
        // Export ribuan baris → PhpSpreadsheet butuh memori besar sesaat.
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $month = $request->has('month') ? ($request->month ?: null) : null;
        $year  = $request->has('year')  ? ($request->year  ?: null) : null;

        $sr2 = safe_reseller_ids();
        $q = Invoice::with(['customer.reseller', 'customer.zone', 'package'])
            ->whereHas('customer', fn ($c) => $c->whereNotNull('reseller_id')
                ->when($sr2 !== null, fn($q) => $q->whereIn('reseller_id', $sr2)))
            ->latest();

        if ($search = trim((string) $request->input('search', ''))) {
            $numOnly = preg_replace('/\D/', '', $search);
            $q->where(function ($w) use ($search, $numOnly) {
                $w->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', function ($c) use ($search, $numOnly) {
                      $c->where('name', 'like', "%{$search}%")->orWhere('customer_id', 'like', "%{$search}%");
                      if (strlen($numOnly) >= 5) {
                          foreach (Customer::phoneVariants($numOnly) as $v) {
                              $c->orWhere('whatsapp', 'like', "%{$v}%")->orWhere('phone', 'like', "%{$v}%");
                          }
                      }
                  });
            });
        }
        if ($rid = $request->input('reseller_id')) $q->whereHas('customer', fn($c) => $c->where('reseller_id', $rid));
        if ($status = $request->input('status')) {
            \App\Http\Controllers\InvoiceController::applyStatusFilter($q, (string) $status);
        }
        // manual=0/1 (opsional, dari widget dashboard kemitraan yg mengecualikan invoice manual).
        if (in_array((string) $request->input('manual'), ['0', '1'], true)) {
            $q->where('is_manual', $request->input('manual') === '1');
        }
        if ($month)  $q->whereMonth('period_start', $month);
        if ($year)   $q->whereYear('period_start', $year);
        if ($zoneId = $request->input('zone_id')) $q->whereHas('customer', fn($c) => $c->where('zone_id', $zoneId));
        if ($pm = $request->input('payment_method')) {
            if ($pm === '_none') {
                $q->where(fn($w) => $w->whereNull('payment_method')->orWhere('payment_method', ''));
            } else {
                $q->where('payment_method', $pm);
            }
        }

        $total = (clone $q)->count();
        if ($month && $year)      $periodLabel = \Carbon\Carbon::create($year, $month, 1)->locale('id')->isoFormat('MMMM YYYY');
        elseif ($year)            $periodLabel = 'Tahun ' . $year;
        elseif ($month)           $periodLabel = \Carbon\Carbon::create(now()->year, $month, 1)->locale('id')->isoFormat('MMMM');
        else                      $periodLabel = 'Semua Periode';

        $fileName = 'tagihan-reseller-' . str_replace([' ', '/'], '-', strtolower($periodLabel)) . '.xlsx';
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\InvoiceExport($q, 'Tagihan Reseller', $periodLabel, true, $total),
            $fileName
        );
    }

    public function invoices(Request $request)
    {
        // Default kunjungan pertama (tanpa param) → bulan ini. Param ADA tapi kosong
        // (user pilih "Semua") → null. Berlaku utk daftar & kartu (keduanya pakai $month/$year).
        $month = $request->has('month') ? ($request->month ?: null) : now()->month;
        $year  = $request->has('year')  ? ($request->year  ?: null) : now()->year;

        $sr2 = safe_reseller_ids();
        $q = Invoice::with(['customer.reseller', 'package', 'payments'])
            ->whereHas('customer', fn ($c) => $c->whereNotNull('reseller_id')
                ->when($sr2 !== null, fn($q) => $q->whereIn('reseller_id', $sr2)))
            ->latest();

        if ($search = trim((string) $request->input('search', ''))) {
            $numOnly = preg_replace('/\D/', '', $search);
            $q->where(function ($w) use ($search, $numOnly) {
                $w->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', function ($c) use ($search, $numOnly) {
                      $c->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_id', 'like', "%{$search}%");
                      if (strlen($numOnly) >= 5) {
                          foreach (Customer::phoneVariants($numOnly) as $v) {
                              $c->orWhere('whatsapp', 'like', "%{$v}%")
                                ->orWhere('phone', 'like', "%{$v}%");
                          }
                      }
                  });
            });
        }
        if ($rid = $request->input('reseller_id')) {
            $q->whereHas('customer', fn($c) => $c->where('reseller_id', $rid));
        }
        if ($status = $request->input('status')) {
            \App\Http\Controllers\InvoiceController::applyStatusFilter($q, (string) $status);
        }
        // manual=0/1 (opsional, dari widget dashboard kemitraan yg mengecualikan invoice manual).
        if (in_array((string) $request->input('manual'), ['0', '1'], true)) {
            $q->where('is_manual', $request->input('manual') === '1');
        }
        if ($month)  $q->whereMonth('period_start', $month);
        if ($year)   $q->whereYear('period_start', $year);
        if ($zoneId = $request->input('zone_id')) {
            $q->whereHas('customer', fn($c) => $c->where('zone_id', $zoneId));
        }
        // Filter berdasarkan metode pembayaran (sama dengan halaman invoice bulanan)
        if ($pm = $request->input('payment_method')) {
            if ($pm === '_none') {
                $q->where(fn($w) => $w->whereNull('payment_method')->orWhere('payment_method', ''));
            } else {
                $q->where('payment_method', $pm);
            }
        }

        $zones    = \App\Models\Zone::safeMode()->orderBy('name')->get();
        $paymentMethods = $this->kemitraanPaymentMethodOptions();
        $perPage  = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 10;
        $invoices = $q->paginate($perPage)->appends(array_merge(
            $request->only(['search', 'status', 'zone_id', 'reseller_id', 'payment_method', 'per_page', 'manual']),
            ['month' => $month ?? '', 'year' => $year ?? '']
        ));

        $base = Invoice::query()->whereHas('customer', fn ($c) => $c->whereNotNull('reseller_id')
            ->when($sr2 !== null, fn($q) => $q->whereIn('reseller_id', $sr2)));
        if ($month)  $base->whereMonth('period_start', $month);
        if ($year)   $base->whereYear('period_start', $year);
        if ($request->zone_id) $base->whereHas('customer', fn($c) => $c->where('zone_id', $request->zone_id));

        $overdueBase = (clone $base)->whereIn('status', ['unpaid','overdue','partial'])
            ->where('due_date','<', today())
            ->where(fn($q)=>$q->whereNull('pending_due_date')->orWhere('pending_due_date','<', today()));
        $pendingBase = (clone $base)->whereIn('status', ['unpaid','overdue','partial'])
            ->whereNotNull('pending_due_date')->where('pending_due_date','>=', today());

        $stats = [
            'total'                  => (clone $base)->count(),
            'total_amount'           => (clone $base)->sum('total_amount'),
            'paid'                   => (clone $base)->where('status', 'paid')->count(),
            'unpaid'                 => (clone $base)->whereIn('status', ['unpaid','overdue'])->count(),
            'overdue'                => (clone $overdueBase)->count(),
            'pending_due'            => (clone $pendingBase)->count(),
            'temporarily_off'        => (clone $base)->where('status', 'temporarily_off')->count(),
            'paid_amount'            => (clone $base)->where('status', 'paid')->sum('total_amount'),
            'unpaid_amount'          => (clone $base)->whereIn('status', ['unpaid','overdue'])->sum('total_amount'),
            'overdue_amount'         => (clone $overdueBase)->sum('total_amount'),
            'pending_due_amount'     => (clone $pendingBase)->sum('total_amount'),
            'temporarily_off_amount' => (clone $base)->where('status', 'temporarily_off')->sum('total_amount'),
        ];
        // Total tagihan & total lunas = pemasukan mitra → hanya Developer (jumlah invoice tetap tampil).
        $canSeeRevenue = can_see_mitra_revenue();
        if (!$canSeeRevenue) {
            $stats['total_amount'] = null;
            $stats['paid_amount']  = null;
        }

        $resellers = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);
        // Rekening aktif terdaftar — untuk modal "Terima Uang" titip (pilih cash/transfer).
        $bankAccounts = \App\Models\BankAccount::active()->orderBy('bank_type')->get();

        return view('invoices.index', compact('invoices', 'stats', 'zones', 'paymentMethods', 'month', 'year', 'resellers', 'bankAccounts') + [
            'kemitraanMode' => true,
            'hideMitraRevenue' => !$canSeeRevenue,
        ]);
    }

    /**
     * Build daftar metode pembayaran untuk dropdown filter di halaman tagihan reseller.
     * Distinct values dari invoice pelanggan reseller + label readable.
     */
    private function kemitraanPaymentMethodOptions(): array
    {
        $labels = [
            'cash'       => 'Cash',
            'transfer'   => 'Transfer Bank',
            'doku'       => 'DOKU Checkout',
            'qris'       => 'QRIS',
            'va_bca'     => 'VA BCA',
            'va_bni'     => 'VA BNI',
            'va_bri'     => 'VA BRI',
            'va_mandiri' => 'VA Mandiri',
            'va_cimb'    => 'VA CIMB',
            'va_permata' => 'VA Permata',
            'va_bsi'     => 'VA BSI',
            'checkout'   => 'Checkout',
        ];

        $distinct = Invoice::query()
            ->whereNotNull('payment_method')
            ->where('payment_method', '!=', '')
            ->whereHas('customer', fn($c) => $c->whereNotNull('reseller_id'))
            ->distinct()
            ->pluck('payment_method')
            ->sort()
            ->values();

        $options = [];
        foreach ($distinct as $val) {
            $options[] = [
                'value' => $val,
                'label' => $labels[$val] ?? ucfirst(str_replace('_', ' ', $val)),
            ];
        }
        return $options;
    }

    public function invoiceShow(\App\Models\Invoice $invoice)
    {
        $invoice->load('customer');
        if ($invoice->customer) { $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($invoice->customer->reseller_id, $sr ?? []), 404); }
        $invoice->load(['customer', 'package', 'items', 'payments.receivedBy']);
        $bankAccounts = \App\Models\BankAccount::active()->latest()->get();
        return view('invoices.show', compact('invoice', 'bankAccounts') + [
            'kemitraanMode' => true,
        ]);
    }

    public function resellerDeductionSync(Request $request, Reseller $reseller)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($reseller->id, $sr), 404);
        $ids = $request->input('deduction_ids', []);
        $reseller->deductions()->sync($ids);
        return back()->with('success', 'Beban biaya reseller berhasil disimpan.');
    }

    public function withdrawalStore(Request $request, Reseller $reseller)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($reseller->id, $sr), 404);
        $data = $request->validate([
            'amount' => 'required|numeric|min:1',
            'notes'  => 'nullable|string|max:500',
        ]);
        ResellerWithdrawal::create([
            'reseller_id' => $reseller->id,
            'amount'      => $data['amount'],
            'notes'       => $data['notes'] ?? null,
            'status'      => 'pending',
            'created_by'  => auth()->id(),
        ]);
        return back()->with('success', 'Permintaan pencairan berhasil dibuat.');
    }

    public function withdrawalUpdate(Request $request, Reseller $reseller, ResellerWithdrawal $withdrawal)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($reseller->id, $sr), 404);
        abort_if($withdrawal->reseller_id !== $reseller->id, 404);
        $request->validate([
            'status'      => 'required|in:completed,rejected,processing',
            'notes'       => 'nullable|string|max:500',
            'proof_image' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif,heic,heif,pdf|max:10240',
        ]);

        $data = [
            'status'      => $request->status,
            'notes'       => $request->notes ?? $withdrawal->notes,
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ];

        if ($request->hasFile('proof_image')) {
            $file = $request->file('proof_image');
            if ($file->getClientOriginalExtension() === 'pdf' || $file->getMimeType() === 'application/pdf') {
                $path = $file->store('withdrawals/proof', 'public');
            } else {
                $path = $this->storeUpload($file, 'withdrawals/proof');
            }
            $data['proof_image'] = $path;
        }

        $withdrawal->update($data);
        $label = match ($request->status) {
            'completed' => 'diselesaikan',
            'rejected'  => 'ditolak',
            'processing'=> 'diproses',
            default     => 'diperbarui',
        };
        return back()->with('success', "Pencairan berhasil $label.");
    }

    public function withdrawalDestroy(Reseller $reseller, ResellerWithdrawal $withdrawal)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($reseller->id, $sr), 404);
        abort_if($withdrawal->reseller_id !== $reseller->id, 404);
        abort_if($withdrawal->status === ResellerWithdrawal::STATUS_COMPLETED, 422,
            'Pencairan yang sudah selesai tidak dapat dihapus.');
        $withdrawal->delete();
        return back()->with('success', 'Pencairan dihapus.');
    }

    public function withdrawalKwitansi(Reseller $reseller, ResellerWithdrawal $withdrawal)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($reseller->id, $sr), 404);
        abort_if($withdrawal->reseller_id !== $reseller->id, 404);
        abort_if($withdrawal->status !== 'completed', 403, 'Kwitansi hanya tersedia untuk pencairan yang sudah selesai.');

        $file = $withdrawal->kwitansi_signed_file ?: $withdrawal->kwitansi_admin_file;
        if ($file && Storage::disk('public')->exists($file)) {
            return response()->file(Storage::disk('public')->path($file));
        }

        return view('reseller_portal.kwitansi-pencairan', ['r' => $reseller, 'withdrawal' => $withdrawal]);
    }

    public function withdrawalKwitansiPdf(Reseller $reseller, ResellerWithdrawal $withdrawal)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($reseller->id, $sr), 404);
        abort_if($withdrawal->reseller_id !== $reseller->id, 404);
        abort_if($withdrawal->status !== 'completed', 403, 'Kwitansi hanya tersedia untuk pencairan yang sudah selesai.');

        $file = $withdrawal->kwitansi_signed_file ?: $withdrawal->kwitansi_admin_file;
        if ($file && Storage::disk('public')->exists($file)) {
            $suffix   = $withdrawal->kwitansi_signed_file ? 'final' : 'admin';
            $filename = 'Kwitansi-Pencairan-' . str_pad($withdrawal->id, 4, '0', STR_PAD_LEFT) . '-' . $suffix . '.pdf';
            return response()->download(Storage::disk('public')->path($file), $filename);
        }

        $r   = $reseller;
        $pdf = Pdf::loadView('reseller_portal.kwitansi-pencairan-pdf', compact('r', 'withdrawal'))
                  ->setPaper('a4', 'portrait');

        $tglApprove = $withdrawal->approved_at
            ? \Carbon\Carbon::parse($withdrawal->approved_at)->format('mY')
            : $withdrawal->updated_at->format('mY');

        $filename = 'Kwitansi-Pencairan-' . str_pad($withdrawal->id, 4, '0', STR_PAD_LEFT) . '-' . $tglApprove . '.pdf';

        return $pdf->download($filename);
    }

    // ── Tiket Reseller (Gangguan & Pemasangan) ──────────────────────────────

    public function complaintTickets(Request $request)
    {
        $sr = safe_reseller_ids();
        $q = \App\Models\Ticket::with(['customer.package', 'customer.zone', 'reseller', 'complaintType', 'technicians', 'createdBy'])
            ->where(fn($w) => $w->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
            ->whereNotNull('reseller_id')
            ->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))
            ->latest();

        if ($search = trim((string) $request->input('search', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('ticket_number', 'like', "%{$search}%")
                  ->orWhere('title', 'like', "%{$search}%")
                  ->orWhereHas('customer', fn($c) => $c->where('name', 'like', "%{$search}%"));
            });
        }
        if ($rid = $request->input('reseller_id'))  $q->where('reseller_id', $rid);
        if ($status = $request->input('status'))    $q->where('status', $status);
        if ($prio = $request->input('priority'))    $q->where('priority', $prio);

        $perPage   = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 15;
        $tickets   = $q->paginate($perPage)->withQueryString();
        $resellers = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);

        $stats = [
            'total'       => \App\Models\Ticket::whereNotNull('reseller_id')
                                ->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))
                                ->where(fn($w) => $w->whereNull('type')->orWhere('type', '!=', 'pemasangan'))->count(),
            'open'        => \App\Models\Ticket::whereNotNull('reseller_id')
                                ->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))
                                ->where(fn($w) => $w->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
                                ->where('status', 'open')->count(),
            'in_progress' => \App\Models\Ticket::whereNotNull('reseller_id')
                                ->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))
                                ->where(fn($w) => $w->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
                                ->where('status', 'in_progress')->count(),
            'closed'      => \App\Models\Ticket::whereNotNull('reseller_id')
                                ->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))
                                ->where(fn($w) => $w->whereNull('type')->orWhere('type', '!=', 'pemasangan'))
                                ->where('status', 'closed')->count(),
        ];

        return view('kemitraan.complaint-tickets', compact('tickets', 'resellers', 'stats'));
    }

    public function installationTickets(Request $request)
    {
        $sr = safe_reseller_ids();
        $q = \App\Models\Ticket::with(['prospect.package', 'prospect.zone', 'reseller', 'technicians', 'createdBy'])
            ->where('type', 'pemasangan')
            ->whereNotNull('reseller_id')
            ->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))
            ->latest();

        if ($search = trim((string) $request->input('search', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('ticket_number', 'like', "%{$search}%")
                  ->orWhereHas('prospect', fn($p) => $p->where('name', 'like', "%{$search}%"));
            });
        }
        if ($rid = $request->input('reseller_id'))  $q->where('reseller_id', $rid);
        if ($status = $request->input('status'))    $q->where('status', $status);

        $perPage   = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 15;
        $tickets   = $q->paginate($perPage)->withQueryString();
        $resellers = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);

        $stats = [
            'total'   => \App\Models\Ticket::whereNotNull('reseller_id')->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('type', 'pemasangan')->count(),
            'open'    => \App\Models\Ticket::whereNotNull('reseller_id')->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('type', 'pemasangan')->where('status', 'open')->count(),
            'closed'  => \App\Models\Ticket::whereNotNull('reseller_id')->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('type', 'pemasangan')->whereNotNull('closed_at')->count(),
        ];

        return view('kemitraan.installation-tickets', compact('tickets', 'resellers', 'stats'));
    }

    // ── Pencairan Dana (semua reseller) ──────────────────────────────────────

    public function pencairanIndex(Request $request)
    {
        $sr = safe_reseller_ids();
        $q = ResellerWithdrawal::with('reseller')->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->latest();

        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }
        if ($search = trim((string) $request->input('q', ''))) {
            $q->whereHas('reseller', fn ($r) => $r->where('name', 'like', "%{$search}%")
                ->orWhere('owner_name', 'like', "%{$search}%"));
        }

        $withdrawals = $q->paginate(20)->withQueryString();

        $stats = [
            'pending'    => ResellerWithdrawal::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'pending')->count(),
            'processing' => ResellerWithdrawal::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'processing')->count(),
            'completed'  => ResellerWithdrawal::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'completed')->count(),
            'rejected'   => ResellerWithdrawal::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'rejected')->count(),
            'total'      => ResellerWithdrawal::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->count(),
        ];

        return view('kemitraan.pencairan', compact('withdrawals', 'stats'));
    }

    public function pencairanSurat(ResellerWithdrawal $withdrawal)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($withdrawal->reseller_id, $sr), 404);
        if ($withdrawal->surat_signed_file && Storage::disk('public')->exists($withdrawal->surat_signed_file)) {
            return response()->file(Storage::disk('public')->path($withdrawal->surat_signed_file));
        }
        $r = $withdrawal->reseller;
        return view('reseller_portal.surat-pencairan', compact('r', 'withdrawal'));
    }

    public function pencairanSuratPdf(ResellerWithdrawal $withdrawal)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($withdrawal->reseller_id, $sr), 404);
        if ($withdrawal->surat_signed_file && Storage::disk('public')->exists($withdrawal->surat_signed_file)) {
            $filename = 'Surat-Pengajuan-WD-' . str_pad($withdrawal->id, 4, '0', STR_PAD_LEFT) . '-signed.pdf';
            return response()->download(Storage::disk('public')->path($withdrawal->surat_signed_file), $filename);
        }
        $r   = $withdrawal->reseller;
        $pdf = Pdf::loadView('reseller_portal.surat-pencairan-pdf', compact('r', 'withdrawal'))
                  ->setPaper('a4', 'portrait');
        $filename = 'Surat-Pengajuan-WD-' . str_pad($withdrawal->id, 4, '0', STR_PAD_LEFT) . '-' . $withdrawal->created_at->format('mY') . '.pdf';
        return $pdf->download($filename);
    }

    public function pencairanKwitansi(ResellerWithdrawal $withdrawal)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($withdrawal->reseller_id, $sr), 404);
        abort_if($withdrawal->status !== 'completed', 403, 'Kwitansi hanya tersedia untuk pencairan yang sudah selesai.');
        $file = $withdrawal->kwitansi_signed_file ?: $withdrawal->kwitansi_admin_file;
        if ($file && Storage::disk('public')->exists($file)) {
            return response()->file(Storage::disk('public')->path($file));
        }
        $r = $withdrawal->reseller;
        return view('reseller_portal.kwitansi-pencairan', compact('r', 'withdrawal'));
    }

    public function pencairanKwitansiPdf(ResellerWithdrawal $withdrawal)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($withdrawal->reseller_id, $sr), 404);
        abort_if($withdrawal->status !== 'completed', 403, 'Kwitansi hanya tersedia untuk pencairan yang sudah selesai.');
        $file = $withdrawal->kwitansi_signed_file ?: $withdrawal->kwitansi_admin_file;
        if ($file && Storage::disk('public')->exists($file)) {
            $suffix   = $withdrawal->kwitansi_signed_file ? 'final' : 'admin';
            $filename = 'Kwitansi-Pencairan-' . str_pad($withdrawal->id, 4, '0', STR_PAD_LEFT) . '-' . $suffix . '.pdf';
            return response()->download(Storage::disk('public')->path($file), $filename);
        }
        $r   = $withdrawal->reseller;
        $pdf = Pdf::loadView('reseller_portal.kwitansi-pencairan-pdf', compact('r', 'withdrawal'))
                  ->setPaper('a4', 'portrait');
        $tglApprove = $withdrawal->approved_at
            ? \Carbon\Carbon::parse($withdrawal->approved_at)->format('mY')
            : $withdrawal->updated_at->format('mY');
        $filename = 'Kwitansi-Pencairan-' . str_pad($withdrawal->id, 4, '0', STR_PAD_LEFT) . '-' . $tglApprove . '.pdf';
        return $pdf->download($filename);
    }

    public function uploadKwitansiAdmin(Request $request, ResellerWithdrawal $withdrawal)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($withdrawal->reseller_id, $sr), 404);
        abort_if($withdrawal->status !== 'completed', 422, 'Pencairan belum selesai.');

        $request->validate([
            'kwitansi_file' => 'required|file|mimes:pdf|max:5120',
        ]);

        if ($withdrawal->kwitansi_admin_file && Storage::disk('public')->exists($withdrawal->kwitansi_admin_file)) {
            Storage::disk('public')->delete($withdrawal->kwitansi_admin_file);
        }

        $path = $this->storeUpload($request->file('kwitansi_file'), 'withdrawals/kwitansi-admin');
        $withdrawal->update(['kwitansi_admin_file' => $path]);

        return back()->with('success', 'Kwitansi yang ditandatangani admin berhasil diunggah.');
    }

    /**
     * Admin klik "Proses Pencairan" — ubah status dari MENUNGGU jadi DI PROSES.
     * Reseller terkunci: tidak bisa cancel/edit/ajukan baru sampai admin selesaikan.
     */
    public function pencairanProcess(Request $request, ResellerWithdrawal $withdrawal)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($withdrawal->reseller_id, $sr), 404);
        abort_if($withdrawal->status !== \App\Models\ResellerWithdrawal::STATUS_PENDING, 422,
            'Hanya pencairan dengan status Menunggu yang dapat diproses. Status saat ini: ' . $withdrawal->statusLabel());

        $request->validate(['notes' => 'nullable|string|max:500']);

        $withdrawal->update([
            'status'      => \App\Models\ResellerWithdrawal::STATUS_PROCESSING,
            'notes'       => $request->notes ?? $withdrawal->notes,
            'approved_by' => auth()->id(), // catat admin yang mulai proses
        ]);

        return back()->with('success', 'Pencairan dimulai diproses. Reseller tidak bisa lagi membatalkan / mengedit.');
    }

    /**
     * Admin selesaikan pencairan (tahap akhir): upload bukti pembayaran + tandai SELESAI.
     * Boleh dari status MENUNGGU (skip processing — backward-compat / quick path)
     * maupun dari DI PROSES (alur normal 3-tahap).
     * Bukti pembayaran: image (jpg/png) atau PDF.
     */
    public function pencairanApprove(Request $request, ResellerWithdrawal $withdrawal)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($withdrawal->reseller_id, $sr), 404);
        abort_if($withdrawal->status === \App\Models\ResellerWithdrawal::STATUS_COMPLETED, 422,
            'Pencairan sudah selesai.');

        $request->validate([
            'proof_image' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif,heic,heif,pdf|max:10240',
            'notes'       => 'nullable|string|max:500',
        ]);

        $data = [
            'status'      => \App\Models\ResellerWithdrawal::STATUS_COMPLETED,
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ];
        if ($request->filled('notes')) {
            $data['notes'] = $request->notes;
        }
        if ($request->hasFile('proof_image')) {
            $file = $request->file('proof_image');
            if ($file->getClientOriginalExtension() === 'pdf' || $file->getMimeType() === 'application/pdf') {
                // PDF tidak boleh masuk image compressor — simpan langsung
                $path = $file->store('withdrawals/proof', 'public');
            } else {
                $path = $this->storeUpload($file, 'withdrawals/proof');
            }
            $data['proof_image'] = $path;
        }

        $withdrawal->update($data);

        // Notif balik ke reseller (pencairan selesai)
        app(\App\Services\AppNotificationService::class)->notifyResellerWithdrawalApproved(
            $withdrawal->reseller_id,
            (int) $withdrawal->amount,
            route('reseller.withdrawals')
        );

        return back()->with('success', 'Pencairan berhasil diselesaikan.');
    }

    public function pencairanReject(Request $request, ResellerWithdrawal $withdrawal)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($withdrawal->reseller_id, $sr), 404);
        abort_if($withdrawal->status === 'completed', 422, 'Pencairan sudah selesai, tidak bisa ditolak.');

        $request->validate(['notes' => 'nullable|string|max:500']);

        $withdrawal->update([
            'status'      => 'rejected',
            'notes'       => $request->notes ?? $withdrawal->notes,
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        // Notif balik ke reseller
        app(\App\Services\AppNotificationService::class)->notifyResellerWithdrawalRejected(
            $withdrawal->reseller_id,
            (int) $withdrawal->amount,
            route('reseller.withdrawals'),
            (string) $request->input('notes', '')
        );

        return back()->with('success', 'Pencairan ditolak.');
    }

    public function pencairanDestroy(ResellerWithdrawal $withdrawal)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($withdrawal->reseller_id, $sr), 404);
        abort_if($withdrawal->status === ResellerWithdrawal::STATUS_COMPLETED, 422,
            'Pencairan yang sudah selesai tidak dapat dihapus.');
        $withdrawal->delete();
        return back()->with('success', 'Request pencairan berhasil dihapus.');
    }

    // ── Pengaturan Bagi Hasil (Beban Biaya) ───────────────────────────────────

    public function deductionIndex()
    {
        $deductions  = CommissionDeduction::orderBy('sort_order')->orderBy('id')->get();
        $pph21       = (float) setting('pph21_percent', 2.5);
        return view('kemitraan.deductions', compact('deductions', 'pph21'));
    }

    public function savePph21(Request $request)
    {
        $request->validate(['pph21_percent' => 'required|numeric|min:0|max:100']);
        \App\Models\Setting::set('pph21_percent', $request->pph21_percent, 'PPH 21 (%)', 'number', 'kemitraan');
        return back()->with('success', 'PPH 21 berhasil disimpan.');
    }

    public function deductionStore(Request $request)
    {
        $data = $request->validate([
            'name'       => 'required|string|max:100',
            'value_type' => 'required|in:percent,nominal',
            'percent'    => 'required_if:value_type,percent|nullable|numeric|min:0|max:100',
            'nominal'    => 'required_if:value_type,nominal|nullable|numeric|min:0',
            'is_active'  => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);
        $data['is_active']  = $request->boolean('is_active', true);
        $data['sort_order'] = $data['sort_order'] ?? 0;
        $data['percent']    = $data['value_type'] === 'percent' ? ($data['percent'] ?? 0) : 0;
        $data['nominal']    = $data['value_type'] === 'nominal' ? ($data['nominal'] ?? 0) : 0;
        CommissionDeduction::create($data);
        return back()->with('success', 'Beban biaya berhasil ditambahkan.');
    }

    public function deductionUpdate(Request $request, CommissionDeduction $deduction)
    {
        $data = $request->validate([
            'name'       => 'required|string|max:100',
            'value_type' => 'required|in:percent,nominal',
            'percent'    => 'required_if:value_type,percent|nullable|numeric|min:0|max:100',
            'nominal'    => 'required_if:value_type,nominal|nullable|numeric|min:0',
            'is_active'  => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);
        $data['is_active']  = $request->boolean('is_active', true);
        $data['sort_order'] = $data['sort_order'] ?? $deduction->sort_order;
        $data['percent']    = $data['value_type'] === 'percent' ? ($data['percent'] ?? 0) : 0;
        $data['nominal']    = $data['value_type'] === 'nominal' ? ($data['nominal'] ?? 0) : 0;
        $deduction->update($data);
        return back()->with('success', 'Beban biaya berhasil diperbarui.');
    }

    public function deductionDestroy(CommissionDeduction $deduction)
    {
        $deduction->delete();
        return back()->with('success', 'Beban biaya dihapus.');
    }

    // ── Request Update dari Reseller ────────────────────────────────────────

    public function requestUpdateIndex(Request $request)
    {
        $sr = safe_reseller_ids();
        $q = \App\Models\CustomerChangeRequest::with(['reseller', 'customer', 'reviewer'])
            ->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))
            ->latest();

        if ($status = $request->input('status')) {
            $q->where('status', $status);
        }
        if ($type = $request->input('type')) {
            $q->where('request_type', $type);
        }
        if ($resellerId = $request->input('reseller_id')) {
            $q->where('reseller_id', $resellerId);
        }
        if ($from = $request->input('from')) {
            $q->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->input('to')) {
            $q->whereDate('created_at', '<=', $to);
        }
        if ($search = trim((string) $request->input('q', ''))) {
            $q->where(function ($w) use ($search) {
                $w->whereHas('reseller', fn($x) => $x->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('customer', fn($x) => $x->where('name', 'like', "%{$search}%")->orWhere('customer_id', 'like', "%{$search}%"))
                  ->orWhere('new_data', 'like', "%{$search}%");
            });
        }

        $perPage  = in_array((int) $request->input('per_page'), [10, 25, 50, 100], true)
                  ? (int) $request->input('per_page') : 10;
        $requests = $q->paginate($perPage)->withQueryString();

        $stats = [
            'pending'  => \App\Models\CustomerChangeRequest::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'pending')->count(),
            'approved' => \App\Models\CustomerChangeRequest::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'approved')->count(),
            'rejected' => \App\Models\CustomerChangeRequest::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'rejected')->count(),
            'total'    => \App\Models\CustomerChangeRequest::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->count(),
        ];

        $resellers = \App\Models\Reseller::safeMode()->orderBy('name')->get(['id', 'name']);

        return view('kemitraan.request-update', compact('requests', 'stats', 'resellers'));
    }

    /**
     * Bulk hapus request — admin saja. Hapus juga foto-foto upload (KTP, rumah, lapangan)
     * yang masih ada di storage sebagai referensi new_data.
     */
    public function requestUpdateBulkDestroy(Request $request)
    {
        $data = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer|exists:customer_change_requests,id',
        ], [
            'ids.required' => 'Pilih minimal satu request untuk dihapus.',
        ]);

        $deleted = 0;
        $errors  = 0;
        foreach (\App\Models\CustomerChangeRequest::whereIn('id', $data['ids'])->cursor() as $cr) {
            try {
                $newData = (array) $cr->new_data;
                foreach (['ktp_photo', 'photo_house', 'photo_modem', 'photo_odp', 'photo_fo_power', 'photo_speedtest'] as $f) {
                    if (!empty($newData[$f]) && \Illuminate\Support\Facades\Storage::disk('public')->exists($newData[$f])) {
                        \Illuminate\Support\Facades\Storage::disk('public')->delete($newData[$f]);
                    }
                }
                $cr->delete();
                $deleted++;
            } catch (\Throwable) {
                $errors++;
            }
        }

        $msg = "{$deleted} request berhasil dihapus.";
        if ($errors) $msg .= " {$errors} gagal dihapus.";
        return redirect()->route('kemitraan.request-update')->with($errors ? 'error' : 'success', $msg);
    }

    public function requestUpdateShow(Request $request, \App\Models\CustomerChangeRequest $changeRequest)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($changeRequest->reseller_id, $sr), 404);
        $changeRequest->load(['reseller', 'customer.package', 'customer.zone', 'reviewer']);

        // Daftar dropdown — di-scope ke reseller pengaju
        $rid             = $changeRequest->reseller_id;
        $packages        = \App\Models\Package::where(fn($q) => $q->where('reseller_id', $rid)->orWhere('is_official', true))
                                ->where('is_active', true)->orderBy('name')->get(['id', 'name', 'price']);
        $zones           = \App\Models\Zone::where('reseller_id', $rid)->orderBy('name')->get(['id', 'name']);
        $odps            = \App\Models\Odp::where('reseller_id', $rid)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $mikrotikDevices = \App\Models\MikrotikDevice::where('reseller_id', $rid)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'host']);
        $oltDevices      = \App\Models\OltDevice::where('reseller_id', $rid)->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        $data = compact('changeRequest', 'packages', 'zones', 'odps', 'mikrotikDevices', 'oltDevices') + ['req' => $changeRequest];

        // Mode partial: dipakai modal Detail di halaman index (AJAX) agar tidak
        // membuka halaman baru & filter tabel tidak tereset.
        if ($request->boolean('partial')) {
            return view('kemitraan._request-update-detail', $data);
        }

        return view('kemitraan.request-update-show', $data);
    }

    /**
     * URL tujuan redirect setelah aksi request-update (approve/reject/edit/hapus).
     * Menghormati `redirect_to` (URL index terfilter, dikirim dari modal Detail)
     * agar filter tabel tidak tereset. Hanya izinkan URL yang diawali base index
     * (cegah open-redirect). Default: halaman index tanpa filter.
     */
    private function requestUpdateBackUrl(Request $request): string
    {
        $base = route('kemitraan.request-update');
        $to   = trim((string) $request->input('redirect_to', ''));
        return ($to !== '' && str_starts_with($to, $base)) ? $to : $base;
    }

    /**
     * Edit isi request — admin bisa modifikasi new_data + catatan apapun statusnya.
     * Untuk simplicity: admin bisa edit field-field yang umum (name, address, billing, notes).
     * Field new_data lain tetap tersimpan.
     */
    public function requestUpdateEdit(Request $request, \App\Models\CustomerChangeRequest $changeRequest)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($changeRequest->reseller_id, $sr), 404);
        $rid = $changeRequest->reseller_id;

        $data = $request->validate([
            // Data pribadi
            'name'               => 'nullable|string|max:150',
            'whatsapp'           => 'nullable|string|max:20',
            'email'              => 'nullable|email',
            'id_card'            => 'nullable|string|max:30',
            'address'            => 'nullable|string',
            // Paket & tagihan
            'package_id'         => ['nullable', \Illuminate\Validation\Rule::exists('packages', 'id')],
            'zone_id'            => ['nullable', \Illuminate\Validation\Rule::exists('zones', 'id')->where('reseller_id', $rid)],
            'odp_id'             => ['nullable', \Illuminate\Validation\Rule::exists('odps', 'id')->where('reseller_id', $rid)],
            'billing_date'       => 'nullable|integer|min:1|max:28',
            'join_date'          => 'nullable|date',
            'invoice_due_days'   => 'nullable|integer|min:1|max:60',
            'tax_enabled'        => 'nullable|boolean',
            // Lokasi
            'latitude'           => 'nullable|numeric|between:-90,90',
            'longitude'          => 'nullable|numeric|between:-180,180',
            // Data teknis
            'connection_type'    => 'nullable|in:pppoe,static',
            'mikrotik_device_id' => ['nullable', \Illuminate\Validation\Rule::exists('mikrotik_devices', 'id')->where('reseller_id', $rid)],
            'pppoe_username'     => 'nullable|string|max:100',
            'pppoe_password'     => 'nullable|string|max:100',
            'ip_address'         => 'nullable|ip',
            'netmask'            => 'nullable|string|max:45',
            'gateway'            => 'nullable|string|max:45',
            'dns'                => 'nullable|string|max:255',
            // OLT
            'olt_device_id'      => ['nullable', \Illuminate\Validation\Rule::exists('olt_devices', 'id')->where('reseller_id', $rid)],
            'olt_type'           => 'nullable|in:gpon,epon',
            'olt_port'           => 'nullable|string|max:50',
            'olt_ont_id'         => 'nullable|string|max:50',
            'olt_sn'             => 'nullable|string|max:100',
            'modem_sn'           => 'nullable|string|max:100',
            'vlan'               => 'nullable|integer',
            // Catatan
            'notes_customer'     => 'nullable|string',
            'notes'              => 'nullable|string|max:500',
            'admin_notes'        => 'nullable|string|max:500',
        ]);

        $newData = (array) $changeRequest->new_data;

        // tax_enabled selalu di-overwrite kalau key dikirim (boolean 0/1).
        if ($request->has('tax_enabled')) {
            $newData['tax_enabled'] = (bool) $request->input('tax_enabled');
        }

        // Field-field lain: hanya overwrite kalau diisi (non-null & non-empty string)
        $fields = [
            'name', 'whatsapp', 'email', 'id_card', 'address',
            'package_id', 'zone_id', 'odp_id', 'billing_date', 'join_date', 'invoice_due_days',
            'latitude', 'longitude',
            'connection_type', 'mikrotik_device_id',
            'pppoe_username', 'pppoe_password',
            'ip_address', 'netmask', 'gateway', 'dns',
            'olt_device_id', 'olt_type', 'olt_port', 'olt_ont_id', 'olt_sn', 'modem_sn', 'vlan',
        ];
        foreach ($fields as $f) {
            if (!array_key_exists($f, $data)) continue;
            $val = $data[$f];
            if ($val === null) continue;
            // String kosong → set null (untuk kasus mau "hapus" nilai field)
            if (is_string($val) && trim($val) === '') {
                $newData[$f] = null;
                continue;
            }
            $newData[$f] = $val;
        }

        // notes_customer = catatan untuk pelanggan (field `notes` di tabel customers)
        if (array_key_exists('notes_customer', $data)) {
            $newData['notes'] = $data['notes_customer'];
        }

        // Bersihkan field tidak relevan menurut connection_type
        if (($newData['connection_type'] ?? null) === 'pppoe') {
            $newData['ip_address'] = null; $newData['netmask'] = null;
            $newData['gateway']    = null; $newData['dns']     = null;
        } elseif (($newData['connection_type'] ?? null) === 'static') {
            $newData['pppoe_username'] = null; $newData['pppoe_password'] = null;
        }

        if (!empty($newData['whatsapp'])) {
            $newData['whatsapp'] = preg_replace('/\D/', '', $newData['whatsapp']);
            if (str_starts_with($newData['whatsapp'], '0')) {
                $newData['whatsapp'] = '62' . substr($newData['whatsapp'], 1);
            }
        }

        $changeRequest->update([
            'new_data'    => $newData,
            'notes'       => array_key_exists('notes', $data) ? ($data['notes'] ?: null) : $changeRequest->notes,
            'admin_notes' => array_key_exists('admin_notes', $data) ? ($data['admin_notes'] ?: null) : $changeRequest->admin_notes,
        ]);

        return redirect()->to($this->requestUpdateBackUrl($request))->with('success', 'Request berhasil diperbarui.');
    }

    /**
     * Hapus request — admin bisa hapus tanpa batas status.
     */
    public function requestUpdateDestroy(Request $request, \App\Models\CustomerChangeRequest $changeRequest)
    {
        $newData = (array) $changeRequest->new_data;
        foreach (['ktp_photo', 'photo_house', 'photo_modem', 'photo_odp', 'photo_fo_power', 'photo_speedtest'] as $f) {
            if (!empty($newData[$f]) && \Illuminate\Support\Facades\Storage::disk('public')->exists($newData[$f])) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($newData[$f]);
            }
        }
        $changeRequest->delete();
        return redirect()->to($this->requestUpdateBackUrl($request))->with('success', 'Request berhasil dihapus.');
    }

    public function requestUpdateApprove(Request $request, \App\Models\CustomerChangeRequest $changeRequest)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($changeRequest->reseller_id, $sr), 404);
        abort_if($changeRequest->status !== 'pending', 422, 'Permintaan sudah diproses.');

        $request->validate(['admin_notes' => 'nullable|string|max:500']);
        $type    = $changeRequest->request_type;
        $newData = $changeRequest->new_data;

        DB::beginTransaction();
        try {
            if ($type === 'create') {
                $custData = $newData;
                // ID sementara saat form dibuka (untuk deteksi PPPoE default vs custom).
                $suggestId = $custData['customer_id_suggest'] ?? null;
                unset($custData['customer_id_suggest']);

                $custData['reseller_id']  = $changeRequest->reseller_id;
                $custData['customer_id']  = \App\Models\Customer::generateId();
                $custData['status']       = 'active';
                $custData['created_by']   = auth()->id();

                // PPPoE: customer_id final di-generate ulang di sini, sehingga BERBEDA dari
                // ID sementara yang dipakai membentuk PPPoE default di form. Kalau reseller
                // TIDAK mengubah PPPoE dari default itu, ikutkan ke customer_id final agar
                // ID PPPoE selalu = customer_id. Kalau reseller sengaja custom, pertahankan.
                if (($custData['connection_type'] ?? 'pppoe') === 'pppoe') {
                    $domain      = \App\Models\Setting::get('pppoe_domain', 'pandawa.net');
                    $finalId     = $custData['customer_id'];
                    $defaultUser = $suggestId ? ($suggestId . '@' . $domain) : null;

                    // Username dianggap "default" kalau kosong, atau persis = default lama.
                    $userIsDefault = empty($custData['pppoe_username'])
                        || ($defaultUser !== null && $custData['pppoe_username'] === $defaultUser);
                    if ($userIsDefault) {
                        $custData['pppoe_username'] = $finalId . '@' . $domain;
                    }

                    // Password default form = ID pelanggan. Samakan ke ID final bila belum diubah.
                    $passIsDefault = empty($custData['pppoe_password'])
                        || ($suggestId !== null && $custData['pppoe_password'] === $suggestId);
                    if ($passIsDefault) {
                        $custData['pppoe_password'] = $finalId;
                    }
                }

                $customer = \App\Models\Customer::create($custData);
                $changeRequest->customer_id = $customer->id;

                // Auto-push ke MikroTik yang dipilih reseller
                $mikrotikSyncMsg = $this->syncNewCustomerToMikrotik($customer);
                if ($mikrotikSyncMsg) {
                    $changeRequest->admin_notes = trim(($request->input('admin_notes') ?? '') . "\n[MikroTik]: " . $mikrotikSyncMsg);
                }
            } elseif ($type === 'update') {
                $customer = $changeRequest->customer;
                if (!$customer) throw new \RuntimeException('Pelanggan tidak ditemukan.');

                // Pisahkan field teknis (butuh sync MikroTik) dari sisanya. Field teknis
                // disinkronkan lewat helper yang sama dgn request 'technical' → tulis ulang
                // secret (dedupe + kick sesi) hanya bila memang berubah.
                $allowed  = ['mikrotik_device_id', 'pppoe_username', 'pppoe_password', 'ip_address',
                             'connection_type', 'olt_device_id', 'odp_id', 'olt_port', 'olt_ont_id', 'olt_sn', 'modem_sn'];
                $techData = array_intersect_key($newData, array_flip($allowed));
                $restData = array_diff_key($newData, $techData);

                if ($restData) $customer->update($restData);

                if ($techData) {
                    // Reflection: applyTechnicalChanges sengaja private (hanya admin yang trigger).
                    $resellerCtrl = app(\App\Http\Controllers\ResellerPortalController::class);
                    $reflect      = new \ReflectionMethod($resellerCtrl, 'applyTechnicalChanges');
                    $extraMsg     = (string) $reflect->invoke($resellerCtrl, $customer, $techData);
                    if ($extraMsg) {
                        $changeRequest->admin_notes = trim(($request->input('admin_notes') ?? '') . "\n[Sync MikroTik]: " . trim($extraMsg));
                    }
                }
            } elseif ($type === 'field_photos') {
                $customer = $changeRequest->customer;
                if (!$customer) throw new \RuntimeException('Pelanggan tidak ditemukan.');
                $fields = ['photo_house', 'photo_modem', 'photo_odp', 'photo_fo_power', 'photo_speedtest'];
                $moveData = [];
                foreach ($fields as $field) {
                    if (!isset($newData[$field])) continue;
                    $src  = $newData[$field];
                    $dest = str_replace('customer-requests/field-photos/', 'customers/field-photos/', $src);
                    if (\Illuminate\Support\Facades\Storage::disk('public')->exists($src)) {
                        if ($customer->$field) \Illuminate\Support\Facades\Storage::disk('public')->delete($customer->$field);
                        \Illuminate\Support\Facades\Storage::disk('public')->move($src, $dest);
                        $moveData[$field] = $dest;
                    }
                }
                if (!empty($moveData)) $customer->update($moveData);
            } elseif (in_array($type, ['set_off', 'unset_off', 'set_inactive', 'set_active'])) {
                $customer = $changeRequest->customer;
                if (!$customer) throw new \RuntimeException('Pelanggan tidak ditemukan.');
                $newStatus = match ($type) {
                    'set_off'      => 'off_sementara',
                    'unset_off'    => 'active',
                    'set_inactive' => 'inactive',
                    'set_active'   => 'active',
                };
                // Aktif kembali = pulihkan service_status ke aktif (lepas isolir bila ada).
                $updatePayload = ['status' => $newStatus];
                if (in_array($type, ['unset_off', 'set_active'], true)) {
                    $updatePayload['service_status'] = 'aktif';
                }
                $customer->update($updatePayload);

                // Terapkan perubahan ke MikroTik milik reseller: profile ISOLIR saat off,
                // kembali ke profile paket saat aktif, hapus secret saat nonaktif permanen.
                $mikrotikMsg = $this->syncCustomerStatusToMikrotik($customer, $newStatus);
                if ($mikrotikMsg) {
                    $changeRequest->admin_notes = trim(($request->input('admin_notes') ?? '') . "\n[MikroTik]: " . $mikrotikMsg);
                }
            } elseif ($type === 'invoice_set_pending') {
                $invoiceId   = (int) ($newData['invoice_id'] ?? 0);
                $pendingDate = $newData['pending_due_date'] ?? null;
                $invoice     = \App\Models\Invoice::find($invoiceId);
                if (!$invoice) throw new \RuntimeException('Invoice tidak ditemukan.');
                if ($invoice->customer && $invoice->customer->reseller_id !== $changeRequest->reseller_id) {
                    throw new \RuntimeException('Invoice bukan milik reseller pengaju.');
                }
                if (!$pendingDate) throw new \RuntimeException('Tanggal pending tidak valid.');

                // Validasi ulang: pending date harus di bulan yang sama dengan due_date
                $dueDate    = \Carbon\Carbon::parse($invoice->due_date);
                $pendingNew = \Carbon\Carbon::parse($pendingDate);
                if (!$pendingNew->between($dueDate->copy()->startOfMonth(), $dueDate->copy()->endOfMonth())) {
                    throw new \RuntimeException('Tanggal pending di luar bulan invoice.');
                }

                $updateData = ['pending_due_date' => $pendingDate];
                if ($invoice->status === 'overdue') $updateData['status'] = 'unpaid';
                $invoice->update($updateData);
            } elseif ($type === 'install_ticket') {
                $prospectId = (int) ($newData['prospect_id'] ?? 0);
                $prospect   = \App\Models\ProspectCustomer::find($prospectId);
                if (!$prospect)                                       throw new \RuntimeException('Calon pelanggan tidak ditemukan.');
                if ($prospect->reseller_id !== $changeRequest->reseller_id) throw new \RuntimeException('Calon pelanggan bukan milik reseller pengaju.');
                if ($prospect->status !== 'approved')                 throw new \RuntimeException('Status calon pelanggan harus "approved" untuk dibuatkan tiket.');

                // Pastikan ID pelanggan & PPPoE creds terisi (mirror dari ProspectCustomerController::storeInstallationTicket)
                if (!$prospect->suggested_customer_id) {
                    $prospect->update(['suggested_customer_id' => \App\Models\Customer::generateId()]);
                }
                if (($prospect->connection_type ?? 'pppoe') === 'pppoe' && !$prospect->pppoe_username) {
                    $pppoe = \App\Models\Customer::generatePppoe($prospect->suggested_customer_id, $prospect->reseller_id);
                    $prospect->update([
                        'pppoe_username' => $pppoe['username'],
                        'pppoe_password' => $pppoe['password'],
                    ]);
                }

                $ticket = \App\Models\Ticket::create([
                    'ticket_number' => \App\Models\Ticket::generateNumber(),
                    'type'          => 'pemasangan',
                    'prospect_id'   => $prospect->id,
                    'reseller_id'   => $changeRequest->reseller_id,
                    'title'         => (string) ($newData['title'] ?? ('Pemasangan: ' . $prospect->name)),
                    'description'   => $newData['description'] ?? null,
                    'priority'      => $newData['priority'] ?? 'medium',
                    'status'        => 'open',
                    'created_by'    => auth()->id(),
                ]);

                $techIds = array_map('intval', $newData['teknisi_ids'] ?? []);
                if ($techIds) {
                    $ticket->syncTechnicians($techIds);
                    $prospect->update(['technician_id' => $techIds[0]]);
                    // Notifikasi teknisi mitra (in-app + push + WA) — tidak boleh menggagalkan approval.
                    if (class_exists(\App\Support\ResellerTeknisiNotifier::class)) {
                        try {
                            \App\Support\ResellerTeknisiNotifier::assigned($ticket, $techIds);
                        } catch (\Throwable $e) {
                            report($e);
                        }
                    }
                }
                $prospect->update(['status' => 'ticketed']);

                // Tandai customer_id null di request — install_ticket tidak punya customer_id
                $customer = null;
            } elseif ($type === 'technical') {
                $customer = $changeRequest->customer;
                if (!$customer) throw new \RuntimeException('Pelanggan tidak ditemukan.');
                // Apply perubahan data teknis + sync ke MikroTik via reseller controller helper.
                // Reflection dipakai karena method-nya private (sengaja, supaya hanya admin yang trigger).
                $resellerCtrl = app(\App\Http\Controllers\ResellerPortalController::class);
                $reflect      = new \ReflectionMethod($resellerCtrl, 'applyTechnicalChanges');
                // Filter newData supaya hanya field yang valid yang di-pass
                $allowed = ['mikrotik_device_id','pppoe_username','pppoe_password','ip_address',
                            'olt_device_id','odp_id','olt_port','olt_ont_id','olt_sn','modem_sn'];
                $applyData = array_intersect_key($newData, array_flip($allowed));
                $extraMsg = (string) $reflect->invoke($resellerCtrl, $customer, $applyData);
                // Simpan extraMsg sebagai admin_notes append
                if ($extraMsg) {
                    $changeRequest->admin_notes = trim(($changeRequest->admin_notes ?? '') . "\n[Sync MikroTik]: " . trim($extraMsg));
                }
            }

            $changeRequest->update([
                'status'      => 'approved',
                // Kalau salah satu branch sudah meng-append catatan (mis. hasil sync MikroTik),
                // pertahankan; jangan ditimpa input admin mentah.
                'admin_notes' => $changeRequest->isDirty('admin_notes')
                    ? $changeRequest->admin_notes
                    : $request->input('admin_notes'),
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memproses: ' . \App\Models\Customer::friendlyWriteError($e));
        }

        // Notif balik ke reseller
        $custName = $changeRequest->customer?->name ?? ($changeRequest->new_data['name'] ?? 'pelanggan');
        app(\App\Services\AppNotificationService::class)->notifyResellerChangeRequestApproved(
            $changeRequest->reseller_id,
            $custName,
            route('reseller.requests')
        );

        return redirect()->to($this->requestUpdateBackUrl($request))->with('success', 'Permintaan disetujui dan diterapkan.');
    }

    /**
     * Push konfigurasi koneksi pelanggan baru ke MikroTik yang dipilih reseller saat request.
     * - PPPoE: addPPPoEUser ke /ppp/secret di MikroTik
     * - Static IP: upsertSimpleQueue dengan IP & limit dari paket
     * Return pesan status (kosong kalau tidak ada device atau skip).
     */
    private function syncNewCustomerToMikrotik(\App\Models\Customer $customer): string
    {
        if (!$customer->mikrotik_device_id) return '';
        $device = \App\Models\MikrotikDevice::find($customer->mikrotik_device_id);
        if (!$device) return 'MikroTik device tidak ditemukan.';

        $isStatic = ($customer->connection_type ?? 'pppoe') === 'static';

        try {
            $svc = new \App\Services\MikrotikService();
            if (!$svc->connect($device)) {
                return "Gagal konek ke MikroTik {$device->name}.";
            }

            if ($isStatic && $customer->ip_address) {
                // Simple Queue dengan limit + opsi burst/limit-at dari profile
                $customer->loadMissing('package');
                $pkg       = $customer->package;
                $qd        = \App\Services\MikrotikService::buildQueueDataForPackage($pkg);
                $maxLimit  = $qd['max_limit'];
                $queueName = $customer->customer_id ?: ('static-' . $customer->id);
                $ok = $svc->upsertSimpleQueue($queueName, $customer->ip_address, $maxLimit, $customer->name . ' · ' . ($pkg?->name ?? ''), $qd['opts']);
                $svc->disconnect();
                return $ok
                    ? "Simple Queue '{$queueName}' ditambahkan ke {$device->name} (IP {$customer->ip_address}, limit {$maxLimit})."
                    : "Gagal tambah Simple Queue ke {$device->name}.";
            }

            if (!$isStatic && $customer->pppoe_username) {
                $customer->loadMissing('package');
                $profile = $customer->package?->mikrotik_profile ?? 'default';
                $ok = $svc->addPPPoEUser(
                    $customer->pppoe_username,
                    (string) ($customer->pppoe_password ?? ''),
                    $profile,
                    'pppoe',
                    $customer->pppoeComment()
                );
                $svc->disconnect();
                return $ok
                    ? "PPPoE user '{$customer->pppoe_username}' ditambahkan ke {$device->name} (profile: {$profile})."
                    : "Gagal tambah PPPoE user ke {$device->name}.";
            }

            $svc->disconnect();
            return '';
        } catch (\Throwable $e) {
            \Log::warning('syncNewCustomerToMikrotik gagal: ' . $e->getMessage());
            return 'Error: ' . $e->getMessage();
        }
    }

    /**
     * Terapkan perubahan status pelanggan ke MikroTik milik reseller saat admin approve
     * request off sementara / aktifkan kembali / nonaktif permanen.
     * - off_sementara → profile PPPoE diganti ke ISOLIR + sesi aktif diputus (static: address-list ISOLIR)
     * - active        → profile PPPoE dikembalikan ke profile paket + sesi diputus agar redial ke profile baru (static: address-list localnet)
     * - inactive      → secret PPPoE dihapus (deleteUser otomatis kick sesi; static: address-list ISOLIR)
     * Return pesan status (kosong kalau tidak ada device / tidak ada koneksi yang relevan).
     */
    private function syncCustomerStatusToMikrotik(\App\Models\Customer $customer, string $newStatus): string
    {
        $customer->loadMissing(['package', 'mikrotikDevice']);

        // Device milik reseller: utamakan device pelanggan, fallback semua device aktif reseller.
        $device = $customer->mikrotikDevice;
        if ($device && $device->reseller_id !== $customer->reseller_id) $device = null;
        $devices = $device
            ? collect([$device])
            : \App\Models\MikrotikDevice::where('reseller_id', $customer->reseller_id)
                ->where('is_active', true)->get();

        if ($devices->isEmpty()) return '';

        $isStatic = ($customer->connection_type ?? 'pppoe') === 'static'
            || (empty($customer->pppoe_username) && !empty($customer->ip_address));

        // Tidak ada koneksi yang bisa disinkronkan.
        if (!$isStatic && empty($customer->pppoe_username)) return '';
        if ($isStatic && empty($customer->ip_address))      return '';

        $isActive  = $newStatus === 'active';
        $isInactive = $newStatus === 'inactive';
        $profile   = $customer->package?->mikrotik_profile ?? 'default';

        $ok = []; $fail = [];
        $svc = new \App\Services\MikrotikService();
        foreach ($devices as $dev) {
            try {
                if (!$svc->connect($dev)) {
                    $fail[] = "{$dev->name}: " . ($svc->getLastError() ?: 'gagal konek');
                    continue;
                }

                if ($isStatic) {
                    // Static: aktif → masuk localnet (lepas ISOLIR); off/nonaktif → masuk ISOLIR.
                    $res = $svc->applyStaticAddressList($customer->ip_address, $isActive, $customer->name ?? '');
                    $res ? $ok[] = "{$dev->name} (IP {$customer->ip_address} → " . ($isActive ? 'localnet' : 'ISOLIR') . ')'
                         : $fail[] = "{$dev->name}: gagal set address-list";
                } elseif ($isInactive) {
                    // Nonaktif permanen: hapus secret PPPoE.
                    $res = $svc->deleteUser($customer->pppoe_username);
                    $res ? $ok[] = "{$dev->name} (PPPoE \"{$customer->pppoe_username}\" dihapus)"
                         : $fail[] = "{$dev->name}: gagal hapus PPPoE";
                } else {
                    // Off sementara → ISOLIR; aktif → profile paket.
                    // Pelanggan RESELLER → MikroTik saja (TIDAK pakai RADIUS).
                    $target  = $isActive ? $profile : 'ISOLIR';
                    $changed = $svc->setUserProfile($customer->pppoe_username, $target);
                    if (!$changed && $isActive && $customer->pppoe_password) {
                        // Secret hilang (mis. pernah dihapus) → buat ulang dengan profile paket.
                        $changed = $svc->addPPPoEUser(
                            $customer->pppoe_username,
                            (string) $customer->pppoe_password,
                            $profile,
                            'pppoe',
                            $customer->name ?? ''
                        );
                    }
                    if ($changed) {
                        $note = "{$dev->name} (PPPoE \"{$customer->pppoe_username}\" → {$target})";
                        // Putus paksa sesi aktif supaya CPE langsung redial dan masuk profile
                        // baru (ISOLIR saat off, profile paket saat aktif) tanpa menunggu
                        // sesi lama timeout. setUserProfile juga kick internal — ini sweep
                        // eksplisit 3-pass agar dijamin bersih dan jumlahnya terlaporkan.
                        $kicked = $svc->kickActiveSession($customer->pppoe_username);
                        if ($kicked > 0) $note .= ", {$kicked} sesi diputus";
                        $ok[] = $note;
                    } else {
                        $fail[] = "{$dev->name}: gagal ubah profile";
                    }
                }

                $svc->disconnect();
            } catch (\Throwable $e) {
                $fail[] = "{$dev->name}: " . $e->getMessage();
                try { $svc->disconnect(); } catch (\Throwable) {}
            }
        }

        $msg = '';
        if ($ok)   $msg .= 'Sukses: ' . implode(', ', $ok) . '.';
        if ($fail) $msg .= ($msg ? ' ' : '') . 'Gagal: ' . implode(' | ', $fail) . '.';
        return $msg;
    }

    public function requestUpdateReject(Request $request, \App\Models\CustomerChangeRequest $changeRequest)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($changeRequest->reseller_id, $sr), 404);
        abort_if($changeRequest->status !== 'pending', 422, 'Permintaan sudah diproses.');
        $request->validate(['admin_notes' => 'nullable|string|max:500']);
        $changeRequest->update([
            'status'      => 'rejected',
            'admin_notes' => $request->input('admin_notes'),
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        // Notif balik ke reseller
        $custName = $changeRequest->customer?->name ?? ($changeRequest->new_data['name'] ?? 'pelanggan');
        app(\App\Services\AppNotificationService::class)->notifyResellerChangeRequestRejected(
            $changeRequest->reseller_id,
            $custName,
            route('reseller.requests'),
            (string) $request->input('admin_notes', '')
        );

        return redirect()->to($this->requestUpdateBackUrl($request))->with('success', 'Permintaan ditolak.');
    }

    // ── Reseller Settings Requests ───────────────────────────────────────────

    public function settingsRequestIndex(Request $request)
    {
        $sr = safe_reseller_ids();
        $q = \App\Models\ResellerSettingsRequest::with(['reseller', 'reviewer'])
            ->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))
            ->latest();

        if ($request->filled('reseller_id')) {
            $q->where('reseller_id', $request->reseller_id);
        }
        if ($request->filled('status')) {
            $q->where('status', $request->status);
        }

        $items     = $q->paginate(15)->withQueryString();
        $resellers = \App\Models\Reseller::safeMode()->orderBy('name')->get(['id', 'name']);
        $counts    = [
            'pending'  => \App\Models\ResellerSettingsRequest::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'pending')->count(),
            'approved' => \App\Models\ResellerSettingsRequest::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'approved')->count(),
            'rejected' => \App\Models\ResellerSettingsRequest::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'rejected')->count(),
        ];
        return view('kemitraan.settings-requests', compact('items', 'resellers', 'counts'));
    }

    public function settingsRequestApprove(Request $request, \App\Models\ResellerSettingsRequest $settingsRequest)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($settingsRequest->reseller_id, $sr), 404);
        abort_if(!$settingsRequest->isPending(), 422, 'Permintaan sudah diproses.');
        $request->validate(['admin_notes' => 'nullable|string|max:500']);

        $r       = $settingsRequest->reseller;
        $newData = $settingsRequest->new_data ?? [];
        $files   = $settingsRequest->pending_files ?? [];

        // Terapkan perubahan data teks
        $r->update($newData);

        // Terapkan file baru jika ada
        if (!empty($files['pks_file'])) {
            if ($r->pks_file && \Storage::disk('public')->exists($r->pks_file)) {
                \Storage::disk('public')->delete($r->pks_file);
            }
            $dest = 'reseller-pks/' . basename($files['pks_file']);
            \Storage::disk('public')->move($files['pks_file'], $dest);
            $r->update(['pks_file' => $dest]);
        }
        if (!empty($files['logo_file'])) {
            if ($r->logo && \Storage::disk('public')->exists($r->logo)) {
                \Storage::disk('public')->delete($r->logo);
            }
            $dest = 'reseller-logos/' . basename($files['logo_file']);
            \Storage::disk('public')->move($files['logo_file'], $dest);
            $r->update(['logo' => $dest]);
        }

        $settingsRequest->update([
            'status'      => 'approved',
            'admin_notes' => $request->input('admin_notes'),
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        // Notifikasi ke reseller
        app(\App\Services\AppNotificationService::class)->notifyReseller(
            $settingsRequest->reseller_id,
            'change_request_approved',
            'Pengaturan Akun Disetujui',
            'Permohonan perubahan pengaturan akun Anda telah disetujui oleh admin.',
            route('reseller.settings')
        );

        return back()->with('success', 'Pengaturan akun reseller berhasil disetujui dan diterapkan.');
    }

    public function settingsRequestReject(Request $request, \App\Models\ResellerSettingsRequest $settingsRequest)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($settingsRequest->reseller_id, $sr), 404);
        abort_if(!$settingsRequest->isPending(), 422, 'Permintaan sudah diproses.');
        $request->validate(['admin_notes' => 'nullable|string|max:500']);

        // Hapus file pending yang tidak jadi dipakai
        foreach ($settingsRequest->pending_files ?? [] as $path) {
            if ($path && \Storage::disk('public')->exists($path)) {
                \Storage::disk('public')->delete($path);
            }
        }

        $settingsRequest->update([
            'status'      => 'rejected',
            'admin_notes' => $request->input('admin_notes'),
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        // Notifikasi ke reseller
        app(\App\Services\AppNotificationService::class)->notifyReseller(
            $settingsRequest->reseller_id,
            'change_request_rejected',
            'Pengaturan Akun Ditolak',
            'Permohonan perubahan pengaturan akun Anda ditolak. Catatan: ' . ($request->input('admin_notes') ?: '—'),
            route('reseller.settings')
        );

        return back()->with('success', 'Pengaturan akun ditolak.');
    }

    public function resellerQiscusTemplate(Request $request, Reseller $reseller)
    {
        $request->validate([
            'template_name'      => 'nullable|string|max:200',
            'template_namespace' => 'nullable|string|max:200',
            'language_code'      => 'nullable|string|max:10',
            'template_params'    => 'nullable|string',
            // Kredensial Qiscus opsional — jika diisi, dipakai gantian dari kredensial admin.
            // Penting saat reseller punya Qiscus app sendiri (template-nya hanya valid di app itu).
            'qiscus_app_id'      => 'nullable|string|max:100',
            'qiscus_secret_key'  => 'nullable|string|max:200',
            'qiscus_channel_id'  => 'nullable|integer',
        ]);

        // Parse template_params — terima 3 format input agar fleksibel:
        //   (1) JSON array  : ["nama_pelanggan","nomor_invoice","total"]
        //   (2) JSON object : {"nomor_invoice":0,"nama_pelanggan":1,"total":2}
        //                     → key=nama_variabel, value=indeks_posisi (0-based)
        //                     → di-sort by value untuk dapat urutan param yang benar
        //   (3) CSV string  : "nama_pelanggan, nomor_invoice, total"
        // Output: array sederhana [name, name, ...] sesuai urutan param Qiscus.
        $paramsRaw = trim((string) $request->input('template_params', ''));
        $params    = null;
        if ($paramsRaw !== '') {
            $maybeJson = json_decode($paramsRaw, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($maybeJson)) {
                $isAssoc = array_keys($maybeJson) !== range(0, count($maybeJson) - 1);
                if ($isAssoc) {
                    // Format object {name: index} → sort by value, ambil keys
                    asort($maybeJson, SORT_NUMERIC);
                    $params = array_keys($maybeJson);
                } else {
                    // Format array [name, name, name]
                    $params = array_values(array_filter(array_map(
                        fn($v) => is_string($v) ? trim($v) : null, $maybeJson
                    )));
                }
            } else {
                // Fallback: CSV
                $params = array_values(array_filter(array_map('trim', explode(',', $paramsRaw))));
            }
            if (empty($params)) $params = null;
        }

        // Pertahankan kredensial existing kalau field di-kosongkan (jadi admin bisa edit
        // template saja tanpa harus isi ulang secret key).
        $existing = (array) ($reseller->qiscus_invoice_template ?? []);
        $appId    = trim((string) $request->input('qiscus_app_id', $existing['qiscus_app_id'] ?? ''));
        $secret   = trim((string) $request->input('qiscus_secret_key', $existing['qiscus_secret_key'] ?? ''));
        $chanId   = $request->filled('qiscus_channel_id')
            ? (int) $request->input('qiscus_channel_id')
            : (int) ($existing['qiscus_channel_id'] ?? 0);

        $reseller->update([
            'qiscus_invoice_template' => $request->filled('template_name') ? array_filter([
                'template_name'      => trim((string) $request->input('template_name')),
                'template_namespace' => trim((string) $request->input('template_namespace', '')),
                'language_code'      => trim((string) $request->input('language_code', 'id')) ?: 'id',
                'template_params'    => $params,
                // Kredensial reseller (opsional). null/0 berarti fallback ke admin.
                'qiscus_app_id'      => $appId ?: null,
                'qiscus_secret_key'  => $secret ?: null,
                'qiscus_channel_id'  => $chanId ?: null,
            ], fn($v) => $v !== null && $v !== '' && $v !== 0) : null,
        ]);

        return redirect()->route('kemitraan.reseller.show', $reseller)
            ->with('success', 'Template Qiscus invoice berhasil disimpan.');
    }

    // ── Import Requests ────────────────────────────────────────────────────

    public function importRequestIndex(Request $request)
    {
        $sr = safe_reseller_ids();
        $query = ResellerImportRequest::with('reseller')
            ->when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))
            ->orderByDesc('created_at');

        if ($resellerId = $request->input('reseller_id')) {
            $query->where('reseller_id', $resellerId);
        }
        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($type = $request->input('type')) {
            $query->where('type', $type);
        }

        $importRequests = $query->paginate(20)->withQueryString();
        $resellers      = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);
        $stats = [
            'pending'  => ResellerImportRequest::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'pending')->count(),
            'approved' => ResellerImportRequest::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'approved')->count(),
            'rejected' => ResellerImportRequest::when($sr !== null, fn($q) => $q->whereIn('reseller_id', $sr))->where('status', 'rejected')->count(),
        ];

        return view('kemitraan.import-requests', compact('importRequests', 'resellers', 'stats'));
    }

    public function importRequestShow(ResellerImportRequest $importRequest)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($importRequest->reseller_id, $sr), 404);
        $importRequest->load('reseller', 'reviewer');
        return view('kemitraan.import-request-show', compact('importRequest'));
    }

    public function importRequestRowRemove(Request $request, ResellerImportRequest $importRequest)
    {
        abort_if(!$importRequest->isPending(), 422, 'Permintaan sudah diproses.');

        $idx  = (int) $request->input('row_index');
        $rows = $importRequest->rows ?? [];

        if (!isset($rows[$idx])) {
            return back()->with('error', 'Baris tidak ditemukan.');
        }

        array_splice($rows, $idx, 1);
        $importRequest->update(['rows' => array_values($rows)]);

        return back()->with('success', 'Baris berhasil dihapus.');
    }

    public function importRequestApprove(Request $request, ResellerImportRequest $importRequest)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($importRequest->reseller_id, $sr), 404);
        abort_if(!$importRequest->isPending(), 422, 'Permintaan sudah diproses.');

        $rows      = $importRequest->rows ?? [];
        $resellerId = $importRequest->reseller_id;
        $type      = $importRequest->type;
        $typeLabel = $importRequest->typeLabel();

        $imported = 0;
        $skipped  = 0;
        $errors   = [];

        if ($type === 'customer') {
            $importer = new CustomerImport();
            $importer->forcedResellerId = $resellerId;
            $importer->collection(collect(array_map(fn($row) => collect($row), $rows)));
            // Baris ber-ID sama yang di-UPDATE ikut dihitung sbg berhasil (bukan dilewati).
            $imported = $importer->imported + $importer->updated;
            $skipped  = $importer->skipped;
            $errors   = $importer->errors;
        } else {
            $importerClass = match ($type) {
                'vlan'           => VlanImport::class,
                'zona'           => ZoneImport::class,
                'jenis-gangguan' => ComplaintTypeImport::class,
                default          => null,
            };

            if ($importerClass) {
                $importer = new $importerClass($resellerId);
                $importer->collection(collect(array_map(fn($row) => collect($row), $rows)));
                $imported = $importer->imported;
                $skipped  = $importer->skipped;
                $errors   = $importer->errors;
            }
        }

        $importRequest->update([
            'status'      => 'approved',
            'admin_notes' => $request->input('admin_notes'),
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        app(\App\Services\AppNotificationService::class)->notifyResellerImportApproved(
            $resellerId, $typeLabel, $imported, $skipped,
            route('reseller.import')
        );

        $msg = "Import {$typeLabel} disetujui: {$imported} data berhasil diimport";
        if ($skipped > 0) $msg .= ", {$skipped} dilewati";

        return redirect()
            ->route('kemitraan.import-requests.show', $importRequest)
            ->with('success', $msg)
            ->with('import_errors', $errors);
    }

    public function importRequestReject(Request $request, ResellerImportRequest $importRequest)
    {
        $sr = safe_reseller_ids(); abort_if($sr !== null && !in_array($importRequest->reseller_id, $sr), 404);
        abort_if(!$importRequest->isPending(), 422, 'Permintaan sudah diproses.');

        $importRequest->update([
            'status'      => 'rejected',
            'admin_notes' => $request->input('admin_notes'),
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        app(\App\Services\AppNotificationService::class)->notifyResellerImportRejected(
            $importRequest->reseller_id,
            $importRequest->typeLabel(),
            (string) $request->input('admin_notes', ''),
            route('reseller.import')
        );

        return redirect()
            ->route('kemitraan.import-requests')
            ->with('success', 'Permintaan import ' . $importRequest->typeLabel() . ' ditolak.');
    }

    // ── Transaksi semua reseller (admin ledger view) ──────────────────────────

    public function adminTransactions(Request $request)
    {
        $resellers   = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);

        $defaultFrom    = now()->startOfMonth()->format('Y-m-d');
        $defaultTo      = now()->endOfMonth()->format('Y-m-d');
        $dateFrom       = $request->input('date_from', $defaultFrom);
        $dateTo         = $request->input('date_to',   $defaultTo);
        $typeFilter     = $request->input('type');
        $ownerFilter    = $request->input('owner', 'all'); // all|admin|reseller
        $resellerFilter = $request->filled('reseller_id') ? (int) $request->input('reseller_id') : null;
        $perPage        = in_array((int) $request->input('per_page'), [10, 20, 30, 50])
                            ? (int) $request->input('per_page') : 20;

        // Reseller filter implies owner=reseller
        if ($resellerFilter) $ownerFilter = 'reseller';

        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m-d', $dateFrom)->startOfDay();
            $end   = \Carbon\Carbon::createFromFormat('Y-m-d', $dateTo)->endOfDay();
            if ($start->gt($end)) [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        } catch (\Throwable) {
            $start    = now()->startOfMonth()->startOfDay();
            $end      = now()->endOfMonth()->endOfDay();
            $dateFrom = $start->format('Y-m-d');
            $dateTo   = $end->format('Y-m-d');
        }

        // Total pemasukan mitra hanya untuk Developer. Bila pembayaran pelanggan reseller ikut
        // dihitung (owner all/reseller), total masuk/pajak/selisih disembunyikan untuk role lain.
        $canSeeRevenue = can_see_mitra_revenue();
        $hideCredit    = !$canSeeRevenue && in_array($ownerFilter, ['all', 'reseller']);

        // ── Kredit: pembayaran invoice ───────────────────────────────────────
        $credits = collect();
        if (!$typeFilter || $typeFilter === 'credit') {
            // Pembayaran pelanggan admin (reseller_id IS NULL)
            if (in_array($ownerFilter, ['all', 'admin'])) {
                $adminPayQ = \App\Models\Payment::with(['invoice', 'customer:id,name,reseller_id'])
                    ->whereHas('customer', fn($q) => $q->whereNull('reseller_id'))
                    ->whereBetween('paid_at', [$start, $end])
                    ->orderBy('paid_at');
                foreach ($adminPayQ->get() as $p) {
                    $inv    = $p->invoice;
                    $amount = (int) round($inv
                        ? max(0, (float) $inv->total_amount - (float) ($inv->admin_fee ?? 0))
                        : (float) $p->amount);
                    $credits->push([
                        'date'        => $p->paid_at,
                        'type'        => 'credit',
                        'kind'        => 'payment',
                        'owner'       => 'admin',
                        'reseller'    => 'Admin / ISP',
                        'reseller_id' => null,
                        'description' => 'Pembayaran ' . ($p->customer->name ?? '-')
                                         . ' (' . ($inv->invoice_number ?? ($p->payment_number ?? '-')) . ')',
                        'reference'   => $inv->invoice_number ?? ($p->payment_number ?? '-'),
                        'credit'      => $amount,
                        'debit'       => 0,
                        'status'      => 'paid',
                        'method'      => $p->method ?? null,
                    ]);
                }
            }
            // Pembayaran pelanggan reseller
            if (in_array($ownerFilter, ['all', 'reseller'])) {
                $sr2 = safe_reseller_ids();
                $payQ = \App\Models\Payment::with(['invoice', 'customer:id,name,reseller_id', 'customer.reseller:id,name'])
                    ->whereHas('customer', fn($q) => $q->whereNotNull('reseller_id')->when($sr2 !== null, fn($q) => $q->whereIn('reseller_id', $sr2)))
                    ->whereBetween('paid_at', [$start, $end])
                    ->orderBy('paid_at');
                if ($resellerFilter) {
                    $payQ->whereHas('customer', fn($q) => $q->where('reseller_id', $resellerFilter));
                }
                foreach ($payQ->get() as $p) {
                    $inv    = $p->invoice;
                    $amount = (int) round($inv
                        ? max(0, (float) $inv->total_amount - (float) ($inv->admin_fee ?? 0))
                        : (float) $p->amount);
                    $credits->push([
                        'date'        => $p->paid_at,
                        'type'        => 'credit',
                        'kind'        => 'payment',
                        'owner'       => 'reseller',
                        'reseller'    => $p->customer->reseller->name ?? '-',
                        'reseller_id' => $p->customer->reseller_id,
                        'description' => 'Pembayaran ' . ($p->customer->name ?? '-')
                                         . ' (' . ($inv->invoice_number ?? ($p->payment_number ?? '-')) . ')',
                        'reference'   => $inv->invoice_number ?? ($p->payment_number ?? '-'),
                        // Pemasukan mitra hanya untuk Developer — nominal tidak dikirim ke role lain.
                        'credit'      => $canSeeRevenue ? $amount : null,
                        'hidden'      => !$canSeeRevenue,
                        'debit'       => 0,
                        'status'      => 'paid',
                        'method'      => $p->method ?? null,
                    ]);
                }
            }
        }

        // ── Debit: pencairan dana reseller (HANYA yang sudah APPROVED) ────────
        // Pencairan pending bukan transaksi keluar — masih bisa ditolak admin.
        // Tanggal transaksi pakai approved_at (saat admin approve), bukan created_at.
        $debits = collect();
        if ((!$typeFilter || $typeFilter === 'debit') && in_array($ownerFilter, ['all', 'reseller'])) {
            $sr3 = safe_reseller_ids();
            $wdQ = ResellerWithdrawal::with('reseller:id,name')
                ->where('status', 'completed')
                ->whereNotNull('approved_at')
                ->when($sr3 !== null, fn($q) => $q->whereIn('reseller_id', $sr3))
                ->whereBetween('approved_at', [$start, $end])
                ->orderBy('approved_at');
            if ($resellerFilter) {
                $wdQ->where('reseller_id', $resellerFilter);
            }
            foreach ($wdQ->get() as $w) {
                $debits->push([
                    'date'        => $w->approved_at,
                    'type'        => 'debit',
                    'kind'        => 'withdrawal',
                    'owner'       => 'reseller',
                    'reseller'    => $w->reseller->name ?? '-',
                    'reseller_id' => $w->reseller_id,
                    'description' => 'Pencairan Dana' . ($w->notes ? ' — ' . $w->notes : ''),
                    'reference'   => 'WD-' . str_pad($w->id, 6, '0', STR_PAD_LEFT),
                    'credit'      => 0,
                    'debit'       => (int) round((float) ($w->net_amount ?? $w->amount)),
                    'status'      => $w->status,
                    'method'      => null,
                ]);
            }
        }

        $all  = $credits->concat($debits)->sortByDesc('date')->values();
        $page = max(1, (int) $request->input('page', 1));

        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
            $all->slice(($page - 1) * $perPage, $perPage)->values(),
            $all->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->except('page')]
        );

        $totalCredit = $credits->sum('credit');
        $totalDebit  = $debits->sum('debit');

        // Estimasi beban pajak dari total kredit (tanpa beban custom reseller)
        $bebanBd    = \App\Support\ResellerRevenue::breakdown((float) $totalCredit, []);
        $totalPpn   = $bebanBd['ppn'];
        $totalGov   = $bebanBd['gov_total'];
        $govPercent = \App\Support\ResellerRevenue::govPercentTotal();
        $totalBeban = $totalPpn + $totalGov;
        if ($hideCredit) {
            $totalCredit = $totalPpn = $totalGov = $totalBeban = null;
        }

        return view('kemitraan.transaksi', compact(
            'resellers', 'paginator', 'dateFrom', 'dateTo',
            'typeFilter', 'ownerFilter', 'resellerFilter', 'perPage',
            'totalCredit', 'totalDebit',
            'totalPpn', 'totalGov', 'govPercent', 'totalBeban', 'hideCredit'
        ));
    }
}
