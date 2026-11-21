@php
    $odpOptions  = $odps->map(fn($o) => [
        'id'    => $o->id,
        'name'  => $o->name,
        'zone'  => $o->zone?->name ?? '',
        'used'  => $o->customers_count,
        'cap'   => $o->capacity,
    ])->values();

    $initSelected = $selectedId ? $odps->firstWhere('id', $selectedId) : null;
    $initLabel    = $initSelected
        ? $initSelected->name . ($initSelected->zone ? ' ('.$initSelected->zone->name.')' : '')
        : '';
@endphp

<div x-data="{
        all: {{ $odpOptions->toJson() }},
        query: '{{ addslashes($initLabel) }}',
        selectedId: {{ $selectedId ? (int)$selectedId : 'null' }},
        show: false,
        get list() {
            const q = this.query.toLowerCase();
            return this.all.filter(o =>
                !q || o.name.toLowerCase().includes(q) || o.zone.toLowerCase().includes(q)
            );
        },
        pick(opt) {
            this.selectedId = opt.id;
            this.query      = opt.name + (opt.zone ? ' (' + opt.zone + ')' : '');
            this.show       = false;
        },
        clear() {
            this.selectedId = null;
            this.query      = '';
            this.$refs.input.focus();
        },
        onInput() {
            this.selectedId = null;
            this.show       = true;
        }
    }"
    @keydown.escape="show = false"
    class="relative">

    <input type="hidden" name="odp_id" :value="selectedId ?? ''">

    <div class="relative">
        <input type="text"
               x-ref="input"
               x-model="query"
               @input="onInput()"
               @focus="show = true"
               @click="show = true"
               @keydown.escape="show = false"
               @keydown.tab="show = false"
               @click.outside="show = false"
               autocomplete="off"
               placeholder="Ketik nama ODP atau zona untuk mencari..."
               class="w-full px-4 py-2.5 pr-10 border border-gray-300 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-400">

        <button x-show="query" type="button" @click="clear()"
                class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
            <i class="fas fa-times text-xs"></i>
        </button>
        <i x-show="!query" class="fas fa-chevron-down text-gray-400 text-xs absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
    </div>

    <ul x-show="show"
        x-transition:enter="transition ease-out duration-100"
        x-transition:enter-start="opacity-0 scale-y-95"
        x-transition:enter-end="opacity-100 scale-y-100"
        @click.outside="show = false"
        class="absolute z-50 w-full mt-1 bg-white border border-gray-200 rounded-xl shadow-lg max-h-56 overflow-y-auto py-1"
        style="origin: top">

        <template x-if="list.length === 0">
            <li class="px-4 py-3 text-sm text-gray-400 text-center">Tidak ditemukan</li>
        </template>

        <template x-for="opt in list" :key="opt.id">
            <li @mousedown.prevent="pick(opt)"
                class="flex items-center justify-between px-4 py-2.5 cursor-pointer text-sm transition-colors"
                :class="selectedId === opt.id ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50'">
                <div>
                    <span class="font-medium" x-text="opt.name"></span>
                    <span class="text-gray-400 ml-1" x-show="opt.zone" x-text="'(' + opt.zone + ')'"></span>
                </div>
                <span class="text-xs px-2 py-0.5 rounded-full ml-3 flex-shrink-0"
                      :class="opt.cap && opt.used >= opt.cap ? 'bg-red-100 text-red-600' : 'bg-gray-100 text-gray-500'"
                      x-text="opt.used + '/' + (opt.cap ?? '?') + ' port'"></span>
            </li>
        </template>
    </ul>
</div>
