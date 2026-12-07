<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\IotAccount;
use App\Services\ActivityLogger;
use App\Support\Features\Iot\Iot;
use App\Support\Features\Iot\IotAdminView as V;
use App\Support\Features\Iot\IotDriverRegistry;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * MODUL PERANGKAT IoT — akun integrasi (Tuya, eWeLink, Shelly, MQTT, SNMP UPS, webhook).
 * Form dibangun dinamis dari Driver::configFields(); field secret disimpan terenkripsi lewat Iot::setSecrets()
 * dan TIDAK pernah ditampilkan kembali (kosong = tidak diubah). Driver tidak bisa diganti setelah akun dibuat.
 * Permission: iot.index (lihat) · iot.index.edit (buat/ubah/hapus/tes/sinkron — dicek ulang di sini).
 */
class IotAccountController extends Controller
{
    private const MENU = 'iot.index';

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

    /** Driver tersedia: key => ['label' => .., 'fields' => [...normalized]]. */
    public static function drivers(): array
    {
        $out = [];
        foreach (IotDriverRegistry::all() as $key => $class) {
            try {
                $fields = (array) $class::configFields();
                $label = (string) $class::label();
            } catch (\Throwable) {
                continue;
            }
            $out[$key] = ['label' => $label, 'fields' => self::normalizeFields($fields)];
        }
        return $out;
    }

