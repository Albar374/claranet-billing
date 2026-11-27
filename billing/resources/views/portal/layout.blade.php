<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Portal Pelanggan') — {{ setting('company_name', 'ISP') }}</title>
    @include('partials.favicon')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    @include('portal._theme')
</head>
<body class="bg-gray-100 font-sans min-h-screen flex flex-col">
<style>
    /* Safe area untuk iPhone notch + bottom home indicator */
    .safe-pb-mobile { padding-bottom: max(env(safe-area-inset-bottom), 0px); }
    @supports (padding: max(0px)) {
        body { padding-bottom: env(safe-area-inset-bottom); }
    }
    /* Disable hover state pada mobile (mengurangi flash) */
    @media (hover: none) {
        .hover\:bg-gray-100:hover { background-color: transparent; }
    }
</style>
@php
    $company  = setting('company_name', 'ISP Billing');
    $logo     = brand_logo_path();
    $custName = session('customer_portal_name', 'Pelanggan');
    $current  = request()->routeIs('pelanggan.*') ? request()->route()->getName() : '';
    $navItems = [
        ['route' => 'pelanggan.dashboard', 'icon' => 'fas fa-home',          'label' => 'Beranda',   'labelDesktop' => 'Dashboard'],
        ['route' => 'pelanggan.invoices',  'icon' => 'fas fa-file-invoice',   'label' => 'Tagihan',   'labelDesktop' => 'Tagihan'],
        ['route' => 'pelanggan.tickets',   'icon' => 'fas fa-ticket-alt',     'label' => 'Tiket',     'labelDesktop' => 'Tiket'],
        ['route' => 'pelanggan.device',    'icon' => 'fas fa-network-wired',  'label' => 'Perangkat', 'labelDesktop' => 'Perangkat'],
        ['route' => 'pelanggan.profile',   'icon' => 'fas fa-user',           'label' => 'Profil',    'labelDesktop' => 'Profil Saya'],
    ];
    // SPEED BOOST: menu sidebar desktop; di mobile lewat tombol petir di navbar atas + kartu dashboard
    // (bottom nav mobile tetap 5 item).
    $boostOn = \Illuminate\Support\Facades\Route::has('pelanggan.boost') && class_exists(\App\Support\Features\BoostView::class) && \App\Support\Features\BoostView::available();
    if ($boostOn) {
        array_splice($navItems, 4, 0, [['route' => 'pelanggan.boost', 'icon' => 'fas fa-bolt', 'label' => 'Boost', 'labelDesktop' => 'Speed Boost', 'desktopOnly' => true]]);
    }
    // PAKET PRABAYAR: hanya untuk pelanggan prabayar saat fitur aktif (sidebar desktop + ikon navbar mobile).
    $prepaidOn = false;
    try {
        if (\Illuminate\Support\Facades\Route::has('pelanggan.prepaid') && \App\Support\Features\Prepaid\Prepaid::available() && session('customer_portal_id')) {
            $prepaidOn = \Illuminate\Support\Facades\DB::table('customers')->where('id', session('customer_portal_id'))->value('billing_type') === 'prepaid';
        }
    } catch (\Throwable $e) { $prepaidOn = false; }
    if ($prepaidOn) {
        array_splice($navItems, count($navItems) - 1, 0, [['route' => 'pelanggan.prepaid', 'icon' => 'fas fa-hourglass-half', 'label' => 'Prabayar', 'labelDesktop' => 'Paket Prabayar', 'desktopOnly' => true]]);
    }
@endphp

