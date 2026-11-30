@php $navCur = $current ?? ''; @endphp
<div class="flex flex-wrap gap-2">
    @foreach([
        ['booking.index', 'day', 'fa-calendar-day', 'Hari Ini / Harian', []],
        ['booking.index', 'week', 'fa-calendar-week', 'Mingguan', ['view' => 'week']],
        ['booking.slots', 'slots', 'fa-sliders', 'Slot & Pengaturan', []],
    ] as [$r, $k, $icon, $label, $params])
    <a href="{{ route($r, $params) }}"
       class="inline-flex items-center gap-2 px-3 py-2 text-sm rounded-xl border {{ $navCur === $k ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50' }}">
        <i class="fas {{ $icon }}"></i> {{ $label }}
    </a>
    @endforeach
    @if(\Illuminate\Support\Facades\Route::has('booking.wa-templates'))
    <a href="{{ route('booking.wa-templates') }}"
       class="inline-flex items-center gap-2 px-3 py-2 text-sm rounded-xl border {{ $navCur === 'wa' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50' }}">
        <i class="fab fa-whatsapp"></i> Pesan WhatsApp
    </a>
    @endif
</div>
