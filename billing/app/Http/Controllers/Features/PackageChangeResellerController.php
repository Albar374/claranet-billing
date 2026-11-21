<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Package;
use App\Models\PackageChangeRequest;
use App\Models\Reseller;
use App\Models\SubscriptionHold;
use App\Support\Features\Upgrade\PackageChange;
use App\Support\Features\Upgrade\SubscriptionHolds;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Portal mitra: pengajuan Ubah Paket & Cuti dari pelanggan milik mitra (fitur UPGRADE). */
class PackageChangeResellerController extends Controller
{
    private function reseller(): Reseller
    {
        $r = Reseller::where('user_id', Auth::id())->first();
        abort_unless($r, 403, 'Akun reseller tidak ditemukan.');
        return $r;
    }

    private function own(?int $resellerId): void
    {
        abort_unless($resellerId && (int) $resellerId === (int) $this->reseller()->id, 404);
    }

    public function index(Request $request)
    {
        abort_unless(PackageChange::tablesReady(), 503, 'Tabel fitur Ubah Paket belum dimigrasi.');
        $r      = $this->reseller();
        $tab    = $request->input('tab') === 'cuti' ? 'cuti' : 'paket';
        $status = (string) $request->input('status', 'pending');
        $search = trim((string) $request->input('q', ''));

        $scope = function ($q) use ($r, $search) {
            $q->where('reseller_id', $r->id);
            if ($search !== '') {
                $q->whereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('customer_id', 'like', "%{$search}%"));
            }
        };
        $model = $tab === 'paket'
            ? PackageChangeRequest::with(['customer', 'fromPackage', 'toPackage', 'invoice'])
            : SubscriptionHold::with(['customer']);
        $rows = $model->where($scope)
            ->when($status !== '' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest()->paginate(20)->withQueryString();

        $stats = [
            'paket_pending' => PackageChangeRequest::where('reseller_id', $r->id)->where('status', 'pending')->count(),
            'cuti_pending'  => SubscriptionHold::where('reseller_id', $r->id)->where('status', 'pending')->count(),
            'cuti_active'   => SubscriptionHold::where('reseller_id', $r->id)->where('status', 'active')->count(),
        ];
        $customers = Customer::where('reseller_id', $r->id)->where('status', 'active')
            ->orderBy('name')->get(['id', 'name', 'customer_id', 'package_id']);

        return view('features.upgrade.reseller-index', compact('tab', 'status', 'search', 'rows', 'stats', 'customers'));
    }

    public function approve(Request $request, PackageChangeRequest $packageChange)
    {
        $this->own($packageChange->reseller_id);
        try {
            $r = PackageChange::apply($packageChange, Auth::id(), $request->input('note'));
            return back()->with('success', 'Ubah paket diterapkan. ' . str_replace("\n", ' ', (string) $r->apply_log));
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function reject(Request $request, PackageChangeRequest $packageChange)
    {
        $this->own($packageChange->reseller_id);
        try {
            PackageChange::reject($packageChange, Auth::id(), $request->input('note'));
            return back()->with('success', 'Pengajuan ditolak.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function holdApprove(Request $request, SubscriptionHold $hold)
    {
        $this->own($hold->reseller_id);
        try {
            SubscriptionHolds::approve($hold, Auth::id(), $request->input('note'));
            return back()->with('success', 'Cuti disetujui.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function holdReject(Request $request, SubscriptionHold $hold)
    {
        $this->own($hold->reseller_id);
        try {
            SubscriptionHolds::reject($hold, Auth::id(), $request->input('note'));
            return back()->with('success', 'Pengajuan cuti ditolak.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function holdCancel(SubscriptionHold $hold)
    {
        $this->own($hold->reseller_id);
        try {
            SubscriptionHolds::cancel($hold, Auth::id());
            return back()->with('success', 'Cuti dibatalkan / diakhiri.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /** Mitra mengubah paket pelanggannya langsung (langsung diterapkan, dengan prorata). */
    public function quickChange(Request $request)
    {
        $r = $this->reseller();
        $data = $request->validate(['customer_id' => 'required|integer', 'package_id' => 'required|integer']);
        $c = Customer::where('reseller_id', $r->id)->findOrFail($data['customer_id']);
        $p = Package::findOrFail($data['package_id']);
        try {
            $req = PackageChange::submit($c, $p, 'reseller', null, Auth::id());
            return back()->with('success', 'Paket ' . $c->name . ' diubah ke ' . $p->name . '. ' . str_replace("\n", ' ', (string) $req->apply_log));
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /** JSON: paket tujuan + prorata untuk pelanggan mitra (form ubah paket langsung). */
    public function options(Customer $customer)
    {
        $this->own($customer->reseller_id);
        $customer->load('package');
        return response()->json([
            'current' => $customer->package?->only(['id', 'name', 'price']),
            'options' => PackageChange::availablePackages($customer)->map(function ($p) use ($customer) {
                $q = PackageChange::quote($customer, $p);
                return ['id' => $p->id, 'name' => $p->name, 'price' => (float) $p->price, 'direction' => $q['direction'], 'prorata' => $q['prorata_amount']];
            })->values(),
        ]);
    }
}
