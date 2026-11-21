<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Package;
use App\Models\PackageChangeRequest;
use App\Models\SubscriptionHold;
use App\Support\Features\Upgrade\PackageChange;
use App\Support\Features\Upgrade\SubscriptionHolds;
use Illuminate\Http\Request;

/** Portal pelanggan: Ubah Paket (upgrade/downgrade) & Cuti Berlangganan (fitur UPGRADE). */
class PackageChangePortalController extends Controller
{
    private function customer(): Customer
    {
        return Customer::with(['package', 'zone'])->findOrFail(session('customer_portal_id'));
    }

    public function index()
    {
        $customer = $this->customer();
        $ready    = PackageChange::tablesReady();
        $options  = collect();
        $requests = collect();
        $holds    = collect();

        if ($ready) {
            $options = PackageChange::availablePackages($customer)->map(fn (Package $p) => [
                'package' => $p,
                'quote'   => PackageChange::quote($customer, $p),
            ]);
            $requests = PackageChangeRequest::with(['fromPackage', 'toPackage', 'invoice'])
                ->where('customer_id', $customer->id)->latest()->limit(10)->get();
            $holds = SubscriptionHold::where('customer_id', $customer->id)->latest()->limit(10)->get();
        }

        return view('features.upgrade.portal', [
            'customer'      => $customer,
            'ready'         => $ready,
            'options'       => $options,
            'requests'      => $requests,
            'holds'         => $holds,
            'pending'       => $requests->firstWhere('status', 'pending'),
            'openHold'      => $holds->first(fn ($h) => in_array($h->status, ['pending', 'scheduled', 'active'], true)),
            'portalEnabled' => PackageChange::enabled('upgrade_portal_enabled'),
            'allowDown'     => PackageChange::enabled('upgrade_allow_downgrade'),
            'holdEnabled'   => PackageChange::enabled('upgrade_hold_enabled'),
            'maxMonths'     => SubscriptionHolds::maxMonths(),
            'approverLabel' => $customer->reseller_id ? 'mitra pengelola layanan Anda' : 'admin',
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'package_id' => 'required|integer',
            'note'       => 'nullable|string|max:500',
            'agree'      => 'accepted',
        ], ['agree.accepted' => 'Centang persetujuan perhitungan prorata terlebih dahulu.']);

        $customer = $this->customer();
        $pkg = Package::find($data['package_id']);
        if (!$pkg) return back()->with('error', 'Paket tidak ditemukan.');

        try {
            $r = PackageChange::submit($customer, $pkg, 'portal', $data['note'] ?? null);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $r->status === 'applied'
            ? 'Paket berhasil diubah ke ' . $pkg->name . '.'
            : 'Pengajuan ubah paket terkirim dan menunggu persetujuan.');
    }

    public function cancel(PackageChangeRequest $packageChange)
    {
        abort_unless((int) $packageChange->customer_id === (int) session('customer_portal_id'), 404);
        try {
            PackageChange::cancelByCustomer($packageChange);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Pengajuan ubah paket dibatalkan.');
    }

    public function holdStore(Request $request)
    {
        $data = $request->validate([
            'months'     => 'required|integer|min:1|max:12',
            'start_date' => 'required|date',
            'reason'     => 'nullable|string|max:500',
        ]);
        try {
            SubscriptionHolds::submit($this->customer(), (int) $data['months'], $data['start_date'], 'portal', $data['reason'] ?? null);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', 'Pengajuan cuti berlangganan terkirim dan menunggu persetujuan.');
    }

    public function holdCancel(SubscriptionHold $hold)
    {
        abort_unless((int) $hold->customer_id === (int) session('customer_portal_id'), 404);
        if (!in_array($hold->status, ['pending', 'scheduled'], true)) {
            return back()->with('error', 'Cuti yang sedang berjalan hanya bisa diakhiri oleh admin/CS.');
        }
        SubscriptionHolds::cancel($hold);
        return back()->with('success', 'Pengajuan cuti dibatalkan.');
    }
}
