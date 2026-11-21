<?php
namespace App\Http\Controllers;

use App\Models\Odp;
use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Models\Odc;
use App\Models\Zone;
use App\Models\OltDevice;
use App\Models\InfraUpdateRequest;
use App\Models\User;
use App\Services\AppNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TeknisiInfraController extends Controller
{
    use CompressesImageUpload;

    private function getResellerId(): ?int
    {
        return DB::table('reseller_teknisi')->where('user_id', Auth::id())->value('reseller_id');
    }

    public function odpIndex(\Illuminate\Http\Request $request)
    {
        $resellerId = $this->getResellerId();

        $base = fn() => Odp::when($resellerId !== null, fn($q) => $q->where('odps.reseller_id', $resellerId));

        $query = $base()
            ->with(['odc', 'zone'])
            ->withCount('customers')
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = $request->search;
                $q->where(fn($w) => $w->where('name', 'like', "%$s%")->orWhere('address', 'like', "%$s%"));
            })
            ->when($request->status === 'aktif', fn($q) => $q->where('is_active', true))
            ->when($request->status === 'nonaktif', fn($q) => $q->where('is_active', false))
            ->when($request->filled('odc'), fn($q) => $q->where('odc_id', $request->odc))
            ->orderBy('name');

        $odps = $query->paginate(15)->withQueryString();

        // Daftar ODC untuk filter (semua, bukan hanya halaman aktif)
        $odcOptions = Odc::when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->orderBy('name')->get(['id', 'name']);

        return view('teknisi.infra.odp-index', compact('odps', 'odcOptions'));
    }

    public function odcIndex()
    {
        $resellerId = $this->getResellerId();
        $odcs = Odc::with(['zone', 'oltDevice'])
            ->withCount('odps')
            ->when($resellerId !== null, fn($q) => $q->where('odcs.reseller_id', $resellerId))
            ->orderBy('name')
            ->get();
        return view('teknisi.infra.odc-index', compact('odcs'));
    }

    public function odpRequestCreate()
    {
        $resellerId = $this->getResellerId();
        $odcs  = Odc::orderBy('name')
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->get();
        $zones = Zone::orderBy('name')
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->get();
        return view('teknisi.infra.request-form', [
            'type'   => 'odp',
            'action' => 'create',
            'record' => null,
            'odcs'   => $odcs,
            'zones'  => $zones,
        ]);
    }

    public function odpRequestEdit(Odp $odp)
    {
        $resellerId = $this->getResellerId();
        if ($resellerId !== null) {
            abort_if((int) $odp->reseller_id !== (int) $resellerId, 403);
        }
        $odcs  = Odc::orderBy('name')
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->get();
        $zones = Zone::orderBy('name')
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->get();
        return view('teknisi.infra.request-form', [
            'type'   => 'odp',
            'action' => 'update',
            'record' => $odp,
            'odcs'   => $odcs,
            'zones'  => $zones,
        ]);
    }

    public function odcRequestCreate()
    {
        $resellerId = $this->getResellerId();
        $zones      = Zone::orderBy('name')
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->get();
        $oltDevices = OltDevice::orderBy('name')
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->get();
        return view('teknisi.infra.request-form', [
            'type'       => 'odc',
            'action'     => 'create',
            'record'     => null,
            'zones'      => $zones,
            'oltDevices' => $oltDevices,
        ]);
    }

    public function odcRequestEdit(Odc $odc)
    {
        $resellerId = $this->getResellerId();
        if ($resellerId !== null) {
            abort_if((int) $odc->reseller_id !== (int) $resellerId, 403);
        }
        $zones      = Zone::orderBy('name')
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->get();
        $oltDevices = OltDevice::orderBy('name')
            ->when($resellerId !== null, fn($q) => $q->where('reseller_id', $resellerId))
            ->get();
        return view('teknisi.infra.request-form', [
            'type'       => 'odc',
            'action'     => 'update',
            'record'     => $odc,
            'zones'      => $zones,
            'oltDevices' => $oltDevices,
        ]);
    }

    public function storeRequest(Request $request)
    {
        $resellerId = $this->getResellerId();
        $type   = $request->input('type');
        $action = $request->input('action');

        $validated = $request->validate([
            'type'          => 'required|in:odp,odc',
            'action'        => 'required|in:create,update',
            'record_id'     => 'nullable|integer',
            'name'          => 'required|string|max:100',
            'address'       => 'nullable|string',
            'latitude'      => 'nullable|numeric',
            'longitude'     => 'nullable|numeric',
            'capacity'      => 'nullable|integer|min:1',
            'notes'         => 'nullable|string',
            'odc_id'        => ['nullable', 'exists:odcs,id'],
            'zone_id'       => ['nullable', 'exists:zones,id'],
            'olt_device_id' => ['nullable', 'exists:olt_devices,id'],
            'photo'         => 'nullable|image|max:2048',
        ]);

        // Pastikan zone/odc/olt yang dipilih milik reseller ini
        if ($resellerId !== null) {
            if (!empty($validated['zone_id'])) {
                abort_unless(
                    Zone::where('id', $validated['zone_id'])->where('reseller_id', $resellerId)->exists(),
                    403
                );
            }
            if (!empty($validated['odc_id'])) {
                abort_unless(
                    Odc::where('id', $validated['odc_id'])->where('reseller_id', $resellerId)->exists(),
                    403
                );
            }
            if (!empty($validated['olt_device_id'])) {
                abort_unless(
                    OltDevice::where('id', $validated['olt_device_id'])->where('reseller_id', $resellerId)->exists(),
                    403
                );
            }
        }

        $newData = collect($validated)
            ->except(['type', 'action', 'record_id', 'photo'])
            ->filter(fn($v) => $v !== null && $v !== '')
            ->toArray();

        if ($request->hasFile('photo')) {
            $newData['photo'] = $this->storeUpload($request->file('photo'), $type);
        }

        $oldData  = null;
        $recordId = null;

        if ($action === 'update' && !empty($validated['record_id'])) {
            $recordId = (int) $validated['record_id'];
            $record   = $type === 'odp' ? Odp::find($recordId) : Odc::find($recordId);
            if ($record) {
                // Pastikan record milik reseller ini
                if ($resellerId !== null) {
                    abort_if((int) $record->reseller_id !== (int) $resellerId, 403);
                }
                $oldData = $record->only(array_keys($newData));
            }
        }

        InfraUpdateRequest::create([
            'type'         => $type,
            'record_id'    => $recordId,
            'action'       => $action,
            'old_data'     => $oldData,
            'new_data'     => $newData,
            'status'       => 'pending',
            'requested_by' => Auth::id(),
        ]);

        $technicianName = User::where('id', Auth::id())->value('name') ?: 'Teknisi';
        app(AppNotificationService::class)->notifyAdminInfraRequest(
            $technicianName,
            strtoupper($type),  // 'ODP' atau 'ODC'
            $action,
            route('infra-requests.index')
        );

        $redirect = $type === 'odp'
            ? route('teknisi.infra.odp')
            : route('teknisi.infra.odc');

        return redirect($redirect)
            ->with('success', 'Request perubahan berhasil dikirim dan menunggu persetujuan admin.');
    }
}
