@extends('layouts.app')
@section('title', 'Konfigurasi Mikrotik')
@section('breadcrumb')
<a href="{{ route('mikrotik.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-server mr-1"></i> Mikrotik</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700"><i class="fas fa-terminal mr-1"></i> Konfigurasi</span>
@endsection

@section('content')
@php
    $portalUrl   = url('/');
    $isolirUrl   = 'https://isolir.pgt.net.id';
    $portalHost  = 'isolir.pgt.net.id';
    $portalIp    = '103.250.14.72'; // IP server — wajib untuk DST-NAT

    $sections = [

        // ── BAGIAN A: Setup Awal ────────────────────────────────────────────
        [
            'section' => 'A. Setup Awal',
            'desc'    => 'Lakukan sekali saja saat pertama kali menghubungkan Mikrotik ke sistem billing.',
            'blocks'  => [
                [
                    'title' => 'A1. Buat User API untuk Sistem Billing',
                    'desc'  => 'Sistem billing membutuhkan akun API di Mikrotik agar bisa mengubah profile PPPoE (isolir/aktif) secara otomatis. Ganti <code>PASSWORD_RAHASIA</code> dengan password yang kuat.',
                    'icon'  => 'fa-key',
                    'color' => 'slate',
                    'cmd'   => "/user group\nadd name=billing-api policy=api,read,write,password,sensitive \\\n    comment=\"Group untuk API sistem billing\"\n\n/user\nadd name=billing group=billing-api password=PASSWORD_RAHASIA \\\n    comment=\"Akun API sistem billing\"",
                ],
                [
                    'title' => 'A2. IP Pool untuk Pelanggan ISOLIR',
                    'desc'  => 'Range IP private khusus pelanggan terisolir. Gunakan range yang <strong>tidak</strong> dipakai pelanggan aktif.',
                    'icon'  => 'fa-network-wired',
                    'color' => 'purple',
                    'cmd'   => "/ip pool\nadd name=ISOLIR ranges=10.99.99.2-10.99.99.254 \\\n    comment=\"Pool IP untuk pelanggan terisolir\"",
                ],
                [
                    'title' => 'A3. PPPoE Profile ISOLIR',
                    'desc'  => 'Profile khusus yang diterapkan saat pelanggan jatuh tempo. Bandwidth dibatasi dan IP dimasukkan ke address-list <code>ISOLIR</code> agar bisa difilter firewall.',
                    'icon'  => 'fa-sliders',
                    'color' => 'blue',
                    'cmd'   => "/ppp profile\nadd name=ISOLIR \\\n    local-address=10.99.99.1 \\\n    remote-address=ISOLIR \\\n    rate-limit=512k/512k \\\n    address-list=ISOLIR \\\n    comment=\"Profile pelanggan terisolir\"",
                ],
            ],
        ],

        // ── BAGIAN B: Firewall Isolir ───────────────────────────────────────
        [
            'section' => 'B. Firewall & Redirect ke Halaman Isolir',
            'desc'    => 'Blokir akses internet pelanggan terisolir dan arahkan browser mereka ke halaman pembayaran.',
            'blocks'  => [
                [
                    'title' => 'B1. Firewall — Blokir Akses Internet ISOLIR',
                    'desc'  => 'Pelanggan terisolir tidak bisa akses internet. Tambahkan rule ini <strong>sebelum</strong> rule Walled Garden di bawah.',
                    'icon'  => 'fa-shield-halved',
                    'color' => 'red',
                    'cmd'   => "/ip firewall filter\nadd chain=forward src-address-list=ISOLIR action=drop \\\n    comment=\"DROP outbound dari ISOLIR\"\nadd chain=forward dst-address-list=ISOLIR action=drop \\\n    comment=\"DROP inbound ke ISOLIR\"\nadd chain=input src-address-list=ISOLIR action=drop \\\n    comment=\"DROP akses ke router dari ISOLIR\"",
                ],
                [
                    'title' => 'B2. Walled Garden — Izinkan Akses ke Halaman Isolir',
                    'desc'  => 'Buka akses ke server billing agar pelanggan terisolir bisa membuka halaman pembayaran. Halaman isolir: <code class="select-all">' . $isolirUrl . '</code>. Tambahkan rule ini <strong>SEBELUM</strong> rule drop di atas (gunakan <code>place-before=0</code>).',
                    'icon'  => 'fa-door-open',
                    'color' => 'amber',
                    'cmd'   => "# Tambahkan IP server billing ke whitelist\n/ip firewall address-list\nadd list=WALLED_GARDEN address=" . $portalIp . " \\\n    comment=\"" . $portalHost . " — halaman isolir: " . $isolirUrl . "\"\n\n# Izinkan ISOLIR mengakses whitelist (HARUS sebelum rule DROP)\n/ip firewall filter\nadd chain=forward src-address-list=ISOLIR \\\n    dst-address-list=WALLED_GARDEN action=accept \\\n    place-before=0 comment=\"ALLOW akses portal billing dari ISOLIR\"",
                ],
                [
                    'title' => 'B3. Blokir HTTPS dari ISOLIR',
                    'desc'  => 'Blokir port 443 agar browser tidak mencoba HTTPS dan langsung fallback ke HTTP yang akan diredirect. Tambahkan rule ini <strong>setelah</strong> rule Walled Garden.',
                    'icon'  => 'fa-lock',
                    'color' => 'orange',
                    'cmd'   => "/ip firewall filter\nadd chain=forward src-address-list=ISOLIR \\\n    protocol=tcp dst-port=443 action=drop \\\n    comment=\"DROP HTTPS dari ISOLIR — browser fallback ke HTTP redirect\"",
                ],
                [
                    'title' => 'B4. Redirect HTTP → Halaman Isolir',
                    'desc'  => 'Saat pelanggan terisolir membuka URL apapun via HTTP, browser otomatis diarahkan ke halaman isolir billing. URL tujuan: <code class="select-all">' . $isolirUrl . '</code>',
                    'icon'  => 'fa-arrow-right-arrow-left',
                    'color' => 'indigo',
                    'cmd'   => "# Redirect semua HTTP dari ISOLIR ke server billing\n# (to-addresses HARUS berupa IP, bukan domain)\n/ip firewall nat\nadd chain=dstnat src-address-list=ISOLIR \\\n    protocol=tcp dst-port=80 action=dst-nat \\\n    to-addresses=" . $portalIp . " to-ports=80 \\\n    comment=\"Redirect HTTP isolir → " . $isolirUrl . "\"",
                ],
            ],
        ],

        // ── BAGIAN C: Pelanggan IP Statis (localnet & ISOLIR) ───────────────
        [
            'section' => 'C. Pelanggan IP Statis — Address-List localnet & ISOLIR',
            'desc'    => 'Untuk pelanggan <strong>IP statis</strong> (bukan PPPoE), billing otomatis memindahkan IP pelanggan antar address-list: <code>localnet</code> saat <strong>aktif</strong> dan <code>ISOLIR</code> saat <strong>terisolir</strong> (mutually-exclusive). Firewall Bagian B sudah memblokir & me-redirect <code>ISOLIR</code> (berlaku juga untuk static isolir). Bagian ini menyiapkan address-list <code>localnet</code> & rule firewall-nya.',
            'blocks'  => [
                [
                    'title' => 'C1. Address-List localnet & ISOLIR (auto oleh billing)',
                    'desc'  => 'Tidak perlu mengisi IP manual — billing menambah/menghapus IP pelanggan static ke list <code>localnet</code>/<code>ISOLIR</code> otomatis lewat API saat status berubah. Perintah berikut hanya membuat entri komentar awal (opsional) agar list muncul di router.',
                    'icon'  => 'fa-list',
                    'color' => 'blue',
                    'cmd'   => "/ip firewall address-list\nadd list=localnet address=127.0.0.255 disabled=yes \\\n    comment=\"Pelanggan IP statis AKTIF (diisi otomatis oleh billing)\"\nadd list=ISOLIR address=127.0.0.254 disabled=yes \\\n    comment=\"Pelanggan IP statis ISOLIR (diisi otomatis oleh billing)\"",
                ],
                [
                    'title' => 'C2. Firewall — Izinkan localnet, isolir mengikuti Bagian B',
                    'desc'  => 'Pelanggan static AKTIF (list <code>localnet</code>) diizinkan ke internet. Pelanggan static ISOLIR sudah tertangani rule DROP/redirect di Bagian B karena IP-nya masuk list <code>ISOLIR</code> yang sama.',
                    'icon'  => 'fa-shield-halved',
                    'color' => 'indigo',
                    'cmd'   => "/ip firewall filter\nadd chain=forward src-address-list=localnet action=accept \\\n    place-before=0 comment=\"ALLOW pelanggan IP statis AKTIF (localnet)\"",
                ],
                [
                    'title' => 'C3. (Opsional) Default-Drop Subnet Statis',
                    'desc'  => 'Kalau ingin pelanggan static yang BELUM terdaftar di billing ikut terblokir, drop seluruh subnet statis kecuali yang ada di <code>localnet</code>. Ganti <code>172.16.0.0/24</code> dengan subnet IP statis Anda. Pastikan rule ALLOW localnet (C2) berada SEBELUM rule ini.',
                    'icon'  => 'fa-ban',
                    'color' => 'red',
                    'cmd'   => "/ip firewall filter\nadd chain=forward src-address=172.16.0.0/24 \\\n    src-address-list=!localnet action=drop \\\n    comment=\"DROP IP statis tak terdaftar (selain localnet)\"",
                ],
            ],
        ],

        // ── BAGIAN D: Verifikasi ────────────────────────────────────────────
        [
            'section' => 'D. Verifikasi',
            'desc'    => 'Jalankan perintah ini untuk memastikan semua konfigurasi sudah aktif dengan benar.',
            'blocks'  => [
                [
                    'title' => 'D1. Cek Semua Konfigurasi ISOLIR & localnet',
                    'desc'  => 'Verifikasi pool, profile, firewall, NAT, dan address-list localnet/ISOLIR sudah terpasang dengan benar di router.',
                    'icon'  => 'fa-circle-check',
                    'color' => 'emerald',
                    'cmd'   => "# Cek IP Pool\n/ip pool print where name=ISOLIR\n\n# Cek PPPoE Profile\n/ppp profile print where name=ISOLIR\n\n# Cek User API\n/user print where group=billing-api\n\n# Cek Firewall Filter\n/ip firewall filter print where comment~\"ISOLIR\"\n\n# Cek Firewall NAT\n/ip firewall nat print where comment~\"isolir\"\n\n# Cek Walled Garden\n/ip firewall address-list print where list=WALLED_GARDEN\n\n# Cek address-list pelanggan statis\n/ip firewall address-list print where list=localnet\n/ip firewall address-list print where list=ISOLIR",
                ],
            ],
        ],
    ];

    $colorMap = [
        'slate'   => ['bg' => 'bg-slate-50',   'text' => 'text-slate-700',   'icon' => 'text-slate-500',   'border' => 'border-slate-200'],
        'purple'  => ['bg' => 'bg-purple-50',  'text' => 'text-purple-700',  'icon' => 'text-purple-500',  'border' => 'border-purple-100'],
        'blue'    => ['bg' => 'bg-blue-50',    'text' => 'text-blue-700',    'icon' => 'text-blue-500',    'border' => 'border-blue-100'],
        'red'     => ['bg' => 'bg-red-50',     'text' => 'text-red-700',     'icon' => 'text-red-500',     'border' => 'border-red-100'],
        'amber'   => ['bg' => 'bg-amber-50',   'text' => 'text-amber-700',   'icon' => 'text-amber-500',   'border' => 'border-amber-100'],
        'orange'  => ['bg' => 'bg-orange-50',  'text' => 'text-orange-700',  'icon' => 'text-orange-500',  'border' => 'border-orange-100'],
        'indigo'  => ['bg' => 'bg-indigo-50',  'text' => 'text-indigo-700',  'icon' => 'text-indigo-500',  'border' => 'border-indigo-100'],
        'emerald' => ['bg' => 'bg-emerald-50', 'text' => 'text-emerald-700', 'icon' => 'text-emerald-500', 'border' => 'border-emerald-100'],
    ];

    // Flatten blocks dengan global index untuk JS copy
    $allBlocks = [];
    foreach ($sections as $section) {
        foreach ($section['blocks'] as $block) {
            $allBlocks[] = $block;
        }
    }
