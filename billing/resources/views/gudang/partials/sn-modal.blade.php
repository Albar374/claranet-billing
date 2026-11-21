{{-- Popup daftar SN. Include SEKALI per halaman (dipakai bersama partials/sn-cell).
     Tombol sel memanggil window.snShow(rawSnString) → dispatch event 'sn-show'. --}}
@once
<div x-data="{ open: false, sns: [] }" x-cloak
     x-show="open"
     @sn-show.window="sns = ($event.detail.sns || []); open = true"
     @keydown.escape.window="open = false"
     class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4"
     @click.self="open = false">
    <div class="bg-white rounded-2xl w-full max-w-sm shadow-2xl overflow-hidden max-h-[80vh] flex flex-col">
        <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 shrink-0">
            <h3 class="font-semibold text-sm text-gray-800">
                <i class="fas fa-barcode mr-2 text-blue-600"></i>Serial Number
                <span class="text-gray-400 font-normal">(<span x-text="sns.length"></span>)</span>
            </h3>
            <button type="button" @click="open = false" class="text-gray-400 hover:text-gray-700">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="p-4 overflow-y-auto space-y-1.5">
            <template x-for="(s, i) in sns" :key="i">
                <div class="flex items-center gap-2 px-3 py-2 rounded-lg bg-gray-50 border border-gray-100">
                    <span class="text-xs text-gray-400 w-6 shrink-0" x-text="i + 1"></span>
                    <span class="font-mono text-sm flex-1 break-all text-gray-700" x-text="s"></span>
                    <button type="button" @click="navigator.clipboard && navigator.clipboard.writeText(s)"
                            class="text-gray-400 hover:text-blue-600 shrink-0" title="Salin">
                        <i class="fas fa-copy text-xs"></i>
                    </button>
                </div>
            </template>
            <p x-show="!sns.length" class="text-sm text-gray-400 italic text-center py-4">Tidak ada SN.</p>
        </div>
    </div>
</div>
<script>
    window.snShow = function (raw) {
        var sns = String(raw || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean);
        window.dispatchEvent(new CustomEvent('sn-show', { detail: { sns: sns } }));
    };
</script>
@endonce