    /** Normalisasi skema field (kunci wajib, tipe dikenal). */
    public static function normalizeFields(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            if (!is_array($f) || empty($f['key']) || !is_string($f['key'])) continue;
            if (!preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $f['key'])) continue;
            $type = in_array($f['type'] ?? 'text', ['text', 'select', 'password', 'number', 'textarea', 'checkbox'], true) ? ($f['type'] ?? 'text') : 'text';
            $out[] = [
                'key'      => $f['key'],
                'label'    => (string) ($f['label'] ?? $f['key']),
                'type'     => $type,
                'secret'   => (bool) ($f['secret'] ?? false) || $type === 'password',
                'options'  => is_array($f['options'] ?? null) ? $f['options'] : [],
                'required' => (bool) ($f['required'] ?? false),
                'help'     => isset($f['help']) ? (string) $f['help'] : null,
                'default'  => $f['default'] ?? null,
            ];
        }
        return $out;
    }

    public function index()
    {
        if (!V::ready()) return $this->notReady();
        $accounts = IotAccount::query()->withCount('devices')->orderBy('name')->get();

        return view('features.iot.accounts.index', [
            'accounts' => $accounts,
            'drivers'  => self::drivers(),
            'canEdit'  => $this->canEdit(),
            'enabled'  => V::enabled(),
        ]);
    }

    public function create(Request $request)
    {
        $this->authorizeEdit();
        if (!V::ready()) return $this->notReady();
        $drivers = self::drivers();
        if (!$drivers) return redirect()->route('iot.accounts.index')->with('error', 'Belum ada driver IoT yang tersedia.');
        $driver = array_key_exists((string) $request->input('driver'), $drivers) ? (string) $request->input('driver') : array_key_first($drivers);

        return view('features.iot.accounts.form', [
            'account' => null, 'drivers' => $drivers, 'driver' => $driver, 'secretSet' => [],
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeEdit();
        if (!V::ready()) return $this->notReady();
        $drivers = self::drivers();
        $request->validate([
            'driver'    => ['required', Rule::in(array_keys($drivers))],
            'name'      => 'required|string|max:100',
        ]);
        $driver = (string) $request->input('driver');
        [$config, $secrets] = $this->collect($request, $drivers[$driver]['fields'], $driver, null);

        $account = IotAccount::create([
            'driver'    => $driver,
            'name'      => trim((string) $request->input('name')),
            'config'    => $config,
            'is_active' => $request->boolean('is_active', true),
        ]);
        if ($secrets) Iot::setSecrets($account, $secrets);

        ActivityLogger::log('iot', 'account.created', "Akun IoT {$account->name} ({$driver}) dibuat", ['subject_type' => IotAccount::class, 'subject_id' => $account->id]);

        return redirect()->route('iot.accounts.index')->with('success', "Akun {$account->name} disimpan. Klik \"Tes koneksi\" lalu \"Sinkronkan perangkat\".");
    }

    public function edit(int $account)
    {
        $this->authorizeEdit();
        if (!V::ready()) return $this->notReady();
        $acc = IotAccount::findOrFail($account);
        $drivers = self::drivers();
        if (!isset($drivers[$acc->driver])) {
            return redirect()->route('iot.accounts.index')->with('error', 'Driver akun ini tidak tersedia di versi aplikasi ini.');
        }

        return view('features.iot.accounts.form', [
            'account'   => $acc,
            'drivers'   => $drivers,
            'driver'    => $acc->driver,
            'secretSet' => $this->secretSet($acc, $drivers[$acc->driver]['fields']),
        ]);
    }

    public function update(Request $request, int $account)
    {
        $this->authorizeEdit();
        if (!V::ready()) return $this->notReady();
        $acc = IotAccount::findOrFail($account);
        $drivers = self::drivers();
        abort_unless(isset($drivers[$acc->driver]), 404);
        $request->validate(['name' => 'required|string|max:100']);

        [$config, $secrets] = $this->collect($request, $drivers[$acc->driver]['fields'], $acc->driver, $acc);
        $acc->fill([
            'name'      => trim((string) $request->input('name')),
            'config'    => $config,
            'is_active' => $request->boolean('is_active'),
        ]);
        if ($acc->is_active && $acc->isDirty('is_active')) {
            // Diaktifkan ulang → reset backoff error.
            $acc->fail_count = 0;
            $acc->next_poll_at = null;
        }
        $acc->save();
        if ($secrets) Iot::setSecrets($acc, $secrets);

        ActivityLogger::log('iot', 'account.updated', "Akun IoT {$acc->name} diperbarui", ['subject_type' => IotAccount::class, 'subject_id' => $acc->id]);

        return redirect()->route('iot.accounts.index')->with('success', "Akun {$acc->name} diperbarui.");
    }

    public function destroy(int $account)
    {
        $this->authorizeEdit();
        if (!V::ready()) return $this->notReady();
        $acc = IotAccount::withCount('devices')->findOrFail($account);
        if ($acc->devices_count > 0) {
            return back()->with('error', "Akun {$acc->name} masih punya {$acc->devices_count} perangkat. Hapus perangkatnya dulu atau nonaktifkan akun.");
        }
        $name = $acc->name;
        $acc->delete();
        ActivityLogger::log('iot', 'account.deleted', "Akun IoT {$name} dihapus");

        return redirect()->route('iot.accounts.index')->with('success', "Akun {$name} dihapus.");
    }

    public function test(int $account)
    {
        $this->authorizeEdit();
        if (!V::ready()) return $this->notReady();
        $acc = IotAccount::findOrFail($account);
        try {
            $res = IotDriverRegistry::make($acc)->testConnection();
        } catch (\Throwable $e) {
            $res = ['ok' => false, 'message' => 'Driver gagal dijalankan: ' . class_basename($e)];
        }
        $ok = (bool) ($res['ok'] ?? false);
        $msg = trim((string) ($res['message'] ?? '')) ?: ($ok ? 'Koneksi berhasil.' : 'Koneksi gagal.');

        return back()->with($ok ? 'success' : 'error', "Tes koneksi {$acc->name}: " . $msg);
    }

    public function sync(int $account)
    {
        $this->authorizeEdit();
        if (!V::ready()) return $this->notReady();
        $acc = IotAccount::findOrFail($account);
        try {
            $res = (array) Iot::syncDevices($acc);
        } catch (\Throwable $e) {
            return back()->with('error', "Sinkron {$acc->name} gagal: " . class_basename($e) . '.');
        }
        $msg = trim((string) ($res['message'] ?? ''));
        if (($res['ok'] ?? false) !== true) {
            return back()->with('error', "Sinkron {$acc->name} gagal" . ($msg !== '' ? ": {$msg}" : '.'));
        }

        return back()->with('success', "Sinkron {$acc->name} selesai." . ($msg !== '' ? " {$msg}" : ''));
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    /** key secret => sudah tersimpan? */
    private function secretSet(IotAccount $acc, array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            if (!$f['secret']) continue;
            try {
                $out[$f['key']] = Iot::secret($acc, $f['key']) !== null && Iot::secret($acc, $f['key']) !== '';
            } catch (\Throwable) {
                $out[$f['key']] = false;
            }
        }
        return $out;
    }

    /**
     * Ambil isian form → [config non-rahasia, rahasia lengkap (lama dipertahankan bila kosong)].
     * Validasi field wajib (secret wajib hanya bila belum tersimpan).
     */
    private function collect(Request $request, array $fields, string $driver, ?IotAccount $acc): array
    {
        $in = (array) $request->input("fields.{$driver}", []);
        $config = [];
        $secrets = [];
        $errors = [];
        foreach ($fields as $f) {
            $key = $f['key'];
            $raw = $in[$key] ?? null;
            if ($f['type'] === 'checkbox') {
                $config[$key] = !empty($raw);
                continue;
            }
            $val = is_scalar($raw) ? trim((string) $raw) : '';
            if (mb_strlen($val) > 5000) {
                $errors["fields.{$driver}.{$key}"] = "{$f['label']} terlalu panjang.";
                continue;
            }
            if ($f['secret']) {
                $old = null;
                if ($acc) {
                    try { $old = Iot::secret($acc, $key); } catch (\Throwable) { $old = null; }
                }
                if ($val !== '') {
                    $secrets[$key] = $val;
                } elseif ($old !== null && $old !== '') {
                    $secrets[$key] = $old;
                } elseif ($f['required']) {
                    $errors["fields.{$driver}.{$key}"] = "{$f['label']} wajib diisi.";
                }
                continue;
            }
            if ($val === '' && $f['required']) {
                $errors["fields.{$driver}.{$key}"] = "{$f['label']} wajib diisi.";
                continue;
            }
            if ($val !== '' && $f['type'] === 'number' && !is_numeric($val)) {
                $errors["fields.{$driver}.{$key}"] = "{$f['label']} harus berupa angka.";
                continue;
            }
            if ($val !== '' && $f['type'] === 'select' && $f['options'] && !array_key_exists($val, $f['options'])
                && !in_array($val, array_map('strval', $f['options']), true)) {
                $errors["fields.{$driver}.{$key}"] = "Pilihan {$f['label']} tidak valid.";
                continue;
            }
            $config[$key] = $val === '' ? null : ($f['type'] === 'number' ? $val + 0 : $val);
        }
        if ($errors) throw ValidationException::withMessages($errors);

        // Hanya kirim ke setSecrets bila ada rahasia BARU (rahasia lama ikut dikirim agar tidak terhapus).
        $hasNew = false;
        foreach ($fields as $f) {
            if ($f['secret'] && ($in[$f['key']] ?? '') !== '' && ($in[$f['key']] ?? null) !== null) $hasNew = true;
        }

        return [$config, $hasNew ? $secrets : []];
    }
}
