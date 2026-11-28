<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Setting;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Fup\Fup;
use App\Support\Features\Fup\FupException;
use App\Support\Features\Fup\Models\CustomerFupState;
use App\Support\Features\Fup\Models\CustomerFupTopup;
use App\Support\Features\Fup\Models\FupRule;
use App\Support\Features\Fup\Models\FupTopup;
use App\Support\Features\Fup\Models\FupUsage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Admin: FUP & Night Boost — aturan per paket, produk tambahan kuota, pemakaian pelanggan periode berjalan,
 * beri kuota / reset pemakaian / evaluasi ulang per pelanggan, pengaturan.
 * Permission: fup.index (lihat); aksi tulis wajib fup.index.edit (menu.access + dicek ulang di sini).
 */
class FupAdminController extends Controller
{
    private const RATE = ['nullable', 'string', 'max:20', 'regex:/^\d+(?:[.,]\d+)?[kKmMgG]?$/'];

    private function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'fup.index.edit');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola FUP.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel FUP belum ada. Jalankan php artisan migrate.');
    }

    public function index(Request $request)
    {
        if (!Fup::ready()) return $this->notReady();

        $rules = FupRule::with('package:id,name,speed_download,speed_upload')->get()->keyBy('package_id');
        $packages = Package::where('is_active', true)->orderBy('name')->get(['id', 'name', 'speed_download', 'speed_upload', 'reseller_id']);
        $products = FupTopup::with('package:id,name')->orderBy('sort')->orderBy('gb')->orderBy('id')->get();

        $q = FupUsage::query()->with(['customer:id,name,customer_id,package_id,billing_date,status,service_status', 'customer.package:id,name'])
            ->where('period_end', '>', now()->toDateString());
        if ($s = trim((string) $request->input('search'))) {
            $q->whereHas('customer', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$s}%")->orWhere('customer_id', 'like', "%{$s}%")));
        }
        $filter = (string) $request->input('filter', 'all');
        $throttledIds = CustomerFupState::where('applied', 'throttle')->pluck('customer_id')->all();
        if ($filter === 'throttled') $q->whereIn('customer_id', $throttledIds ?: [0]);
        $usages = $q->orderByDesc('counted_bytes')->paginate(25)->withQueryString();
        $states = CustomerFupState::whereIn('customer_id', $usages->pluck('customer_id')->all())->get()->keyBy('customer_id');

        $log = CustomerFupTopup::with(['customer:id,name,customer_id', 'creator:id,name'])->latest('id')->limit(20)->get();
        $monthStart = now()->startOfMonth();
        $summary = [
            'rules'         => $rules->where('is_active', true)->count(),
            'throttled'     => count($throttledIds),
            'night'         => CustomerFupState::where('applied', 'night')->count(),
            'revenue_month' => (float) CustomerFupTopup::where('source', '!=', 'admin')->where('created_at', '>=', $monthStart)->sum('price'),
        ];
        $failures = CustomerFupState::whereNotNull('error')->where('updated_at', '>=', now()->subDay())
            ->with('customer:id,name,customer_id')->latest('updated_at')->limit(10)->get();
        $settings = [
            'fup_enabled'         => Fup::enabled(),
            'fup_notify_wa'       => (string) setting('fup_notify_wa', '1') === '1',
            'fup_warning_percent' => Fup::warningPercent(),
        ];
        $canManage = $this->canManage();

        return view('features.fup.admin.index', compact('rules', 'packages', 'products', 'usages', 'states', 'log', 'summary', 'failures', 'settings', 'canManage', 'filter'));
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['fup_warning_percent' => 'nullable|integer|min:1|max:99']);
        Setting::set('fup_enabled', $request->boolean('fup_enabled') ? '1' : '0', 'FUP & Night Boost aktif', 'boolean', 'fup');
        Setting::set('fup_notify_wa', $request->boolean('fup_notify_wa') ? '1' : '0', 'Notifikasi WA FUP', 'boolean', 'fup');
        Setting::set('fup_warning_percent', (string) ($data['fup_warning_percent'] ?? 80), 'Peringatan kuota FUP (%)', 'number', 'fup');
        return back()->with('success', 'Pengaturan FUP disimpan.' . ($request->boolean('fup_enabled') ? '' : ' Kecepatan yang masih terpasang dikembalikan ke paket pada putaran fup:run berikutnya.'));
    }

    // ── Aturan per paket ─────────────────────────────────────────────────────

    public function editRule(int $package)
    {
        $this->authorizeManage();
        if (!Fup::ready()) return $this->notReady();
        $pkg = Package::findOrFail($package);
        $rule = FupRule::where('package_id', $pkg->id)->first() ?? new FupRule([
            'package_id' => $pkg->id, 'is_active' => true, 'night_start' => '23:00', 'night_end' => '06:00', 'night_for_throttled' => true,
        ]);
        return view('features.fup.admin.rule-form', ['package' => $pkg, 'rule' => $rule]);
    }

    public function updateRule(Request $request, int $package)
    {
        $this->authorizeManage();
        if (!Fup::ready()) return $this->notReady();
        $pkg = Package::findOrFail($package);
        $data = $request->validate([
            'quota_gb'           => 'nullable|numeric|min:0|max:1000000',
            'throttle_rate_up'   => self::RATE,
            'throttle_rate_down' => self::RATE,
            'night_start'        => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'night_end'          => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'night_rate_up'      => self::RATE,
            'night_rate_down'    => self::RATE,
        ]);
        $quota = (float) ($data['quota_gb'] ?? 0);
        $tu = trim((string) ($data['throttle_rate_up'] ?? ''));
        $td = trim((string) ($data['throttle_rate_down'] ?? ''));
        if ($quota > 0 && ($tu === '' || $td === '')) {
            return back()->withInput()->with('error', 'Kuota diisi: kecepatan throttle upload & download wajib diisi.');
        }
        $night = $request->boolean('night_enabled');
        $ns = (string) ($data['night_start'] ?? '');
        $ne = (string) ($data['night_end'] ?? '');
        if ($night && ($ns === '' || $ne === '' || $ns === $ne)) {
            return back()->withInput()->with('error', 'Jendela malam aktif: jam mulai & selesai wajib diisi dan berbeda.');
        }
        $nu = trim((string) ($data['night_rate_up'] ?? ''));
        $nd = trim((string) ($data['night_rate_down'] ?? ''));
        if ($night && ($nu === '') !== ($nd === '')) {
            return back()->withInput()->with('error', 'Kecepatan malam: isi upload & download, atau kosongkan keduanya (hanya pemakaian malam tidak dihitung).');
        }
        if ($night && $nu === '' && !$request->boolean('night_uncounted')) {
            return back()->withInput()->with('error', 'Jendela malam aktif: isi kecepatan malam dan/atau centang "pemakaian malam tidak dihitung".');
        }

        $rule = FupRule::updateOrCreate(['package_id' => $pkg->id], [
            'is_active'           => $request->boolean('is_active'),
            'quota_gb'            => $quota > 0 ? $quota : null,
            'throttle_rate_up'    => $tu !== '' ? $tu : null,
            'throttle_rate_down'  => $td !== '' ? $td : null,
            'night_enabled'       => $night,
            'night_start'         => $ns !== '' ? $ns : null,
            'night_end'           => $ne !== '' ? $ne : null,
            'night_rate_up'       => $nu !== '' ? $nu : null,
            'night_rate_down'     => $nd !== '' ? $nd : null,
            'night_uncounted'     => $request->boolean('night_uncounted'),
            'night_for_throttled' => $request->boolean('night_for_throttled'),
        ]);
        Log::info('[FUP] user=' . auth()->id() . " simpan aturan paket={$pkg->id} rule={$rule->id}");
        return redirect()->route('fup.index')->with('success', "Aturan FUP paket {$pkg->name} disimpan. Diterapkan pada putaran fup:run berikutnya (≤ 5 menit).");
    }

    public function destroyRule(int $package)
    {
        $this->authorizeManage();
        if (!Fup::ready()) return $this->notReady();
        FupRule::where('package_id', $package)->delete();
        return redirect()->route('fup.index')->with('success', 'Aturan FUP dihapus. Pelanggan paket ini dikembalikan ke kecepatan paket pada putaran fup:run berikutnya.');
    }

    // ── Produk tambahan kuota ────────────────────────────────────────────────

    private function topupData(Request $request): array
    {
        $data = $request->validate([
            'name'        => 'required|string|max:120',
            'description' => 'nullable|string|max:1000',
            'package_id'  => 'nullable|integer|exists:packages,id',
            'gb'          => 'required|numeric|min:0.1|max:100000',
            'price'       => 'required|numeric|min:0|max:100000000',
            'days'        => 'nullable|integer|min:0|max:366',
            'sort'        => 'nullable|integer|min:-1000|max:1000',
        ]);
        $data['days'] = (int) ($data['days'] ?? 0);
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['is_active'] = $request->boolean('is_active');
        return $data;
    }

    public function storeTopup(Request $request)
    {
        $this->authorizeManage();
        if (!Fup::ready()) return $this->notReady();
        FupTopup::create($this->topupData($request));
        return back()->with('success', 'Produk tambahan kuota ditambahkan.');
    }

    public function editTopup(int $topup)
    {
        $this->authorizeManage();
        if (!Fup::ready()) return $this->notReady();
        $product = FupTopup::findOrFail($topup);
        $packages = Package::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        return view('features.fup.admin.topup-form', compact('product', 'packages'));
    }

    public function updateTopup(Request $request, int $topup)
    {
        $this->authorizeManage();
        if (!Fup::ready()) return $this->notReady();
        FupTopup::findOrFail($topup)->update($this->topupData($request));
        return redirect()->route('fup.index')->with('success', 'Produk tambahan kuota diperbarui.');
    }

    public function destroyTopup(int $topup)
    {
        $this->authorizeManage();
        if (!Fup::ready()) return $this->notReady();
        $p = FupTopup::findOrFail($topup);
        if (CustomerFupTopup::where('fup_topup_id', $p->id)->exists()) {
            $p->update(['is_active' => false]);
            return back()->with('success', 'Produk sudah pernah dibeli — dinonaktifkan (riwayat tetap tersimpan).');
        }
        $p->delete();
        return back()->with('success', 'Produk tambahan kuota dihapus.');
    }

    // ── Aksi per pelanggan ───────────────────────────────────────────────────

    public function grant(Request $request, int $customer)
    {
        $this->authorizeManage();
        if (!Fup::ready()) return $this->notReady();
        $data = $request->validate(['gb' => 'required|numeric|min:0.1|max:100000', 'note' => 'required|string|max:200']);
        $c = Customer::with(['package', 'mikrotikDevice'])->findOrFail($customer);
        try {
            $row = Fup::grant($c, (float) $data['gb'], auth()->id(), $data['note']);
        } catch (FupException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', "Tambahan kuota " . Fup::gbLabel((float) $row->gb) . " diberikan ke {$c->name}.");
    }

    public function resetUsage(int $customer)
    {
        $this->authorizeManage();
        if (!Fup::ready()) return $this->notReady();
        $c = Customer::with(['package', 'mikrotikDevice'])->findOrFail($customer);
        Fup::resetUsage($c, auth()->id());
        return back()->with('success', "Pemakaian periode ini untuk {$c->name} dinolkan.");
    }

    public function sync(int $customer)
    {
        $this->authorizeManage();
        if (!Fup::ready()) return $this->notReady();
        $c = Customer::with(['package', 'mikrotikDevice'])->findOrFail($customer);
        $res = Fup::evaluate($c);
        $label = [
            'none' => 'tidak ada perubahan (kecepatan paket)', 'unchanged' => 'tidak ada perubahan', 'applied' => 'kecepatan FUP dipasang',
            'switched' => 'kecepatan FUP diganti', 'reverted' => 'dikembalikan ke kecepatan paket', 'yield' => 'Speed Boost aktif — FUP dilepas',
            'failed' => 'gagal (lihat pesan error)', 'skipped' => 'sedang diproses, coba lagi',
        ][$res] ?? $res;
        $err = CustomerFupState::where('customer_id', $c->id)->value('error');
        return back()->with($res === 'failed' ? 'error' : 'success', "Evaluasi FUP {$c->name}: {$label}." . ($res === 'failed' && $err ? " {$err}" : ''));
    }
}
