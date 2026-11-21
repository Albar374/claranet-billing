<?php

namespace App\AppModules\JaringanLive;

use App\AppModules\AppPage;
use App\AppModules\Field;
use App\Models\MikrotikDevice;
use App\Models\Reseller;
use Illuminate\Http\Request;

/**
 * Basis halaman native grup "Jaringan live" (Konfigurasi/Template Isolir Mikrotik, Koneksi RADIUS,
 * Monitoring PPPoE/IP Static, GenieACS). Data dibaca lewat controller/service web yang sama
 * (angka identik web); tulis = aksi global → route web asli (WebProxy).
 * Perangkat tak terjangkau → blok `text` tone warning, bukan 500.
 */
abstract class LivePage extends AppPage
{
    /**
     * Jalankan aksi index controller web (GET) dengan query $params lalu ambil data view-nya
     * (tanpa render). Dipakai agar statistik/daftar persis sama dengan halaman web.
     */
    protected function webViewData(string $controller, string $method, array $params = [], string $uri = '/'): array
    {
        $req = Request::create($uri, 'GET', array_filter($params, fn ($v) => $v !== null && $v !== ''));
        if ($this->user) $req->setUserResolver(fn () => $this->user);
        $res = app($controller)->{$method}($req);

        return $res instanceof \Illuminate\View\View ? $res->getData() : [];
    }

    protected static function warn(string $text): array
    {
        return ['type' => 'text', 'tone' => 'warning', 'text' => $text];
    }

    protected static function info(string $text, string $tone = 'info'): array
    {
        return ['type' => 'text', 'tone' => $tone, 'text' => $text];
    }

    /** Opsi MikroTik aktif (sama dengan dropdown filter web). */
    protected function deviceOptions(): array
    {
        return MikrotikDevice::where('is_active', true)->orderBy('name')->get(['id', 'name', 'host'])
            ->mapWithKeys(fn ($d) => [(string) $d->id => $d->name . ' (' . $d->host . ')'])->all();
    }

    protected function deviceField(string $key = 'mikrotik_id', string $label = 'MikroTik'): Field
    {
        return Field::make($key, $label)->type('select')->options(fn () => $this->deviceOptions());
    }

    protected function resellerOptions(bool $safe = true, bool $withAdmin = false): array
    {
        $q = $safe ? Reseller::safeMode() : Reseller::query();
        $opts = $withAdmin ? ['0' => 'Admin / ISP'] : [];
        foreach ($q->orderBy('name')->get(['id', 'name']) as $r) $opts[(string) $r->id] = $r->name;
        return $opts;
    }

    /** "a, b\nc" → ['a','b','c'] (daftar isian teks banyak baris). */
    protected static function lines(mixed $v): array
    {
        if (is_array($v)) return array_values(array_filter(array_map(fn ($x) => trim((string) $x), $v), fn ($x) => $x !== ''));
        return array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', (string) $v) ?: []), fn ($x) => $x !== ''));
    }

    /** Batasi daftar panjang untuk tabel (aplikasi tidak memaginasi blok). */
    protected const MAX_ROWS = 200;

    protected static function truncNote(int $total, int $shown): ?array
    {
        return $total > $shown
            ? self::info("Menampilkan {$shown} dari " . number_format($total, 0, ',', '.') . ' baris — persempit dengan filter/cari.', 'neutral')
            : null;
    }
}
