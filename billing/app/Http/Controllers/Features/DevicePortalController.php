<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\GenieacsService;
use App\Support\Features\Device\DeviceInsights;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Portal pelanggan → Perangkat: tombol "Segarkan" (GenieACS refreshObject daftar Hosts), maks 1x / 2 menit. */
class DevicePortalController extends Controller
{
    private const COOLDOWN_SECONDS = 120;

    public function refresh()
    {
        $c = Customer::findOrFail(session('customer_portal_id'));
        if (!$c->genieacs_device_id) {
            return redirect()->route('pelanggan.device')->with('error', 'Perangkat belum tersedia.');
        }
        $conn = $c->getConnectionName() ?: DB::getDefaultConnection();
        if (!Cache::add("device-hosts-refresh:{$conn}:{$c->id}", 1, self::COOLDOWN_SECONDS)) {
            return redirect()->route('pelanggan.device')->with('error', 'Data perangkat baru saja disegarkan. Coba lagi dalam 2 menit.');
        }
        try {
            $svc = app(GenieacsService::class);
            $raw = $svc->getDevice($c->genieacs_device_id);
            $ok = $svc->refreshObject($c->genieacs_device_id, DeviceInsights::hostsObject($raw ?? []));
        } catch (\Throwable) {
            $ok = false;
        }
        return redirect()->route('pelanggan.device')->with($ok ? 'success' : 'error', $ok
            ? 'Permintaan dikirim ke perangkat. Muat ulang halaman ini dalam beberapa detik untuk melihat data terbaru.'
            : 'Gagal menghubungi perangkat. Pastikan modem menyala lalu coba lagi.');
    }
}
