{{-- PENDAFTARAN ONLINE: link publik /daftar + QR + saklar signup_enabled (dipakai di installation-requests.index). --}}
@php
    $signupUrl = route('signup.form');
    $signupOn  = \App\Services\Signup\SignupService::enabled();
@endphp
<div id="signup-link-modal" class="hidden fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
    <div class="absolute inset-0 bg-black/50" onclick="document.getElementById('signup-link-modal').classList.add('hidden')"></div>
    <div class="relative min-h-full flex items-center justify-center p-4 pointer-events-none">
        <div class="relative w-full max-w-md bg-white rounded-2xl shadow-xl pointer-events-auto">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                <h3 class="text-base font-semibold text-gray-800"><i class="fas fa-link text-purple-500 mr-1.5"></i> Link Pendaftaran Online</h3>
                <button type="button" class="text-gray-400 hover:text-gray-600" onclick="document.getElementById('signup-link-modal').classList.add('hidden')">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="p-5 space-y-4">
                <p class="text-sm text-gray-500">Bagikan link atau QR ini (brosur, media sosial, WhatsApp). Calon pelanggan bisa memilih paket, cek area, dan mendaftar sendiri. Pendaftaran masuk ke daftar Request Pemasangan ini.</p>

                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Link publik</label>
                    <div class="flex gap-2">
                        <input type="text" id="signup-link-url" readonly value="{{ $signupUrl }}"
                               class="flex-1 min-w-0 px-3 py-2 border border-gray-200 rounded-xl text-sm bg-gray-50 font-mono">
                        <button type="button" id="signup-link-copy" class="px-3 py-2 bg-gray-100 text-gray-700 text-sm rounded-xl hover:bg-gray-200 shrink-0">
                            <i class="fas fa-copy"></i> Salin
                        </button>
                        <a href="{{ $signupUrl }}" target="_blank" rel="noopener" class="px-3 py-2 bg-gray-100 text-gray-700 text-sm rounded-xl hover:bg-gray-200 shrink-0" title="Buka">
                            <i class="fas fa-up-right-from-square"></i>
                        </a>
                    </div>
                    <p class="text-xs text-gray-400 mt-1">Tip: tambahkan <code>?paket=ID</code> untuk memilih paket otomatis, atau <code>?ref=KODE</code> untuk kode promo/referal.</p>
                </div>

                <div class="flex flex-col items-center gap-2">
                    <div id="signup-link-qr" class="p-3 bg-white border border-gray-100 rounded-xl"></div>
                    <button type="button" id="signup-link-qr-dl" class="text-xs text-purple-600 hover:underline"><i class="fas fa-download mr-1"></i> Unduh QR</button>
                </div>

                <form method="POST" action="{{ route('installation-requests.signup.update') }}"
                      class="flex items-center justify-between gap-3 p-3 rounded-xl border {{ $signupOn ? 'border-green-200 bg-green-50' : 'border-red-200 bg-red-50' }}">
                    @csrf
                    <input type="hidden" name="signup_enabled" value="{{ $signupOn ? '0' : '1' }}">
                    <div class="text-sm">
                        <p class="font-semibold {{ $signupOn ? 'text-green-700' : 'text-red-700' }}">
                            {{ $signupOn ? 'Pendaftaran online AKTIF' : 'Pendaftaran online DITUTUP' }}
                        </p>
                        <p class="text-xs text-gray-500">{{ $signupOn ? 'Halaman /daftar menerima pendaftaran baru.' : 'Halaman /daftar menampilkan pesan "ditutup".' }}</p>
                    </div>
                    <button type="submit" class="px-3 py-2 text-sm font-medium rounded-xl shrink-0 {{ $signupOn ? 'bg-red-600 hover:bg-red-700' : 'bg-green-600 hover:bg-green-700' }} text-white">
                        {{ $signupOn ? 'Tutup' : 'Aktifkan' }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
(function () {
    var url = @js($signupUrl);
    var made = false;
    function makeQr() {
        if (made || typeof QRCode === 'undefined') return;
        new QRCode(document.getElementById('signup-link-qr'), { text: url, width: 180, height: 180, correctLevel: QRCode.CorrectLevel.M });
        made = true;
    }
    var modal = document.getElementById('signup-link-modal');
    new MutationObserver(function () { if (!modal.classList.contains('hidden')) makeQr(); })
        .observe(modal, { attributes: true, attributeFilter: ['class'] });

    document.getElementById('signup-link-copy').addEventListener('click', function () {
        var btn = this, input = document.getElementById('signup-link-url');
        var done = function () { btn.innerHTML = '<i class="fas fa-check"></i> Tersalin'; setTimeout(function () { btn.innerHTML = '<i class="fas fa-copy"></i> Salin'; }, 1500); };
        if (navigator.clipboard) navigator.clipboard.writeText(url).then(done, function () { input.select(); document.execCommand('copy'); done(); });
        else { input.select(); document.execCommand('copy'); done(); }
    });
    document.getElementById('signup-link-qr-dl').addEventListener('click', function () {
        makeQr();
        var box = document.getElementById('signup-link-qr');
        var canvas = box.querySelector('canvas'), img = box.querySelector('img');
        var src = (img && img.src && img.src.indexOf('data:') === 0) ? img.src : (canvas ? canvas.toDataURL('image/png') : null);
        if (!src) return;
        var a = document.createElement('a'); a.href = src; a.download = 'qr-daftar-online.png'; a.click();
    });
})();
</script>
