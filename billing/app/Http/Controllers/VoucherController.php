<?php

namespace App\Http\Controllers;

use App\Models\FinanceAccount;
use App\Models\HotspotVoucher;
use App\Models\HotspotVoucherBatch;
use App\Models\HotspotVoucherProfile;
use App\Models\HotspotVoucherSale;
use App\Models\MikrotikDevice;
use App\Models\Reseller;
use App\Models\Setting;
use App\Support\Features\Voucher\VoucherRouter;
use App\Support\Features\Voucher\VoucherService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Voucher Hotspot MikroTik: profil, generate batch, kirim ke router (manual),
 * sync status, cetak kartu, penjualan & laporan.
 * Permission: vouchers.index (+ .edit untuk aksi tulis), vouchers.report.
 */
class VoucherController extends Controller
{
    private const MENU = 'vouchers.index';

    public function __construct(private VoucherService $svc)
    {
    }

    private function ensureEdit(): void
    {
        abort_unless((bool) auth()->user()?->canEditMenu(self::MENU), 403, 'Anda hanya memiliki akses lihat pada menu Voucher.');
    }

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(self::MENU);
    }

    private function devices()
    {
        return MikrotikDevice::whereNull('reseller_id')->orderBy('name')->get(['id', 'name', 'host', 'is_active']);
    }

    // ── Dashboard + daftar batch ───────────────────────────────────────────
    public function index(Request $request)
    {
        $profiles = HotspotVoucherProfile::with('device:id,name')->orderBy('name')->get();
        $stock = HotspotVoucher::where('status', 'baru')->whereNull('sale_id')->whereNull('reseller_id')
            ->selectRaw('profile_id, COUNT(*) c, SUM(pushed) pushed')->groupBy('profile_id')->get()->keyBy('profile_id');
        $counts = VoucherService::statusCounts();
        $today = HotspotVoucherSale::whereDate('created_at', today());
        $month = HotspotVoucherSale::where('created_at', '>=', now()->startOfMonth());
        $summary = [
            'today_qty'   => (int) (clone $today)->sum('qty'),
            'today_total' => (float) (clone $today)->sum('total'),
            'month_total' => (float) (clone $month)->sum('total'),
            'unpaid'      => (float) HotspotVoucherSale::where('payment_status', 'unpaid')->sum('total'),
        ];

        $batches = HotspotVoucherBatch::with(['profile:id,name', 'reseller:id,name'])
            ->withCount([
                'vouchers',
                'vouchers as sold_count'   => fn ($q) => $q->where('status', '!=', 'baru'),
                'vouchers as pushed_count' => fn ($q) => $q->where('pushed', true),
            ])
            ->when($request->filled('profile_id'), fn ($q) => $q->where('profile_id', $request->integer('profile_id')))
            ->when($request->filled('push_status'), fn ($q) => $q->where('push_status', $request->input('push_status')))
            ->when($request->input('owner') === 'mitra', fn ($q) => $q->whereNotNull('reseller_id'))
            ->when($request->input('owner') === 'isp', fn ($q) => $q->whereNull('reseller_id'))
            ->latest('id')->paginate(20)->withQueryString();

        $devices  = $this->devices();
        $accounts = FinanceAccount::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name']);
        $canEdit  = $this->canEdit();

        return view('vouchers.index', compact('profiles', 'stock', 'counts', 'summary', 'batches', 'devices', 'accounts', 'canEdit'));
    }

    // ── Daftar kode voucher ───────────────────────────────────────────────
    public function codes(Request $request)
    {
        $vouchers = HotspotVoucher::with(['profile:id,name', 'batch:id,code', 'reseller:id,name'])
            ->when($request->filled('q'), fn ($q) => $q->where('username', 'like', '%' . trim($request->input('q')) . '%'))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('profile_id'), fn ($q) => $q->where('profile_id', $request->integer('profile_id')))
            ->when($request->filled('reseller_id'), fn ($q) => $q->where('reseller_id', $request->integer('reseller_id')))
            ->latest('id')->paginate(50)->withQueryString();
        $profiles  = HotspotVoucherProfile::orderBy('name')->get(['id', 'name']);
        $resellers = Reseller::orderBy('name')->get(['id', 'name']);

        return view('vouchers.codes', compact('vouchers', 'profiles', 'resellers'));
    }

    // ── Profil voucher ────────────────────────────────────────────────────
    public function profiles()
    {
        $profiles = HotspotVoucherProfile::with('device:id,name')->withCount('vouchers')->orderBy('name')->get();
        $devices  = $this->devices();
        $canEdit  = $this->canEdit();
        return view('vouchers.profiles', compact('profiles', 'devices', 'canEdit'));
    }

    private function profileData(Request $request): array
    {
        $v = $request->validate([
            'name'               => 'required|string|max:100',
            'mikrotik_device_id' => ['nullable', 'integer', Rule::exists((new MikrotikDevice)->getTable(), 'id')],
            'hotspot_profile'    => 'required|string|max:100',
            'hotspot_server'     => 'nullable|string|max:100',
            'limit_uptime'       => ['nullable', 'string', 'max:30', 'regex:/^(\d+[wdhms])+$|^\d{1,2}:\d{2}:\d{2}$/i'],
            'validity_hours'     => 'nullable|integer|min:1|max:87600',
            'quota_mb'           => 'nullable|integer|min:1|max:10485760',
            'price'              => 'required|numeric|min:0',
            'mitra_price'        => 'nullable|numeric|min:0',
            'code_length'        => 'required|integer|min:4|max:16',
            'code_format'        => ['required', Rule::in(array_keys(HotspotVoucherProfile::CODE_FORMATS))],
            'prefix'             => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9_-]*$/'],
            'user_mode'          => ['required', Rule::in(array_keys(HotspotVoucherProfile::USER_MODES))],
            'login_url'          => 'nullable|string|max:191',
            'color'              => ['nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'notes'              => 'nullable|string|max:1000',
        ], [
            'limit_uptime.regex' => 'Format durasi RouterOS, contoh: 3h, 1d, 1w2d, 30m.',
        ]);
        $v['mitra_price']   = $v['mitra_price'] ?? $v['price'];
        $v['mitra_enabled'] = $request->boolean('mitra_enabled');
        $v['is_active']     = $request->boolean('is_active', true);
        $v['limit_uptime']  = isset($v['limit_uptime']) ? strtolower(trim($v['limit_uptime'])) : null;
        return $v;
    }

    public function profileStore(Request $request)
    {
        $data = $this->profileData($request) + ['created_by' => auth()->id()];
        HotspotVoucherProfile::create($data);
        return back()->with('success', 'Profil voucher dibuat.');
    }

    public function profileUpdate(Request $request, HotspotVoucherProfile $profile)
    {
        $profile->update($this->profileData($request));
        return back()->with('success', 'Profil voucher diperbarui.');
    }

    public function profileDestroy(HotspotVoucherProfile $profile)
    {
        if ($profile->vouchers()->exists()) {
            $profile->update(['is_active' => false]);
            return back()->with('warning', 'Profil sudah memiliki voucher — dinonaktifkan (tidak dihapus).');
        }
        $profile->delete();
        return back()->with('success', 'Profil voucher dihapus.');
    }

    /** AJAX: ambil daftar user-profile & server hotspot dari router (read-only, atas klik admin). */
    public function routerProfiles(MikrotikDevice $device, VoucherRouter $router)
    {
        $this->ensureEdit();
        abort_if($device->reseller_id, 404);
        $data = $router->hotspotProfiles($device);
        if (!$data) {
            return response()->json(['ok' => false, 'message' => $router->lastError ?: 'Tidak ada data dari router.'], 422);
        }
        return response()->json(['ok' => true] + $data);
    }

    // ── Batch ─────────────────────────────────────────────────────────────
    public function batchStore(Request $request)
    {
        $v = $request->validate([
            'profile_id'  => 'required|integer|exists:hotspot_voucher_profiles,id',
            'qty'         => 'required|integer|min:1|max:' . VoucherService::MAX_BATCH,
            'reseller_id' => 'nullable|integer|exists:resellers,id',
            'notes'       => 'nullable|string|max:500',
        ]);
        $profile = HotspotVoucherProfile::findOrFail($v['profile_id']);
        $batch = $this->svc->generateBatch($profile, (int) $v['qty'], $v['reseller_id'] ?? null, auth()->id(), $v['notes'] ?? null);
        return redirect()->route('vouchers.batches.show', $batch)
            ->with('success', "{$batch->qty} voucher dibuat (batch {$batch->code}). Klik \"Kirim ke Router\" untuk mengaktifkan di MikroTik.");
    }

    public function batchShow(Request $request, HotspotVoucherBatch $batch)
    {
        $batch->load(['profile.device', 'reseller', 'creator']);
        $vouchers = $batch->vouchers()->with('sale:id,sale_number')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->orderBy('id')->paginate(100)->withQueryString();
        $counts   = collect(HotspotVoucher::STATUSES)->keys()->mapWithKeys(fn ($s) => [$s => $batch->vouchers()->where('status', $s)->count()])->all();
        $accounts = FinanceAccount::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name']);
        $canEdit  = $this->canEdit();
        $canDelete = $this->svc->canDeleteBatch($batch);
        return view('vouchers.batch', compact('batch', 'vouchers', 'counts', 'accounts', 'canEdit', 'canDelete'));
    }

    public function batchDestroy(HotspotVoucherBatch $batch)
    {
        if (!$this->svc->canDeleteBatch($batch)) {
            return back()->with('error', 'Batch tidak bisa dihapus: sudah ada voucher yang dikirim ke router / terjual.');
        }
        $batch->vouchers()->delete();
        $batch->delete();
        return redirect()->route('vouchers.index')->with('success', 'Batch dihapus.');
    }

    /** "Kirim ke Router" — satu-satunya jalur penulisan voucher ke MikroTik. */
    public function batchPush(HotspotVoucherBatch $batch, VoucherRouter $router)
    {
        $this->ensureEdit();
        @set_time_limit(300);
        $res = $router->pushBatch($batch);
        return back()->with($res['ok'] ? 'success' : 'error', 'Kirim ke router: ' . $res['message']);
    }

    public function batchSync(HotspotVoucherBatch $batch, VoucherRouter $router)
    {
        $this->ensureEdit();
        $batch->loadMissing('profile.device');
        if (!$batch->profile?->device) return back()->with('error', 'Profil voucher belum memilih router.');
        @set_time_limit(300);
        $res = $router->syncDevice($batch->profile->device, [$batch->id]);
        return back()->with($res['ok'] ? 'success' : 'error', 'Sync: ' . $res['message']);
    }

    /** Sync semua voucher di satu router (atau semua router yang punya profil voucher). */
    public function sync(Request $request, VoucherRouter $router)
    {
        $this->ensureEdit();
        @set_time_limit(600);
        $ids = $request->filled('device_id')
            ? [$request->integer('device_id')]
            : HotspotVoucherProfile::whereNotNull('mikrotik_device_id')->distinct()->pluck('mikrotik_device_id')->all();
        $msgs = []; $ok = true;
        foreach (MikrotikDevice::whereIn('id', $ids)->get() as $d) {
            $r = $router->syncDevice($d);
            $ok = $ok && $r['ok'];
            $msgs[] = "{$d->name}: {$r['message']}";
        }
        if (!$msgs) return back()->with('warning', 'Belum ada profil voucher yang terhubung ke router.');
        return back()->with($ok ? 'success' : 'error', implode(' | ', $msgs));
    }

    // ── Cetak ─────────────────────────────────────────────────────────────
    public function print(Request $request)
    {
        $q = HotspotVoucher::with('profile')->orderBy('id');
        if ($request->filled('batch'))       $q->where('batch_id', $request->integer('batch'));
        elseif ($request->filled('sale'))    $q->where('sale_id', $request->integer('sale'));
        elseif ($request->filled('ids'))     $q->whereIn('id', array_map('intval', explode(',', (string) $request->input('ids'))));
        else abort(404);
        if ($request->filled('status')) $q->where('status', $request->input('status'));
        $vouchers = $q->limit(2000)->get();
        return $this->printView($request, $vouchers);
    }

    public static function printViewData(Request $request, $vouchers): array
    {
        $layout = $request->input('layout') === 'thermal' ? 'thermal' : 'a4';
        $withQr = $request->boolean('qr', true);
        return [
            'vouchers' => $vouchers,
            'layout'   => $layout,
            'withQr'   => $withQr,
            'perRow'   => max(2, min(6, (int) $request->input('cols', 4))),
            'ispName'  => (string) Setting::get('app_name', config('app.name')),
            'showPrice'=> $request->boolean('price', true),
        ];
    }

    private function printView(Request $request, $vouchers)
    {
        return view('vouchers.print', self::printViewData($request, $vouchers));
    }

    // ── Penjualan ─────────────────────────────────────────────────────────
    public function sales(Request $request)
    {
        $sales = HotspotVoucherSale::with(['profile:id,name', 'reseller:id,name', 'seller:id,name'])
            ->when($request->filled('channel'), fn ($q) => $q->where('channel', $request->input('channel')))
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', $request->input('payment_status')))
            ->when($request->filled('reseller_id'), fn ($q) => $q->where('reseller_id', $request->integer('reseller_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->input('to')))
            ->latest('id')->paginate(30)->withQueryString();
        $resellers = Reseller::orderBy('name')->get(['id', 'name']);
        $accounts  = FinanceAccount::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name']);
        $canEdit   = $this->canEdit();
        return view('vouchers.sales', compact('sales', 'resellers', 'accounts', 'canEdit'));
    }

    public function saleStore(Request $request)
    {
        $v = $request->validate([
            'profile_id'     => 'required|integer|exists:hotspot_voucher_profiles,id',
            'qty'            => 'nullable|integer|min:1|max:' . VoucherService::MAX_BATCH,
            'voucher_ids'    => 'nullable|array',
            'voucher_ids.*'  => 'integer',
            'unit_price'     => 'nullable|numeric|min:0',
            'buyer_name'     => 'nullable|string|max:120',
            'buyer_phone'    => 'nullable|string|max:30',
            'payment_method' => 'nullable|string|max:30',
            'account_id'     => 'nullable|integer',
            'notes'          => 'nullable|string|max:500',
        ]);
        if (empty($v['qty']) && empty($v['voucher_ids'])) {
            return back()->withErrors(['qty' => 'Isi jumlah atau pilih voucher.'])->withInput();
        }
        $profile = HotspotVoucherProfile::findOrFail($v['profile_id']);
        $sale = $this->svc->sell($profile, $v, auth()->id());
        return redirect()->route('vouchers.sales.index')
            ->with('success', "Penjualan {$sale->sale_number}: {$sale->qty} voucher, " . VoucherService::rp($sale->total) . '.')
            ->with('voucher_print_sale', $sale->id);
    }

    public function salePay(Request $request, HotspotVoucherSale $sale)
    {
        $this->ensureEdit();
        $v = $request->validate([
            'account_id'     => 'nullable|integer',
            'payment_method' => 'nullable|string|max:30',
        ]);
        $this->svc->markPaid($sale, $v['account_id'] ?? null, auth()->id(), $v['payment_method'] ?? null);
        return back()->with('success', "Penjualan {$sale->sale_number} ditandai lunas.");
    }

    // ── Laporan ───────────────────────────────────────────────────────────
    public function report(Request $request)
    {
        $from = $request->filled('from') ? Carbon::parse($request->input('from')) : now()->startOfMonth();
        $to   = $request->filled('to') ? Carbon::parse($request->input('to')) : now();
        if ($from->gt($to)) [$from, $to] = [$to, $from];
        $resellerId = $request->filled('reseller_id') ? $request->integer('reseller_id') : null;

        $data      = $this->svc->report($from, $to, $resellerId);
        $profiles  = HotspotVoucherProfile::orderBy('name')->get(['id', 'name'])->keyBy('id');
        $resellers = Reseller::orderBy('name')->get(['id', 'name']);
        $counts    = VoucherService::statusCounts($resellerId);

        return view('vouchers.report', compact('data', 'profiles', 'resellers', 'counts', 'from', 'to', 'resellerId'));
    }
}
