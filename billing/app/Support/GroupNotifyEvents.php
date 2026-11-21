<?php

namespace App\Support;

use App\Models\Announcement;
use App\Models\InstallationRequest;
use App\Models\ProspectCustomer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Jembatan event "Pemberitahuan" (non-tiket) → Notifikasi Grup (Telegram / grup WhatsApp).
 * Dipanggil dari model hook (Announcement, InstallationRequest, ProspectCustomer) dan
 * command terjadwal. Semua dibungkus try/catch — TIDAK BOLEH menggagalkan request.
 * Pengiriman sebenarnya (filter saluran, template, after-response) ada di GroupNotifier.
 */
class GroupNotifyEvents
{
    /** Panggil GroupNotifier::notify() bila tersedia; tak pernah melempar exception. */
    public static function fire(string $event, array $ctx): void
    {
        try {
            if (!class_exists(\App\Services\GroupNotifier::class)) return;
            \App\Services\GroupNotifier::notify($event, $ctx);
        } catch (\Throwable $e) {
            Log::warning("[GroupNotify] {$event} gagal: " . $e->getMessage());
        }
    }

    // ── announcement.published ────────────────────────────────────────────

    public static function announcement(Announcement $a): void
    {
        try {
            if (!$a->is_active) return;
            if ($a->published_at && $a->published_at->isFuture()) return; // terjadwal → belum tayang

            $target = match ($a->target_type) {
                'isp'      => 'Pelanggan ISP',
                'reseller' => 'Pelanggan mitra ' . ($a->targetReseller?->name ?? '#' . $a->target_reseller_id),
                default    => 'Semua pelanggan',
            };
            $isi = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $a->body)));

            self::fire('announcement.published', [
                'subject'     => $a,
                'reseller_id' => null,
                'vars'        => [
                    'judul'  => (string) $a->title,
                    'isi'    => Str::limit($isi, 500),
                    'target' => $target,
                    'tipe'   => method_exists($a, 'typeLabel') ? $a->typeLabel() : (string) $a->type,
                    'link'   => self::link(['announcements.index']),
                ],
                'url'        => self::link(['announcements.index']),
                'dedupe_key' => 'announcement:' . $a->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[GroupNotify] announcement gagal: ' . $e->getMessage());
        }
    }

    // ── install_request.created ───────────────────────────────────────────

    /** Request pemasangan (landing page publik / portal sales / portal teknisi-sales). */
    public static function installRequest(InstallationRequest $r): void
    {
        try {
            $link = self::link(['installation-requests.show' => $r->id, 'installation-requests.index']);
            self::fire('install_request.created', [
                'subject'     => $r,
                'reseller_id' => null,
                'vars'        => [
                    'nama'    => (string) $r->name,
                    'no_hp'   => (string) ($r->whatsapp ?? '-'),
                    'alamat'  => (string) ($r->address ?: '-'),
                    'paket'   => self::packageName($r->package_id),
                    'sumber'  => self::source($r->created_by ? 'Portal Sales' : 'Landing Page'),
                    'sales'   => (string) ($r->creator?->name ?? '-'),
                    'mitra'   => '-',
                    'catatan' => Str::limit(trim((string) $r->notes), 300) ?: '-',
                    'link'    => $link,
                ],
                'url'        => $link,
                'dedupe_key' => 'install_request:' . $r->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[GroupNotify] install request gagal: ' . $e->getMessage());
        }
    }

    /** Calon pelanggan (prospek) baru — admin, admin-untuk-mitra, atau portal mitra. */
    public static function prospect(ProspectCustomer $p): void
    {
        try {
            // Prospek hasil "proses" request pemasangan → request-nya sudah dinotif saat masuk.
            if (!app()->runningInConsole() && request()->filled('from_request')) return;

            $mitra = $p->reseller_id ? ($p->reseller?->name ?? '#' . $p->reseller_id) : '-';
            $link  = self::link(['prospects.show' => $p->id, 'prospects.index']); // link admin

            self::fire('install_request.created', [
                'subject'     => $p,
                'reseller_id' => $p->reseller_id ? (int) $p->reseller_id : null,
                'zone_id'     => $p->zone_id ? (int) $p->zone_id : null,
                'vars'        => [
                    'nama'    => (string) $p->name,
                    'no_hp'   => (string) ($p->whatsapp ?? '-'),
                    'alamat'  => (string) ($p->installation_address ?: $p->address ?: '-'),
                    'paket'   => self::packageName($p->package_id),
                    'sumber'  => self::source('Admin'),
                    'sales'   => (string) ($p->sales_display ?? '-'),
                    'mitra'   => $mitra,
                    'catatan' => Str::limit(trim((string) $p->notes), 300) ?: '-',
                    'link'    => $link,
                ],
                'url'        => $link,
                'dedupe_key' => 'prospect:' . $p->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[GroupNotify] prospect gagal: ' . $e->getMessage());
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    /** Label sumber dari route aktif (portal sales/teknisi/mitra/APK), fallback $default. */
    public static function source(string $default = 'Admin'): string
    {
        try {
            if (app()->runningInConsole()) return 'Sistem';
            $name = (string) (request()->route()?->getName() ?? '');
            $path = (string) request()->path();
            return match (true) {
                $name === 'installation-request.store'                                  => 'Landing Page',
                str_starts_with($path, 'api/')                                          => 'Aplikasi',
                str_starts_with($name, 'reseller.')                                     => 'Portal Mitra',
                str_starts_with($name, 'salesportal.') || str_starts_with($name, 'sales.') => 'Portal Sales',
                str_starts_with($name, 'teknisi.') || str_starts_with($name, 'tk.')     => 'Portal Teknisi',
                default                                                                 => $default,
            };
        } catch (\Throwable) {
            return $default;
        }
    }

    /**
     * URL pertama yang route-nya terdaftar. $candidates: ['route.name' => param] atau ['route.name'].
     */
    public static function link(array $candidates): ?string
    {
        foreach ($candidates as $k => $v) {
            [$name, $param] = is_int($k) ? [$v, null] : [$k, $v];
            try {
                if (Route::has($name)) return $param === null ? route($name) : route($name, $param);
            } catch (\Throwable) {
            }
        }
        return null;
    }

    private static function packageName($packageId): string
    {
        try {
            if (!$packageId) return '-';
            return (string) (\App\Models\Package::find($packageId)?->name ?? '-');
        } catch (\Throwable) {
            return '-';
        }
    }
}
