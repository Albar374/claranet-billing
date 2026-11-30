{{-- BOOKING JADWAL PEMASANGAN: pemilih slot (opsional) di langkah 4 form /daftar. Tidak dirender bila booking_enabled mati. --}}
@if(\App\Http\Controllers\Features\BookingPublicController::active() && \Illuminate\Support\Facades\Route::has('booking.public.slots'))
<div id="bk-signup" class="mb-4 rounded-xl border border-gray-100 p-4">
    <input type="hidden" name="booking_date" id="bk_su_date" value="">
    <input type="hidden" name="booking_slot_id" id="bk_su_slot" value="">
    <p class="su-label mb-1"><i class="fas fa-calendar-days mr-1 text-purple-500"></i> Jadwal pemasangan <span class="text-gray-400 font-normal">(opsional)</span></p>
    <p class="text-xs text-gray-500 mb-3">Pilih kapan teknisi boleh datang. Jadwal masih bisa diubah lewat link yang kami kirim via WhatsApp.</p>
    <div id="bk-su-body" class="text-sm text-gray-500"><i class="fas fa-spinner fa-spin mr-1"></i> Memuat jadwal…</div>
</div>
<script>
(function () {
    const URL_SLOTS = @js(route('booking.public.slots'));
    const box = document.getElementById('bk-signup');
    const body = document.getElementById('bk-su-body');
    const inDate = document.getElementById('bk_su_date');
    const inSlot = document.getElementById('bk_su_slot');
    const section = box.closest('section');
    let loadedPin = null;
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    function clearPick() { inDate.value = ''; inSlot.value = ''; }
    function mark(btn) {
        body.querySelectorAll('.bk-su-slot').forEach(b => { b.classList.remove('border-purple-600', 'bg-purple-50'); b.classList.add('border-gray-200'); });
        if (btn) { btn.classList.add('border-purple-600', 'bg-purple-50'); btn.classList.remove('border-gray-200'); }
    }
    function render(d) {
        clearPick();
        if (!d || !d.days || !d.days.length) {
            body.innerHTML = '<p class="text-xs text-gray-500"><i class="fas fa-circle-info mr-1"></i>' + esc((d && d.message) || 'Belum ada jadwal kosong. Tim kami akan menghubungi Anda untuk menjadwalkan.') + '</p>';
            return;
        }
        let html = '<div class="space-y-3 max-h-72 overflow-y-auto pr-1">';
        d.days.forEach(day => {
            html += '<div><p class="text-xs font-semibold text-gray-500 mb-1.5">' + esc(day.label) + '</p><div class="grid grid-cols-2 sm:grid-cols-3 gap-2">';
            day.slots.forEach(s => {
                html += '<button type="button" class="bk-su-slot text-left rounded-xl border-2 border-gray-200 hover:border-purple-300 px-3 py-2 transition" data-date="' + esc(s.date) + '" data-slot="' + esc(s.slot_id) + '" data-label="' + esc(s.label || (day.label + ' · ' + s.time)) + '">'
                    + '<span class="block font-semibold text-gray-800">' + esc(s.time) + '</span>'
                    + '<span class="block text-[11px] text-gray-400">Sisa ' + esc(s.remaining) + ' slot</span></button>';
            });
            html += '</div></div>';
        });
        html += '</div><button type="button" id="bk-su-none" class="mt-3 text-xs font-semibold text-gray-500 hover:text-gray-700"><i class="fas fa-xmark mr-1"></i>Nanti saja, dibantu tim</button>'
            + '<p id="bk-su-picked" class="hidden mt-2 text-xs text-green-700"></p>';
        body.innerHTML = html;
        body.querySelectorAll('.bk-su-slot').forEach(btn => btn.addEventListener('click', () => {
            inDate.value = btn.dataset.date; inSlot.value = btn.dataset.slot; mark(btn);
            const p = document.getElementById('bk-su-picked');
            p.innerHTML = '<i class="fas fa-circle-check mr-1"></i>Dipilih: ' + esc(btn.dataset.label); p.classList.remove('hidden');
        }));
        document.getElementById('bk-su-none').addEventListener('click', () => {
            clearPick(); mark(null); document.getElementById('bk-su-picked').classList.add('hidden');
        });
    }
    function load() {
        const pin = (document.getElementById('su_maps_pin') || {}).value || '';
        if (!pin || pin === loadedPin) return;
        const [lat, lng] = pin.split(',');
        loadedPin = pin;
        body.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Memuat jadwal…';
        fetch(URL_SLOTS + '?lat=' + encodeURIComponent(lat) + '&lng=' + encodeURIComponent(lng), { headers: { 'Accept': 'application/json' } })
            .then(r => r.json().then(d => ({ code: r.status, d })).catch(() => ({ code: r.status, d: {} })))
            .then(({ code, d }) => {
                if (code === 429) { loadedPin = null; render({ message: 'Terlalu sering memuat jadwal. Kembali sebentar lalu buka langkah ini lagi.' }); return; }
                if (code === 404) { box.classList.add('hidden'); clearPick(); return; }
                render(d);
            })
            .catch(() => { loadedPin = null; render({ message: 'Jadwal tidak bisa dimuat sekarang. Tim kami akan menghubungi Anda untuk menjadwalkan.' }); });
    }
    if (section) {
        new MutationObserver(() => { if (!section.classList.contains('hidden')) load(); })
            .observe(section, { attributes: true, attributeFilter: ['class'] });
    }

    // Dipanggil form /daftar setelah pendaftaran terkirim.
    window.suBookingResult = function (d) {
        const done = document.getElementById('su-done');
        if (!done || !d || (!d.booking && !d.booking_error)) return;
        const el = document.createElement('div');
        if (d.booking) {
            el.className = 'mt-4 rounded-xl bg-purple-50 border border-purple-100 px-4 py-3 text-sm text-purple-800 text-left';
            el.innerHTML = '<p class="font-semibold"><i class="fas fa-calendar-check mr-1"></i>Jadwal pemasangan: ' + esc(d.booking) + '</p>'
                + (d.booking_url ? '<a href="' + esc(d.booking_url) + '" class="text-xs font-semibold underline">Lihat / ubah jadwal</a>' : '');
        } else {
            el.className = 'mt-4 rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-800 text-left';
            el.innerHTML = '<i class="fas fa-circle-info mr-1"></i>' + esc(d.booking_error);
        }
        const msg = document.getElementById('su-done-msg');
        msg.parentNode.insertBefore(el, msg.nextSibling);
    };
})();
</script>
@endif
