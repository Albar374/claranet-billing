{{-- Mode aplikasi MySkynet: halaman dibuka di WebView aplikasi (login via /app/sso/{token}).
     Navigasi (menu, judul, kembali, logout) milik aplikasi → sidebar, header & bottom-nav web
     disembunyikan; isi halaman, popup, lock screen & gerbang lokasi tetap sama dengan web. --}}
@if(session('in_app'))
<style>
    body.in-app aside.fixed.inset-y-0,
    body.in-app header.sticky.top-0,
    body.in-app nav.fixed.bottom-0,
    body.in-app nav[style*="bottom:0"] { display: none !important; }
    body.in-app .lg\:ml-64, body.in-app .lg\:ml-16 { margin-left: 0 !important; }
    body.in-app main { padding-bottom: 1.5rem !important; }
</style>
<script>document.addEventListener('DOMContentLoaded', function () { document.body.classList.add('in-app'); });</script>
@endif
