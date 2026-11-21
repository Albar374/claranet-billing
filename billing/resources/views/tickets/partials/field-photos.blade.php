<div class="bg-white rounded-xl border border-gray-100 shadow-sm">
    <div class="px-5 py-3.5 border-b border-gray-100">
        <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-camera mr-2 text-blue-500"></i>Data Lapangan</h3>
    </div>
    <div class="px-5 py-4 space-y-2.5">
        @php
        $photos = [
            ['key' => 'photo_modem',     'label' => 'Foto Modem',          'icon' => 'fa-wifi',        'bg' => '#eff6ff', 'iconColor' => '#2563eb', 'hoverBorder' => '#93c5fd', 'hoverBg' => '#eff6ff'],
            ['key' => 'photo_odp',       'label' => 'Foto ODP',            'icon' => 'fa-code-branch', 'bg' => '#f0fdf4', 'iconColor' => '#16a34a', 'hoverBorder' => '#86efac', 'hoverBg' => '#f0fdf4'],
            ['key' => 'photo_fo_power',  'label' => 'Foto Power FO',       'icon' => 'fa-bolt',        'bg' => '#fffbeb', 'iconColor' => '#d97706', 'hoverBorder' => '#fcd34d', 'hoverBg' => '#fffbeb'],
            ['key' => 'photo_speedtest', 'label' => 'Foto Hasil Speedtest', 'icon' => 'fa-gauge-high', 'bg' => '#f5f3ff', 'iconColor' => '#7c3aed', 'hoverBorder' => '#c4b5fd', 'hoverBg' => '#f5f3ff'],
        ];
        @endphp
        @foreach($photos as $photo)
        @php $path = $ticket->{$photo['key']}; @endphp
        @if($path)
        <button type="button" onclick="openFpLightbox('/storage/{{ $path }}', '{{ $photo['label'] }}')"
                class="w-full flex items-center gap-3 px-4 py-3 border border-gray-200 rounded-xl transition-colors text-left group"
                style="background:#f9fafb"
                onmouseover="this.style.background='{{ $photo['hoverBg'] }}';this.style.borderColor='{{ $photo['hoverBorder'] }}'"
                onmouseout="this.style.background='#f9fafb';this.style.borderColor='#e5e7eb'">
            <div class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" style="background:{{ $photo['bg'] }}">
                <i class="fas {{ $photo['icon'] }} text-sm" style="color:{{ $photo['iconColor'] }}"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-medium text-gray-800">{{ $photo['label'] }}</p>
                <p class="text-xs text-gray-400">Klik untuk lihat foto</p>
            </div>
            <i class="fas fa-eye text-gray-400 text-sm shrink-0"></i>
        </button>
        @else
        <div class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 border border-dashed border-gray-200 rounded-xl">
            <div class="w-9 h-9 rounded-lg bg-gray-100 flex items-center justify-center shrink-0">
                <i class="fas {{ $photo['icon'] }} text-gray-300 text-sm"></i>
            </div>
            <p class="text-sm text-gray-400">{{ $photo['label'] }} belum diupload</p>
        </div>
        @endif
        @endforeach
    </div>
</div>

{{-- Lightbox Data Lapangan --}}
<div id="fp-lightbox" onclick="closeFpLightbox()"
     class="hidden fixed inset-0 flex items-center justify-center"
     style="z-index:99999;background:rgba(0,0,0,0.8);padding:2rem">
    <div onclick="event.stopPropagation()"
         style="background:#1f2937;border-radius:12px;overflow:hidden;max-width:600px;width:100%;box-shadow:0 25px 50px rgba(0,0,0,.5)">
        <div style="display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-bottom:1px solid #374151">
            <span id="fp-lightbox-title" style="color:#f9fafb;font-size:13px;font-weight:600"></span>
            <button onclick="closeFpLightbox()" style="color:#9ca3af;background:none;border:none;font-size:20px;cursor:pointer;line-height:1">&times;</button>
        </div>
        <div style="padding:12px;background:#111827;display:flex;justify-content:center">
            <img id="fp-lightbox-img" src="" alt="" style="max-width:100%;max-height:70vh;object-fit:contain;border-radius:6px">
        </div>
    </div>
</div>
<script>
function openFpLightbox(src, title) {
    document.getElementById('fp-lightbox-img').src = src;
    document.getElementById('fp-lightbox-title').textContent = title;
    document.getElementById('fp-lightbox').classList.remove('hidden');
}
function closeFpLightbox() {
    document.getElementById('fp-lightbox').classList.add('hidden');
}
document.addEventListener('keydown', function(e) { if (e.key === 'Escape') closeFpLightbox(); });
</script>
