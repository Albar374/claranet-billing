<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Models\PackageChangeRequest;
use App\Models\SubscriptionHold;
use App\Support\Features\Upgrade\PackageChange;
use App\Support\Features\Upgrade\SubscriptionHolds;
use Illuminate\Http\Request;

/** API aplikasi pelanggan (Sanctum): Ubah Paket & Cuti Berlangganan (fitur UPGRADE). */
class PackageChangeApiController extends Controller
{
    private function fmtRequest(PackageChangeRequest $r): array
    {
        return [
            'id'             => $r->id,
            'status'         => $r->status,
            'status_label'   => $r->statusLabel(),
            'direction'      => $r->direction,
            'from_package'   => $r->fromPackage?->name,
            'to_package'     => $r->toPackage?->name,
            'old_price'      => (float) $r->old_price,
            'new_price'      => (float) $r->new_price,
            'prorata_amount' => (float) $r->prorata_amount,
            'invoice_id'     => $r->invoice_id,
            'admin_note'     => $r->admin_note,
            'created_at'     => $r->created_at?->toIso8601String(),
            'processed_at'   => $r->processed_at?->toIso8601String(),
        ];
    }

    private function fmtHold(SubscriptionHold $h): array
    {
        return [
            'id'           => $h->id,
            'status'       => $h->status,
            'status_label' => $h->statusLabel(),
            'months'       => $h->months,
            'start_date'   => $h->start_date?->toDateString(),
            'end_date'     => $h->end_date?->toDateString(),
            'reason'       => $h->reason,
            'admin_note'   => $h->admin_note,
        ];
    }

    public function index(Request $request)
    {
        $c = $request->user('customer')->load('package');
        if (!PackageChange::tablesReady()) {
            return response()->json(['success' => false, 'message' => 'Fitur belum tersedia.'], 503);
        }
        $options = PackageChange::availablePackages($c)->map(function (Package $p) use ($c) {
            $q = PackageChange::quote($c, $p);
            return [
                'id'             => $p->id,
                'name'           => $p->name,
                'price'          => (float) $p->price,
                'speed'          => $p->speed_label,
                'description'    => $p->description,
                'direction'      => $q['direction'],
                'remaining_days' => $q['remaining_days'],
                'total_days'     => $q['total_days'],
                'prorata_amount' => $q['prorata_amount'],
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data'    => [
                'current_package' => $c->package ? ['id' => $c->package->id, 'name' => $c->package->name, 'price' => (float) $c->package->price] : null,
                'enabled'         => PackageChange::enabled('upgrade_portal_enabled'),
                'allow_downgrade' => PackageChange::enabled('upgrade_allow_downgrade'),
                'hold_enabled'    => PackageChange::enabled('upgrade_hold_enabled'),
                'hold_max_months' => SubscriptionHolds::maxMonths(),
                'options'         => $options,
                'requests'        => PackageChangeRequest::with(['fromPackage', 'toPackage'])->where('customer_id', $c->id)
                                        ->latest()->limit(10)->get()->map(fn ($r) => $this->fmtRequest($r))->values(),
                'holds'           => SubscriptionHold::where('customer_id', $c->id)->latest()->limit(10)->get()
                                        ->map(fn ($h) => $this->fmtHold($h))->values(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['package_id' => 'required|integer', 'note' => 'nullable|string|max:500']);
        $c = $request->user('customer')->load('package');
        $p = Package::find($data['package_id']);
        if (!$p) return response()->json(['success' => false, 'message' => 'Paket tidak ditemukan.'], 404);
        try {
            $r = PackageChange::submit($c, $p, 'api', $data['note'] ?? null);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $r->load(['fromPackage', 'toPackage']);
        return response()->json([
            'success' => true,
            'message' => $r->status === 'applied' ? 'Paket berhasil diubah.' : 'Pengajuan terkirim, menunggu persetujuan.',
            'data'    => $this->fmtRequest($r),
        ]);
    }

    public function cancel(Request $request, int $id)
    {
        $c = $request->user('customer');
        $r = PackageChangeRequest::where('customer_id', $c->id)->findOrFail($id);
        try {
            PackageChange::cancelByCustomer($r);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        return response()->json(['success' => true, 'message' => 'Pengajuan dibatalkan.']);
    }

    public function holdStore(Request $request)
    {
        $data = $request->validate([
            'months'     => 'required|integer|min:1|max:12',
            'start_date' => 'required|date',
            'reason'     => 'nullable|string|max:500',
        ]);
        try {
            $h = SubscriptionHolds::submit($request->user('customer'), (int) $data['months'], $data['start_date'], 'api', $data['reason'] ?? null);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        return response()->json(['success' => true, 'message' => 'Pengajuan cuti terkirim, menunggu persetujuan.', 'data' => $this->fmtHold($h)]);
    }

    public function holdCancel(Request $request, int $id)
    {
        $h = SubscriptionHold::where('customer_id', $request->user('customer')->id)->findOrFail($id);
        if (!in_array($h->status, ['pending', 'scheduled'], true)) {
            return response()->json(['success' => false, 'message' => 'Cuti yang sedang berjalan hanya bisa diakhiri oleh admin/CS.'], 422);
        }
        SubscriptionHolds::cancel($h);
        return response()->json(['success' => true, 'message' => 'Pengajuan cuti dibatalkan.']);
    }
}
