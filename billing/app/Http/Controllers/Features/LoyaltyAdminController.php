<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\SpeedBoost;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Loyalty\Loyalty;
use App\Support\Features\Loyalty\LoyaltyException;
use App\Support\Features\Loyalty\LoyaltyRedemption;
use App\Support\Features\Loyalty\LoyaltyReward;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Admin: Poin Loyalitas — aturan perolehan & masa berlaku, katalog hadiah, ledger poin, penukaran,
 * koreksi poin manual. Permission: loyalty.index (lihat); aksi tulis wajib loyalty.index.edit.
 */
class LoyaltyAdminController extends Controller
{
    private const RULE_KEYS = [
        'loyalty_points_ontime', 'loyalty_points_autopay', 'loyalty_points_referral',
        'loyalty_points_tenure', 'loyalty_tenure_every_months', 'loyalty_expiry_months',
    ];

    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'loyalty.index.edit');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Poin Loyalitas.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Poin Loyalitas belum ada. Jalankan php artisan migrate.');
    }

    public function index(Request $request)
    {
        if (!Loyalty::ready()) return $this->notReady();

        $rewards = LoyaltyReward::with('speedBoost:id,name,duration_hours,price')
            ->orderBy('sort')->orderBy('points')->orderBy('id')->get();
        $redeemCounts = LoyaltyRedemption::where('status', 'done')->select('reward_id', DB::raw('COUNT(*) as n'))
            ->groupBy('reward_id')->pluck('n', 'reward_id');

        $source = (string) $request->input('source', '');
        $search = trim((string) $request->input('search', ''));
        $ledger = DB::table('customer_points as p')
            ->leftJoin('customers as c', 'c.id', '=', 'p.customer_id')
            ->select('p.id', 'p.customer_id', 'p.points', 'p.source', 'p.notes', 'p.created_at', 'p.expires_at', 'p.remaining',
                'c.name as customer_name', 'c.customer_id as customer_code')
            ->when($source !== '', fn ($q) => $q->where('p.source', $source))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('c.name', 'like', "%{$search}%")
                ->orWhere('c.customer_id', 'like', "%{$search}%")->orWhere('c.whatsapp', 'like', "%{$search}%")))
            ->orderByDesc('p.id')->paginate(30)->withQueryString();

        $redemptions = LoyaltyRedemption::with(['customer:id,name,customer_id', 'creator:id,name'])->latest('id')->limit(20)->get();

        $monthStart = now()->startOfMonth();
        $summary = [
            'outstanding'   => (int) DB::table('customers')->sum('total_points'),
            'earned_month'  => (int) DB::table('customer_points')->where('points', '>', 0)->where('created_at', '>=', $monthStart)
                ->whereNotIn('source', ['refund'])->sum('points'),
            'redeem_month'  => LoyaltyRedemption::where('status', 'done')->where('created_at', '>=', $monthStart)->count(),
            'expiring_30'   => (int) DB::table('customer_points')->where('remaining', '>', 0)->whereNotNull('expires_at')
                ->whereBetween('expires_at', [now(), now()->addDays(30)])->sum('remaining'),
        ];

        $settings = ['loyalty_enabled' => Loyalty::enabled()];
        foreach (array_merge(self::RULE_KEYS, ['loyalty_include_reseller', 'loyalty_notify_wa']) as $k) {
            $settings[$k] = Loyalty::setting($k);
        }
        $boosts = Schema::hasTable('speed_boosts')
            ? SpeedBoost::orderBy('sort_order')->orderBy('price')->get(['id', 'name', 'duration_hours', 'price', 'is_active'])
            : collect();
        $canManage = $this->canManage();
        $sources = Loyalty::SOURCE_LABELS;
        $pointsPerAmount = (int) setting('points_per_amount', 10000);

        return view('features.loyalty.admin.index', compact(
            'rewards', 'redeemCounts', 'ledger', 'redemptions', 'summary', 'settings', 'boosts',
            'canManage', 'sources', 'source', 'search', 'pointsPerAmount'
        ));
    }

    /** Cari pelanggan (AJAX) untuk form koreksi poin. */
    public function search(Request $request)
    {
        $s = trim((string) $request->input('q'));
        if (mb_strlen($s) < 2 || !Loyalty::ready()) return response()->json([]);
        $rows = Customer::where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                ->orWhere('customer_id', 'like', "%{$s}%")
                ->orWhere('whatsapp', 'like', "%{$s}%"))
            ->orderBy('name')->limit(15)->get(['id', 'name', 'customer_id', 'total_points']);
        return response()->json($rows->map(fn ($c) => [
            'id'    => $c->id,
            'label' => "{$c->name} ({$c->customer_id}) — " . number_format((int) $c->total_points, 0, ',', '.') . ' poin',
        ]));
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'loyalty_points_ontime'       => 'required|integer|min:0|max:100000',
            'loyalty_points_autopay'      => 'required|integer|min:0|max:100000',
            'loyalty_points_referral'     => 'required|integer|min:0|max:100000',
            'loyalty_points_tenure'       => 'required|integer|min:0|max:100000',
            'loyalty_tenure_every_months' => 'required|integer|min:1|max:120',
            'loyalty_expiry_months'       => 'required|integer|min:0|max:120',
        ]);
        $wasOn = Loyalty::enabled();
        $on = $request->boolean('loyalty_enabled');
        Setting::set('loyalty_enabled', $on ? '1' : '0', 'Poin Loyalitas aktif', 'boolean', 'loyalty');
        if ($on && !$wasOn) Setting::set('loyalty_enabled_at', now()->toDateTimeString(), 'Poin Loyalitas diaktifkan pada', 'text', 'loyalty');
        $labels = [
            'loyalty_points_ontime'       => 'Poin bayar tepat waktu',
            'loyalty_points_autopay'      => 'Poin bayar otomatis',
            'loyalty_points_referral'     => 'Poin referal berhasil',
            'loyalty_points_tenure'       => 'Poin masa berlangganan',
            'loyalty_tenure_every_months' => 'Tonggak masa berlangganan (bulan)',
            'loyalty_expiry_months'       => 'Masa berlaku poin (bulan)',
        ];
        foreach ($labels as $k => $label) {
            Setting::set($k, (string) (int) $data[$k], $label, 'number', 'loyalty');
        }
        Setting::set('loyalty_include_reseller', $request->boolean('loyalty_include_reseller') ? '1' : '0', 'Poin untuk pelanggan mitra', 'boolean', 'loyalty');
        Setting::set('loyalty_notify_wa', $request->boolean('loyalty_notify_wa') ? '1' : '0', 'WA saat poin bertambah', 'boolean', 'loyalty');
        return back()->with('success', 'Pengaturan Poin Loyalitas disimpan.');
    }

    /** Koreksi poin manual (+/-), tercatat di ledger dengan nama admin. */
    public function adjust(Request $request)
    {
        $this->authorizeManage();
        if (!Loyalty::ready()) return $this->notReady();
        $data = $request->validate([
            'customer_id' => 'required|integer',
            'points'      => 'required|integer|min:-1000000|max:1000000|not_in:0',
            'note'        => 'required|string|max:200',
        ]);
        $c = Customer::find($data['customer_id']);
        if (!$c) return back()->with('error', 'Pelanggan tidak ditemukan.');
        try {
            $bal = Loyalty::adjust($c, (int) $data['points'], 'Koreksi admin: ' . $data['note'], auth()->id());
        } catch (LoyaltyException $e) {
            return back()->with('error', $e->getMessage() . ($e->shortfall > 0 ? ' (saldo poin pelanggan ' . number_format(Loyalty::balance($c), 0, ',', '.') . ').' : ''));
        }
        Log::info('[Loyalty] user=' . auth()->id() . " koreksi cust={$c->id} {$data['points']} poin");
        return back()->with('success', "Poin {$c->name} dikoreksi " . ($data['points'] > 0 ? '+' : '') . number_format((int) $data['points'], 0, ',', '.')
            . '. Saldo poin kini ' . number_format($bal, 0, ',', '.') . '.');
    }

    // ── Hadiah ───────────────────────────────────────────────────────────────

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'           => 'required|string|max:120',
            'description'    => 'nullable|string|max:500',
            'type'           => 'required|in:' . implode(',', array_keys(LoyaltyReward::TYPES)),
            'points'         => 'required|integer|min:1|max:10000000',
            'value'          => 'nullable|integer|min:0|max:100000000',
            'speed_boost_id' => 'nullable|integer|required_if:type,boost',
            'sort'           => 'nullable|integer|min:0|max:9999',
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['value'] = (int) ($data['value'] ?? 0);
        if ($data['type'] === 'boost') {
            $data['value'] = 0;
        } else {
            $data['speed_boost_id'] = null;
            if ($data['value'] <= 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['value' => 'Nilai (Rp) wajib diisi untuk hadiah saldo / potongan tagihan.']);
            }
        }
        return $data;
    }

    public function store(Request $request)
    {
        $this->authorizeManage();
        if (!Loyalty::ready()) return $this->notReady();
        LoyaltyReward::create($this->validated($request));
        return redirect()->route('loyalty.index')->with('success', 'Hadiah ditambahkan.');
    }

    public function edit(string $reward)
    {
        $this->authorizeManage();
        if (!Loyalty::ready()) return $this->notReady();
        $reward = LoyaltyReward::findOrFail($reward);
        $boosts = Schema::hasTable('speed_boosts')
            ? SpeedBoost::orderBy('sort_order')->orderBy('price')->get(['id', 'name', 'duration_hours', 'price', 'is_active'])
            : collect();
        return view('features.loyalty.admin.reward-form', compact('reward', 'boosts'));
    }

    public function update(Request $request, string $reward)
    {
        $this->authorizeManage();
        if (!Loyalty::ready()) return $this->notReady();
        LoyaltyReward::findOrFail($reward)->update($this->validated($request));
        return redirect()->route('loyalty.index')->with('success', 'Hadiah diperbarui.');
    }

    public function destroy(string $reward)
    {
        $this->authorizeManage();
        if (!Loyalty::ready()) return $this->notReady();
        $r = LoyaltyReward::findOrFail($reward);
        if (LoyaltyRedemption::where('reward_id', $r->id)->exists()) {
            $r->update(['is_active' => false]);
            return redirect()->route('loyalty.index')->with('success', 'Hadiah sudah pernah ditukar — dinonaktifkan (riwayat tetap tersimpan).');
        }
        $r->delete();
        return redirect()->route('loyalty.index')->with('success', 'Hadiah dihapus.');
    }
}
