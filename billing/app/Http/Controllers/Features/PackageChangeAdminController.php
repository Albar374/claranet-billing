<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\PackageChangeRequest;
use App\Models\SubscriptionHold;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Upgrade\PackageChange;
use App\Support\Features\Upgrade\SubscriptionHolds;
use Illuminate\Http\Request;

/** Admin ISP: daftar pengajuan Ubah Paket & Cuti Berlangganan (fitur UPGRADE). */
class PackageChangeAdminController extends Controller
{
    private function canEdit(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        return $ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')
            || $ctx->canAccessPermission($u, 'package-changes.index.edit');
    }

    private function guardEdit(): void
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat pada menu ini.');
    }

    public function index(Request $request)
    {
        abort_unless(PackageChange::tablesReady(), 503, 'Tabel fitur Ubah Paket belum dimigrasi.');
        $tab    = $request->input('tab') === 'cuti' ? 'cuti' : 'paket';
        $status = (string) $request->input('status', 'pending');
        $owner  = (string) $request->input('owner', 'isp'); // isp | mitra | all
        $search = trim((string) $request->input('q', ''));

        $scope = function ($q) use ($owner, $search) {
            if ($owner === 'isp') $q->whereNull('reseller_id');
            elseif ($owner === 'mitra') $q->whereNotNull('reseller_id');
            if ($search !== '') {
                $q->whereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('customer_id', 'like', "%{$search}%"));
            }
        };

        if ($tab === 'paket') {
            $rows = PackageChangeRequest::with(['customer', 'fromPackage', 'toPackage', 'invoice', 'reseller', 'processor'])
                ->where($scope)
                ->when($status !== '' && $status !== 'all', fn ($q) => $q->where('status', $status))
                ->latest()->paginate(20)->withQueryString();
        } else {
            $rows = SubscriptionHold::with(['customer', 'reseller', 'processor'])
                ->where($scope)
                ->when($status !== '' && $status !== 'all', fn ($q) => $q->where('status', $status))
                ->latest()->paginate(20)->withQueryString();
        }

        $stats = [
            'paket_pending' => PackageChangeRequest::whereNull('reseller_id')->where('status', 'pending')->count(),
            'cuti_pending'  => SubscriptionHold::whereNull('reseller_id')->where('status', 'pending')->count(),
            'cuti_active'   => SubscriptionHold::where('status', 'active')->count(),
            'applied_month' => PackageChangeRequest::where('status', 'applied')->where('processed_at', '>=', now()->startOfMonth())->count(),
        ];
        $settings = collect(PackageChange::SETTINGS)->mapWithKeys(fn ($v, $k) => [$k => PackageChange::setting($k)])->all();
        $canEdit  = $this->canEdit();

        return view('features.upgrade.admin-index', compact('tab', 'status', 'owner', 'search', 'rows', 'stats', 'settings', 'canEdit'));
    }

    public function approve(Request $request, PackageChangeRequest $packageChange)
    {
        $this->guardEdit();
        abort_if($packageChange->reseller_id && !$request->boolean('override'), 403, 'Pengajuan pelanggan mitra diproses oleh mitra.');
        try {
            $r = PackageChange::apply($packageChange, auth()->id(), $request->input('note'));
            return back()->with('success', 'Ubah paket diterapkan. ' . str_replace("\n", ' ', (string) $r->apply_log));
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function reject(Request $request, PackageChangeRequest $packageChange)
    {
        $this->guardEdit();
        abort_if($packageChange->reseller_id && !$request->boolean('override'), 403, 'Pengajuan pelanggan mitra diproses oleh mitra.');
        $request->validate(['note' => 'nullable|string|max:500']);
        try {
            PackageChange::reject($packageChange, auth()->id(), $request->input('note'));
            return back()->with('success', 'Pengajuan ditolak.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function holdApprove(Request $request, SubscriptionHold $hold)
    {
        $this->guardEdit();
        abort_if($hold->reseller_id && !$request->boolean('override'), 403, 'Pengajuan pelanggan mitra diproses oleh mitra.');
        try {
            $h = SubscriptionHolds::approve($hold, auth()->id(), $request->input('note'));
            return back()->with('success', 'Cuti disetujui (' . $h->statusLabel() . ').');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function holdReject(Request $request, SubscriptionHold $hold)
    {
        $this->guardEdit();
        abort_if($hold->reseller_id && !$request->boolean('override'), 403, 'Pengajuan pelanggan mitra diproses oleh mitra.');
        try {
            SubscriptionHolds::reject($hold, auth()->id(), $request->input('note'));
            return back()->with('success', 'Pengajuan cuti ditolak.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function holdCancel(SubscriptionHold $hold)
    {
        $this->guardEdit();
        try {
            SubscriptionHolds::cancel($hold, auth()->id());
            return back()->with('success', 'Cuti dibatalkan / diakhiri.');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function saveSettings(Request $request)
    {
        $this->guardEdit();
        PackageChange::saveSettings($request->all());
        return back()->with('success', 'Pengaturan Ubah Paket & Cuti disimpan.');
    }
}
