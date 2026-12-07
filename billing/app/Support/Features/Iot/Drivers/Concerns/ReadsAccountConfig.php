<?php

namespace App\Support\Features\Iot\Drivers\Concerns;

use App\Models\IotAccount;
use App\Models\IotDevice;
use Illuminate\Support\Facades\Crypt;

/**
 * Pembantu driver lokal (Shelly / MQTT / SNMP UPS): baca config json & rahasia akun tanpa pernah mencatatnya,
 * serta konversi nilai vendor → float metric standar.
 */
trait ReadsAccountConfig
{
    protected IotAccount $account;

    /** Nilai config non-rahasia (iot_accounts.config). */
    protected function cfg(string $key, mixed $default = null): mixed
    {
        $c = $this->account->config ?? [];
        if (is_string($c)) $c = json_decode($c, true) ?: [];
        if (!is_array($c)) return $default;
        $v = $c[$key] ?? null;
        return ($v === null || $v === '') ? $default : $v;
    }

    /** Rahasia terdekripsi (null bila kosong). Tidak pernah dicatat. */
    protected function secretValue(string $key): ?string
    {
        if (class_exists(\App\Support\Features\Iot\Iot::class) && method_exists(\App\Support\Features\Iot\Iot::class, 'secret')) {
            try {
                $v = \App\Support\Features\Iot\Iot::secret($this->account, $key);
                return ($v === null || $v === '') ? null : (string) $v;
            } catch (\Throwable) {
                // jatuh ke dekripsi langsung di bawah
            }
        }
        $raw = $this->account->secret ?? null;
        if (!$raw) return null;
        try {
            $arr = json_decode(Crypt::decryptString((string) $raw), true);
        } catch (\Throwable) {
            return null;
        }
        $v = is_array($arr) ? ($arr[$key] ?? null) : null;
        return ($v === null || $v === '') ? null : (string) $v;
    }

    /** Daftar dari teks dipisah koma / baris baru / titik koma. */
    protected static function splitList(mixed $text): array
    {
        if (is_array($text)) return array_values(array_filter(array_map('trim', array_map('strval', $text)), 'strlen'));
        return array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $text) ?: []), 'strlen'));
    }

    /** Konversi nilai vendor → float (bool/ON/OFF/open/close/angka). null bila tidak bisa. */
    protected static function num(mixed $v): ?float
    {
        if (is_bool($v)) return $v ? 1.0 : 0.0;
        if (is_int($v) || is_float($v)) return is_finite((float) $v) ? (float) $v : null;
        if (!is_string($v)) return null;
        $s = strtolower(trim($v));
        if ($s === '') return null;
        if (in_array($s, ['on', 'true', 'open', 'opened', 'yes', 'online', 'detected', 'wet', 'alarm'], true)) return 1.0;
        if (in_array($s, ['off', 'false', 'close', 'closed', 'no', 'offline', 'clear', 'dry', 'normal', 'none'], true)) return 0.0;
        return is_numeric($s) ? (float) $s : null;
    }

    /** Capabilities perangkat (array). */
    protected static function caps(IotDevice $device): array
    {
        $c = $device->capabilities ?? [];
        if (is_string($c)) $c = json_decode($c, true) ?: [];
        return is_array($c) ? $c : [];
    }

    /** Pesan galat aman (tanpa URL berkredensial / rahasia). */
    protected static function safeError(\Throwable $e): string
    {
        $m = preg_replace('#//[^/@\s]+:[^/@\s]+@#', '//***@', $e->getMessage()) ?? '';
        return mb_substr($m, 0, 200);
    }
}
