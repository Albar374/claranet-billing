{{-- Combobox Sales reusable: cari dari user terdaftar ATAU ketik manual.
     Params:
       $users        : koleksi user (id, name)
       $idName       : nama input hidden untuk id user terpilih (default 'sales_id')
       $textName     : nama input teks untuk nama (default 'sales_name')
       $selectedId   : id terpilih (opsional)
       $selectedName : nama terisi (opsional)
       $placeholder  : placeholder input
--}}
@php
    $idName       = $idName ?? 'sales_id';
    $textName     = $textName ?? 'sales_name';
    $selectedId   = $selectedId ?? '';
    $selectedName = $selectedName ?? '';
    $placeholder  = $placeholder ?? 'Pilih dari daftar atau ketik manual';
    $sseUsers     = collect($users)->map(fn($u) => ['id' => (string) $u->id, 'name' => $u->name])->values();
@endphp
<div x-data="{
        open: false,
        activeIdx: -1,
        users: {{ \Illuminate\Support\Js::from($sseUsers) }},
        selectedId: '{{ $selectedId }}',
        query: {{ \Illuminate\Support\Js::from($selectedName) }},
        get filtered() {
            const q = this.query.toLowerCase().trim();
            return q ? this.users.filter(u => u.name.toLowerCase().includes(q)) : this.users;
        },
        get exact() {
            const q = this.query.toLowerCase().trim();
            return this.users.some(u => u.name.toLowerCase() === q);
        },
        pick(u) { this.selectedId = String(u.id); this.query = u.name; this.open = false; this.activeIdx = -1; },
        manual() { this.selectedId = ''; this.open = false; this.activeIdx = -1; },
        clear() { this.selectedId = ''; this.query = ''; this.activeIdx = -1; },
        move(d) {
            const n = this.filtered.length;
            if (!n) { this.activeIdx = -1; return; }
            this.open = true;
            this.activeIdx = (this.activeIdx + d + n) % n; // wrap atas/bawah
            this.$nextTick(() => {
                const li = this.$el.querySelector('[data-idx=\'' + this.activeIdx + '\']');
                if (li) li.scrollIntoView({ block: 'nearest' });
            });
        },
        choose() {
            const f = this.filtered;
            if (this.activeIdx >= 0 && f[this.activeIdx]) this.pick(f[this.activeIdx]);
            else if (this.query.trim() && !this.exact) this.manual();
            else if (f[0]) this.pick(f[0]);
        }
     }"
     @click.away="open = false" class="relative">
    <input type="hidden" name="{{ $idName }}" :value="selectedId">
    <div class="relative">
        <input type="text" name="{{ $textName }}" x-model="query" autocomplete="off"
               @focus="open = true" @input="open = true; selectedId = ''; activeIdx = -1"
               @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
               @keydown.enter.prevent="choose()" @keydown.escape="open = false"
               placeholder="{{ $placeholder }}"
               class="w-full px-3 py-2 pr-16 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        <span class="absolute right-2 top-1/2 -translate-y-1/2 flex items-center gap-2">
            <span x-show="query" @click="clear()" class="text-gray-400 hover:text-red-500 cursor-pointer"><i class="fas fa-times text-xs"></i></span>
            <i class="fas fa-chevron-down text-gray-400 text-xs" @click="open = !open" :class="open ? 'rotate-180' : ''"></i>
        </span>
    </div>
    <div x-show="open" x-cloak
         style="position:absolute;top:100%;left:0;right:0;z-index:9999;margin-top:4px"
         class="bg-white border border-gray-200 rounded-xl shadow-xl overflow-hidden">
        <ul class="max-h-52 overflow-y-auto py-1">
            <template x-for="(u, idx) in filtered" :key="u.id">
                <li @click="pick(u)" :data-idx="idx" @mouseenter="activeIdx = idx"
                    class="flex items-center gap-2.5 px-4 py-2.5 text-sm cursor-pointer transition-colors"
                    :class="idx === activeIdx ? 'bg-blue-100 text-blue-700' : (String(u.id) === selectedId ? 'bg-blue-50 text-blue-700 font-medium' : 'text-gray-700 hover:bg-gray-50')">
                    <i class="fas fa-user-tie text-xs shrink-0" :class="String(u.id) === selectedId ? 'text-blue-500' : 'text-gray-300'"></i>
                    <span x-text="u.name" class="flex-1 truncate"></span>
                    <i x-show="String(u.id) === selectedId" class="fas fa-check text-blue-500 text-xs shrink-0"></i>
                </li>
            </template>
            <li x-show="query.trim() && !exact" @click="manual()"
                class="flex items-center gap-2.5 px-4 py-2.5 text-sm cursor-pointer text-gray-700 hover:bg-gray-50 border-t border-gray-100">
                <i class="fas fa-pen text-xs text-amber-500 shrink-0"></i>
                <span class="flex-1 truncate">Gunakan "<span x-text="query" class="font-medium"></span>" <span class="text-gray-400">(manual)</span></span>
            </li>
            <li x-show="filtered.length === 0 && !query.trim()" class="px-4 py-3 text-sm text-gray-400 text-center italic">
                Ketik untuk mencari atau menulis manual…
            </li>
        </ul>
    </div>
</div>