{{-- Top Navbar --}}
<nav class="bg-white shadow-sm sticky top-0 z-50">
    <div class="max-w-4xl mx-auto px-3 sm:px-4 py-2.5 sm:py-3 flex items-center justify-between gap-2 sm:gap-3">
        {{-- Logo & nama ISP --}}
        <div class="flex items-center gap-2.5 min-w-0 flex-1">
            @if($logo)
            <img src="{{ storage_url($logo) }}" alt="{{ $company }}" class="h-9 w-9 object-contain rounded-lg shrink-0 bg-white p-0.5">
            @else
            <div class="h-9 w-9 bg-purple-600 rounded-lg flex items-center justify-center shrink-0">
                <i class="fas fa-wifi text-white"></i>
            </div>
            @endif
            <div class="min-w-0">
                <p class="text-sm font-bold text-gray-800 leading-tight truncate">{{ $company }}</p>
                <p class="text-xs text-gray-400 leading-tight">Portal Pelanggan</p>
            </div>
        </div>
        {{-- Bell + logout --}}
        <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
            @if($boostOn)
            {{-- Speed Boost (mobile): bottom nav penuh, jadi pintasnya di sini --}}
            <a href="{{ route('pelanggan.boost') }}" title="Speed Boost"
               class="sm:hidden relative p-2 rounded-xl transition-colors {{ $current === 'pelanggan.boost' ? 'bg-orange-100 text-orange-600' : 'text-orange-500 hover:bg-orange-50' }}">
                <i class="fas fa-bolt text-base"></i>
            </a>
            @endif
            @if($prepaidOn)
            {{-- Paket Prabayar (mobile): pintas di navbar atas --}}
            <a href="{{ route('pelanggan.prepaid') }}" title="Paket Prabayar"
               class="sm:hidden relative p-2 rounded-xl transition-colors {{ $current === 'pelanggan.prepaid' ? 'bg-teal-100 text-teal-700' : 'text-teal-600 hover:bg-teal-50' }}">
                <i class="fas fa-hourglass-half text-base"></i>
            </a>
            @endif
            {{-- Notifikasi --}}
            <div class="relative" id="notif-wrapper">
                <button id="notif-btn" onclick="toggleNotifDropdown()" type="button"
                        class="relative p-2 rounded-xl text-gray-500 hover:bg-gray-100 transition-colors">
                    <i class="fas fa-bell text-base"></i>
                    <span id="notif-badge"
                          class="hidden absolute top-1 right-1 inline-flex items-center justify-center min-w-[16px] h-[16px] bg-red-500 text-white text-[10px] font-bold rounded-full ring-2 ring-white px-1 leading-none translate-x-1/2 -translate-y-1/2">0</span>
                </button>
                {{-- Dropdown --}}
                <div id="notif-dropdown"
                     class="hidden absolute right-0 mt-2 w-80 bg-white rounded-2xl shadow-xl border border-gray-100 z-50 overflow-hidden">
                    <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                        <span class="text-sm font-semibold text-gray-800">Notifikasi</span>
                        <button onclick="notifReadAll()" class="text-xs text-purple-600 hover:underline font-medium">Tandai semua dibaca</button>
                    </div>
                    <div id="notif-list" class="max-h-72 overflow-y-auto divide-y divide-gray-50">
                        <div class="px-4 py-6 text-center text-sm text-gray-400">Memuat...</div>
                    </div>
                </div>
            </div>
            {{-- Switch akun jika ada linked accounts --}}
            @php $linkedIds = session('customer_linked_ids', []); @endphp
            @if(count($linkedIds) > 1)
            <div class="relative" id="switch-account-wrapper">
                <button onclick="toggleSwitchDropdown()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-600 text-xs font-medium rounded-xl hover:bg-blue-100 transition-colors">
                    <i class="fas fa-exchange-alt"></i>
                    <span class="hidden sm:inline">Ganti Akun</span>
                </button>
                <div id="switch-account-dropdown"
                     class="hidden absolute right-0 mt-2 w-52 bg-white rounded-xl shadow-xl border border-gray-100 z-50 overflow-hidden">
                    <div class="px-3 py-2 border-b border-gray-100 text-xs text-gray-500 font-semibold">Akun Terhubung</div>
                    @foreach(\App\Models\Customer::whereIn('id', $linkedIds)->get(['id','name','customer_id']) as $linked)
                    <form method="POST" action="{{ route('pelanggan.switch-account') }}">
                        @csrf
                        <input type="hidden" name="customer_id" value="{{ $linked->id }}">
                        <button type="submit"
                                class="w-full text-left px-3 py-2.5 text-sm hover:bg-gray-50 flex items-center gap-2 {{ session('customer_portal_id') == $linked->id ? 'text-purple-700 font-semibold bg-purple-50' : 'text-gray-700' }}">
                            <i class="fas fa-user-circle text-gray-400"></i>
                            <div>
                                <div class="font-medium leading-tight">{{ $linked->name }}</div>
                                <div class="text-xs text-gray-400">{{ $linked->customer_id }}</div>
                            </div>
                            @if(session('customer_portal_id') == $linked->id)
                            <i class="fas fa-check text-purple-600 ml-auto text-xs"></i>
                            @endif
                        </button>
                    </form>
                    @endforeach
                </div>
            </div>
            <script>
            function toggleSwitchDropdown() {
                document.getElementById('switch-account-dropdown').classList.toggle('hidden');
            }
            document.addEventListener('click', function(e) {
                const wrapper = document.getElementById('switch-account-wrapper');
                if (wrapper && !wrapper.contains(e.target)) {
                    document.getElementById('switch-account-dropdown')?.classList.add('hidden');
                }
            });
            </script>
            @endif
            <form method="POST" action="{{ route('pelanggan.logout') }}">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-xs font-medium rounded-xl hover:bg-red-50 hover:text-red-600 transition-colors">
                    <i class="fas fa-sign-out-alt"></i>
                    <span class="hidden sm:inline">Keluar</span>
                </button>
            </form>
        </div>
    </div>
</nav>


