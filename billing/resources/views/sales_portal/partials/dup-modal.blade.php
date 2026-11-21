{{-- Modal pop-up satu-kali untuk pesan duplikat data (NIK / Nomor HP). Muncul otomatis
     bila session('dup_errors') ada. Dipakai di form lead & request pemasangan. --}}
@if(session('dup_errors'))
<div x-data="{ open: true }" x-show="open" x-cloak
     @keydown.escape.window="open = false"
     style="position:fixed;inset:0;z-index:2147483646;background:rgba(15,23,42,.55);display:flex;align-items:center;justify-content:center;padding:20px">
    <div @click.outside="open = false"
         class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl"
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100">
        <div class="flex items-start gap-3">
            <div class="w-11 h-11 rounded-full bg-red-100 flex items-center justify-center shrink-0">
                <i class="fas fa-triangle-exclamation text-red-600 text-lg"></i>
            </div>
            <div class="flex-1 min-w-0">
                <h3 class="font-semibold text-gray-800">Data Sudah Terdaftar</h3>
                <p class="text-xs text-gray-500 mt-0.5">Pelanggan ini sudah pernah dimasukkan. Periksa rincian berikut:</p>
            </div>
        </div>

        <ul class="mt-4 space-y-2">
            @foreach(session('dup_errors') as $e)
            <li class="flex gap-2 text-sm text-gray-700 bg-red-50 border border-red-100 rounded-lg px-3 py-2">
                <i class="fas fa-circle-exclamation text-red-500 mt-0.5 shrink-0"></i>
                <span class="break-words">{{ $e }}</span>
            </li>
            @endforeach
        </ul>

        <div class="mt-5 flex justify-end">
            <button type="button" @click="open = false"
                    class="px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700">
                Mengerti
            </button>
        </div>
    </div>
</div>
@endif
