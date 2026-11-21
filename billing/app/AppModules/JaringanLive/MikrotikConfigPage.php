<?php

namespace App\AppModules\JaringanLive;

use App\Models\MikrotikDevice;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Mikrotik → Konfigurasi (MikrotikController::config, view mikrotik/config): panduan perintah terminal
 * MikroTik untuk skema isolir (PPPoE profile ISOLIR + address-list localnet/ISOLIR + redirect).
 * Halaman web statis (tanpa form simpan) → blok teks + konsol perintah (bisa disalin), ditambah
 * daftar router terdaftar (status dari DB, tanpa menghubungi perangkat).
 */
class MikrotikConfigPage extends LivePage
{
    public const ISOLIR_URL = 'https://isolir.pgt.net.id';
    public const PORTAL_HOST = 'isolir.pgt.net.id';
    public const PORTAL_IP = '103.250.14.72';

    public function key(): string { return 'mikrotik-config'; }
    public function menuRoutes(): array { return ['mikrotik.config']; }
    public function title(): string { return 'Konfigurasi Mikrotik'; }
    public function icon(): string { return 'fa-terminal'; }

    /** Sama persis dengan $sections di resources/views/mikrotik/config.blade.php. */
    public static function sections(): array
    {
        $isolirUrl = self::ISOLIR_URL; $portalHost = self::PORTAL_HOST; $portalIp = self::PORTAL_IP;

        return [
            [
                'section' => 'A. Setup Awal',
                'desc'    => 'Lakukan sekali saja saat pertama kali menghubungkan Mikrotik ke sistem billing.',
                'blocks'  => [
                    ['title' => 'A1. Buat User API untuk Sistem Billing',
                     'desc'  => 'Sistem billing membutuhkan akun API di Mikrotik agar bisa mengubah profile PPPoE (isolir/aktif) secara otomatis. Ganti PASSWORD_RAHASIA dengan password yang kuat.',
                     'cmd'   => "/user group\nadd name=billing-api policy=api,read,write,password,sensitive \\\n    comment=\"Group untuk API sistem billing\"\n\n/user\nadd name=billing group=billing-api password=PASSWORD_RAHASIA \\\n    comment=\"Akun API sistem billing\""],
                    ['title' => 'A2. IP Pool untuk Pelanggan ISOLIR',
                     'desc'  => 'Range IP private khusus pelanggan terisolir. Gunakan range yang tidak dipakai pelanggan aktif.',
                     'cmd'   => "/ip pool\nadd name=ISOLIR ranges=10.99.99.2-10.99.99.254 \\\n    comment=\"Pool IP untuk pelanggan terisolir\""],
                    ['title' => 'A3. PPPoE Profile ISOLIR',
                     'desc'  => 'Profile khusus yang diterapkan saat pelanggan jatuh tempo. Bandwidth dibatasi dan IP dimasukkan ke address-list ISOLIR agar bisa difilter firewall.',
                     'cmd'   => "/ppp profile\nadd name=ISOLIR \\\n    local-address=10.99.99.1 \\\n    remote-address=ISOLIR \\\n    rate-limit=512k/512k \\\n    address-list=ISOLIR \\\n    comment=\"Profile pelanggan terisolir\""],
                ],
            ],
            [
                'section' => 'B. Firewall & Redirect ke Halaman Isolir',
                'desc'    => 'Blokir akses internet pelanggan terisolir dan arahkan browser mereka ke halaman pembayaran.',
                'blocks'  => [
                    ['title' => 'B1. Firewall — Blokir Akses Internet ISOLIR',
                     'desc'  => 'Pelanggan terisolir tidak bisa akses internet. Tambahkan rule ini sebelum rule Walled Garden di bawah.',
                     'cmd'   => "/ip firewall filter\nadd chain=forward src-address-list=ISOLIR action=drop \\\n    comment=\"DROP outbound dari ISOLIR\"\nadd chain=forward dst-address-list=ISOLIR action=drop \\\n    comment=\"DROP inbound ke ISOLIR\"\nadd chain=input src-address-list=ISOLIR action=drop \\\n    comment=\"DROP akses ke router dari ISOLIR\""],
                    ['title' => 'B2. Walled Garden — Izinkan Akses ke Halaman Isolir',
                     'desc'  => 'Buka akses ke server billing agar pelanggan terisolir bisa membuka halaman pembayaran. Halaman isolir: ' . $isolirUrl . '. Tambahkan rule ini SEBELUM rule drop di atas (gunakan place-before=0).',
                     'cmd'   => "# Tambahkan IP server billing ke whitelist\n/ip firewall address-list\nadd list=WALLED_GARDEN address=" . $portalIp . " \\\n    comment=\"" . $portalHost . " — halaman isolir: " . $isolirUrl . "\"\n\n# Izinkan ISOLIR mengakses whitelist (HARUS sebelum rule DROP)\n/ip firewall filter\nadd chain=forward src-address-list=ISOLIR \\\n    dst-address-list=WALLED_GARDEN action=accept \\\n    place-before=0 comment=\"ALLOW akses portal billing dari ISOLIR\""],
                    ['title' => 'B3. Blokir HTTPS dari ISOLIR',
                     'desc'  => 'Blokir port 443 agar browser tidak mencoba HTTPS dan langsung fallback ke HTTP yang akan diredirect. Tambahkan rule ini setelah rule Walled Garden.',
                     'cmd'   => "/ip firewall filter\nadd chain=forward src-address-list=ISOLIR \\\n    protocol=tcp dst-port=443 action=drop \\\n    comment=\"DROP HTTPS dari ISOLIR — browser fallback ke HTTP redirect\""],
                    ['title' => 'B4. Redirect HTTP → Halaman Isolir',
                     'desc'  => 'Saat pelanggan terisolir membuka URL apapun via HTTP, browser otomatis diarahkan ke halaman isolir billing. URL tujuan: ' . $isolirUrl,
                     'cmd'   => "# Redirect semua HTTP dari ISOLIR ke server billing\n# (to-addresses HARUS berupa IP, bukan domain)\n/ip firewall nat\nadd chain=dstnat src-address-list=ISOLIR \\\n    protocol=tcp dst-port=80 action=dst-nat \\\n    to-addresses=" . $portalIp . " to-ports=80 \\\n    comment=\"Redirect HTTP isolir → " . $isolirUrl . "\""],
                ],
            ],
            [
                'section' => 'C. Pelanggan IP Statis — Address-List localnet & ISOLIR',
                'desc'    => 'Untuk pelanggan IP statis (bukan PPPoE), billing otomatis memindahkan IP pelanggan antar address-list: localnet saat aktif dan ISOLIR saat terisolir (mutually-exclusive). Firewall Bagian B sudah memblokir & me-redirect ISOLIR (berlaku juga untuk static isolir). Bagian ini menyiapkan address-list localnet & rule firewall-nya.',
                'blocks'  => [
                    ['title' => 'C1. Address-List localnet & ISOLIR (auto oleh billing)',
                     'desc'  => 'Tidak perlu mengisi IP manual — billing menambah/menghapus IP pelanggan static ke list localnet/ISOLIR otomatis lewat API saat status berubah. Perintah berikut hanya membuat entri komentar awal (opsional) agar list muncul di router.',
                     'cmd'   => "/ip firewall address-list\nadd list=localnet address=127.0.0.255 disabled=yes \\\n    comment=\"Pelanggan IP statis AKTIF (diisi otomatis oleh billing)\"\nadd list=ISOLIR address=127.0.0.254 disabled=yes \\\n    comment=\"Pelanggan IP statis ISOLIR (diisi otomatis oleh billing)\""],
                    ['title' => 'C2. Firewall — Izinkan localnet, isolir mengikuti Bagian B',
                     'desc'  => 'Pelanggan static AKTIF (list localnet) diizinkan ke internet. Pelanggan static ISOLIR sudah tertangani rule DROP/redirect di Bagian B karena IP-nya masuk list ISOLIR yang sama.',
                     'cmd'   => "/ip firewall filter\nadd chain=forward src-address-list=localnet action=accept \\\n    place-before=0 comment=\"ALLOW pelanggan IP statis AKTIF (localnet)\""],
                    ['title' => 'C3. (Opsional) Default-Drop Subnet Statis',
                     'desc'  => 'Kalau ingin pelanggan static yang BELUM terdaftar di billing ikut terblokir, drop seluruh subnet statis kecuali yang ada di localnet. Ganti 172.16.0.0/24 dengan subnet IP statis Anda. Pastikan rule ALLOW localnet (C2) berada SEBELUM rule ini.',
                     'cmd'   => "/ip firewall filter\nadd chain=forward src-address=172.16.0.0/24 \\\n    src-address-list=!localnet action=drop \\\n    comment=\"DROP IP statis tak terdaftar (selain localnet)\""],
                ],
            ],
            [
                'section' => 'D. Verifikasi',
                'desc'    => 'Jalankan perintah ini untuk memastikan semua konfigurasi sudah aktif dengan benar.',
                'blocks'  => [
                    ['title' => 'D1. Cek Semua Konfigurasi ISOLIR & localnet',
                     'desc'  => 'Verifikasi pool, profile, firewall, NAT, dan address-list localnet/ISOLIR sudah terpasang dengan benar di router.',
                     'cmd'   => "# Cek IP Pool\n/ip pool print where name=ISOLIR\n\n# Cek PPPoE Profile\n/ppp profile print where name=ISOLIR\n\n# Cek User API\n/user print where group=billing-api\n\n# Cek Firewall Filter\n/ip firewall filter print where comment~\"ISOLIR\"\n\n# Cek Firewall NAT\n/ip firewall nat print where comment~\"isolir\"\n\n# Cek Walled Garden\n/ip firewall address-list print where list=WALLED_GARDEN\n\n# Cek address-list pelanggan statis\n/ip firewall address-list print where list=localnet\n/ip firewall address-list print where list=ISOLIR"],
                ],
            ],
        ];
    }

