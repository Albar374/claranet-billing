<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\IotAccount;
use App\Models\IotDevice;
use App\Support\Features\Iot\Iot;
use App\Support\Features\Iot\IotAdminView as V;
use Illuminate\Http\Request;

/**
 * MODUL PERANGKAT IoT — dasbor (/iot) + pengaturan (/iot/pengaturan).
 * Permission: iot.index (lihat); pengaturan butuh iot.index.edit. Data per perusahaan (koneksi aktif).
 */
class IotDashboardController extends Controller
{
    private const MENU = 'iot.index';

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(self::MENU);
    }

    public function index(Request $request)
    {
        $ready = V::ready();
        $enabled = V::enabled();
        $data = ['ready' => $ready, 'enabled' => $enabled, 'canEdit' => $this->canEdit(), 'groups' => [], 'stats' => null, 'accountsCount' => 0];
        if (!$ready) return view('features.iot.index', $data);

        $devices = V::scopeBranch(IotDevice::query()->where('is_active', true)->with('account:id,name,driver'), auth()->user())
            ->orderBy('name')->limit(2000)->get();
        $alerting = array_flip(V::alertingDeviceIds());
        $names = V::locationNames($devices);

        $type = in_array($request->input('lokasi'), array_keys(IotDevice::LOCATION_TYPES), true) ? $request->input('lokasi') : null;
        $shown = $type ? $devices->where('location_type', $type)->values() : $devices;

        $data['stats'] = [
            'total'    => $devices->count(),
            'online'   => $devices->where('online', true)->count(),
            'offline'  => $devices->where('online', false)->count(),
            'alerting' => $devices->filter(fn ($d) => isset($alerting[$d->id]))->count(),
            'mains_out' => $devices->filter(fn ($d) => $d->value('mains') !== null && $d->value('mains') < 0.5)->count(),
            'on_battery' => $devices->filter(fn ($d) => ($d->value('ups_on_battery') ?? 0) >= 0.5)->count(),
        ];
        $data['groups'] = V::groupByLocation($shown, $names);
        $data['alerting'] = $alerting;
        $data['lokasi'] = $type;
        $data['accountsCount'] = IotAccount::count();

        return view('features.iot.index', $data);
    }

    public function settings()
    {
        return view('features.iot.settings', [
            'canEdit'  => $this->canEdit(),
            'ready'    => V::ready(),
            'settings' => self::settingsValues(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->canEdit(), 403);
        $v = $request->validate([
            'iot_offline_minutes' => 'required|integer|min:1|max:1440',
            'iot_raw_days'        => 'required|integer|min:1|max:90',
        ]);
        Iot::saveSettings([
            'iot_enabled'         => $request->boolean('iot_enabled'),
            'iot_offline_minutes' => (int) $v['iot_offline_minutes'],
            'iot_raw_days'        => (int) $v['iot_raw_days'],
        ]);

        return redirect()->route('iot.settings')->with('success', 'Pengaturan Perangkat IoT disimpan.');
    }

    public static function settingsValues(): array
    {
        return Iot::settings();
    }
}