@endphp

<div class="space-y-6">
    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800"><i class="fas fa-terminal mr-2 text-blue-500"></i>Konfigurasi Mikrotik</h1>
            <p class="text-gray-500 text-sm mt-1">Perintah terminal Mikrotik untuk setup isolir (PPPoE & IP statis via address-list <code>localnet</code>/<code>ISOLIR</code>) &amp; redirect ke halaman pembayaran.</p>
        </div>
    </div>

    {{-- Info Banner --}}
    <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 flex items-start gap-3">
        <i class="fas fa-circle-info text-blue-500 text-lg mt-0.5 shrink-0"></i>
        <div class="text-sm text-blue-800 space-y-1">
            <p class="font-semibold">Skema Isolir Profile-Based</p>
            <p class="text-blue-700 leading-relaxed">
                Saat pelanggan jatuh tempo, sistem mengganti profile PPPoE ke
                <code class="bg-white px-1.5 py-0.5 rounded text-xs font-mono">ISOLIR</code>.
                Saat pelanggan bayar, profile dipulihkan ke paket semula.
                Browser dialihkan ke halaman isolir:
                <a href="{{ $isolirUrl }}" target="_blank"
                   class="font-mono underline text-blue-600 hover:text-blue-800">{{ $isolirUrl }}</a>
            </p>
            <p class="text-blue-600 text-xs">Jalankan perintah ini di <strong>setiap</strong> router Mikrotik aktif yang melayani PPPoE pelanggan.</p>
        </div>
    </div>

    {{-- Sections --}}
    @php $globalIdx = 0; @endphp
    @foreach($sections as $sec)
    <div class="space-y-3">
        {{-- Section Header --}}
        <div class="flex items-center gap-3">
            <div class="h-px flex-1 bg-gray-200"></div>
            <div>
                <span class="text-sm font-bold text-gray-700">{{ $sec['section'] }}</span>
                @if($sec['desc'])
                <span class="text-xs text-gray-400 ml-2">{{ $sec['desc'] }}</span>
                @endif
            </div>
            <div class="h-px flex-1 bg-gray-200"></div>
        </div>

        {{-- Blocks in Section --}}
        @foreach($sec['blocks'] as $b)
        @php $c = $colorMap[$b['color']]; $idx = $globalIdx++; @endphp
        <div class="bg-white rounded-xl border {{ $c['border'] }} shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b {{ $c['border'] }} {{ $c['bg'] }} flex items-start gap-3">
                <div class="w-9 h-9 rounded-lg {{ $c['bg'] }} flex items-center justify-center shrink-0 border {{ $c['border'] }}">
                    <i class="fas {{ $b['icon'] }} {{ $c['icon'] }}"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <h3 class="font-semibold text-sm {{ $c['text'] }}">{{ $b['title'] }}</h3>
                    <p class="text-xs text-gray-600 mt-0.5 leading-relaxed">{!! $b['desc'] !!}</p>
                </div>
                <button type="button" onclick="copyCmd({{ $idx }})"
                        class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-gray-200 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-50 transition-colors">
                    <i class="fas fa-copy"></i> <span class="copy-label-{{ $idx }}">Salin</span>
                </button>
            </div>
            <pre id="cmd-{{ $idx }}" class="px-5 py-4 text-xs font-mono text-gray-200 bg-gray-900 overflow-x-auto leading-relaxed whitespace-pre">{{ $b['cmd'] }}</pre>
        </div>
        @endforeach
    </div>
    @endforeach

    {{-- Catatan Penting --}}
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-sm text-amber-800 flex items-start gap-3">
        <i class="fas fa-triangle-exclamation text-amber-500 mt-0.5 shrink-0"></i>
        <div class="space-y-1">
            <p class="font-semibold">Catatan Penting</p>
            <ul class="list-disc ml-5 space-y-0.5 text-amber-700 leading-relaxed text-xs">
                <li>Lakukan langkah <strong>A1–A3</strong> dahulu (user API, pool, dan profile) — tanpa ini isolir tidak berfungsi.</li>
                <li>Urutan rule firewall <strong>sangat penting</strong>: Walled Garden (B2) harus <em>sebelum</em> rule DROP (B1), dan HTTPS block (B3) setelah Walled Garden.</li>
                <li>Ganti <code class="bg-amber-100 px-1 rounded font-mono">PASSWORD_RAHASIA</code> di langkah A1 dengan password yang kuat, lalu masukkan ke pengaturan perangkat Mikrotik di sistem billing.</li>
                <li>Kolom <strong>to-addresses</strong> di langkah B4 harus berupa <strong>IP address</strong> (bukan domain). IP server billing: <code class="bg-amber-100 px-1 rounded font-mono">{{ $portalIp }}</code> (<code class="bg-amber-100 px-1 rounded font-mono">{{ $portalHost }}</code>).</li>
                <li>Untuk HTTPS (port 443), browser modern biasanya mencoba HTTPS terlebih dahulu. Dengan memblokir port 443 (B3), browser fallback ke HTTP dan kemudian diredirect oleh B4.</li>
                <li>Jalankan perintah ini di <strong>setiap</strong> router Mikrotik aktif yang melayani PPPoE pelanggan.</li>
            </ul>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function() {
    @foreach($allBlocks as $i => $b)
    window['cmd_{{ $i }}'] = @json($b['cmd']);
    @endforeach

    window.copyCmd = function(i) {
        var text = window['cmd_' + i];
        if (!text) return;
        navigator.clipboard.writeText(text).then(function() {
            var label = document.querySelector('.copy-label-' + i);
            if (!label) return;
            var orig = label.textContent;
            label.textContent = 'Tersalin!';
            label.closest('button').classList.add('!bg-emerald-50','!text-emerald-700','!border-emerald-200');
            setTimeout(function() {
                label.textContent = orig;
                label.closest('button').classList.remove('!bg-emerald-50','!text-emerald-700','!border-emerald-200');
            }, 1800);
        });
    };
})();
</script>
@endpush
@endsection
