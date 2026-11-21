{{-- Combobox searchable generik. Backing value di hidden input.
     Params:
       $prefix      → prefix unik elemen (mis. 'cust_rg')
       $name        → name hidden input (mis. 'regional_id')
       $placeholder → teks default saat belum dipilih
       $value       → nilai terpilih awal (opsional)
       $invalid     → true untuk border merah (opsional)
       $searchPlaceholder → teks kotak cari (opsional)
     Instance JS dibuat via makeCombobox({ prefix: '...', ... }) → window.{prefix}Combo. --}}
@php
    $cbValue   = $value ?? '';
    $cbInvalid = $invalid ?? false;
    $cbSearch  = $searchPlaceholder ?? 'Cari…';
    $cbReq     = $required ?? false;          // tandai wajib utk validasi modal "Lengkapi Data"
    $cbReqLbl  = $requiredLabel ?? '';
@endphp
<input type="hidden" name="{{ $name }}" id="{{ $prefix }}_value" value="{{ $cbValue }}"
       @if($cbReq) data-required="1" data-label="{{ $cbReqLbl }}" data-wrap="{{ $prefix }}_wrap" @endif>
<div class="relative" id="{{ $prefix }}_wrap">
    <button type="button" id="{{ $prefix }}_trigger" onclick="window.{{ $prefix }}Combo && window.{{ $prefix }}Combo.toggle()"
            class="w-full flex items-center justify-between px-4 py-2.5 border {{ $cbInvalid ? 'border-red-400' : 'border-gray-300' }} rounded-xl text-sm bg-white hover:border-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-colors">
        <span id="{{ $prefix }}_label" class="text-gray-500 truncate">{{ $placeholder }}</span>
        <i class="fas fa-chevron-down text-gray-400 text-xs flex-shrink-0 ml-2 transition-transform duration-200" id="{{ $prefix }}_chevron"></i>
    </button>
    <div id="{{ $prefix }}_dropdown" class="hidden absolute z-20 top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden">
        <div class="p-2 border-b border-gray-100">
            <div class="relative">
                <i class="fas fa-search text-gray-300 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                <input type="text" id="{{ $prefix }}_search" oninput="window.{{ $prefix }}Combo && window.{{ $prefix }}Combo.render()" placeholder="{{ $cbSearch }}"
                       class="w-full pl-8 pr-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
        </div>
        <div id="{{ $prefix }}_list" class="max-h-56 overflow-y-auto divide-y divide-gray-50"></div>
    </div>
</div>
