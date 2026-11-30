@extends('signup.layout')
@section('title', 'Daftar Online')
@section('heading', 'Daftar Internet Online')
@section('subheading', 'Cukup 4 langkah singkat — pilih paket, tandai lokasi, isi data, lalu kirim.')

@push('head')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
    .su-step-dot { width:2rem; height:2rem; border-radius:9999px; display:flex; align-items:center; justify-content:center; font-size:.8rem; font-weight:700; background:#e2e8f0; color:#64748b; transition:all .2s; }
    .su-step.active .su-step-dot { background:var(--brand); color:#fff; box-shadow:0 0 0 4px rgba(var(--pt-brand-rgb),.18); }
    .su-step.done .su-step-dot { background:#16a34a; color:#fff; }
    .su-step-label { font-size:.68rem; font-weight:600; color:#94a3b8; margin-top:.3rem; }
    .su-step.active .su-step-label { color:var(--brand); }
    .su-step.done .su-step-label { color:#16a34a; }
    .su-pkg { border:2px solid #e2e8f0; border-radius:1rem; padding:1rem; cursor:pointer; transition:all .15s; background:#fff; display:block; }
    .su-pkg:hover { border-color:var(--pt-border); }
    .su-pkg.selected { border-color:var(--brand); background:var(--brand-light); }
    .su-hp { position:absolute !important; left:-10000px !important; width:1px; height:1px; overflow:hidden; }
</style>
@endpush

@section('content')
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">

    {{-- Indikator langkah --}}
    <div class="px-4 sm:px-6 pt-5 pb-4 border-b border-gray-100">
        <div class="flex items-start justify-between" id="su-steps">
            @foreach(['Paket', 'Lokasi', 'Data Diri', 'Kirim'] as $i => $label)
            <div class="su-step flex flex-col items-center flex-1 {{ $i === 0 ? 'active' : '' }}" data-step-ind="{{ $i + 1 }}">
                <span class="su-step-dot">{{ $i + 1 }}</span>
                <span class="su-step-label">{{ $label }}</span>
            </div>
            @endforeach
        </div>
    </div>

    <div id="su-alert" class="hidden mx-4 sm:mx-6 mt-4 px-4 py-3 rounded-xl text-sm"></div>

    <form id="su-form" class="p-4 sm:p-6" enctype="multipart/form-data" novalidate>
        @csrf
        {{-- Honeypot anti-bot: dibiarkan kosong oleh manusia --}}
        <div class="su-hp" aria-hidden="true">
            <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
        </div>
        <input type="hidden" name="package_id" id="su_package_id" value="{{ $selectedPackage ?: '' }}">
        <input type="hidden" name="maps_pin" id="su_maps_pin">

        {{-- ═══ LANGKAH 1: PAKET ═══ --}}
        <section data-step="1">
            <h2 class="text-lg font-bold text-gray-900 mb-1">Pilih paket internet</h2>
            <p class="text-sm text-gray-500 mb-4">Pilih paket yang paling sesuai kebutuhan Anda.</p>

            @if($packages->isEmpty())
            <div class="rounded-xl bg-gray-50 border border-gray-200 px-4 py-4 text-sm text-gray-600">
                <i class="fas fa-info-circle mr-1 text-purple-500"></i>
                Daftar paket belum ditampilkan. Lanjutkan saja — tim kami akan membantu memilih paket yang tepat.
            </div>
            @else
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach($packages as $pkg)
                <div class="su-pkg {{ $selectedPackage === $pkg->id ? 'selected' : '' }}" data-pkg-id="{{ $pkg->id }}" data-pkg-name="{{ $pkg->name }}"
                     data-pkg-price="Rp {{ number_format($pkg->price, 0, ',', '.') }}" role="button" tabindex="0">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-bold text-gray-900">{{ $pkg->name }}</p>
                            @if($pkg->speed_limit)
                            <p class="text-xs text-gray-500 mt-0.5"><i class="fas fa-gauge-high mr-1"></i>{{ $pkg->speed_limit }}</p>
                            @endif
                        </div>
                        <span class="su-pkg-check shrink-0 w-5 h-5 rounded-full border-2 flex items-center justify-center {{ $selectedPackage === $pkg->id ? 'border-purple-600 bg-purple-600' : 'border-gray-300' }}">
                            <i class="fas fa-check text-white" style="font-size:.6rem"></i>
                        </span>
                    </div>
                    <p class="text-xl font-extrabold text-gray-900 mt-3">Rp {{ number_format($pkg->price, 0, ',', '.') }}
                        <span class="text-xs font-medium text-gray-400">/ {{ $pkg->billing_cycle > 1 ? $pkg->billing_cycle.' bulan' : 'bulan' }}</span>
                    </p>
                    @if($pkg->description)
                    <p class="text-xs text-gray-500 mt-1 line-clamp-2">{{ $pkg->description }}</p>
                    @endif
                </div>
                @endforeach
            </div>
            @endif
        </section>

        {{-- ═══ LANGKAH 2: LOKASI ═══ --}}
        <section data-step="2" class="hidden">
            <h2 class="text-lg font-bold text-gray-900 mb-1">Lokasi pemasangan</h2>
            <p class="text-sm text-gray-500 mb-4">Tandai rumah Anda di peta — kami langsung cek apakah area Anda sudah terjangkau.</p>

            <div class="space-y-3">
                <div class="flex gap-2">
                    <input type="text" id="su_map_search" placeholder="Cari alamat / nama tempat…" class="su-input flex-1 min-w-0">
                    <button type="button" id="su_btn_search" class="su-btn su-btn-primary shrink-0" style="padding:.65rem .9rem" title="Cari"><i class="fas fa-search"></i></button>
                    <button type="button" id="su_btn_locate" class="su-btn su-btn-ghost shrink-0" style="padding:.65rem .9rem" title="Gunakan lokasi saya"><i class="fas fa-location-crosshairs"></i></button>
                </div>
                <div class="flex gap-2">
                    <input type="text" id="su_gmaps_url" placeholder="…atau tempel link Google Maps" class="su-input flex-1 min-w-0">
                    <button type="button" id="su_btn_gmaps" class="su-btn shrink-0 bg-red-600 text-white hover:bg-red-700" title="Ambil dari link"><i class="fab fa-google"></i></button>
                </div>
                <div id="su-map" class="w-full rounded-xl border border-gray-200 overflow-hidden" style="height:280px"></div>
                <p id="su_coords_hint" class="text-xs text-gray-400"><i class="fas fa-hand-pointer mr-1"></i>Ketuk peta untuk menandai lokasi. Pin bisa digeser.</p>
                <p id="su_coords_text" class="hidden text-xs text-gray-500"><i class="fas fa-map-marker-alt text-red-500 mr-1"></i><span></span></p>

                {{-- Hasil cek area --}}
                <div id="su-coverage" class="hidden rounded-xl px-4 py-3 text-sm border"></div>

                <div>
                    <label class="su-label" for="su_address">Alamat lengkap <span class="text-red-500">*</span></label>
                    <textarea name="address" id="su_address" rows="3" maxlength="500" class="su-input resize-none"
                              placeholder="Jl. Contoh No. 1, RT/RW, Kelurahan, Kecamatan, patokan rumah"></textarea>
                </div>
            </div>
        </section>

        {{-- ═══ LANGKAH 3: DATA DIRI ═══ --}}
        <section data-step="3" class="hidden">
            <h2 class="text-lg font-bold text-gray-900 mb-1">Data diri</h2>
            <p class="text-sm text-gray-500 mb-4">Data dipakai untuk konfirmasi & pemasangan. Kami menjaga kerahasiaan data Anda.</p>

            <div class="space-y-3">
                <div>
                    <label class="su-label" for="su_name">Nama lengkap <span class="text-red-500">*</span></label>
                    <input type="text" name="name" id="su_name" maxlength="150" class="su-input" placeholder="Sesuai KTP" autocomplete="name">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="su-label" for="su_whatsapp">Nomor WhatsApp <span class="text-red-500">*</span></label>
                        <input type="tel" name="whatsapp" id="su_whatsapp" maxlength="20" inputmode="tel" class="su-input" placeholder="08xxxxxxxxxx" autocomplete="tel">
                    </div>
                    <div>
                        <label class="su-label" for="su_nik">NIK <span class="text-red-500">*</span></label>
                        <input type="text" name="nik" id="su_nik" maxlength="20" inputmode="numeric" class="su-input font-mono" placeholder="16 digit NIK">
                    </div>
                </div>
                <div>
                    <label class="su-label" for="su_email">Email <span class="text-red-500">*</span></label>
                    <input type="email" name="email" id="su_email" maxlength="150" class="su-input" placeholder="alamat@email.com" autocomplete="email">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    @foreach([['id_card_photo', 'ktp', 'fa-id-card', 'Foto KTP'], ['house_photo', 'house', 'fa-house', 'Foto rumah']] as [$field, $key, $icon, $label])
                    <div>
                        <span class="su-label">{{ $label }} <span class="text-gray-400 font-normal">(opsional)</span></span>
                        <label class="block w-full h-28 border-2 border-dashed border-gray-200 rounded-xl cursor-pointer hover:border-purple-300 hover:bg-purple-50 transition overflow-hidden relative">
                            <img id="su-{{ $key }}-preview" class="hidden absolute inset-0 w-full h-full object-cover" alt="">
                            <span id="su-{{ $key }}-placeholder" class="flex flex-col items-center justify-center h-full text-gray-400 gap-1">
                                <i class="fas {{ $icon }} text-2xl"></i>
                                <span class="text-xs">Pilih foto</span>
                            </span>
                            <input type="file" name="{{ $field }}" accept="image/*" class="hidden" data-preview="su-{{ $key }}-preview" data-placeholder="su-{{ $key }}-placeholder">
                        </label>
                    </div>
                    @endforeach
                </div>

                <div>
                    <label class="su-label" for="su_notes">Catatan <span class="text-gray-400 font-normal">(opsional)</span></label>
                    <textarea name="notes" id="su_notes" rows="2" maxlength="500" class="su-input resize-none" placeholder="Mis. waktu terbaik untuk dihubungi"></textarea>
                </div>

                <x-promo-code-field package-input="#su_package_id" variant="landing" />
            </div>
        </section>

        {{-- ═══ LANGKAH 4: REVIEW & KIRIM ═══ --}}
        <section data-step="4" class="hidden">
            <h2 class="text-lg font-bold text-gray-900 mb-1">Periksa & kirim</h2>
            <p class="text-sm text-gray-500 mb-4">Pastikan data di bawah sudah benar.</p>

            <dl id="su-review" class="rounded-xl border border-gray-100 divide-y divide-gray-100 text-sm mb-4"></dl>

            @include('features.booking.public._signup-picker'){{-- BOOKING JADWAL PEMASANGAN (hanya bila booking_enabled) --}}

            <div>
                <label class="su-label" for="su_captcha">
                    <i class="fas fa-shield-halved mr-1 text-purple-500"></i>
                    Verifikasi: berapa hasil dari <span id="su-cap-q" class="font-bold text-purple-600">{{ $captchaA }} + {{ $captchaB }}</span>?
                </label>
                <input type="number" name="captcha_answer" id="su_captcha" class="su-input" autocomplete="off" inputmode="numeric" placeholder="Jawaban">
            </div>
            <p class="text-xs text-gray-400 mt-3">Dengan mengirim formulir ini, Anda setuju dihubungi oleh tim kami melalui WhatsApp untuk proses pemasangan.</p>
        </section>

        {{-- Navigasi --}}
        <div id="su-nav" class="flex gap-3 mt-6">
            <button type="button" id="su-prev" class="su-btn su-btn-ghost flex-1 hidden"><i class="fas fa-arrow-left"></i> Kembali</button>
            <button type="button" id="su-next" class="su-btn su-btn-primary flex-1">Lanjut <i class="fas fa-arrow-right"></i></button>
            <button type="submit" id="su-submit" class="su-btn su-btn-primary flex-1 hidden"><i class="fas fa-paper-plane"></i> Kirim Pendaftaran</button>
        </div>
    </form>

    {{-- Hasil sukses --}}
    <div id="su-done" class="hidden p-6 text-center">
        <div class="w-16 h-16 mx-auto rounded-full bg-green-100 text-green-600 flex items-center justify-center text-2xl mb-4"><i class="fas fa-check"></i></div>
        <h2 id="su-done-title" class="text-xl font-bold text-gray-900">Pendaftaran terkirim!</h2>
        <p id="su-done-msg" class="text-sm text-gray-600 mt-2"></p>
        <p class="text-sm text-gray-500 mt-3">Nomor request Anda: <strong id="su-done-number" class="text-gray-900"></strong></p>
        <div class="mt-5 flex flex-col sm:flex-row gap-2 justify-center">
            <a id="su-done-link" href="#" class="su-btn su-btn-primary"><i class="fas fa-route"></i> Lacak Status Pendaftaran</a>
            <button type="button" id="su-done-copy" class="su-btn su-btn-ghost"><i class="fas fa-copy"></i> Salin Link</button>
        </div>
        <p class="text-xs text-gray-400 mt-4">Simpan link di atas untuk memantau proses pemasangan Anda.</p>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    const URLS = {
        store:   @js(route('signup.store')),
        area:    @js(route('signup.check-area')),
        captcha: @js(route('captcha-math')),
        gmaps:   @js(url('/util/resolve-gmaps-public')),
    };
    const HAS_PACKAGES = @js($packages->isNotEmpty());
    const form   = document.getElementById('su-form');
    const alertB = document.getElementById('su-alert');
    const csrf   = document.querySelector('meta[name=csrf-token]').content;
    let step = 1, map = null, marker = null, coverage = null, areaTimer = null;

    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    function showAlert(msg, type) {
        const cls = type === 'ok' ? 'bg-green-50 border border-green-200 text-green-700'
                  : type === 'info' ? 'bg-purple-50 border border-purple-200 text-purple-700'
                  : 'bg-red-50 border border-red-200 text-red-700';
        alertB.className = 'mx-4 sm:mx-6 mt-4 px-4 py-3 rounded-xl text-sm ' + cls;
        alertB.innerHTML = msg;
        alertB.classList.remove('hidden');
        alertB.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    function hideAlert() { alertB.classList.add('hidden'); }

    // ── Langkah ─────────────────────────────────────────────────────────────
    function go(n) {
        step = n;
        document.querySelectorAll('[data-step]').forEach(s => s.classList.toggle('hidden', +s.dataset.step !== n));
        document.querySelectorAll('[data-step-ind]').forEach(el => {
            const i = +el.dataset.stepInd;
            el.classList.toggle('active', i === n);
            el.classList.toggle('done', i < n);
        });
        $('su-prev').classList.toggle('hidden', n === 1);
        $('su-next').classList.toggle('hidden', n === 4);
        $('su-submit').classList.toggle('hidden', n !== 4);
        hideAlert();
        if (n === 2) setTimeout(initMap, 60);
        if (n === 4) buildReview();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    function validateStep(n) {
        if (n === 1 && HAS_PACKAGES && !$('su_package_id').value) return 'Silakan pilih salah satu paket.';
        if (n === 2) {
            if (!$('su_maps_pin').value) return 'Tandai lokasi rumah Anda di peta terlebih dahulu.';
            if ($('su_address').value.trim().length < 5) return 'Alamat lengkap wajib diisi.';
        }
        if (n === 3) {
            if (!$('su_name').value.trim()) return 'Nama lengkap wajib diisi.';
            if ($('su_whatsapp').value.replace(/\D/g, '').length < 8) return 'Nomor WhatsApp minimal 8 digit.';
            if (!/^[0-9]{6,20}$/.test($('su_nik').value.trim())) return 'NIK harus berupa angka, 6–20 digit.';
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test($('su_email').value.trim())) return 'Format email tidak valid.';
        }
        return null;
    }
    $('su-next').addEventListener('click', () => {
        const err = validateStep(step);
        if (err) { showAlert('<i class="fas fa-exclamation-circle mr-1"></i>' + esc(err)); return; }
        go(step + 1);
    });
    $('su-prev').addEventListener('click', () => go(step - 1));

    // ── Paket ───────────────────────────────────────────────────────────────
    document.querySelectorAll('.su-pkg').forEach(card => {
        const pick = () => {
            document.querySelectorAll('.su-pkg').forEach(c => {
                c.classList.remove('selected');
                const chk = c.querySelector('.su-pkg-check');
                chk.classList.remove('border-purple-600', 'bg-purple-600'); chk.classList.add('border-gray-300');
            });
            card.classList.add('selected');
            const chk = card.querySelector('.su-pkg-check');
            chk.classList.add('border-purple-600', 'bg-purple-600'); chk.classList.remove('border-gray-300');
            $('su_package_id').value = card.dataset.pkgId;
        };
        card.addEventListener('click', pick);
        card.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); } });
    });

    // ── Peta & cek area ─────────────────────────────────────────────────────
    function initMap() {
        if (map) { map.invalidateSize(); return; }
        map = L.map('su-map').setView([-2.5, 118], 5);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>', maxZoom: 19,
        }).addTo(map);
        map.on('click', e => placePin(e.latlng.lat, e.latlng.lng));
    }
    function placePin(lat, lng, zoom) {
        initMap();
        const pos = L.latLng(lat, lng);
        if (marker) marker.setLatLng(pos);
        else {
            marker = L.marker(pos, { draggable: true }).addTo(map);
            marker.on('dragend', () => { const ll = marker.getLatLng(); updatePin(ll.lat, ll.lng); });
        }
        if (zoom) map.setView(pos, zoom); else map.panTo(pos);
        updatePin(lat, lng);
    }
    function updatePin(lat, lng) {
        $('su_maps_pin').value = lat.toFixed(6) + ',' + lng.toFixed(6);
        $('su_coords_text').querySelector('span').textContent = lat.toFixed(5) + ', ' + lng.toFixed(5);
        $('su_coords_text').classList.remove('hidden');
        $('su_coords_hint').classList.add('hidden');
        clearTimeout(areaTimer);
        areaTimer = setTimeout(() => checkArea(lat, lng), 400);
    }
    function renderCoverage(d) {
        const box = $('su-coverage');
        const style = {
            tercover: ['bg-green-50 border-green-200 text-green-800', 'fa-circle-check text-green-600'],
            dekat:    ['bg-amber-50 border-amber-200 text-amber-800', 'fa-location-dot text-amber-600'],
            belum:    ['bg-gray-50 border-gray-200 text-gray-700', 'fa-circle-info text-gray-500'],
            loading:  ['bg-purple-50 border-purple-100 text-purple-700', 'fa-spinner fa-spin text-purple-500'],
        }[d.status] || ['bg-gray-50 border-gray-200 text-gray-700', 'fa-circle-info text-gray-500'];
        box.className = 'rounded-xl px-4 py-3 text-sm border ' + style[0];
        box.innerHTML = '<div class="flex gap-3"><i class="fas ' + style[1] + ' mt-0.5"></i><div><p class="font-semibold">'
            + esc(d.label) + '</p>' + (d.message ? '<p class="text-xs mt-0.5 opacity-90">' + esc(d.message) + '</p>' : '') + '</div></div>';
        box.classList.remove('hidden');
    }
    function checkArea(lat, lng) {
        renderCoverage({ status: 'loading', label: 'Mengecek jangkauan area…', message: '' });
        fetch(URLS.area, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ lat, lng }),
        }).then(r => r.json().then(d => ({ ok: r.ok, code: r.status, d })))
          .then(({ ok, code, d }) => {
              if (code === 429) { renderCoverage({ status: 'belum', label: 'Terlalu sering mengecek', message: 'Tunggu sebentar lalu geser pin lagi.' }); return; }
              coverage = ok ? d : null;
              renderCoverage(d);
          })
          .catch(() => renderCoverage({ status: 'belum', label: 'Tidak bisa mengecek area sekarang', message: 'Anda tetap bisa melanjutkan pendaftaran.' }));
    }
    function searchPlace() {
        const q = $('su_map_search').value.trim(); if (!q) return;
        fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(q), { headers: { 'Accept-Language': 'id' } })
            .then(r => r.json()).then(d => {
                if (!d.length) { showAlert('Lokasi tidak ditemukan. Coba kata kunci lain atau ketuk langsung di peta.'); return; }
                placePin(parseFloat(d[0].lat), parseFloat(d[0].lon), 17);
            }).catch(() => showAlert('Gagal mencari lokasi.'));
    }
    function useMyLocation() {
        if (!navigator.geolocation) { showAlert('Browser tidak mendukung lokasi otomatis.'); return; }
        navigator.geolocation.getCurrentPosition(
            p => placePin(p.coords.latitude, p.coords.longitude, 18),
            () => showAlert('Tidak bisa mendapatkan lokasi. Pastikan izin lokasi aktif, atau ketuk peta secara manual.'),
            { enableHighAccuracy: true, timeout: 15000 }
        );
    }
    function parseGmaps() {
        const url = $('su_gmaps_url').value.trim(); if (!url) return;
        const pats = [/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/, /[?&]q=(-?\d+\.\d+),(-?\d+\.\d+)/, /[?&]ll=(-?\d+\.\d+),(-?\d+\.\d+)/, /\/search\/(-?\d+\.\d+),\+?(-?\d+\.\d+)/, /@(-?\d+\.\d+),(-?\d+\.\d+)/];
        for (const re of pats) { const m = url.match(re); if (m) { placePin(parseFloat(m[1]), parseFloat(m[2]), 17); return; } }
        fetch(URLS.gmaps + '?url=' + encodeURIComponent(url)).then(r => r.json()).then(d => {
            if (d.lat && d.lng) placePin(parseFloat(d.lat), parseFloat(d.lng), 17);
            else showAlert('Koordinat tidak ditemukan dalam link tersebut.');
        }).catch(() => showAlert('Gagal memproses link Google Maps.'));
    }
    $('su_btn_search').addEventListener('click', searchPlace);
    $('su_btn_locate').addEventListener('click', useMyLocation);
    $('su_btn_gmaps').addEventListener('click', parseGmaps);
    $('su_map_search').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); searchPlace(); } });
    $('su_gmaps_url').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); parseGmaps(); } });

    // ── Foto: kompres bila besar + pratinjau ────────────────────────────────
    function compress(file, maxDim = 1280, q = 0.82) {
        return new Promise((res) => {
            if (!file.type.startsWith('image/')) return res(file);
            const reader = new FileReader();
            reader.onload = e => {
                const img = new Image();
                img.onload = () => {
                    let w = img.width, h = img.height;
                    if (w > maxDim || h > maxDim) { const r = Math.min(maxDim / w, maxDim / h); w = Math.round(w * r); h = Math.round(h * r); }
                    const c = document.createElement('canvas'); c.width = w; c.height = h;
                    c.getContext('2d').drawImage(img, 0, 0, w, h);
                    c.toBlob(b => res(b ? new File([b], file.name.replace(/\.\w+$/, '.jpg'), { type: 'image/jpeg' }) : file), 'image/jpeg', q);
                };
                img.onerror = () => res(file);
                img.src = e.target.result;
            };
            reader.onerror = () => res(file);
            reader.readAsDataURL(file);
        });
    }
    document.querySelectorAll('input[type=file][data-preview]').forEach(input => {
        input.addEventListener('change', async () => {
            let file = input.files && input.files[0]; if (!file) return;
            if (file.size > 1.5 * 1024 * 1024) {
                try { const c = await compress(file); const dt = new DataTransfer(); dt.items.add(c); input.files = dt.files; file = c; } catch (e) {}
            }
            const r = new FileReader();
            r.onload = e => {
                const img = $(input.dataset.preview); img.src = e.target.result; img.classList.remove('hidden');
                $(input.dataset.placeholder).classList.add('hidden');
            };
            r.readAsDataURL(file);
        });
    });

    // ── Review ──────────────────────────────────────────────────────────────
    function buildReview() {
        const card = document.querySelector('.su-pkg.selected');
        const rows = [
            ['Paket', card ? card.dataset.pkgName + ' · ' + card.dataset.pkgPrice : 'Dibantu tim kami'],
            ['Cek area', coverage ? coverage.label : 'Belum dicek'],
            ['Alamat', $('su_address').value.trim()],
            ['Nama', $('su_name').value.trim()],
            ['WhatsApp', $('su_whatsapp').value.trim()],
            ['NIK', $('su_nik').value.trim()],
            ['Email', $('su_email').value.trim()],
        ];
        const promo = form.querySelector('input[name=promo_code]');
        if (promo && promo.value.trim()) rows.push(['Kode promo', promo.value.trim().toUpperCase()]);
        $('su-review').innerHTML = rows.map(([k, v]) =>
            '<div class="flex gap-3 px-4 py-2.5"><dt class="w-24 shrink-0 text-gray-400">' + esc(k) + '</dt><dd class="flex-1 min-w-0 text-gray-800 break-words">' + esc(v || '—') + '</dd></div>'
        ).join('');
    }

    // ── Kirim ───────────────────────────────────────────────────────────────
    function setCaptcha(c) { if (c) { $('su-cap-q').textContent = c.a + ' + ' + c.b; $('su_captcha').value = ''; } }
    form.addEventListener('submit', e => {
        e.preventDefault();
        for (const n of [1, 2, 3]) { const err = validateStep(n); if (err) { go(n); showAlert(esc(err)); return; } }
        if ($('su_captcha').value.trim() === '') { if (step !== 4) go(4); showAlert('Jawab pertanyaan verifikasi terlebih dahulu.'); return; }

        const btn = $('su-submit');
        btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mengirim…';
        fetch(URLS.store, { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } })
            .then(r => r.json().then(d => ({ code: r.status, d })).catch(() => ({ code: r.status, d: {} })))
            .then(({ code, d }) => {
                setCaptcha(d.captcha);
                if (code === 429) { showAlert('Terlalu banyak percobaan. Tunggu 1 menit lalu coba lagi.'); return; }
                if (code === 419) { showAlert('Sesi halaman kedaluwarsa. Muat ulang halaman lalu coba lagi.'); return; }
                if (!d.success) {
                    let msg = d.message || 'Gagal mengirim pendaftaran.';
                    if (d.errors) msg = Object.values(d.errors).flat().map(esc).join('<br>');
                    else msg = esc(msg);
                    showAlert('<i class="fas fa-exclamation-circle mr-1"></i>' + msg);
                    return;
                }
                form.classList.add('hidden');
                $('su-steps').parentElement.classList.add('hidden');
                hideAlert();
                if (d.duplicate) $('su-done-title').textContent = 'Anda sudah terdaftar';
                $('su-done-msg').textContent = d.message || '';
                $('su-done-number').textContent = d.request_number || '-';
                if (d.track_url) {
                    $('su-done-link').href = d.track_url;
                    $('su-done-copy').onclick = () => {
                        (navigator.clipboard ? navigator.clipboard.writeText(d.track_url) : Promise.reject())
                            .then(() => { $('su-done-copy').innerHTML = '<i class="fas fa-check"></i> Tersalin'; })
                            .catch(() => prompt('Salin link berikut:', d.track_url));
                    };
                } else {
                    $('su-done-link').classList.add('hidden'); $('su-done-copy').classList.add('hidden');
                }
                if (window.suBookingResult) window.suBookingResult(d); // BOOKING JADWAL PEMASANGAN
                $('su-done').classList.remove('hidden');
                window.scrollTo({ top: 0, behavior: 'smooth' });
            })
            .catch(() => showAlert('Terjadi kesalahan jaringan. Coba lagi.'))
            .finally(() => { btn.disabled = false; btn.innerHTML = '<i class="fas fa-paper-plane"></i> Kirim Pendaftaran'; });
    });

    // Paket dari ?paket= sudah terpilih → mulai dari langkah lokasi.
    if (HAS_PACKAGES && $('su_package_id').value) go(2);
})();
</script>
@endpush