    public function blocks(User $user, Request $request): array
    {
        $devices = MikrotikDevice::orderBy('name')->get(['id', 'name', 'host', 'port', 'is_active', 'reseller_id']);
        $active = $devices->where('is_active', true)->count();

        $blocks = [
            ['type' => 'text', 'tone' => 'info', 'title' => 'Skema Isolir Profile-Based',
             'text' => "Saat pelanggan jatuh tempo, sistem mengganti profile PPPoE ke ISOLIR. Saat pelanggan bayar, profile dipulihkan ke paket semula. Browser dialihkan ke halaman isolir: " . self::ISOLIR_URL . "\nJalankan perintah ini di setiap router Mikrotik aktif yang melayani PPPoE pelanggan."],
            ['type' => 'stats', 'items' => [
                ['label' => 'Router Terdaftar', 'value' => $devices->count(), 'display' => self::num($devices->count()), 'icon' => 'fa-server', 'tone' => 'primary', 'link' => ['module' => 'mikrotik-routers']],
                ['label' => 'Router Aktif', 'value' => $active, 'display' => self::num($active), 'icon' => 'fa-circle-check', 'tone' => 'success', 'link' => ['module' => 'mikrotik-routers', 'f' => ['status' => 'active']]],
            ]],
        ];

        foreach (self::sections() as $sec) {
            $blocks[] = ['type' => 'text', 'tone' => 'neutral', 'title' => $sec['section'], 'text' => $sec['desc']];
            foreach ($sec['blocks'] as $b) {
                $blocks[] = ['type' => 'console', 'title' => $b['title'], 'text' => $b['desc'], 'lines' => explode("\n", $b['cmd'])];
            }
        }

        $blocks[] = ['type' => 'text', 'tone' => 'warning', 'title' => 'Catatan Penting', 'text' => implode("\n", [
            '• Lakukan langkah A1–A3 dahulu (user API, pool, dan profile) — tanpa ini isolir tidak berfungsi.',
            '• Urutan rule firewall sangat penting: Walled Garden (B2) harus sebelum rule DROP (B1), dan HTTPS block (B3) setelah Walled Garden.',
            '• Ganti PASSWORD_RAHASIA di langkah A1 dengan password yang kuat, lalu masukkan ke pengaturan perangkat Mikrotik di sistem billing.',
            '• Kolom to-addresses di langkah B4 harus berupa IP address (bukan domain). IP server billing: ' . self::PORTAL_IP . ' (' . self::PORTAL_HOST . ').',
            '• Untuk HTTPS (port 443), browser modern biasanya mencoba HTTPS terlebih dahulu. Dengan memblokir port 443 (B3), browser fallback ke HTTP dan kemudian diredirect oleh B4.',
            '• Jalankan perintah ini di setiap router Mikrotik aktif yang melayani PPPoE pelanggan.',
        ])];

        return $blocks;
    }
}
