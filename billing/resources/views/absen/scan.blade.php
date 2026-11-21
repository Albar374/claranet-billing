@extends($layout)

@section('title', 'Absen Sekarang')

@section('content')
<div class="space-y-4 max-w-5xl">
@include('absen._nav')

@php
    $office = $employee->officeLocation;
@endphp
<div x-data="absenScan()" x-init="init()" class="space-y-4">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Absen Sekarang</h1>
        <p class="text-sm text-gray-500 mt-1">Verifikasi wajah + lokasi GPS · {{ now()->translatedFormat('l, d F Y') }}</p>
    </div>

    @if(!$nextType)
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-8 text-center">
            <div class="w-14 h-14 mx-auto rounded-full bg-green-100 text-green-600 flex items-center justify-center mb-3"><i class="fas fa-circle-check text-2xl"></i></div>
            <h2 class="text-lg font-bold text-gray-800">Absensi hari ini sudah lengkap</h2>
            <p class="text-sm text-gray-500 mt-1">Check-in dan check-out Anda sudah tercatat.</p>
            <a href="{{ route('absen.history') }}" class="inline-flex items-center gap-2 mt-4 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8"><i class="fas fa-clock-rotate-left"></i> Lihat Riwayat</a>
        </div>
    @else
    <div class="grid grid-cols-1 lg:grid-cols-5 gap-4">
        {{-- Form --}}
        <div class="lg:col-span-3 bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
            <div class="flex items-center gap-3">
                <span class="w-11 h-11 rounded-xl flex items-center justify-center {{ $nextType === 'CHECK_IN' ? 'bg-blue-50 text-blue-600' : 'bg-indigo-50 text-indigo-600' }}">
                    <i class="fas {{ $nextType === 'CHECK_IN' ? 'fa-right-to-bracket' : 'fa-right-from-bracket' }} text-lg"></i>
                </span>
                <div>
                    <p class="text-xs text-gray-500 uppercase font-semibold">Jenis absensi</p>
                    <p class="text-lg font-bold text-gray-800">{{ $nextType === 'CHECK_IN' ? 'Check-in (Masuk)' : 'Check-out (Pulang)' }}</p>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Shift *</label>
                @if($shifts->isEmpty())
                    <div class="p-3 rounded-lg bg-red-50 border border-red-200 text-sm text-red-700">{{ $plan['blocks'] ? 'Hari ini jadwal Anda LIBUR. Hubungi HR / koordinator bila tetap harus bekerja.' : 'Belum ada shift aktif. Hubungi admin HR.' }}</div>
                @else
                <select x-model="shiftId" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" {{ $plan['shift'] ? 'disabled' : '' }}>
                    @foreach($shifts as $s)
                    <option value="{{ $s->id }}">{{ $s->name }} ({{ $s->start_time }}–{{ $s->end_time }})</option>
                    @endforeach
                </select>
                @if($plan['shift'])<p class="text-[11px] text-gray-400 mt-1">Shift sesuai jadwal Anda hari ini{{ $plan['note'] ? ' — ' . $plan['note'] : '' }}.</p>@endif
                @endif
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Catatan (opsional)</label>
                <input type="text" x-model="note" maxlength="500" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="mis. kunjungan pelanggan">
            </div>

            <template x-if="error">
                <div class="p-3 rounded-lg bg-red-50 border border-red-200 text-sm text-red-700 flex gap-2"><i class="fas fa-circle-exclamation mt-0.5"></i><span x-text="error"></span></div>
            </template>

            <template x-if="result">
                <div class="p-4 rounded-xl bg-green-50 border border-green-200">
                    <p class="font-semibold text-green-800"><i class="fas fa-circle-check mr-1"></i> <span x-text="result.message"></span></p>
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm mt-2 text-green-900">
                        <dt class="text-green-700">Waktu</dt><dd class="font-medium" x-text="result.record.time"></dd>
                        <dt class="text-green-700">Status</dt><dd class="font-medium" x-text="result.record.status"></dd>
                        <dt class="text-green-700">Lokasi</dt><dd class="font-medium" x-text="result.record.office"></dd>
                        <dt class="text-green-700">Jarak</dt><dd class="font-medium" x-text="result.record.distance + ' m'"></dd>
                        <dt class="text-green-700">Kecocokan wajah</dt><dd class="font-medium" x-text="result.record.confidence + '%'"></dd>
                    </dl>
                    <a href="{{ route('absen.dashboard') }}" class="inline-flex items-center gap-2 mt-3 px-4 py-2 rounded-lg text-sm font-medium text-white" style="background:#1d4ed8">Kembali ke Dashboard</a>
                </div>
            </template>

            <button type="button" x-show="!result" @click="submit()" :disabled="busy || !gps.ok || {{ $shifts->isEmpty() ? 'true' : 'false' }}"
                    class="w-full inline-flex items-center justify-center gap-2 py-3 rounded-xl text-sm font-semibold text-white disabled:opacity-50 disabled:cursor-not-allowed" style="background:#1d4ed8">
                <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-camera'"></i>
                <span x-text="busy ? busyText : 'Verifikasi Wajah & Kirim'"></span>
            </button>
        </div>

        {{-- Status lokasi --}}
        <div class="lg:col-span-2 space-y-4">
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <h2 class="text-sm font-semibold text-gray-700 mb-3"><i class="fas fa-location-crosshairs text-gray-400 mr-1"></i> Lokasi GPS</h2>
                <div class="flex items-center gap-2 text-sm" :class="gps.ok ? 'text-green-700' : (gps.error ? 'text-red-600' : 'text-gray-500')">
                    <i class="fas" :class="gps.ok ? 'fa-circle-check' : (gps.error ? 'fa-circle-xmark' : 'fa-spinner fa-spin')"></i>
                    <span x-text="gps.ok ? 'Lokasi ditemukan' : (gps.error || 'Mencari lokasi...')"></span>
                </div>
                <dl class="mt-3 space-y-1.5 text-sm" x-show="gps.ok">
                    <div class="flex justify-between"><dt class="text-gray-500">Koordinat</dt><dd class="font-mono text-xs text-gray-700" x-text="gps.lat?.toFixed(6) + ', ' + gps.lng?.toFixed(6)"></dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Akurasi</dt><dd class="text-gray-700" x-text="'± ' + Math.round(gps.acc) + ' m'"></dd></div>
                    @if($office)
                    <div class="flex justify-between"><dt class="text-gray-500">Jarak ke {{ $office->name }}</dt>
                        <dd class="font-semibold" :class="officeDistance() <= {{ $office->radius_meters }} ? 'text-green-700' : 'text-amber-600'" x-text="officeDistance() + ' m'"></dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Radius diizinkan</dt><dd class="text-gray-700">{{ $office->radius_meters }} m</dd></div>
                    @endif
                </dl>
                <button type="button" @click="locate()" class="mt-3 text-xs text-blue-600 hover:underline"><i class="fas fa-rotate"></i> Perbarui lokasi</button>
            </div>
            <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 text-xs text-blue-800 leading-relaxed">
                <p class="font-semibold mb-1"><i class="fas fa-lightbulb mr-1"></i> Tips</p>
                <ul class="list-disc pl-4 space-y-0.5">
                    <li>Berada di area kantor dan aktifkan GPS akurasi tinggi.</li>
                    <li>Pastikan wajah terang, tanpa masker / kacamata gelap.</li>
                    <li>Saat kamera terbuka: kedip sekali, lalu gerakkan kepala sedikit.</li>
                </ul>
            </div>
        </div>
    </div>
    @endif
