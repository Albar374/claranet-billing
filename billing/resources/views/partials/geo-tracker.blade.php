{{-- Log Tracking: minta izin lokasi GPS browser 1× per sesi, lalu kirim ke server. --}}
<script>
(function () {
    try {
        if (!('geolocation' in navigator)) return;
        // Hanya sekali per sesi tab (hindari prompt berulang tiap pindah halaman).
        if (sessionStorage.getItem('rgl_geo_done') === '1') return;

        navigator.geolocation.getCurrentPosition(function (pos) {
            sessionStorage.setItem('rgl_geo_done', '1');
            fetch('{{ route('track.geo') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    latitude: pos.coords.latitude,
                    longitude: pos.coords.longitude,
                }),
                keepalive: true,
            }).catch(function () { /* diam: tracking tak boleh ganggu UX */ });
        }, function () {
            // Ditolak / gagal → tandai selesai agar tidak terus menanya di sesi ini.
            sessionStorage.setItem('rgl_geo_done', '1');
        }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 300000 });
    } catch (e) { /* abaikan */ }
})();
</script>
