<?php

namespace App\Http\Controllers;

use App\Models\HotspotVoucher;
use App\Models\HotspotVoucherProfile;
use App\Models\HotspotVoucherSale;
use App\Models\Reseller;
use App\Models\StaffNotification;
use App\Models\User;
use App\Support\Features\Voucher\VoucherService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Portal Mitra → Voucher Hotspot: beli voucher dari stok ISP dengan harga mitra,
 * lihat voucher milik sendiri + status, cetak kartu.
 */
class ResellerVoucherController extends Controller
{
    public function __construct(private VoucherService $svc)
    {
    }

    private function reseller(): Reseller
    {
        $r = Reseller::where('user_id', Auth::id())->first();
        abort_unless($r, 403, 'Akun mitra tidak ditemukan.');
        return $r;
    }

    public function index(Request $request)
    {
        $r = $this->reseller();
        $profiles = HotspotVoucherProfile::active()->where('mitra_enabled', true)->orderBy('mitra_price')->get();
        $stock = HotspotVoucher::where('status', 'baru')->whereNull('sale_id')->whereNull('reseller_id')
            ->whereIn('profile_id', $profiles->pluck('id'))
            ->selectRaw('profile_id, COUNT(*) c')->groupBy('profile_id')->pluck('c', 'profile_id');

        $vouchers = HotspotVoucher::with('profile:id,name')->where('reseller_id', $r->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('q'), fn ($q) => $q->where('username', 'like', '%' . trim($request->input('q')) . '%'))
            ->when($request->filled('sale'), fn ($q) => $q->where('sale_id', $request->integer('sale')))
            ->latest('id')->paginate(50)->withQueryString();
        $sales  = HotspotVoucherSale::with('profile:id,name')->where('reseller_id', $r->id)->latest('id')->limit(20)->get();
        $counts = VoucherService::statusCounts($r->id);
        $unpaid = (float) HotspotVoucherSale::where('reseller_id', $r->id)->where('payment_status', 'unpaid')->sum('total');

        return view('reseller_portal.vouchers', compact('r', 'profiles', 'stock', 'vouchers', 'sales', 'counts', 'unpaid'));
    }

    public function buy(Request $request)
    {
        $r = $this->reseller();
        $v = $request->validate([
            'profile_id' => 'required|integer|exists:hotspot_voucher_profiles,id',
            'qty'        => 'required|integer|min:1|max:' . VoucherService::MAX_BATCH,
            'notes'      => 'nullable|string|max:300',
        ]);
        $p = HotspotVoucherProfile::findOrFail($v['profile_id']);
        $sale = $this->svc->mitraPurchase($r, $p, (int) $v['qty'], true, Auth::id(), $v['notes'] ?? null);
        $this->notifyAdmins($r, $sale);

        $pending = HotspotVoucher::where('sale_id', $sale->id)->where('pushed', false)->count();
        $msg = "Pembelian {$sale->sale_number}: {$sale->qty} voucher {$p->name} (" . VoucherService::rp($sale->total) . ').';
        if ($pending) $msg .= " {$pending} voucher menunggu diaktifkan ISP di router.";
        return redirect()->route('reseller.vouchers', ['sale' => $sale->id])->with('success', $msg);
    }

    public function print(Request $request)
    {
        $r = $this->reseller();
        $q = HotspotVoucher::with('profile')->where('reseller_id', $r->id)->orderBy('id');
        if ($request->filled('sale'))     $q->where('sale_id', $request->integer('sale'));
        elseif ($request->filled('ids'))  $q->whereIn('id', array_map('intval', explode(',', (string) $request->input('ids'))));
        if ($request->filled('status'))   $q->where('status', $request->input('status'));
        $vouchers = $q->limit(2000)->get();
        abort_if($vouchers->isEmpty(), 404);
        return view('vouchers.print', VoucherController::printViewData($request, $vouchers));
    }

    private function notifyAdmins(Reseller $r, HotspotVoucherSale $sale): void
    {
        try {
            $url = route('vouchers.sales.index', ['reseller_id' => $r->id]);
            // Penerima: role Administrator/admin + role yang punya akses Edit menu Voucher.
            $roleIds = \Spatie\Permission\Models\Role::where('guard_name', 'web')
                ->where(fn ($q) => $q->whereIn('name', ['Administrator', 'admin'])
                    ->orWhereHas('permissions', fn ($p) => $p->where('name', 'vouchers.index.edit')))
                ->pluck('id');
            $ids = User::where('is_active', true)->whereHas('roles', fn ($q) => $q->whereIn('roles.id', $roleIds))->pluck('id');
            foreach ($ids as $uid) {
                StaffNotification::create([
                    'user_id'     => $uid,
                    'reseller_id' => $r->id,
                    'type'        => 'voucher_mitra_purchase',
                    'title'       => 'Pembelian Voucher Mitra',
                    'body'        => "Mitra {$r->name} membeli {$sale->qty} voucher ({$sale->sale_number}) senilai " . VoucherService::rp($sale->total) . '.',
                    'url'         => $url,
                ]);
            }
            if (class_exists(\App\Services\GroupNotifier::class)) {
                \App\Services\GroupNotifier::notify('voucher.mitra_purchase', [
                    'subject'     => $sale,
                    'reseller_id' => (int) $r->id,
                    'vars'        => [
                        'mitra'  => (string) $r->name,
                        'nomor'  => $sale->sale_number,
                        'profil' => (string) ($sale->profile?->name ?? '-'),
                        'jumlah' => (string) $sale->qty,
                        'total'  => VoucherService::rp($sale->total),
                        'link'   => $url,
                    ],
                    'url'        => $url,
                    'dedupe_key' => 'voucher-sale:' . $sale->id,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('[Voucher] notifikasi pembelian mitra gagal: ' . $e->getMessage());
        }
    }
}
