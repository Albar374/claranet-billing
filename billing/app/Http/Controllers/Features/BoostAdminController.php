<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerBoost;
use App\Models\Setting;
use App\Models\SpeedBoost;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Boost;
use App\Support\Features\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Admin: Speed Boost — produk, daftar boost aktif/riwayat, beri boost, hentikan, pengaturan.
 * Permission: boosts.index (lihat); aksi tulis wajib boosts.manage (atau boosts.index.edit).
 */
class BoostAdminController extends Controller
{
    private const RATE_RULE = ['nullable', 'string', 'max:20', 'regex:/^\d+(?:\.\d+)?[kKmMgG]?$/'];

    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'boosts.manage') || $ctx->canAccessPermission($u, 'boosts.index.edit');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Speed Boost.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Speed Boost belum ada. Jalankan php artisan migrate.');
    }

    public function index(Request $request)
    {
        if (!Boost::ready()) return $this->notReady();

        $status = (string) $request->input('status', 'active');
        $q = CustomerBoost::with(['customer:id,name,customer_id,whatsapp', 'boost:id,name,rate_limit_up,rate_limit_down,mikrotik_profile', 'creator:id,name'])
            ->latest('id');
        if (array_key_exists($status, CustomerBoost::STATUSES)) $q->where('status', $status);
        if ($s = trim((string) $request->input('search'))) {
            $q->whereIn('customer_id', Customer::where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                ->orWhere('customer_id', 'like', "%{$s}%")->orWhere('whatsapp', 'like', "%{$s}%"))->pluck('id'));
        }
        $boosts = $q->paginate(25)->withQueryString();

        $monthStart = now()->startOfMonth();
        $summary = [
            'active'        => CustomerBoost::where('status', 'active')->count(),
            'sold_month'    => CustomerBoost::whereIn('status', ['active', 'expired', 'cancelled'])->where('created_at', '>=', $monthStart)->count(),
            'revenue_month' => (float) CustomerBoost::whereIn('status', ['active', 'expired', 'cancelled'])->where('created_at', '>=', $monthStart)->sum('price'),
            'failed_month'  => CustomerBoost::where('status', 'failed')->where('created_at', '>=', $monthStart)->count(),
        ];
        $products = SpeedBoost::orderBy('sort_order')->orderBy('price')->get();
        $settings = [
            'boost_enabled'        => Boost::enabled(),
            'boost_notify_wa'      => (string) setting('boost_notify_wa', '1') === '1',
            'boost_allow_reseller' => (string) setting('boost_allow_reseller', '0') === '1',
        ];
        $canManage = $this->canManage();

        return view('features.boost.admin.index', compact('boosts', 'summary', 'products', 'settings', 'status', 'canManage'));
    }

    /** Cari pelanggan (AJAX) untuk form beri boost. */
    public function search(Request $request)
    {
        $s = trim((string) $request->input('q'));
        if (mb_strlen($s) < 2) return response()->json([]);
        $rows = Customer::where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                ->orWhere('customer_id', 'like', "%{$s}%")
                ->orWhere('whatsapp', 'like', "%{$s}%"))
            ->orderBy('name')->limit(15)->get(['id', 'name', 'customer_id', 'status', 'service_status']);
        return response()->json($rows->map(fn ($c) => [
            'id'    => $c->id,
            'label' => "{$c->name} ({$c->customer_id})" . ($c->service_status === 'isolir' ? ' — ISOLIR' : ($c->status !== 'active' ? ' — ' . $c->status : '')),
        ]));
    }

    /** Beri boost ke pelanggan (gratis atau potong saldo), source 'admin'. */
    public function grant(Request $request)
    {
        $this->authorizeManage();
        if (!Boost::ready()) return $this->notReady();
        $data = $request->validate([
            'customer_id'    => 'required|integer',
            'speed_boost_id' => 'required|integer',
            'charge'         => 'required|in:free,saldo',
        ]);
        $customer = Customer::find($data['customer_id']);
        $boost    = SpeedBoost::find($data['speed_boost_id']);
        if (!$customer || !$boost) return back()->with('error', 'Pelanggan / produk tidak ditemukan.');

        $price = $data['charge'] === 'free' ? 0.0 : (float) $boost->price;
        try {
            $cb = Boost::purchase($customer, $boost, 'admin', auth()->id(), $price);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        if ($cb->status !== 'active') {
            return back()->with('error', "Boost gagal diterapkan ke jaringan" . ($price > 0 ? ' (saldo dikembalikan)' : '') . ": {$cb->error}");
        }
        return back()->with('success', "Speed Boost {$boost->name} aktif untuk {$customer->name} sampai " . $cb->ends_at?->format('d/m/Y H:i')
            . ($price > 0 ? ' · saldo terpotong ' . Boost::rp($price) : ' · gratis') . '.');
    }

    /** Hentikan boost aktif (revert manual) + opsional refund prorata sisa waktu ke saldo. */
    public function stop(Request $request, CustomerBoost $customerBoost)
    {
        $this->authorizeManage();
        $cb = $customerBoost;
        if ($cb->status !== 'active') return back()->with('error', 'Boost ini sudah tidak aktif.');

        $remainingRatio = 0.0;
        if ($cb->starts_at && $cb->ends_at && $cb->ends_at->isFuture()) {
            $total = max(1, $cb->starts_at->diffInSeconds($cb->ends_at, true));
            $remainingRatio = min(1, now()->diffInSeconds($cb->ends_at, true) / $total);
        }

        try {
            Boost::revert($cb, 'cancelled', $request->boolean('force'));
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage() . ' Centang "paksa" untuk menutup tanpa revert jaringan.');
        }
        $cb->refresh();
        $msg = 'Speed Boost dihentikan' . ($cb->error ? " ({$cb->error})" : '') . '.';

        $refund = round((float) $cb->price * $remainingRatio);
        if ($request->boolean('refund') && $refund > 0 && $cb->customer) {
            try {
                Wallet::credit($cb->customer, $refund, 'refund', 'Refund sisa Speed Boost ' . ($cb->boost?->name ?? ''), $cb, auth()->id());
                $msg .= ' Refund prorata ' . Boost::rp($refund) . ' masuk ke saldo pelanggan.';
            } catch (\Throwable $e) {
                Log::warning("[Boost] refund stop cb={$cb->id}: " . $e->getMessage());
                $msg .= ' Refund gagal: ' . $e->getMessage();
            }
        }
        return back()->with('success', $msg);
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        Setting::set('boost_enabled', $request->boolean('boost_enabled') ? '1' : '0', 'Speed Boost aktif', 'boolean', 'boost');
        Setting::set('boost_notify_wa', $request->boolean('boost_notify_wa') ? '1' : '0', 'Notifikasi WA Speed Boost', 'boolean', 'boost');
        Setting::set('boost_allow_reseller', $request->boolean('boost_allow_reseller') ? '1' : '0', 'Speed Boost untuk pelanggan mitra', 'boolean', 'boost');
        return back()->with('success', 'Pengaturan Speed Boost disimpan.');
    }

    // ── Produk ───────────────────────────────────────────────────────────────

    public function products()
    {
        if (!Boost::ready()) return $this->notReady();
        $products = SpeedBoost::withCount([
            'customerBoosts as sold_count' => fn ($q) => $q->whereIn('status', ['active', 'expired', 'cancelled']),
            'customerBoosts as active_count' => fn ($q) => $q->where('status', 'active'),
        ])->orderBy('sort_order')->orderBy('price')->get();
        $canManage = $this->canManage();
        return view('features.boost.admin.products', compact('products', 'canManage'));
    }

    public function create()
    {
        $this->authorizeManage();
        if (!Boost::ready()) return $this->notReady();
        return view('features.boost.admin.form', ['boost' => new SpeedBoost(['is_active' => true, 'duration_hours' => 24, 'sort_order' => 0])]);
    }

    public function store(Request $request)
    {
        $this->authorizeManage();
        SpeedBoost::create($this->validated($request));
        return redirect()->route('boosts.products.index')->with('success', 'Produk Speed Boost dibuat.');
    }

    public function edit(SpeedBoost $boost)
    {
        $this->authorizeManage();
        return view('features.boost.admin.form', compact('boost'));
    }

    public function update(Request $request, SpeedBoost $boost)
    {
        $this->authorizeManage();
        $boost->update($this->validated($request));
        return redirect()->route('boosts.products.index')->with('success', 'Produk Speed Boost diperbarui.');
    }

    public function destroy(SpeedBoost $boost)
    {
        $this->authorizeManage();
        if ($boost->customerBoosts()->exists()) {
            // Ada riwayat pembelian → nonaktifkan saja (riwayat tetap utuh).
            $boost->update(['is_active' => false]);
            return back()->with('success', "Produk {$boost->name} sudah pernah dibeli — dinonaktifkan (riwayat tetap tersimpan).");
        }
        $boost->delete();
        return back()->with('success', 'Produk Speed Boost dihapus.');
    }

    /** Satuan gaya RouterOS: "512k", "50M", "1G". '' → null. */
    private static function normRate(string $r): ?string
    {
        if ($r === '') return null;
        $unit = substr($r, -1);
        if (ctype_digit($unit)) return $r;
        return substr($r, 0, -1) . (strtolower($unit) === 'k' ? 'k' : strtoupper($unit));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'             => 'required|string|max:120',
            'description'      => 'nullable|string|max:1000',
            'rate_limit_up'    => self::RATE_RULE,
            'rate_limit_down'  => self::RATE_RULE,
            'mikrotik_profile' => 'nullable|string|max:100',
            'duration_hours'   => 'required|integer|min:1|max:8760',
            'price'            => 'required|numeric|min:0|max:100000000',
            'sort_order'       => 'nullable|integer|min:0|max:9999',
        ], [
            'rate_limit_up.regex'   => 'Format kecepatan upload seperti "50M", "512k" atau "1G".',
            'rate_limit_down.regex' => 'Format kecepatan download seperti "50M", "512k" atau "1G".',
        ]);
        $up   = trim((string) ($data['rate_limit_up'] ?? ''));
        $down = trim((string) ($data['rate_limit_down'] ?? ''));
        // Salah satu diisi → yang lain disamakan (boost simetris).
        if ($up === '' && $down !== '') $up = $down;
        if ($down === '' && $up !== '') $down = $up;
        if ($up === '' && trim((string) ($data['mikrotik_profile'] ?? '')) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'rate_limit_down' => 'Isi kecepatan boost (wajib untuk RADIUS & IP statis) atau nama profil MikroTik.',
            ]);
        }
        return [
            'name'             => trim($data['name']),
            'description'      => $data['description'] ?? null,
            'rate_limit_up'    => self::normRate($up),
            'rate_limit_down'  => self::normRate($down),
            'mikrotik_profile' => trim((string) ($data['mikrotik_profile'] ?? '')) ?: null,
            'duration_hours'   => (int) $data['duration_hours'],
            'price'            => round((float) $data['price'], 2),
            'is_active'        => $request->boolean('is_active'),
            'sort_order'       => (int) ($data['sort_order'] ?? 0),
        ];
    }
}
