{{-- Sel SN ringkas: sembunyikan SN, tampilkan tombol mata → popup (lihat partials/sn-modal).
     Param: $sn (string, boleh kosong / dipisah koma untuk banyak SN). --}}
@php
    $snRaw  = trim((string) ($sn ?? ''));
    $snList = ($snRaw === '' || $snRaw === '-') ? [] : array_values(array_filter(array_map('trim', explode(',', $snRaw))));
@endphp
@if (empty($snList))
    <span class="text-gray-300">—</span>
@else
    <button type="button" data-sns="{{ $snRaw }}" onclick="window.snShow(this.dataset.sns)"
            class="inline-flex items-center gap-1.5 px-2 py-0.5 text-xs rounded-lg border border-gray-200 text-gray-600 hover:bg-blue-50 hover:text-blue-700 hover:border-blue-200 transition-colors"
            title="Lihat serial number">
        <i class="fas fa-eye text-gray-400"></i>
        <span>{{ count($snList) }} SN</span>
    </button>
@endif
