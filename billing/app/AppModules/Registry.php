<?php

namespace App\AppModules;

/**
 * Gabungan semua modul native. Tiap grup menaruh daftar modulnya di
 * app/AppModules/<Grup>/Registry.php yang `return [XxxModule::class, ...];`
 * — ditemukan otomatis (glob), jadi tiap grup cukup menambah foldernya sendiri.
 *
 * Entri menuRoutes() boleh "route@from" (varian menu ber-`from`, mis. prospects.index@kemitraan):
 * hanya cocok dengan item menu yang route DAN from-nya sama; entri biasa hanya cocok dengan item
 * tanpa `from`. Beberapa modul boleh mengklaim entri yang sama: modul pertama yang dipakai menu;
 * bila semuanya punya tabLabel(), mereka menjadi tab satu sama lain (lihat siblings()).
 */
class Registry
{
    /** @var array<string, class-string<AppModule>>|null key => class */
    private static ?array $map = null;
    /** @var array<string, string[]>|null entri menu => [key, ...] (urutan registry) */
    private static ?array $routes = null;
    /** @var array<string, ?string> key => tabLabel() */
    private static array $tabs = [];
    /** @var array<int, class-string<AppModule>> modul tambahan runtime (uji) */
    private static array $extra = [];

    /** @return array<string, class-string<AppModule>> */
    public static function map(): array
    {
        if (self::$map !== null) return self::$map;

        self::$map = [];
        self::$routes = [];
        self::$tabs = [];
        $files = glob(__DIR__ . '/*/Registry.php') ?: [];
        sort($files);
        foreach ($files as $file) {
            $list = require $file;
            foreach (is_array($list) ? $list : [] as $class) {
                self::add($class);
            }
        }
        foreach (self::$extra as $class) {
            self::add($class);
        }

        return self::$map;
    }

    private static function add(mixed $class): void
    {
        if (!is_string($class) || !is_subclass_of($class, AppModule::class)) return;
        $m = new $class();
        $key = $m->key();
        if (isset(self::$map[$key])) {
            if (self::$map[$key] === $class) return;
            throw new \LogicException("Modul aplikasi ganda: {$key} ({$class} & " . self::$map[$key] . ')');
        }
        self::$map[$key] = $class;
        self::$tabs[$key] = $m->tabLabel();
        foreach ($m->menuRoutes() as $r) {
            self::$routes[$r][] = $key;
        }
    }

    /**
     * Daftarkan modul saat runtime (dipakai uji / modul yang tidak punya folder grup).
     * Contoh: Registry::register(TestOnlyModule::class).
     */
    public static function register(string $class): void
    {
        if (!in_array($class, self::$extra, true)) self::$extra[] = $class;
        if (self::$map !== null) self::add($class);
    }

    /** Kosongkan cache (modul register() tetap ikut saat dibangun ulang). */
    public static function flush(bool $forgetRegistered = false): void
    {
        self::$map = null;
        self::$routes = null;
        self::$tabs = [];
        if ($forgetRegistered) self::$extra = [];
    }

    /** Instance baru modul (null bila tidak ada). */
    public static function get(string $key): ?AppModule
    {
        $class = self::map()[$key] ?? null;
        return $class ? new $class() : null;
    }

    /** @return AppModule[] */
    public static function all(): array
    {
        return array_map(fn ($c) => new $c(), array_values(self::map()));
    }

    /**
     * Modul yang menggantikan entri menu ini ("route" atau "route@from") — modul pertama yang mengklaimnya.
     */
    public static function forRoute(string $route): ?AppModule
    {
        $key = self::keysForRoute($route)[0] ?? null;
        return $key ? self::get($key) : null;
    }

    /** @return string[] semua key modul yang mengklaim entri menu ini (urutan registry). */
    public static function keysForRoute(string $route): array
    {
        self::map();
        return self::$routes[$route] ?? [];
    }

    /**
     * Modul tab bersaudara (termasuk modul ini) untuk key tsb: semua modul yang berbagi entri menu
     * dengan modul ini DAN punya tabLabel() — hanya bila modul ini sendiri punya tabLabel().
     * @return array<int, array{key:string,label:string}> kosong bila tidak ada tab (< 2 modul).
     */
    public static function siblings(string $key): array
    {
        $map = self::map();
        if (!isset($map[$key]) || self::$tabs[$key] === null) return [];
        $keys = [];
        foreach (self::$routes as $entryKeys) {
            if (!in_array($key, $entryKeys, true)) continue;
            foreach ($entryKeys as $k) {
                if (self::$tabs[$k] !== null && !in_array($k, $keys, true)) $keys[] = $k;
            }
        }
        if (count($keys) < 2) return [];

        return array_map(fn ($k) => ['key' => $k, 'label' => (string) self::$tabs[$k]], $keys);
    }
}
