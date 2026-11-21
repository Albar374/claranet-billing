@extends('layouts.reseller-portal')
@section('title', 'WhatsApp Gateway')
@section('header', 'Konfigurasi WhatsApp Gateway')

@section('content')
@php $cfg = (array) ($r->whatsapp_gateway_config ?? []); @endphp
<div class="max-w-2xl space-y-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">WhatsApp Gateway</h1>
        <p class="text-gray-500 text-sm mt-1">Hubungkan <strong>nomor WhatsApp milik mitra {{ $r->name }} sendiri</strong> — bukan nomor WhatsApp ISP. Dipakai untuk notifikasi tiket gangguan, tiket pemasangan, grup mitra, dan (bila diaktifkan) notifikasi ke pelanggan Anda.</p>
    </div>

    @if ($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl p-3 text-sm">
        <p class="font-semibold mb-1"><i class="fas fa-circle-exclamation mr-1"></i>Form belum bisa disimpan:</p>
        <ul class="list-disc ml-5 text-xs">
            @foreach ($errors->all() as $err) <li>{{ $err }}</li> @endforeach
        </ul>
    </div>
    @endif

    <form method="POST" action="{{ route('reseller.whatsapp.save') }}"
          class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4" novalidate>
        @csrf

        <div class="flex items-center gap-3 mb-2">
            <div class="w-10 h-10 rounded-xl bg-green-100 text-green-600 flex items-center justify-center"><i class="fab fa-whatsapp text-lg"></i></div>
            <div>
                <h3 class="font-semibold text-gray-800">Kredensial Gateway</h3>
                <p class="text-xs text-gray-500">Provider, API token, dan nomor pengirim untuk kirim WA.</p>
            </div>
        </div>

        @php
            $waProviders = [
                'fonnte'     => 'Fonnte',
                'wablas'     => 'Wablas',
                'wablast'    => 'Wablast',
                'starsender' => 'Starsender',
                'zenziva'    => 'Zenziva',
                'ruangwa'    => 'RuangWA',
                'local'      => 'Local Gateway (self-hosted)',
            ];
            $currentWa = old('wa_provider', $cfg['provider'] ?? '');
        @endphp
        <div x-data="{ provider: @js($currentWa) }">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Provider</label>
                <select name="wa_provider" x-model="provider" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">— Pilih Provider —</option>
                    @foreach ($waProviders as $val => $label)
                    <option value="{{ $val }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Untuk Local: pakai gateway sama seperti portal admin (otomatis) --}}
            <div x-show="provider === 'local'" x-cloak class="mt-3">
                <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 text-xs text-blue-800 flex items-start gap-2">
                    <i class="fas fa-circle-info text-blue-500 mt-0.5"></i>
                    <div>
                        <p class="font-semibold mb-0.5">Scan dengan nomor WhatsApp Anda sendiri</p>
                        <p class="text-blue-700 leading-relaxed">Gateway sudah disediakan oleh admin, tetapi sesi WhatsApp-nya <strong>khusus untuk akun mitra Anda</strong> dan terpisah dari nomor WhatsApp ISP. Pilih provider <strong>Local</strong>, klik <strong>Simpan</strong>, lalu klik "Tampilkan QR" dan scan memakai WhatsApp di HP <strong>nomor mitra Anda</strong>. Logout di halaman ini hanya memutus nomor Anda, tidak memengaruhi nomor ISP.</p>
                    </div>
                </div>

                @php $savedLocal = (($cfg['provider'] ?? '') === 'local'); @endphp
                @if ($savedLocal)
                <button type="button" onclick="document.getElementById('modal-qr-scan').classList.remove('hidden'); window.dispatchEvent(new CustomEvent('open-qr'));"
                        class="mt-3 inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700">
                    <i class="fas fa-qrcode"></i> Tampilkan QR untuk Scan
                </button>
                @else
                <button type="button" disabled
                        class="mt-3 inline-flex items-center gap-2 px-4 py-2 bg-gray-200 text-gray-400 text-sm font-medium rounded-lg cursor-not-allowed">
                    <i class="fas fa-qrcode"></i> Tampilkan QR untuk Scan
                </button>
                <p class="mt-2 text-[11px] text-amber-700">Klik <strong>Simpan</strong> dulu, lalu tombol QR akan aktif.</p>
                @endif
            </div>

            {{-- Untuk provider third-party: API token --}}
            <div x-show="provider && provider !== 'local'" x-cloak class="mt-3">
                <label class="block text-sm font-medium text-gray-700 mb-1">API Token / Secret <span class="text-red-500">*</span></label>
                <input type="text" name="wa_token" value="{{ old('wa_token', $cfg['token'] ?? '') }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
            </div>

            <div class="mt-3">
                <label class="block text-sm font-medium text-gray-700 mb-1">Nomor Sender</label>
                <input type="text" name="wa_sender" value="{{ old('wa_sender', $cfg['sender'] ?? '') }}"
                       placeholder="62812xxxxxxxx"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                <p class="text-[11px] text-gray-400 mt-1">Format: kode negara tanpa +, contoh 6281234567890.</p>
            </div>

            {{-- Opsi: notifikasi pelanggan milik reseller dikirim dari WA reseller sendiri --}}
            @php $customerNotif = (bool) old('customer_notif', $cfg['customer_notif'] ?? false); @endphp
            <div x-show="provider" x-cloak class="mt-4 border border-gray-200 rounded-lg p-3 bg-gray-50">
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" name="customer_notif" value="1" @checked($customerNotif)
                           class="mt-0.5 rounded border-gray-300 text-green-600 focus:ring-green-500">
                    <span>
                        <span class="block text-sm font-medium text-gray-700">Kirim notifikasi pelanggan saya (tagihan, pengingat, konfirmasi bayar, isolir) dari WhatsApp ini</span>
                        <span class="block text-[11px] text-gray-500 mt-0.5 leading-relaxed">Pelanggan Anda akan menerima notifikasi dari nomor WhatsApp mitra Anda. Bila pengiriman gagal atau WhatsApp Anda terputus, notifikasi otomatis dikirim lewat WhatsApp ISP. Bila tidak dicentang, notifikasi pelanggan tetap dikirim dari WhatsApp ISP seperti biasa.</span>
                    </span>
                </label>
            </div>
        </div>

        <div class="text-xs bg-green-50 border border-green-200 rounded-lg p-3 space-y-1">
            <p class="font-semibold text-green-800"><i class="fas fa-circle-check mr-1"></i>Gateway ini digunakan untuk:</p>
            <ul class="list-disc ml-4 text-green-700 space-y-0.5 leading-relaxed">
                <li>Notifikasi tiket gangguan ke teknisi Anda</li>
                <li>Notifikasi tiket pemasangan ke teknisi Anda</li>
                <li>Notifikasi grup mitra Anda</li>
                <li>Notifikasi tagihan, pengingat, konfirmasi bayar &amp; isolir ke pelanggan Anda — hanya bila opsi di atas dicentang (gagal → otomatis lewat WhatsApp ISP)</li>
            </ul>
            <p class="text-green-600 mt-1.5"><i class="fas fa-circle-info mr-1"></i>Setiap mitra memakai nomor WhatsApp sendiri, terpisah dari nomor WhatsApp ISP.</p>
        </div>

        <div class="flex justify-end pt-2 border-t border-gray-100">
            <button class="px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700">
                <i class="fas fa-save mr-1"></i> Simpan
            </button>
        </div>
    </form>

    @if (($cfg['provider'] ?? '') === 'local')
    {{-- Modal QR Scan --}}
    <div id="modal-qr-scan" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4"
         x-data="waLocalScan()"
         @open-qr.window="open()"
         @click.self="close()">
        <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl overflow-hidden" @click.stop>
            <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 bg-green-50">
                <h3 class="font-semibold text-sm text-gray-800">
                    <i class="fab fa-whatsapp mr-2 text-green-600"></i>Scan QR WhatsApp Mitra
                </h3>
                <button type="button" @click="close()" class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
            </div>

            <div class="p-5">
                <div class="flex items-center gap-3 mb-3">
                    <div class="flex-1">
                        <p class="text-xs text-gray-500" x-text="statusLabel"></p>
                    </div>
                    <button type="button" @click="poll(true)" class="px-3 py-1.5 text-xs bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200">
                        <i class="fas fa-rotate-right" :class="loading ? 'animate-spin' : ''"></i> Refresh
                    </button>
                </div>

                <div class="text-center py-4" x-show="status === 'qr' && qrUrl" x-cloak>
                    <div class="inline-block bg-white p-3 border-2 border-green-200 rounded-xl">
                        <img :src="qrUrl" alt="QR WhatsApp" class="w-60 h-60">
                    </div>
                    <p class="text-sm text-gray-600 mt-3">
                        <i class="fas fa-mobile-screen text-green-500 mr-1"></i>
                        Buka WhatsApp di HP <strong>nomor mitra Anda</strong> → <strong>Setting → Perangkat Tertaut → Tautkan Perangkat</strong>
                    </p>
                    <p class="text-[11px] text-gray-400 mt-1">QR ini khusus sesi mitra <strong>{{ $r->name }}</strong>, bukan nomor WhatsApp ISP.</p>
                </div>

                <div class="text-center py-6" x-show="status === 'connected'" x-cloak>
                    <div class="w-16 h-16 mx-auto rounded-full bg-green-100 flex items-center justify-center mb-3">
                        <i class="fas fa-check-circle text-green-600 text-2xl"></i>
                    </div>
                    <p class="text-sm text-gray-700 font-semibold">WhatsApp Tersambung</p>
                    <p class="text-xs text-gray-500 mt-1">WhatsApp mitra Anda siap mengirim notifikasi.</p>
                    <p class="text-sm font-mono text-gray-700 mt-1" x-show="phone" x-text="'+' + phone"></p>
                    <button type="button" @click="logout()" class="mt-3 px-3 py-1.5 text-xs bg-red-50 text-red-600 rounded-lg hover:bg-red-100">
                        <i class="fas fa-sign-out-alt mr-1"></i> Logout / Putuskan
                    </button>
                </div>

                <div class="text-center py-6" x-show="status === 'disconnected' || status === 'error' || status === 'auth_failure'" x-cloak>
                    <div class="w-16 h-16 mx-auto rounded-full bg-red-100 flex items-center justify-center mb-3">
                        <i class="fas fa-circle-xmark text-red-600 text-2xl"></i>
                    </div>
                    <p class="text-sm text-gray-700 font-semibold" x-text="status === 'error' ? 'Gateway Tidak Bisa Diakses' : 'Belum Tersambung'"></p>
                    <p class="text-xs text-gray-500 mt-1" x-text="errorMsg || 'Klik Refresh untuk memuat QR baru.'"></p>
                </div>

                <div class="text-center py-6" x-show="status === 'initializing' || (status === 'qr' && !qrUrl)" x-cloak>
                    <i class="fas fa-spinner fa-spin text-gray-400 text-3xl"></i>
                    <p class="text-xs text-gray-500 mt-3">Menyiapkan sesi WhatsApp mitra Anda, QR akan muncul sebentar lagi...</p>
                </div>

                <div class="text-center py-10" x-show="loading && !status" x-cloak>
                    <i class="fas fa-spinner fa-spin text-gray-400 text-3xl"></i>
                    <p class="text-xs text-gray-500 mt-3">Mengecek status gateway...</p>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>

@push('scripts')
<script>
function waLocalScan() {
    return {
        status: '',
        statusLabel: 'Mengecek koneksi gateway lokal...',
        qrUrl: '',
        phone: '',
        errorMsg: '',
        loading: false,
        timer: null,
        active: false, // hanya polling saat modal terbuka
        open() {
            this.active = true;
            this.poll(true);
        },
        close() {
            this.active = false;
            if (this.timer) clearTimeout(this.timer);
            document.getElementById('modal-qr-scan').classList.add('hidden');
        },
        async poll(manual = false) {
            if (!this.active && !manual) return;
            if (manual && this.timer) clearTimeout(this.timer);
            this.loading = true;
            try {
                const res = await fetch('{{ route('reseller.whatsapp.local-status') }}', { headers: { 'Accept':'application/json' } });
                const data = await res.json();
                this.status      = data.status || 'unknown';
                this.statusLabel = data.label  || '';
                // Prefer base64 data URL kalau gateway menyediakan,
                // fallback ke route proxy gambar (cache-bust dengan timestamp baru tiap poll).
                this.qrUrl = data.qr || (data.qr_image_url ? (data.qr_image_url.split('?')[0] + '?t=' + Date.now()) : '');
                this.phone       = data.phone  || '';
                this.errorMsg    = data.error  || '';
            } catch (e) {
                this.status = 'error';
                this.errorMsg = 'Gagal hubungi server.';
            } finally {
                this.loading = false;
                if (this.active) {
                    const next = (this.status === 'qr' || this.status === 'initializing') ? 4000 : (this.status === 'connected' ? 15000 : 8000);
                    this.timer = setTimeout(() => this.poll(), next);
                }
            }
        },
        async logout() {
            if (!confirm('Putuskan WhatsApp mitra Anda dari gateway? Nomor WhatsApp ISP tidak terpengaruh.')) return;
            try {
                await fetch('{{ route('reseller.whatsapp.local-logout') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept':'application/json' }
                });
                this.poll(true);
            } catch (e) {}
        }
    };
}
</script>
@endpush
@endsection