</div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('lib/face-api/face-api.min.js') }}"></script>
<script src="{{ asset('js/absen-face.js') }}"></script>
<script>
function absenScan() {
    return {
        shiftId: '{{ $plan['shift']?->id ?? $shifts->first()?->id }}',
        note: '', busy: false, busyText: '', error: '', result: null,
        gps: { ok: false, error: '', lat: null, lng: null, acc: 0, at: 0 },
        office: @json($office ? ['lat' => $office->latitude, 'lng' => $office->longitude] : null),
        init() {
            this.locate();
            // Muat model wajah di latar agar kamera cepat terbuka.
            try { AbsenFace.ensureReady().catch(() => {}); } catch (_) {}
        },
        locate() {
            return new Promise((resolve) => {
                if (!navigator.geolocation) { this.gps.error = 'Browser tidak mendukung GPS.'; return resolve(false); }
                if (!window.isSecureContext) { this.gps.error = 'GPS & kamera butuh HTTPS. Buka portal via https://'; return resolve(false); }
                this.gps.error = '';
                navigator.geolocation.getCurrentPosition((p) => {
                    this.gps = { ok: true, error: '', lat: p.coords.latitude, lng: p.coords.longitude, acc: p.coords.accuracy || 0, at: Date.now() };
                    resolve(true);
                }, (e) => {
                    this.gps.ok = false;
                    this.gps.error = e.code === 1 ? 'Izin lokasi ditolak. Aktifkan izin lokasi di browser.' : 'Lokasi tidak ditemukan. Coba di area terbuka.';
                    resolve(false);
                }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
            });
        },
        officeDistance() {
            if (!this.office || !this.gps.ok) return 0;
            const R = 6371000, r = (d) => d * Math.PI / 180;
            const dLat = r(this.office.lat - this.gps.lat), dLng = r(this.office.lng - this.gps.lng);
            const a = Math.sin(dLat / 2) ** 2 + Math.cos(r(this.gps.lat)) * Math.cos(r(this.office.lat)) * Math.sin(dLng / 2) ** 2;
            return Math.round(2 * R * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)));
        },
        async submit() {
            this.error = ''; this.busy = true;
            try {
                this.busyText = 'Membuka kamera...';
                const face = await AbsenFace.capture({ mode: 'scan', sampleCount: 1 });
                this.busyText = 'Memperbarui lokasi...';
                if (!(await this.locate())) throw new Error(this.gps.error || 'Lokasi tidak ditemukan.');
                this.busyText = 'Mengirim absensi...';
                const res = await fetch('{{ route('absen.scan.store') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({
                        attendance_type: '{{ $nextType }}',
                        shift_id: Number(this.shiftId),
                        descriptor: face.descriptor,
                        descriptor_model: face.descriptorModel,
                        liveness_passed: face.livenessPassed,
                        liveness_score: face.livenessScore,
                        latitude: this.gps.lat, longitude: this.gps.lng, accuracy: this.gps.acc,
                        location_captured_at: this.gps.at,
                        is_mocked: false,
                        note: this.note || null,
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || 'Absensi gagal dikirim.');
                this.result = data;
            } catch (e) {
                this.error = e.message || String(e);
            } finally {
                this.busy = false;
            }
        },
    };
}
</script>
@endpush
