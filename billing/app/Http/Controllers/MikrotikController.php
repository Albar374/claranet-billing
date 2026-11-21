<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Models\MikrotikDevice;
use App\Models\Reseller;
use App\Models\Setting;
use App\Models\Zone;
use App\Services\MikrotikService;
use Illuminate\Http\Request;

class MikrotikController extends Controller
{
    use CompressesImageUpload;

    public function index(Request $request)
    {
        $q = MikrotikDevice::with('reseller');

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('host', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->input('status') === 'active') {
            $q->where('is_active', true);
        } elseif ($request->input('status') === 'inactive') {
            $q->where('is_active', false);
        }

        if ($request->input('tipe') === 'admin') {
            $q->whereNull('reseller_id');
        } elseif ($request->input('tipe') === 'reseller') {
            $q->whereNotNull('reseller_id');
        }

        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 10;
        $devices = $q->orderBy('name')->paginate($perPage)->withQueryString();
        return view('mikrotik.index', compact('devices'));
    }

    public function create()
    {
        $resellers = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);
        return view('mikrotik.create', compact('resellers'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'        => 'required|string',
            'host'        => 'required|string',
            'port'        => 'required|integer',
            'ssh_port'    => 'nullable|integer|min:1|max:65535',
            'username'    => 'required|string',
            'password'    => 'required|string',
            'reseller_id' => 'nullable|exists:resellers,id',
            'description' => 'nullable|string',
            'is_active'   => 'boolean',
        ]);

        $data['is_active']  = $request->boolean('is_active', true);
        $data['use_radius'] = $request->boolean('use_radius');
        $data['ssh_port']   = $data['ssh_port'] ?? 22;
        MikrotikDevice::create($data);

