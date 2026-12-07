<?php

namespace App\Support\Features\Iot;

use App\Models\IotAccount;
use App\Support\Features\Iot\Drivers\IotDriver;

/**
 * MODUL PERANGKAT IoT — daftar driver (CONTRACT I).
 * Kelas yang belum ada (class_exists false) dilewati supaya pekerjaan parsial tidak membuat fatal error.
 * register() dipakai tes / ekstensi untuk menambah atau menimpa driver (kunci = Driver::key()).
 */
final class IotDriverRegistry
{
    /** Driver bawaan (urutan = urutan tampil di form). */
    public const BUILTIN = [
        Drivers\TuyaDriver::class,
        Drivers\EwelinkDriver::class,
        Drivers\ShellyDriver::class,
        Drivers\MqttDriver::class,
        Drivers\SnmpUpsDriver::class,
        Drivers\WebhookDriver::class,
    ];

    /** @var array<string, class-string<IotDriver>> tambahan/override dari register() */
    private static array $extra = [];

    /** @return array<string, class-string<IotDriver>> key => class */
    public static function all(): array
    {
        $out = [];
        foreach (array_merge(self::BUILTIN, array_values(self::$extra)) as $class) {
            if (!self::valid($class)) continue;
            try {
                $out[(string) $class::key()] = $class;
            } catch (\Throwable) {
                continue;
            }
        }
        return $out;
    }

    /** @return array<string, string> key => label (untuk select di form) */
    public static function labels(): array
    {
        $out = [];
        foreach (self::all() as $key => $class) {
            try { $out[$key] = (string) $class::label(); } catch (\Throwable) { $out[$key] = $key; }
        }
        return $out;
    }

    public static function has(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    /** Kelas driver untuk kunci tertentu (null bila tidak tersedia). */
    public static function classFor(string $key): ?string
    {
        return self::all()[$key] ?? null;
    }

    /** Buat instance driver untuk akun. Melempar \InvalidArgumentException bila driver tidak tersedia. */
    public static function make(IotAccount $account): IotDriver
    {
        $class = self::classFor((string) $account->driver);
        if (!$class) {
            throw new \InvalidArgumentException("Driver IoT '{$account->driver}' tidak tersedia.");
        }
        return new $class($account);
    }

    /** Daftarkan / timpa driver (kunci dari $class::key()). */
    public static function register(string $class): void
    {
        if (!self::valid($class)) {
            throw new \InvalidArgumentException("Kelas driver IoT tidak valid: {$class}");
        }
        self::$extra[(string) $class::key()] = $class;
    }

    /** Hapus driver tambahan hasil register() (dipakai tes). */
    public static function reset(): void
    {
        self::$extra = [];
    }

    private static function valid(string $class): bool
    {
        return class_exists($class) && is_subclass_of($class, IotDriver::class);
    }
}
