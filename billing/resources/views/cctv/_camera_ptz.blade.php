{{-- Panel PTZ pratinjau kamera (dipakai cameras.blade.php; konteks Alpine: c = kamera). Tahan tombol = gerak, lepas = stop. --}}
<template x-if="c.enablePTZ && canPtz && c.enabled">
    <div class="mt-3 flex flex-wrap items-center gap-3">
        <div class="grid grid-cols-3 gap-1 w-max">
            @foreach ([['upLeft', 'fa-arrow-up -rotate-45'], ['up', 'fa-arrow-up'], ['upRight', 'fa-arrow-up rotate-45'], ['left', 'fa-arrow-left'], ['home', 'fa-house'], ['right', 'fa-arrow-right'], ['downLeft', 'fa-arrow-down rotate-45'], ['down', 'fa-arrow-down'], ['downRight', 'fa-arrow-down -rotate-45']] as [$pAct, $pIcon])
                <button type="button" class="w-9 h-9 rounded-lg border border-gray-300 bg-white text-gray-600 hover:bg-blue-50 hover:text-blue-700 active:bg-blue-100"
                    @if ($pAct === 'home') @click="ptz(c, 'home')" title="Posisi awal"
                    @else @mousedown.prevent="ptzHold(c, '{{ $pAct }}')" @mouseup="ptzRelease(c)" @mouseleave="ptzRelease(c)" @touchstart.prevent="ptzHold(c, '{{ $pAct }}')" @touchend="ptzRelease(c)" @endif>
                    <i class="fas {{ $pIcon }} text-xs"></i>
                </button>
            @endforeach
        </div>
        <div class="flex flex-col gap-1">
            <button type="button" class="w-9 h-9 rounded-lg border border-gray-300 bg-white text-gray-600 hover:bg-blue-50" title="Zoom in" @mousedown.prevent="ptzHold(c, 'zoomIn')" @mouseup="ptzRelease(c)" @mouseleave="ptzRelease(c)" @touchstart.prevent="ptzHold(c, 'zoomIn')" @touchend="ptzRelease(c)"><i class="fas fa-magnifying-glass-plus text-xs"></i></button>
            <button type="button" class="w-9 h-9 rounded-lg border border-gray-300 bg-white text-gray-600 hover:bg-blue-50" title="Zoom out" @mousedown.prevent="ptzHold(c, 'zoomOut')" @mouseup="ptzRelease(c)" @mouseleave="ptzRelease(c)" @touchstart.prevent="ptzHold(c, 'zoomOut')" @touchend="ptzRelease(c)"><i class="fas fa-magnifying-glass-minus text-xs"></i></button>
        </div>
        <span class="text-[11px] text-gray-500"><i class="fas fa-up-down-left-right mr-1"></i> PTZ <span x-show="ptzFeedback" class="font-semibold" :class="ptzFeedback === 'gagal' ? 'text-red-600' : 'text-blue-700'" x-text="'· ' + ptzFeedback"></span></span>
    </div>
</template>
