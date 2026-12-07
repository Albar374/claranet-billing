<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\IotAccount;
use App\Models\IotCommand;
use App\Models\IotDevice;
use App\Models\IotEvent;
use App\Services\ActivityLogger;
use App\Support\Features\Iot\Iot;
use App\Support\Features\Iot\IotAdminView as V;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * MODUL PERANGKAT IoT — daftar/detail/ubah perangkat, grafik (Iot::series), timeline, perintah.
 * Permission: iot.index (lihat) · iot.index.edit (tambah/ubah/hapus/token) · iot.control (perintah ON/OFF/Reboot).
 * Status online & nilai terakhir hanya ditulis Iot::ingest() (inti) — halaman ini tidak menulisnya.
 */
class IotDeviceController extends Controller
{
    private const MENU = 'iot.index';

    /** Tabel turunan yang dibersihkan saat perangkat dihapus (yang ada saja). */
    private const CHILD_TABLES = ['iot_readings', 'iot_readings_hourly', 'iot_commands', 'iot_events', 'iot_alerts', 'iot_energy_daily'];

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(self::MENU);
    }

    private function authorizeEdit(): void
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat pada menu Perangkat IoT.');
    }

    private function notReady()
    {
        return redirect()->route('iot.index')->with('error', 'Tabel Perangkat IoT belum ada. Jalankan php artisan migrate.');
    }

    /** Perangkat dalam cakupan cabang user (404 bila di luar cakupan). */
    private function findDevice(int $id): IotDevice
    {
        return V::scopeBranch(IotDevice::query()->with('account'), auth()->user())->whereKey($id)->firstOrFail();
    }

    public function index(Request $request)
    {
        if (!V::ready()) return $this->notReady();

        $q = V::scopeBranch(IotDevice::query()->with('account:id,name,driver'), auth()->user());
        if ($acc = (int) $request->input('akun')) $q->where('account_id', $acc);
        if (array_key_exists((string) $request->input('tipe'), IotDevice::TYPES)) $q->where('type', $request->input('tipe'));
        if (array_key_exists((string) $request->input('lokasi'), IotDevice::LOCATION_TYPES)) $q->where('location_type', $request->input('lokasi'));
        if ($request->input('lokasi') === 'none') $q->whereNull('location_type');
        if (in_array($request->input('status'), ['online', 'offline'], true)) $q->where('online', $request->input('status') === 'online');
        if ($request->input('status') === 'nonaktif') $q->where('is_active', false);
        if ($term = trim((string) $request->input('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('external_id', 'like', "%{$term}%"));
        }

        $devices = $q->orderByDesc('is_active')->orderBy('name')->paginate(50)->withQueryString();

        return view('features.iot.devices.index', [
            'devices'  => $devices,
            'names'    => V::locationNames($devices->getCollection()),
            'alerting' => array_flip(V::alertingDeviceIds()),
            'accounts' => IotAccount::orderBy('name')->pluck('name', 'id'),
            'canEdit'  => $this->canEdit(),
            'enabled'  => V::enabled(),
        ]);
    }

    public function create()
    {
        $this->authorizeEdit();
        if (!V::ready()) return $this->notReady();
        $accounts = IotAccount::orderBy('name')->get(['id', 'name', 'driver']);
        if ($accounts->isEmpty()) {
            return redirect()->route('iot.accounts.index')->with('error', 'Buat akun integrasi IoT terlebih dahulu.');
        }

        return view('features.iot.devices.form', $this->formData(null) + ['accounts' => $accounts]);
    }

    public function store(Request $request)
    {
        $this->authorizeEdit();
        if (!V::ready()) return $this->notReady();
        $request->validate(['account_id' => ['required', 'integer', Rule::exists('iot_accounts', 'id')]]);
        $account = IotAccount::findOrFail((int) $request->input('account_id'));

        $data = $this->validated($request, null, $account->id);
        $data['account_id'] = $account->id;
        if (($data['external_id'] ?? '') === '') $data['external_id'] = 'manual-' . Str::lower(Str::random(10));
        $data['hook_token'] = IotDevice::newHookToken();
        $data['online'] = false;

        $device = IotDevice::create($data);
        ActivityLogger::log('iot', 'device.created', "Perangkat IoT {$device->name} ditambahkan", ['subject_type' => IotDevice::class, 'subject_id' => $device->id]);

        return redirect()->route('iot.devices.show', $device->id)->with('success', "Perangkat {$device->name} ditambahkan.");
    }

    public function show(Request $request, int $device)
    {
        if (!V::ready()) return $this->notReady();
        $d = $this->findDevice($device);
        $range = array_key_exists((string) $request->input('range'), V::RANGES) ? (string) $request->input('range') : '24h';
        [$from, $to] = self::rangeBounds($range);

        $metrics = V::metricsOf($d);
        $charts = [];
        foreach ($metrics as $m) {
            $charts[$m] = self::seriesFor($d->id, $m, $from, $to);
        }

        $alerts = collect();
        try {
            if (Schema::hasTable('iot_alerts')) {
                $alerts = DB::table('iot_alerts')->where('device_id', $d->id)->orderByDesc('id')->limit(10)->get();
            }
        } catch (\Throwable) {
            $alerts = collect();
        }

        return view('features.iot.devices.show', [
            'device'     => $d,
            'metrics'    => $metrics,
            'charts'     => $charts,
            'range'      => $range,
            'names'      => V::locationNames([$d]),
            'events'     => IotEvent::where('device_id', $d->id)->orderByDesc('id')->limit(50)->get(),
            'commands'   => IotCommand::where('device_id', $d->id)->with('user:id,name')->orderByDesc('id')->limit(20)->get(),
            'alerts'     => $alerts,
            'canEdit'    => $this->canEdit(),
            'canControl' => V::canControl(auth()->user()),
            'enabled'    => V::enabled(),
        ]);
    }

    /** JSON titik grafik satu metric: {metric, range, points:[{t,v}]}. */
    public function series(Request $request, int $device)
    {
        if (!V::ready()) return response()->json(['message' => 'Tabel belum ada.'], 404);
        $d = $this->findDevice($device);
        $metric = (string) $request->input('metric');
        abort_unless(preg_match('/^[a-z0-9_]{1,40}$/', $metric) === 1, 422);
        $range = array_key_exists((string) $request->input('range'), V::RANGES) ? (string) $request->input('range') : '24h';
        [$from, $to] = self::rangeBounds($range);

        return response()->json(['metric' => $metric, 'range' => $range, 'points' => self::seriesFor($d->id, $metric, $from, $to)]);
    }

    public function edit(int $device)
    {
        $this->authorizeEdit();
        if (!V::ready()) return $this->notReady();
        $d = $this->findDevice($device);

        return view('features.iot.devices.form', $this->formData($d) + ['accounts' => collect()]);
    }

    public function update(Request $request, int $device)
    {
        $this->authorizeEdit();
        if (!V::ready()) return $this->notReady();
        $d = $this->findDevice($device);
        $data = $this->validated($request, $d, (int) $d->account_id);
        if (($data['external_id'] ?? '') === '') unset($data['external_id']);
        $d->fill($data)->save();
        ActivityLogger::log('iot', 'device.updated', "Perangkat IoT {$d->name} diperbarui", ['subject_type' => IotDevice::class, 'subject_id' => $d->id]);

        return redirect()->route('iot.devices.show', $d->id)->with('success', "Perangkat {$d->name} diperbarui.");
    }

    public function destroy(int $device)
    {
        $this->authorizeEdit();
        if (!V::ready()) return $this->notReady();
        $d = $this->findDevice($device);
        $name = $d->name;
        DB::transaction(function () use ($d) {
            foreach (self::CHILD_TABLES as $t) {
                if (Schema::hasTable($t) && Schema::hasColumn($t, 'device_id')) {
                    DB::table($t)->where('device_id', $d->id)->delete();
                }
            }
            $d->delete();
        });
        ActivityLogger::log('iot', 'device.deleted', "Perangkat IoT {$name} dihapus beserta riwayatnya");

        return redirect()->route('iot.devices.index')->with('success', "Perangkat {$name} dihapus.");
    }

    public function regenerateToken(int $device)
    {
        $this->authorizeEdit();
        if (!V::ready()) return $this->notReady();
        $d = $this->findDevice($device);
        Iot::ensureHookToken($d, true);
        ActivityLogger::log('iot', 'device.token', "Token webhook perangkat IoT {$d->name} dibuat ulang", ['subject_type' => IotDevice::class, 'subject_id' => $d->id]);

        return back()->with('success', 'Token webhook baru dibuat. URL lama tidak berlaku lagi.');
    }

    /** Kirim perintah ON/OFF/Toggle/Reboot (permission iot.control; dicek ulang di sini). */
    public function command(Request $request, int $device)
    {
        $fail = function (string $msg, int $status = 422) use ($request) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $msg], $status)
                : back()->with('error', $msg);
        };

        if (!V::canControl(auth()->user())) return $fail('Anda tidak memiliki izin mengirim perintah ke perangkat IoT.', 403);
        if (!V::ready()) return $fail('Tabel Perangkat IoT belum ada.');
        if (!V::enabled()) return $fail('Modul Perangkat IoT sedang nonaktif.');

        $action = (string) $request->input('action');
        if (!in_array($action, ['on', 'off', 'toggle', 'reboot'], true)) return $fail('Perintah tidak dikenal.');

        $d = $this->findDevice($device);
        if (!$d->is_active) return $fail('Perangkat nonaktif.');
        if (!$d->controllable()) return $fail('Perangkat ini tidak bisa dikendalikan (tidak punya kemampuan "switch").');
        if (!$d->account || !$d->account->is_active) return $fail('Akun integrasi perangkat ini nonaktif.');

        try {
            $res = (array) Iot::command($d, $action, [], auth()->user());
        } catch (\Throwable $e) {
            $res = ['ok' => false, 'message' => 'Perintah gagal: ' . class_basename($e)];
        }
        $ok = (bool) ($res['ok'] ?? false);
        $label = IotCommand::ACTIONS[$action] ?? $action;
        $msg = trim((string) ($res['message'] ?? ''));
        $msg = $ok ? "Perintah {$label} terkirim ke {$d->name}." . ($msg !== '' ? " {$msg}" : '')
                   : "Perintah {$label} ke {$d->name} gagal" . ($msg !== '' ? ": {$msg}" : '.');

        if ($request->expectsJson()) {
            return response()->json(['ok' => $ok, 'message' => $msg], $ok ? 200 : 422);
        }
        return back()->with($ok ? 'success' : 'error', $msg);
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    /** [from, to] untuk kunci rentang 24h|7d|30d. */
    public static function rangeBounds(string $range): array
    {
        $to = Carbon::now();
        $from = match ($range) {
            '7d'  => $to->copy()->subDays(7),
            '30d' => $to->copy()->subDays(30),
            default => $to->copy()->subHours(24),
        };
        return [$from, $to];
    }

    /** Iot::series yang aman (kosong bila gagal). */
    public static function seriesFor(int $deviceId, string $metric, Carbon $from, Carbon $to): array
    {
        try {
            $pts = Iot::series($deviceId, $metric, $from, $to);
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ((array) $pts as $p) {
            if (!is_array($p) || !isset($p['t']) || !is_numeric($p['v'] ?? null)) continue;
            $out[] = ['t' => (string) $p['t'], 'v' => round((float) $p['v'], 3)];
        }
        return $out;
    }

    private function formData(?IotDevice $d): array
    {
        $branches = [];
        try {
            if (Schema::hasTable('branches')) $branches = DB::table('branches')->orderBy('name')->pluck('name', 'id')->all();
        } catch (\Throwable) {
            $branches = [];
        }
        $customerName = null;
        if ($d && $d->location_type === 'customer' && $d->location_id) {
            $customerName = DB::table('customers')->where('id', $d->location_id)->value('name');
        }

        return [
            'device'       => $d,
            'locations'    => V::locationOptions(),
            'branches'     => $branches,
            'customerName' => $customerName,
            'hookUrl'      => $d ? V::hookUrl($d) : null,
        ];
    }

    /** Validasi isian form perangkat → atribut. */
    private function validated(Request $request, ?IotDevice $d, int $accountId): array
    {
        $v = $request->validate([
            'name'          => 'required|string|max:120',
            'external_id'   => ['nullable', 'string', 'max:190',
                Rule::unique('iot_devices', 'external_id')->where('account_id', $accountId)->ignore($d?->id)],
            'type'          => ['required', Rule::in(array_keys(IotDevice::TYPES))],
            'location_type' => ['nullable', Rule::in(array_keys(IotDevice::LOCATION_TYPES))],
            'location_id'   => 'nullable|array',
            'location_id.*' => 'nullable|integer|min:1',
            'branch_id'     => 'nullable|integer|min:1',
            'notes'         => 'nullable|string|max:1000',
            'capabilities'  => 'nullable|string|max:5000',
        ]);

        $locType = $v['location_type'] ?? null;
        $locId = $locType && $locType !== 'other' ? (int) (($v['location_id'] ?? [])[$locType] ?? 0) : 0;
        if ($locType && $locType !== 'other' && $locId > 0) {
            $table = ['pop' => 'pops', 'odc' => 'odcs', 'odp' => 'odps', 'office' => 'branches', 'customer' => 'customers'][$locType] ?? null;
            if ($table && Schema::hasTable($table) && !DB::table($table)->where('id', $locId)->exists()) {
                throw ValidationException::withMessages(['location_id' => 'Lokasi yang dipilih tidak ditemukan.']);
            }
        }
        $branchId = !empty($v['branch_id']) ? (int) $v['branch_id'] : null;
        if ($branchId && Schema::hasTable('branches') && !DB::table('branches')->where('id', $branchId)->exists()) {
            throw ValidationException::withMessages(['branch_id' => 'Cabang tidak ditemukan.']);
        }

        $caps = $d?->capabilities ?? [];
        $rawCaps = trim((string) ($v['capabilities'] ?? ''));
        if ($rawCaps !== '') {
            $caps = json_decode($rawCaps, true);
            if (!is_array($caps)) {
                throw ValidationException::withMessages(['capabilities' => 'Kemampuan harus JSON valid, mis. ["power_on","switch","power"] atau {"0":"energy_kwh","energy_divisor":1000}.']);
            }
            foreach ($caps as $k => $val) {
                if (is_int($k) && (!is_string($val) || !preg_match('/^[a-z0-9_]{1,40}$/', $val))) {
                    throw ValidationException::withMessages(['capabilities' => 'Daftar kemampuan hanya boleh berisi kunci metric (huruf kecil, angka, garis bawah).']);
                }
                if (!is_int($k) && !preg_match('/^[A-Za-z0-9_.-]{1,64}$/', (string) $k)) {
                    throw ValidationException::withMessages(['capabilities' => "Nama pengaturan \"{$k}\" tidak valid."]);
                }
            }
        } elseif ($d === null) {
            $caps = [];
        }

        return [
            'name'          => trim($v['name']),
            'external_id'   => trim((string) ($v['external_id'] ?? '')),
            'type'          => $v['type'],
            'location_type' => $locType,
            'location_id'   => $locId > 0 ? $locId : null,
            'branch_id'     => $branchId,
            'notes'         => $v['notes'] ?? null,
            'capabilities'  => $caps,
            'is_active'     => $request->boolean('is_active'),
        ];
    }
}