{{-- Wrapper utama: flex-1 supaya footer ter-push ke bawah saat konten pendek --}}
<div class="flex-1 max-w-4xl w-full mx-auto px-4 pt-4 pb-24 sm:py-6 sm:pb-8">

    {{-- Flash messages (shared) --}}
    @if(session('success'))
    <div class="mb-4 px-4 py-2.5 bg-purple-50 border border-purple-200 text-purple-700 text-sm rounded-xl flex items-center gap-2">
        <i class="fas fa-check-circle shrink-0"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="mb-4 px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl flex items-center gap-2">
        <i class="fas fa-exclamation-circle shrink-0"></i> {{ session('error') }}
    </div>
    @endif

    {{-- Layout grid: sidebar (desktop) + konten — pakai grid alih-alih flex agar lebih predictable --}}
    <div class="sm:grid sm:grid-cols-[208px_1fr] sm:gap-5 items-start">

        {{-- Sidebar (desktop only) --}}
        <aside class="hidden sm:block sticky top-20 self-start">
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-3 space-y-1">
                @foreach($navItems as $nav)
                <a href="{{ route($nav['route']) }}"
                   class="flex items-center gap-2.5 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors
                          {{ $current === $nav['route'] ? 'bg-purple-600 text-white' : 'text-gray-600 hover:bg-gray-100' }}">
                    <i class="{{ $nav['icon'] }} w-4 text-center text-sm"></i>
                    <span class="truncate">{{ $nav['labelDesktop'] }}</span>
                </a>
                @endforeach
            </div>
        </aside>

        {{-- Konten halaman --}}
        <main class="min-w-0 space-y-4">
            @yield('content')
        </main>

    </div>
</div>

{{-- Footer: di luar flex container, di atas bottom nav mobile --}}
<footer class="hidden sm:block bg-white border-t border-gray-200 py-3 mt-auto">
    <p class="max-w-4xl mx-auto px-4 text-xs text-gray-400 text-center">
        &copy; {{ date('Y') }} {{ setting('company_name', 'ISP Billing') }}
    </p>
</footer>

{{-- Bottom Nav (mobile only) — diperbesar untuk akses lebih mudah & area sentuh nyaman --}}
<nav class="sm:hidden fixed bottom-0 inset-x-0 bg-white border-t border-gray-200 z-50 safe-pb-mobile shadow-[0_-2px_8px_rgba(0,0,0,0.04)]">
    <div class="flex">
        @foreach($navItems as $nav)
        @continue(!empty($nav['desktopOnly']))
        @php $active = $current === $nav['route']; @endphp
        <a href="{{ route($nav['route']) }}"
           class="flex-1 flex flex-col items-center justify-center py-3 gap-1 font-medium transition-colors min-w-0 active:bg-purple-50
                  {{ $active ? 'text-purple-600' : 'text-gray-500 hover:text-gray-700' }}">
            <i class="{{ $nav['icon'] }} text-2xl {{ $active ? 'text-purple-600' : 'text-gray-500' }}"></i>
            <span class="text-[11px] leading-none mt-0.5 truncate w-full text-center px-1 font-semibold">{{ $nav['label'] }}</span>
        </a>
        @endforeach
    </div>
</nav>

@stack('scripts')

