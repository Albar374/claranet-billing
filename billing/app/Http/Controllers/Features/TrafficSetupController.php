<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\MikrotikDevice;
use App\Models\NetworkRouter;
use App\Models\Pop;
use App\Services\CompanyContext;
use App\Support\Features\Traffic\RouterOsClient;
use App\Support\Features\Traffic\TrafficCollector;
use App\Support\Features\Traffic\UplinkInterface;
use App\Support\Features\Traffic\UplinkTraffic;
use App\Support\Features\Traffic\UplinkTrafficHourly;
use App\Support\Features\Traffic\UplinkTrafficSample;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Halaman admin "Setup Trafik Uplink" (MONITORING): pengaturan + pendaftaran interface uplink
 * (pilih router MikroTik → baca daftar interface via API → pilih WAN, kapasitas, POP).
 * Permission: traffic-setup.index (+ .edit untuk daftar/ubah/hapus/baca interface/uji/pengaturan).
 * Data interface dipakai bersama A & B (mysql); perangkat MikroTik dipilih dari perusahaan mana pun.
 */
class TrafficSetupController extends Controller
{
    private const MENU = 'traffic-setup.index';

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(self::MENU);
    }

    /** Koneksi perusahaan yang terkonfigurasi. */
    private function connections(): array
    {
        try {
            $conns = app(CompanyContext::class)->allConnections();
        } catch (\Throwable) {
            $conns = [CompanyContext::CONNECTION_A];
        }
        return array_values(array_filter($conns, fn ($c) => is_array(config("database.connections.{$c}"))));
    }

    private function companyLabel(string $conn): string
    {
        if (CompanyContext::singleCompany()) return '';
        try {
            $name = CompanyContext::nameFor($conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A);
        } catch (\Throwable) {
            $name = null;
        }
        return (string) ($name ?: ($conn === CompanyContext::CONNECTION_B ? 'Perusahaan B' : 'Perusahaan A'));
    }

    /** Daftar perangkat MikroTik aktif semua perusahaan: [key "conn:id" => label]. */
    private function deviceOptions(): array
    {
        $out = [];
        foreach ($this->connections() as $conn) {
            try {
                $devices = MikrotikDevice::on($conn)->where('is_active', true)->orderBy('name')->limit(500)->get(['id', 'name', 'host', 'reseller_id']);
            } catch (\Throwable) {
                continue;
            }
            $co = $this->companyLabel($conn);
            foreach ($devices as $d) {
                $out[$conn . ':' . $d->id] = $d->name . ' (' . $d->host . ')' . ($d->reseller_id ? ' · mitra' : '') . ($co !== '' ? ' — ' . $co : '');
            }
        }
        return $out;
    }

    /** "mysql:3" → [conn, id] bila valid. */
    private function parseDevice(?string $key): ?array
    {
        if (!$key || !preg_match('/^([a-z_]+):(\d+)$/', $key, $m)) return null;
        if (!in_array($m[1], $this->connections(), true)) return null;
        return [$m[1], (int) $m[2]];
    }

    private function findDevice(?string $key): ?MikrotikDevice
    {
        $p = $this->parseDevice($key);
        if (!$p) return null;
        try {
            return MikrotikDevice::on($p[0])->find($p[1]);
        } catch (\Throwable) {
            return null;
        }
    }

    public function index()
    {
        $ready = UplinkTraffic::ready();
        $uplinks = collect();
        $latest = [];
        if ($ready) {
            $uplinks = UplinkInterface::query()->with(['router', 'pop'])->orderByDesc('is_active')->orderBy('pop_id')->orderBy('label')->orderBy('interface_name')->get();
            $ids = $uplinks->pluck('id')->all();
            if ($ids) {
                // Sampel terakhir per interface (dalam 15 menit terakhir).
                $rows = UplinkTrafficSample::query()->whereIn('interface_id', $ids)->where('sampled_at', '>=', now()->subMinutes(15))
                    ->orderBy('sampled_at')->get(['interface_id', 'sampled_at', 'rx_bps', 'tx_bps']);
                foreach ($rows as $r) $latest[$r->interface_id] = $r;
            }
        }
        $devices = $this->deviceOptions();
        $deviceLabels = $devices;

        return view('features.traffic.setup.index', [
            'ready'        => $ready,
            'enabled'      => UplinkTraffic::enabled(),
            'settings'     => UplinkTraffic::settings(),
            'canEdit'      => $this->canEdit(),
            'uplinks'      => $uplinks,
            'latest'       => $latest,
            'devices'      => $devices,
            'deviceLabels' => $deviceLabels,
            'routers'      => NetworkRouter::query()->with('pop')->orderBy('name')->get(['id', 'name', 'host', 'pop_id']),
            'pops'         => Pop::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** JSON: daftar interface (non-dinamis) dari perangkat MikroTik terpilih. */
    public function discover(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $device = $this->findDevice((string) $request->input('device'));
        if (!$device) return response()->json(['ok' => false, 'message' => 'Perangkat MikroTik tidak ditemukan.'], 422);

        $client = app(RouterOsClient::class);
        try {
            if (!$client->connect($device, UplinkTraffic::routerTimeout())) {
                return response()->json(['ok' => false, 'message' => 'Gagal terhubung: ' . ($client->lastError ?: 'router tidak terjangkau')], 422);
            }
            $list = $client->interfaces();
            $err = $client->lastError;
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Gagal membaca interface: ' . mb_substr($e->getMessage(), 0, 150)], 422);
        } finally {
            try { $client->disconnect(); } catch (\Throwable) {}
        }
        if (!$list && $err) return response()->json(['ok' => false, 'message' => 'Gagal membaca interface: ' . $err], 422);

        return response()->json(['ok' => true, 'interfaces' => array_map(fn ($i) => [
            'name'     => $i['name'],
            'type'     => $i['type'],
            'running'  => $i['running'],
            'disabled' => $i['disabled'],
            'comment'  => $i['comment'],
        ], $list)]);
    }

    private function rules(): array
    {
        return [
            'device'         => ['required', 'string', 'max:40'],
            'router_id'      => ['required', 'integer', Rule::exists('mysql.network_routers', 'id')],
            'interface_name' => ['required', 'string', 'max:100', 'regex:/^[^\x00-\x1f]+$/u'],
            'label'          => ['nullable', 'string', 'max:120'],
            'pop_id'         => ['nullable', 'integer', Rule::exists('mysql.pops', 'id')],
            'capacity_mbps'  => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'direction_hint' => ['required', Rule::in(['wan', 'lan'])],
            'warn_percent'   => ['nullable', 'integer', 'min:1', 'max:100'],
            'is_active'      => ['nullable', 'boolean'],
        ];
    }

    private function payload(array $data): array
    {
        [$conn, $deviceId] = $this->parseDevice($data['device']);
        $popId = $data['pop_id'] ?? null;
        if (!$popId) $popId = NetworkRouter::query()->whereKey($data['router_id'])->value('pop_id');
        return [
            'router_id'          => (int) $data['router_id'],
            'mikrotik_device_id' => $deviceId,
            'device_connection'  => $conn,
            'interface_name'     => trim($data['interface_name']),
            'label'              => trim((string) ($data['label'] ?? '')) ?: null,
            'pop_id'             => $popId ? (int) $popId : null,
            'capacity_mbps'      => !empty($data['capacity_mbps']) ? (int) $data['capacity_mbps'] : null,
            'direction_hint'     => $data['direction_hint'],
            'warn_percent'       => !empty($data['warn_percent']) ? (int) $data['warn_percent'] : null,
            'is_active'          => !empty($data['is_active']),
        ];
    }

    private function duplicate(array $p, ?int $exceptId = null): bool
    {
        return UplinkInterface::query()->where('mikrotik_device_id', $p['mikrotik_device_id'])
            ->where('device_connection', $p['device_connection'])->where('interface_name', $p['interface_name'])
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->exists();
    }

    public function store(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        abort_unless(UplinkTraffic::ready(), 404);
        $data = $request->validate($this->rules());
        if (!$this->findDevice($data['device'])) return back()->withInput()->with('error', 'Perangkat MikroTik tidak ditemukan.');
        $p = $this->payload($data);
        if ($this->duplicate($p)) return back()->withInput()->with('error', "Interface '{$p['interface_name']}' pada router ini sudah terdaftar.");
        UplinkInterface::query()->create($p);
        return redirect()->route('traffic-setup.index')->with('success', "Interface uplink '{$p['interface_name']}' didaftarkan.");
    }

    public function edit(int $uplink)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        abort_unless(UplinkTraffic::ready(), 404);
        $u = UplinkInterface::query()->with(['router', 'pop'])->findOrFail($uplink);
        return view('features.traffic.setup.edit', [
            'uplink'  => $u,
            'devices' => $this->deviceOptions(),
            'routers' => NetworkRouter::query()->orderBy('name')->get(['id', 'name', 'host', 'pop_id']),
            'pops'    => Pop::query()->orderBy('name')->get(['id', 'name']),
            'settings' => UplinkTraffic::settings(),
        ]);
    }

    public function update(Request $request, int $uplink)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        abort_unless(UplinkTraffic::ready(), 404);
        $u = UplinkInterface::query()->findOrFail($uplink);
        $data = $request->validate($this->rules());
        if (!$this->findDevice($data['device'])) return back()->withInput()->with('error', 'Perangkat MikroTik tidak ditemukan.');
        $p = $this->payload($data);
        if ($this->duplicate($p, $u->id)) return back()->withInput()->with('error', "Interface '{$p['interface_name']}' pada router ini sudah terdaftar.");
        // Ganti perangkat/interface → baseline counter lama tidak berlaku lagi.
        if ($u->mikrotik_device_id !== $p['mikrotik_device_id'] || $u->device_connection !== $p['device_connection'] || $u->interface_name !== $p['interface_name']) {
            $p += ['last_rx_bytes' => null, 'last_tx_bytes' => null, 'last_counter_at' => null, 'last_error' => null];
        }
        $u->fill($p)->save();
        return redirect()->route('traffic-setup.index')->with('success', 'Interface uplink diperbarui.');
    }

    public function destroy(int $uplink)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        abort_unless(UplinkTraffic::ready(), 404);
        $u = UplinkInterface::query()->findOrFail($uplink);
        UplinkTrafficSample::query()->where('interface_id', $u->id)->delete();
        UplinkTrafficHourly::query()->where('interface_id', $u->id)->delete();
        $u->delete();
        return redirect()->route('traffic-setup.index')->with('success', 'Interface uplink dan riwayat trafiknya dihapus.');
    }

    /** Uji ambil counter sekarang untuk satu interface (walau fitur masih nonaktif). */
    public function test(int $uplink)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        abort_unless(UplinkTraffic::ready(), 404);
        $u = UplinkInterface::query()->findOrFail($uplink);
        if (!$u->is_active) return back()->with('error', 'Interface nonaktif — aktifkan dulu untuk diuji.');
        TrafficCollector::collect(null, true, [$u->id]);
        $u->refresh();
        if ($u->last_error) return back()->with('error', 'Uji gagal: ' . $u->last_error);
        $s = UplinkTrafficSample::query()->where('interface_id', $u->id)->orderByDesc('sampled_at')->first();
        $msg = $s && $s->sampled_at->greaterThan(now()->subMinute())
            ? 'Uji berhasil — RX ' . UplinkTraffic::formatBps($s->rx_bps) . ' · TX ' . UplinkTraffic::formatBps($s->tx_bps) . '.'
            : 'Uji berhasil — counter terbaca (RX ' . number_format((int) $u->last_rx_bytes, 0, ',', '.') . ' byte). Kecepatan tampil setelah pembacaan berikutnya (≥ 5 detik).';
        return back()->with('success', $msg);
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $rules = [
            'traffic_enabled'       => 'nullable|boolean',
            'traffic_alert_enabled' => 'nullable|boolean',
            'traffic_wa_numbers'    => 'nullable|string|max:500',
        ];
        foreach (UplinkTraffic::NUMERIC as $k => [$min, $max]) $rules[$k] = "required|integer|min:{$min}|max:{$max}";
        $data = $request->validate($rules);
        if ((int) $data['traffic_critical_percent'] < (int) $data['traffic_warn_percent']) {
            return back()->withInput()->with('error', 'Ambang kritis tidak boleh lebih kecil dari ambang peringatan.');
        }
        UplinkTraffic::saveSettings($data);
        return back()->with('success', 'Pengaturan trafik uplink disimpan.');
    }
}
