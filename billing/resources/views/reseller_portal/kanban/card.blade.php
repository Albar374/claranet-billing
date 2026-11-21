{{-- Kartu tiket Kanban (dipakai di tampilan Per Tahap & Per Teknisi). Konteks Alpine: `card`, `stageKey`, `laneId`. --}}
<div class="kb-card group relative bg-white rounded-xl border p-3 shadow-sm cursor-pointer select-none transition hover:shadow-md"
     draggable="true"
     :data-id="card.id"
     :class="{
        'border-red-300 ring-1 ring-red-200': card.overdue && stageKey !== 'ditutup',
        'border-gray-200': !(card.overdue && stageKey !== 'ditutup'),
        'opacity-50 pointer-events-none': isPending(card.id),
        'opacity-40': drag && drag.card.id === card.id
     }"
     @dragstart="onDragStart($event, card, stageKey, laneId)"
     @dragend="onDragEnd()"
     @touchstart.passive="onTouchStart($event, card, stageKey)"
     @touchmove.passive="cancelLongPress()"
     @touchend="cancelLongPress()"
     @touchcancel="cancelLongPress()"
     @contextmenu="if (isTouchDevice) $event.preventDefault()"
     @click="onCardClick(card)">

    <div class="flex items-center gap-1.5 mb-1.5 pr-6">
        <span class="font-mono text-[11px] text-blue-700 truncate" x-text="card.number"></span>
        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] rounded"
              :class="card.type === 'pemasangan' ? 'bg-blue-100 text-blue-700' : 'bg-amber-100 text-amber-700'">
            <i :class="card.type_icon || (card.type === 'pemasangan' ? 'fas fa-house-signal' : 'fas fa-triangle-exclamation')"></i>
            <span x-text="card.type_label"></span>
        </span>
        <span class="px-1.5 py-0.5 text-[10px] rounded" :class="card.priority_color || 'bg-gray-100 text-gray-600'"
              x-show="card.priority && card.priority !== 'low'" x-text="card.priority_label"></span>
    </div>

    <button type="button" @click.stop="openSheet(card, stageKey)" title="Pindahkan ke…"
            class="absolute top-2 right-2 w-6 h-6 rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex items-center justify-center">
        <i class="fas fa-ellipsis-vertical text-xs"></i>
    </button>

    <p class="text-sm font-medium text-gray-800 leading-snug line-clamp-2" x-text="card.title"></p>

    <div class="mt-1.5 text-xs text-gray-500 space-y-0.5" x-show="card.customer && card.customer.name">
        <p class="truncate"><i class="fas fa-user w-3.5 text-gray-400"></i> <span x-text="card.customer?.name"></span></p>
        <p class="truncate" x-show="card.customer?.zone || card.customer?.odp">
            <i class="fas fa-location-dot w-3.5 text-gray-400"></i>
            <span x-text="[card.customer?.zone, card.customer?.odp].filter(Boolean).join(' · ')"></span>
        </p>
    </div>

    <p class="mt-1.5 text-[11px] text-gray-500 bg-gray-50 rounded-lg px-2 py-1 line-clamp-2" x-show="card.last_progress">
        <i class="fas fa-comment-dots text-gray-400"></i>
        <span class="font-medium text-gray-600" x-text="card.last_progress?.by"></span>:
        <span x-text="card.last_progress?.text"></span>
    </p>

    <template x-if="card.type === 'pemasangan' && stageKey === 'selesai' && card.activated === false">
        <a :href="card.urls?.reseller" @click.stop
           class="mt-2 flex items-center justify-center gap-1.5 w-full px-2 py-1.5 text-xs font-medium rounded-lg bg-emerald-600 text-white hover:bg-emerald-700">
            <i class="fas fa-user-check"></i> Aktifkan Pelanggan
        </a>
    </template>

    <div class="mt-2 flex items-center justify-between gap-2">
        <div class="flex -space-x-1.5 min-w-0">
            <template x-for="tk in (card.technicians || []).slice(0, 3)" :key="tk.id">
                <span class="w-6 h-6 rounded-full bg-indigo-100 text-indigo-700 border-2 border-white text-[10px] font-semibold flex items-center justify-center"
                      :title="tk.name" x-text="tk.initials"></span>
            </template>
            <span x-show="(card.technicians || []).length > 3"
                  class="w-6 h-6 rounded-full bg-gray-100 text-gray-600 border-2 border-white text-[10px] font-semibold flex items-center justify-center"
                  x-text="'+' + ((card.technicians || []).length - 3)"></span>
            <span x-show="!(card.technicians || []).length" class="text-[11px] italic text-gray-400">Belum ditugaskan</span>
        </div>
        <div class="flex items-center gap-2 text-[11px] shrink-0">
            <span x-show="card.photos > 0" class="text-gray-400" :title="card.photos + ' foto'"><i class="fas fa-camera"></i> <span x-text="card.photos"></span></span>
            <span :class="card.overdue && stageKey !== 'ditutup' ? 'text-red-600 font-semibold' : 'text-gray-400'" :title="'Dibuat ' + (card.created_label || '')">
                <i class="fas" :class="card.overdue && stageKey !== 'ditutup' ? 'fa-fire' : 'fa-clock'"></i> <span x-text="card.age_label"></span>
            </span>
        </div>
    </div>
</div>