{{-- Notification System --}}
<script>
(function () {
    const NOTIF_API      = '{{ route('pelanggan.notif-api') }}';
    const NOTIF_READ     = '{{ url('pelanggan/notif-read') }}';
    const NOTIF_READ_ALL = '{{ route('pelanggan.notif-read-all') }}';
    const CSRF           = document.querySelector('meta[name="csrf-token"]')?.content ?? '{{ csrf_token() }}';

    let prevUnread = null;
    let audioCtx   = null;

    // ── Sound ─────────────────────────────────────────────────────────────
    function playNotifSound() {
        try {
            if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)();
            const osc  = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            osc.connect(gain);
            gain.connect(audioCtx.destination);
            osc.type            = 'sine';
            osc.frequency.value = 880;
            gain.gain.setValueAtTime(0.25, audioCtx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + 0.4);
            osc.start(audioCtx.currentTime);
            osc.stop(audioCtx.currentTime + 0.4);
        } catch (e) {}
    }

    // ── Fetch & render ────────────────────────────────────────────────────
    function relativeTime(isoStr) {
        const diff = Math.floor((Date.now() - new Date(isoStr)) / 1000);
        if (diff < 60)   return 'Baru saja';
        if (diff < 3600) return Math.floor(diff / 60) + ' mnt lalu';
        if (diff < 86400) return Math.floor(diff / 3600) + ' jam lalu';
        return Math.floor(diff / 86400) + ' hari lalu';
    }

    function typeIcon(type) {
        const map = {
            invoice_created: '<span class="text-blue-500"><i class="fas fa-file-invoice text-xs"></i></span>',
            progress_added:  '<span class="text-orange-500"><i class="fas fa-comment-dots text-xs"></i></span>',
            ticket_updated:  '<span class="text-purple-500"><i class="fas fa-ticket-alt text-xs"></i></span>',
        };
        return map[type] ?? '<span class="text-gray-400"><i class="fas fa-bell text-xs"></i></span>';
    }

    async function fetchNotif() {
        try {
            const res  = await fetch(NOTIF_API, { credentials: 'same-origin' });
            const data = await res.json();

            // Badge
            const badge = document.getElementById('notif-badge');
            if (data.unread > 0) {
                badge.textContent = data.unread > 99 ? '99+' : data.unread;
                badge.classList.remove('hidden');
            } else {
                badge.classList.add('hidden');
            }

            // Sound on new
            if (prevUnread !== null && data.unread > prevUnread) {
                playNotifSound();
            }
            prevUnread = data.unread;

            // Render list — HANYA notif yang belum dibaca (read_at null).
            // Setelah dibaca, notif otomatis hilang dari daftar.
            const list = document.getElementById('notif-list');
            const unreadItems = (data.items || []).filter(i => !i.read_at);
            if (unreadItems.length === 0) {
                list.innerHTML = '<div class="px-4 py-6 text-center text-sm text-gray-400">Tidak ada notifikasi baru</div>';
                return;
            }

            list.innerHTML = unreadItems.map(item => {
                const url = item.url || '#';
                return `<a href="${url}" data-notif-id="${item.id}" onclick="notifRead(${item.id}, event)"
                           class="bg-purple-50 flex items-start gap-3 px-4 py-3 hover:bg-gray-50 transition-colors cursor-pointer">
                    <div class="w-7 h-7 bg-gray-100 rounded-full flex items-center justify-center shrink-0 mt-0.5">
                        ${typeIcon(item.type)}
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-semibold text-gray-800 truncate">${item.title}</p>
                        <p class="text-xs text-gray-500 line-clamp-2">${item.body}</p>
                        <p class="text-[10px] text-gray-400 mt-0.5">${relativeTime(item.created_at)}</p>
                    </div>
                    <span class="w-2 h-2 bg-purple-600 rounded-full shrink-0 mt-1.5"></span>
                </a>`;
            }).join('');
        } catch (e) {}
    }

    // ── Actions ───────────────────────────────────────────────────────────
    window.notifRead = async function(id, e) {
        e.preventDefault();
        // Ambil href DULU sebelum async ops yang bisa hilangkan element
        const a    = e.currentTarget || e.target.closest('a');
        const href = a ? a.getAttribute('href') : '#';

        // Tandai read di backend — sendBeacon paling reliable saat navigate-away
        let marked = false;
        try {
            if (navigator.sendBeacon) {
                const fd = new FormData();
                fd.append('_token', CSRF);
                marked = navigator.sendBeacon(`${NOTIF_READ}/${id}`, fd);
            }
        } catch (e) {}
        if (!marked) {
            try {
                await fetch(`${NOTIF_READ}/${id}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': CSRF },
                    keepalive: true,
                });
            } catch (e) {}
        }

        // Hapus item dari DOM langsung supaya saat dropdown dibuka lagi tidak tampil
        const el = document.querySelector(`[data-notif-id="${id}"]`);
        if (el) el.remove();

        // Decrement badge + tampil empty state kalau jadi 0
        const badge = document.getElementById('notif-badge');
        if (badge && !badge.classList.contains('hidden')) {
            const cur  = parseInt(badge.textContent, 10) || 0;
            const next = Math.max(0, cur - 1);
            if (next === 0) {
                badge.classList.add('hidden');
                const list = document.getElementById('notif-list');
                if (list && list.children.length === 0) {
                    list.innerHTML = '<div class="px-4 py-6 text-center text-sm text-gray-400">Tidak ada notifikasi baru</div>';
                }
            } else {
                badge.textContent = next > 99 ? '99+' : String(next);
            }
        }

        // Navigasi
        if (href && href !== '#') {
            window.location.href = href;
        }
    };

    window.notifReadAll = async function() {
        await fetch(NOTIF_READ_ALL, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF }
        });
        await fetchNotif();
    };

    window.toggleNotifDropdown = function() {
        const dd = document.getElementById('notif-dropdown');
        dd.classList.toggle('hidden');
        if (!dd.classList.contains('hidden')) fetchNotif();
    };

    // Close dropdown on outside click
    document.addEventListener('click', function(e) {
        const wrapper = document.getElementById('notif-wrapper');
        if (wrapper && !wrapper.contains(e.target)) {
            document.getElementById('notif-dropdown')?.classList.add('hidden');
        }
    });

    // Initial fetch only (polling dimatikan)
    fetchNotif();
})();
</script>
@include('partials.geo-gate')
</body>
</html>
