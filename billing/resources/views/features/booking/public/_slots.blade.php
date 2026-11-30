{{-- Pilihan slot (server-side). $days = BookingPublicController::group(...). Input: booking_date + booking_slot_id. --}}
@if(empty($days))
<div class="rounded-xl bg-gray-50 border border-gray-200 px-4 py-4 text-sm text-gray-600">
    <i class="fas fa-calendar-xmark mr-1 text-gray-400"></i>
    Belum ada jadwal kosong dalam waktu dekat. Silakan hubungi kami atau cek lagi nanti.
</div>
@else
<input type="hidden" name="booking_date" id="bk_date" value="{{ old('booking_date') }}">
<input type="hidden" name="booking_slot_id" id="bk_slot" value="{{ old('booking_slot_id') }}">
<div class="space-y-3" id="bk-days">
    @foreach($days as $day)
    <div>
        <p class="text-xs font-semibold text-gray-500 mb-1.5">{{ $day['label'] }}</p>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
            @foreach($day['slots'] as $s)
            @php $picked = old('booking_date') === $s['date'] && (int) old('booking_slot_id') === $s['slot_id']; @endphp
            <button type="button"
                    class="bk-slot text-left rounded-xl border-2 px-3 py-2 text-sm transition {{ $s['current'] ? 'border-gray-200 bg-gray-50 text-gray-400 cursor-not-allowed' : ($picked ? 'border-purple-600 bg-purple-50' : 'border-gray-200 hover:border-purple-300') }}"
                    data-date="{{ $s['date'] }}" data-slot="{{ $s['slot_id'] }}" @disabled($s['current'])>
                <span class="block font-semibold {{ $s['current'] ? '' : 'text-gray-800' }}">{{ $s['time'] }}</span>
                <span class="block text-[11px] {{ $s['current'] ? '' : 'text-gray-400' }}">{{ $s['current'] ? 'Jadwal saat ini' : 'Sisa ' . $s['remaining'] . ' slot' }}</span>
            </button>
            @endforeach
        </div>
    </div>
    @endforeach
</div>
<script>
(function () {
    document.querySelectorAll('#bk-days .bk-slot:not([disabled])').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#bk-days .bk-slot:not([disabled])').forEach(function (b) {
                b.classList.remove('border-purple-600', 'bg-purple-50'); b.classList.add('border-gray-200');
            });
            btn.classList.add('border-purple-600', 'bg-purple-50'); btn.classList.remove('border-gray-200');
            document.getElementById('bk_date').value = btn.dataset.date;
            document.getElementById('bk_slot').value = btn.dataset.slot;
        });
    });
})();
</script>
@endif