        return redirect()->route('mikrotik.index')->with('success', 'Perangkat Mikrotik berhasil ditambahkan.');
    }

    public function show(MikrotikDevice $mikrotik)
    {
        $service   = new MikrotikService();
        $error     = null;
        $connected = false;

        try {
            $connected = $service->connect($mikrotik);
            if (!$connected) {
                $error = "Koneksi ke {$mikrotik->host}:{$mikrotik->port} gagal. Periksa host, port, username, dan password. Pastikan API Mikrotik aktif di IP → Services.";
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        $data = ['connected' => $connected, 'users' => [], 'sessions' => [], 'info' => [], 'error' => $error];

        if ($connected) {
            $data['users']    = $service->getPPPoEUsers();
            $data['sessions'] = $service->getActiveSessions();
            $data['info']     = $service->getSystemInfo();
            $service->disconnect();
        }

        // Map pppoe_username => customer name untuk pencocokan sesi
        $customerMap = Customer::whereNotNull('pppoe_username')
            ->pluck('name', 'pppoe_username')
            ->toArray();

        return view('mikrotik.show', ['device' => $mikrotik, 'data' => $data, 'customerMap' => $customerMap]);
    }

    public function edit(MikrotikDevice $mikrotik)
    {
        $resellers = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);
        return view('mikrotik.edit', compact('mikrotik', 'resellers'));
    }

    public function update(Request $request, MikrotikDevice $mikrotik)
    {
        $data = $request->validate([
            'name'        => 'required',
            'host'        => 'required',
            'port'        => 'required|integer',
            'ssh_port'    => 'nullable|integer|min:1|max:65535',
            'username'    => 'required',
            'password'    => 'nullable',
            'reseller_id' => 'nullable|exists:resellers,id',
            'description' => 'nullable',
        ]);

        if (empty($data['password'])) unset($data['password']);
        $data['is_active']  = $request->boolean('is_active');
        $data['use_radius'] = $request->boolean('use_radius');
        $mikrotik->update($data);

        return redirect()->route('mikrotik.index')->with('success', 'Perangkat berhasil diperbarui.');
    }

    public function destroy(MikrotikDevice $mikrotik)
    {
        $mikrotik->delete();
        return redirect()->route('mikrotik.index')->with('success', 'Perangkat dihapus.');
    }

    public function bulkAction(Request $request)
    {
        $ids    = array_filter((array) $request->input('ids', []), 'is_numeric');
        $action = $request->input('action');

        if (empty($ids)) {
            return back()->with('error', 'Pilih minimal satu perangkat.');
        }
        if (!in_array($action, ['enable', 'disable', 'delete'])) {
            return back()->with('error', 'Aksi tidak valid.');
        }

        $query = MikrotikDevice::whereIn('id', $ids)->whereNull('reseller_id');

        if ($action === 'delete') {
            $count = $query->count();
            $query->delete();
            return back()->with('success', "Dihapus: {$count} perangkat.");
        }

        $query->update(['is_active' => $action === 'enable']);
        $label = $action === 'enable' ? 'Diaktifkan' : 'Dinonaktifkan';
        return back()->with('success', "{$label}: " . count($ids) . " perangkat.");
    }

    public function testConnection(Request $request, MikrotikDevice $mikrotik)
    {
        $service   = new MikrotikService();
        $connected = $service->connect($mikrotik);
        $service->disconnect();
        return response()->json([
            'success' => $connected,
            'message' => $connected ? 'Koneksi berhasil!' : 'Koneksi gagal!',
        ]);
    }

    public function users(MikrotikDevice $mikrotik)
    {
        $service = new MikrotikService();
        $users   = $service->connect($mikrotik) ? $service->getPPPoEUsers() : [];
        $service->disconnect();
        return response()->json(['users' => $users]);
    }

    /**
     * Terminal API RouterOS — jalankan perintah dan kembalikan output JSON.
     * RouterOS API berbasis sentence (bukan shell SSH), jadi input berupa
     * path command + argumen. Contoh:
     *   /system/resource/print
     *   /interface/print
     *   /ip/firewall/address-list/print  ?list=ISOLIR
     *   /ppp/active/print
     */
    public function terminal(Request $request, MikrotikDevice $mikrotik)
    {
        $data = $request->validate([
            'command' => 'required|string|max:500',
        ]);

        // Parse: token pertama = path command, sisanya = argumen.
        // - 'key=value'   → '=key=value' (set/add param)
        // - '?key=value'  → diteruskan apa adanya (query filter)
        // - '=key=value'  → diteruskan apa adanya
        $parts   = preg_split('/\s+/', trim($data['command']));
        $command = array_shift($parts);
        $args    = [];
        foreach ($parts as $p) {
            if ($p === '') continue;
            if ($p[0] === '?' || $p[0] === '=') {
                $args[] = $p;
            } elseif (str_contains($p, '=')) {
                $args[] = '=' . $p;
            } else {
                $args[] = $p;
            }
        }

        // Audit log — siapa menjalankan apa di router mana
        \Log::info('[Mikrotik Terminal] command executed', [
            'user_id'   => auth()->id(),
            'device_id' => $mikrotik->id,
            'device'    => $mikrotik->name,
            'command'   => $data['command'],
        ]);

        $service = new MikrotikService();
        if (!$service->connect($mikrotik)) {
            return response()->json([
                'success' => false,
                'error'   => $service->getLastError() ?: 'Gagal konek ke MikroTik.',
            ]);
        }

        $result = $service->runCommand($command, $args);
        $service->disconnect();

        return response()->json([
            'success' => $result['ok'],
            'command' => $data['command'],
            'rows'    => $result['rows'],
            'count'   => count($result['rows']),
            'error'   => $result['error'],
        ]);
    }

    /**
     * Terbitkan token sekali-pakai (60s) untuk autentikasi sesi WebSocket SSH
     * ke daemon `mikrotik:ws-server`. Klien (xterm.js) connect ke:
     *   ws(s)://HOST:PORT/?device={id}&token={token}
     */
    public function sshToken(Request $request, MikrotikDevice $mikrotik)
    {
        $token = bin2hex(random_bytes(24)); // 48 chars hex

        \Illuminate\Support\Facades\Cache::put("mt-term:tok:{$token}", [
            'device_id' => $mikrotik->id,
            'user_id'   => auth()->id(),
            'db'        => $mikrotik->getConnectionName() ?: config('database.default'),
            'issued_at' => now()->toIso8601String(),
        ], now()->addSeconds(60));

        // URL WS dibaca dari config; default cocok untuk dev (port 8090, ws://).
        // Di produksi diisi env: MIKROTIK_TERM_WS_URL=wss://your-domain/mt-term
        $base = (string) (config('services.mikrotik_term.ws_url') ?: env('MIKROTIK_TERM_WS_URL', ''));
        if ($base === '') {
            $scheme = $request->isSecure() ? 'wss' : 'ws';
            $host   = $request->getHost();
            $base   = "{$scheme}://{$host}:8090";
        }

        $url = rtrim($base, '/') . '/?device=' . $mikrotik->id . '&token=' . $token;

        \Log::info('[Mikrotik SSH] token issued', [
            'user_id'   => auth()->id(),
            'device_id' => $mikrotik->id,
        ]);

        return response()->json([
            'ok'    => true,
            'token' => $token,
            'url'   => $url,
            'ttl'   => 60,
        ]);
    }

    public function enableUser(Request $request, MikrotikDevice $mikrotik)
    {
        $service  = new MikrotikService();
        $username = $request->username;
        $result   = $service->connect($mikrotik) && $service->enableUser($username);
        $service->disconnect();

        return $result
            ? back()->with('success', "User PPPoE \"{$username}\" berhasil diaktifkan.")
            : back()->with('error', "Gagal mengaktifkan user \"{$username}\". Periksa koneksi Mikrotik.");
    }

    public function disableUser(Request $request, MikrotikDevice $mikrotik)
    {
        $service  = new MikrotikService();
        $username = $request->username;
        $result   = $service->connect($mikrotik) && $service->disableUser($username);
        $service->disconnect();

        return $result
            ? back()->with('success', "User PPPoE \"{$username}\" berhasil dinonaktifkan.")
            : back()->with('error', "Gagal menonaktifkan user \"{$username}\". Periksa koneksi Mikrotik.");
    }

    public function config()
    {
        return view('mikrotik.config');
    }

    public function pppoeActive()
    {
        $devices = MikrotikDevice::where('is_active', true)->get();
        $service = new MikrotikService();
        $active  = [];

        foreach ($devices as $device) {
            try {
                if ($service->connect($device)) {
                    foreach ($service->getActiveSessions() as $s) {
                        if (!empty($s['name'])) $active[] = $s['name'];
                    }
                    $service->disconnect();
                }
            } catch (\Throwable) {}
        }

        return response()->json([
            'active'    => array_values(array_unique($active)),
            'timestamp' => now()->toISOString(),
        ]);
    }

    public function monitor(MikrotikDevice $mikrotik)
    {
        return view('mikrotik.monitor', compact('mikrotik'));
    }

    public function interfaces(MikrotikDevice $mikrotik)
    {
        // Cache 30 dtk: daftar interface jarang berubah — hindari login berulang.
        $interfaces = \Cache::remember("mt_ifaces_{$mikrotik->id}", 30, function () use ($mikrotik) {
            $service = new MikrotikService();
            $list    = [];
            if ($service->connect($mikrotik)) {
                $list = array_values($service->getInterfaces());
                $service->disconnect();
            }
            return $list;
        });
        return response()->json(['interfaces' => $interfaces]);
    }

    public function trafficPoll(Request $request, MikrotikDevice $mikrotik)
    {
        $iface = $request->input('interface', 'ether1');
        // Cache 8 dtk per device+interface: banyak viewer berbagi 1 login → cegah overload.
        $traffic = \Cache::remember("mt_traffic_{$mikrotik->id}_{$iface}", 8, function () use ($mikrotik, $iface) {
            $service = new MikrotikService();
            $t       = [];
            if ($service->connect($mikrotik)) {
                $t = $service->getInterfaceTraffic($iface);
                $service->disconnect();
            }
            return $t;
        });
        return response()->json([
            'interface' => $iface,
            'rx_bps'    => (int) ($traffic['rx-bits-per-second'] ?? 0),
            'tx_bps'    => (int) ($traffic['tx-bits-per-second'] ?? 0),
            'rx_pps'    => (int) ($traffic['rx-packets-per-second'] ?? 0),
            'tx_pps'    => (int) ($traffic['tx-packets-per-second'] ?? 0),
            'time'      => now()->format('H:i:s'),
        ]);
    }

    public function addUser(Request $request, MikrotikDevice $mikrotik)
    {
        $data    = $request->validate(['username' => 'required', 'password' => 'required', 'profile' => 'nullable', 'comment' => 'nullable|string']);
        $service = new MikrotikService();
        $result  = $service->connect($mikrotik)
            && $service->addPPPoEUser($data['username'], $data['password'], $data['profile'] ?? 'default', 'pppoe', $data['comment'] ?? '');
        $service->disconnect();
        return response()->json(['success' => $result]);
    }

    // ── Template Isolir ───────────────────────────────────────────────────────

    public function isolirTemplate()
    {
        $s = Setting::getGroup('isolir_template');
        return view('mikrotik.isolir-template', compact('s'));
    }

    public function isolirTemplateSave(Request $request)
    {
        $fields = [
            'isolir_header_title'      => ['Judul Utama',            'text'],
            'isolir_header_subtitle'   => ['Subjudul Header',         'textarea'],
            'isolir_color_from'        => ['Warna Header Awal',       'color'],
            'isolir_color_to'          => ['Warna Header Akhir',      'color'],
            'isolir_step1'             => ['Langkah Pemulihan 1',     'textarea'],
            'isolir_step2'             => ['Langkah Pemulihan 2',     'textarea'],
            'isolir_step3'             => ['Langkah Pemulihan 3',     'textarea'],
            'isolir_footer_text'       => ['Teks Footer Tambahan',    'text'],
        ];

        foreach ($fields as $key => [$label, $type]) {
            Setting::set($key, $request->input($key, ''), $label, $type, 'isolir_template');
        }

        if ($request->hasFile('isolir_banner_image')) {
            $request->validate(['isolir_banner_image' => 'image|max:2048']);
            $old = setting('isolir_banner_image');
            if ($old) \Illuminate\Support\Facades\Storage::disk('public')->delete($old);
            $path = $this->storeUpload($request->file('isolir_banner_image'), 'isolir');
            Setting::set('isolir_banner_image', $path, 'Gambar Banner Isolir', 'image', 'isolir_template');
        }

        if ($request->boolean('remove_banner_image')) {
            $old = setting('isolir_banner_image');
            if ($old) \Illuminate\Support\Facades\Storage::disk('public')->delete($old);
            Setting::set('isolir_banner_image', '', 'Gambar Banner Isolir', 'image', 'isolir_template');
        }

        return back()->with('success', 'Template halaman isolir berhasil disimpan.');
    }
}
