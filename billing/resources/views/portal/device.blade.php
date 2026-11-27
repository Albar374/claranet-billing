@extends('portal.layout')
@section('title', 'Perangkat Saya')

@section('content')

@if(!$customer->genieacs_device_id)
{{-- Perangkat belum ditautkan --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
    <div class="w-16 h-16 bg-gray-100 rounded-2xl flex items-center justify-center mx-auto mb-4">
        <i class="fas fa-network-wired text-gray-400 text-2xl"></i>
    </div>
    <h3 class="font-bold text-gray-700 mb-2">Perangkat Belum Tersedia</h3>
    <p class="text-gray-400 text-sm max-w-xs mx-auto">Perangkat ONT Anda belum dikonfigurasi oleh admin. Hubungi customer service untuk informasi lebih lanjut.</p>
</div>

@elseif($error)
{{-- Error koneksi GenieACS --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
    <div class="w-16 h-16 bg-red-100 rounded-2xl flex items-center justify-center mx-auto mb-4">
        <i class="fas fa-exclamation-triangle text-red-400 text-2xl"></i>
    </div>
    <h3 class="font-bold text-gray-700 mb-2">Tidak Dapat Memuat Data Perangkat</h3>
    <p class="text-red-500 text-sm max-w-xs mx-auto">{{ $error }}</p>
    <a href="{{ route('pelanggan.device') }}" class="inline-flex items-center gap-2 mt-4 px-4 py-2 bg-gray-100 text-gray-600 text-sm rounded-xl hover:bg-gray-200 transition-colors">
        <i class="fas fa-redo-alt text-xs"></i> Coba Lagi
    </a>
</div>

@else
{{-- Info Perangkat --}}
<div class="space-y-4">

    {{-- Header Perangkat --}}
    <div class="bg-gradient-to-r from-blue-600 to-indigo-700 rounded-2xl p-5 text-white">
        <div class="flex items-center gap-4">
            <div class="w-14 h-14 bg-white/20 rounded-xl flex items-center justify-center shrink-0">
                <i class="fas fa-network-wired text-white text-2xl"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-blue-100 text-xs mb-0.5">Perangkat ONT</p>
                <h2 class="text-lg font-bold truncate">{{ $device['manufacturer'] }} {{ $device['model'] }}</h2>
                <p class="text-blue-200 text-xs font-mono truncate">S/N: {{ $device['serial'] }}</p>
            </div>
            <div class="text-right shrink-0">
                <div class="flex items-center gap-1.5 justify-end">
                    <span class="w-2 h-2 bg-purple-600 rounded-full animate-pulse"></span>
                    <span class="text-xs text-purple-500 font-medium">Online</span>
                </div>
                <p class="text-xs text-blue-300 mt-1">{{ $device['last_inform'] }}</p>
            </div>
        </div>
    </div>

    @if(session('success'))
    <div class="px-4 py-2.5 bg-purple-50 border border-purple-200 text-purple-700 text-sm rounded-xl">
        <i class="fas fa-check-circle mr-1"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <i class="fas fa-exclamation-circle mr-1"></i> {{ session('error') }}
    </div>
    @endif

    {{-- WiFi Settings --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-sm font-bold text-gray-700 flex items-center gap-2">
                <i class="fas fa-wifi text-blue-500"></i> Jaringan WiFi
            </h3>
            <button onclick="document.getElementById('wifi-form').classList.toggle('hidden')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-600 text-xs font-semibold rounded-xl hover:bg-blue-100 transition-colors">
                <i class="fas fa-edit text-xs"></i> Ubah
            </button>
        </div>

        <div class="grid grid-cols-2 gap-4 mb-4">
            <div class="bg-gray-50 rounded-xl p-3">
                <p class="text-xs text-gray-400 mb-1">Nama WiFi (SSID)</p>
                <p class="font-bold text-gray-800 text-sm">{{ $device['ssid'] !== '-' ? $device['ssid'] : 'Tidak diketahui' }}</p>
            </div>
            <div class="bg-gray-50 rounded-xl p-3">
                <p class="text-xs text-gray-400 mb-1">Password WiFi</p>
                <div class="flex items-center gap-2">
                    <p class="font-bold text-gray-800 text-sm font-mono" id="wifi-pass-text">
                        {{ $device['ssid_pass'] ? str_repeat('●', min(strlen($device['ssid_pass']), 8)) : '—' }}
                    </p>
                    @if($device['ssid_pass'])
                    <button onclick="toggleWifiPass()" class="text-gray-400 hover:text-gray-600 transition-colors" title="Tampilkan/Sembunyikan">
                        <i class="fas fa-eye text-xs" id="wifi-pass-eye"></i>
                    </button>
                    @endif
                </div>
            </div>
        </div>

        {{-- Form ubah WiFi --}}
        <form id="wifi-form" method="POST" action="{{ route('pelanggan.device.set-wifi') }}" class="hidden border-t border-gray-100 pt-4 space-y-3">
            @csrf
            <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Ubah Nama WiFi & Password</p>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Nama WiFi Baru <span class="text-red-500">*</span></label>
                <input type="text" name="ssid" value="{{ $device['ssid'] !== '-' ? $device['ssid'] : '' }}"
                       maxlength="32" required
                       class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="Nama WiFi (maks 32 karakter)">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Password WiFi Baru <span class="text-gray-400">(kosongkan jika tidak ingin mengubah)</span></label>
                <div class="relative">
                    <input type="password" name="password" id="new-pass-input" minlength="8" maxlength="63"
                           class="w-full px-3 py-2.5 pr-10 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="Min. 8 karakter">
                    <button type="button" onclick="toggleNewPass()"
                            class="absolute inset-y-0 right-0 pr-3 flex items-center text-gray-400 hover:text-gray-600">
                        <i class="fas fa-eye text-xs" id="new-pass-eye"></i>
                    </button>
                </div>
            </div>
            <div class="flex gap-2">
                <button type="button" onclick="document.getElementById('wifi-form').classList.add('hidden')"
                        class="flex-1 py-2.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    Batal
                </button>
                <button type="submit"
                        class="flex-1 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700 transition-colors flex items-center justify-center gap-2">
                    <i class="fas fa-save text-xs"></i> Simpan Perubahan
                </button>
            </div>
            <p class="text-xs text-amber-600 flex items-start gap-1.5">
                <i class="fas fa-exclamation-triangle mt-0.5 shrink-0"></i>
                Setelah disimpan, perangkat akan restart dan semua perangkat WiFi perlu terhubung ulang.
            </p>
        </form>
    </div>

    {{-- Info Koneksi --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <h3 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
            <i class="fas fa-network-wired text-purple-500"></i> Info Koneksi
        </h3>
        <div class="grid grid-cols-2 gap-3">
            <div class="bg-gray-50 rounded-xl p-3">
                <p class="text-xs text-gray-400 mb-1">IP WAN</p>
                <p class="font-semibold text-gray-800 text-sm font-mono">{{ $device['ip_wan'] }}</p>
            </div>
            <div class="bg-gray-50 rounded-xl p-3">
                <p class="text-xs text-gray-400 mb-1">PPPoE Username</p>
                <p class="font-semibold text-gray-800 text-sm font-mono truncate">{{ $device['pppoe_user'] }}</p>
            </div>
            <div class="bg-gray-50 rounded-xl p-3">
                <p class="text-xs text-gray-400 mb-1">Firmware</p>
                <p class="font-semibold text-gray-800 text-xs truncate">{{ $device['firmware'] }}</p>
            </div>
            @if($device['temperature'] !== '-')
            <div class="bg-gray-50 rounded-xl p-3">
                <p class="text-xs text-gray-400 mb-1">Suhu Perangkat</p>
                <p class="font-semibold text-gray-800 text-sm">{{ $device['temperature'] }}</p>
            </div>
            @endif
            <div class="bg-gray-50 rounded-xl p-3">
                <p class="text-xs text-gray-400 mb-1">Terakhir Online</p>
                <p class="font-semibold text-gray-800 text-xs">{{ $device['last_inform'] }}</p>
            </div>
        </div>
    </div>

    {{-- Sinyal Fiber (daya optik ONT) --}}
    @php
        $opt = $device['optical'] ?? null;
        $optStatus = $opt['status'] ?? 'unknown';
        $optTone = ['normal' => ['bg-green-100 text-green-700', 'text-green-600'], 'lemah' => ['bg-yellow-100 text-yellow-700', 'text-yellow-600'], 'kritis' => ['bg-red-100 text-red-700', 'text-red-600']][$optStatus] ?? ['bg-gray-100 text-gray-500', 'text-gray-500'];
        $optHint = ['normal' => 'Sinyal fiber dalam kondisi baik.', 'lemah' => 'Sinyal fiber agak lemah. Jika internet sering putus, hubungi customer service.', 'kritis' => 'Sinyal fiber sangat lemah — kemungkinan kabel tertekuk/kotor. Silakan buat tiket gangguan.'][$optStatus] ?? 'Perangkat belum melaporkan daya optik.';
    @endphp
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-sm font-bold text-gray-700 flex items-center gap-2">
                <i class="fas fa-signal text-purple-500"></i> Sinyal Fiber
            </h3>
            <span class="text-xs px-2 py-0.5 rounded-full font-semibold {{ $optTone[0] }}">{{ \App\Support\Features\Device\DeviceInsights::statusLabel($optStatus) }}</span>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div class="bg-gray-50 rounded-xl p-3">
                <p class="text-xs text-gray-400 mb-1">Daya Terima (RX)</p>
                <p class="font-bold text-sm {{ $optTone[1] }}">{{ isset($opt['rx_power_dbm']) ? number_format($opt['rx_power_dbm'], 2, ',', '.') . ' dBm' : '-' }}</p>
            </div>
            <div class="bg-gray-50 rounded-xl p-3">
                <p class="text-xs text-gray-400 mb-1">Daya Kirim (TX)</p>
                <p class="font-bold text-sm text-gray-800">{{ isset($opt['tx_power_dbm']) ? number_format($opt['tx_power_dbm'], 2, ',', '.') . ' dBm' : '-' }}</p>
            </div>
        </div>
        <p class="text-xs text-gray-400 mt-3">{{ $optHint }} Normal ≥ -25 dBm · lemah -25 s/d -27 dBm · kritis &lt; -27 dBm.</p>
    </div>

    {{-- Perangkat Terhubung --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <div class="flex items-center justify-between gap-2 mb-4">
            <h3 class="text-sm font-bold text-gray-700 flex items-center gap-2">
                <i class="fas fa-laptop text-purple-500"></i> Perangkat Tersambung
                <span class="text-xs font-normal text-gray-400">({{ count($device['hosts']) }} perangkat)</span>
            </h3>
            @if(\Illuminate\Support\Facades\Route::has('pelanggan.device.refresh'))
            <form method="POST" action="{{ route('pelanggan.device.refresh') }}" onsubmit="this.querySelector('button').disabled = true;">
                @csrf
                <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-purple-50 text-purple-600 text-xs font-semibold rounded-xl hover:bg-purple-100 transition-colors disabled:opacity-50">
                    <i class="fas fa-rotate text-xs"></i> Segarkan
                </button>
            </form>
            @endif
        </div>
        @if(count($device['hosts']) > 0)
        <div class="space-y-2">
            @foreach($device['hosts'] as $host)
            <div class="flex items-center gap-3 py-2.5 px-3 bg-gray-50 rounded-xl">
                <div class="w-8 h-8 {{ $host['active'] ? 'bg-purple-100' : 'bg-gray-100' }} rounded-lg flex items-center justify-center shrink-0">
                    <i class="fas fa-{{ ($host['interface'] ?? '') === 'wifi' ? 'wifi' : 'ethernet' }} {{ $host['active'] ? 'text-purple-500' : 'text-gray-400' }} text-xs"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-gray-800 truncate">
                        {{ $host['hostname'] !== '-' ? $host['hostname'] : 'Perangkat Tidak Dikenal' }}
                    </p>
                    <p class="text-xs text-gray-400 font-mono">{{ collect([$host['ip'] ?: null, $host['mac'] ?: null])->filter()->implode(' · ') }} · {{ ($host['interface'] ?? '') === 'wifi' ? 'WiFi' : 'LAN' }}</p>
                </div>
                <span class="text-xs px-2 py-0.5 rounded-full font-medium shrink-0 {{ $host['active'] ? 'bg-purple-100 text-purple-700' : 'bg-gray-100 text-gray-500' }}">
                    {{ $host['active'] ? 'Aktif' : 'Tidak Aktif' }}
                </span>
            </div>
            @endforeach
        </div>
        @else
        <div class="text-center py-6">
            <i class="fas fa-laptop text-gray-200 text-3xl mb-2 block"></i>
            <p class="text-gray-400 text-sm">Tidak ada perangkat terhubung saat ini.</p>
        </div>
        @endif
    </div>

</div>
@endif

@push('scripts')
<script>
const wifiPassReal = @json($device['ssid_pass'] ?? '');
let wifiPassVisible = false;

function toggleWifiPass() {
    wifiPassVisible = !wifiPassVisible;
    document.getElementById('wifi-pass-text').textContent = wifiPassVisible
        ? (wifiPassReal || '—')
        : (wifiPassReal ? '●'.repeat(Math.min(wifiPassReal.length, 8)) : '—');
    document.getElementById('wifi-pass-eye').className = wifiPassVisible ? 'fas fa-eye-slash text-xs' : 'fas fa-eye text-xs';
}

function toggleNewPass() {
    const input = document.getElementById('new-pass-input');
    const eye   = document.getElementById('new-pass-eye');
    input.type  = input.type === 'password' ? 'text' : 'password';
    eye.className = input.type === 'password' ? 'fas fa-eye text-xs' : 'fas fa-eye-slash text-xs';
}
</script>
@endpush
@endsection
