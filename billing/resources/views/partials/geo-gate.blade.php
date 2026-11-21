{{-- Gerbang Lokasi WAJIB: aplikasi web TIDAK bisa dibuka sebelum izin lokasi diberikan.
     Menampilkan overlay full-screen yang memblokir seluruh halaman sampai izin granted.
     Tombol "Izinkan Lokasi" men-trigger permintaan izin lokasi browser ulang.
     Menggantikan geo-tracker lama (sekaligus tetap mengirim koordinat ke server).
     Bisa dimatikan di Pengaturan Sistem → "Wajib Izin Lokasi (akses web)". --}}
@if(setting('require_location', '1') == '1')
<div id="geo-gate" role="dialog" aria-modal="true" aria-labelledby="geo-gate-title"
     style="display:none;position:fixed;inset:0;z-index:2147483646;background:rgba(15,23,42,0.75);backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);align-items:center;justify-content:center;padding:16px;font-family:system-ui,-apple-system,'Segoe UI',sans-serif">
    <div style="background:#fff;border-radius:20px;box-shadow:0 25px 60px rgba(0,0,0,0.35);width:100%;max-width:420px;overflow:hidden;animation:geoGateIn .2s ease">
        <div style="padding:28px 28px 8px;text-align:center">
            <div style="width:72px;height:72px;margin:0 auto 18px;border-radius:50%;background:#eff6ff;display:flex;align-items:center;justify-content:center">
                <i id="geo-gate-icon" class="fas fa-location-dot" style="color:#2563eb;font-size:32px"></i>
            </div>
            <h2 id="geo-gate-title" style="margin:0 0 8px;font-size:19px;font-weight:700;color:#0f172a">Izin Lokasi Diperlukan</h2>
            <p id="geo-gate-msg" style="margin:0;font-size:14px;line-height:1.6;color:#475569">
                Aplikasi ini wajib mengakses lokasi Anda untuk dapat dibuka lewat web.
                Silakan izinkan akses lokasi untuk melanjutkan.
            </p>
        </div>
        <div id="geo-gate-denied-help"
             style="display:none;margin:16px 28px 0;padding:12px 14px;background:#fef2f2;border:1px solid #fecaca;border-radius:12px;text-align:left">
            <p style="margin:0;font-size:12px;line-height:1.6;color:#b91c1c">
                <i class="fas fa-triangle-exclamation" style="margin-right:6px"></i>
                Akses lokasi diblokir di browser. Aktifkan lewat ikon <i class="fas fa-lock"></i> /
                <i class="fas fa-sliders"></i> di sebelah kiri alamat situs → <b>Izinkan Lokasi</b>,
                lalu tekan tombol di bawah atau muat ulang halaman.
            </p>
        </div>
        <div style="padding:20px 28px 28px">
            <button type="button" id="geo-gate-btn" onclick="window.__geoGateRequest && window.__geoGateRequest(true)"
                    style="width:100%;display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:13px 20px;background:#2563eb;color:#fff;border:none;border-radius:12px;font-size:14px;font-weight:600;cursor:pointer;transition:background .15s"
                    onmouseover="this.style.background='#1d4ed8'" onmouseout="this.style.background='#2563eb'">
                <i class="fas fa-location-crosshairs"></i> <span id="geo-gate-btn-label">Izinkan Lokasi</span>
            </button>
        </div>
    </div>
</div>
<style>@keyframes geoGateIn{from{opacity:0;transform:translateY(12px) scale(.97)}to{opacity:1;transform:none}}</style>
<script>
(function () {
    // Lingkungan yang TIDAK bisa memberi lokasi (http non-secure / browser lawas) —
    // jangan mengunci total agar app tak ter-brick; lewati gerbang.
    if (!('geolocation' in navigator) || (window.isSecureContext === false)) return;

    var gate     = document.getElementById('geo-gate');
    var iconEl    = document.getElementById('geo-gate-icon');
    var msgEl     = document.getElementById('geo-gate-msg');
    var deniedEl  = document.getElementById('geo-gate-denied-help');
    var btnEl     = document.getElementById('geo-gate-btn');
    var btnLabel  = document.getElementById('geo-gate-btn-label');
    if (!gate) return;

    var TRACK_URL = @json(route('track.geo'));
    var CSRF      = @json(csrf_token());
    var requesting = false;

    function lockScroll(on) {
        document.documentElement.style.overflow = on ? 'hidden' : '';
        document.body && (document.body.style.overflow = on ? 'hidden' : '');
    }
    function showGate(mode) {
        gate.style.display = 'flex';
        lockScroll(true);
        if (mode === 'denied') {
            iconEl.className = 'fas fa-location-dot';
            iconEl.style.color = '#dc2626';
            msgEl.textContent = 'Akses lokasi ditolak. Aplikasi tidak dapat dibuka tanpa izin lokasi.';
            deniedEl.style.display = 'block';
            btnLabel.textContent = 'Coba Minta Izin Lagi';
        } else if (mode === 'error') {
            msgEl.textContent = 'Gagal mengambil lokasi. Pastikan GPS/lokasi perangkat aktif, lalu coba lagi.';
            deniedEl.style.display = 'none';
            btnLabel.textContent = 'Coba Lagi';
        } else {
            iconEl.className = 'fas fa-location-dot';
            iconEl.style.color = '#2563eb';
            msgEl.textContent = 'Aplikasi ini wajib mengakses lokasi Anda untuk dapat dibuka lewat web. Silakan izinkan akses lokasi untuk melanjutkan.';
            deniedEl.style.display = 'none';
            btnLabel.textContent = 'Izinkan Lokasi';
        }
    }
    function hideGate() {
        gate.style.display = 'none';
        lockScroll(false);
    }
    function sendGeo(pos) {
        // Kirim koordinat ke server (sekali per sesi tab cukup).
        if (sessionStorage.getItem('rgl_geo_sent') === '1') return;
        sessionStorage.setItem('rgl_geo_sent', '1');
        fetch(TRACK_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({ latitude: pos.coords.latitude, longitude: pos.coords.longitude }),
            keepalive: true,
        }).catch(function () {});
    }

    // Permintaan izin/lokasi. `userInitiated` dari klik tombol.
    function request(userInitiated) {
        if (requesting) return;
        requesting = true;
        btnEl && (btnEl.disabled = true, btnLabel.textContent = 'Memproses…');
        navigator.geolocation.getCurrentPosition(function (pos) {
            requesting = false;
            btnEl && (btnEl.disabled = false);
            sendGeo(pos);
            hideGate();
        }, function (err) {
            requesting = false;
            btnEl && (btnEl.disabled = false);
            if (err && err.code === err.PERMISSION_DENIED) showGate('denied');
            else showGate(userInitiated ? 'error' : 'prompt');
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 300000 });
    }
    window.__geoGateRequest = request;

    function init() {
        if (navigator.permissions && navigator.permissions.query) {
            navigator.permissions.query({ name: 'geolocation' }).then(function (status) {
                apply(status.state);
                // Pantau perubahan izin (mis. user ubah di setelan situs).
                status.onchange = function () { apply(status.state); };
            }).catch(function () { showGate('prompt'); request(false); });
        } else {
            // Browser tanpa Permissions API → langsung minta; overlay tampil bila gagal.
            showGate('prompt');
            request(false);
        }
    }
    function apply(state) {
        if (state === 'granted') {
            request(false);            // ambil koordinat terbaru, overlay tetap tersembunyi
        } else if (state === 'denied') {
            showGate('denied');
        } else {                       // 'prompt'
            showGate('prompt');
            request(false);            // picu prompt browser langsung
        }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
</script>
@endif
