{{-- Form daftar/ubah interface uplink. Variabel: $u (UplinkInterface|null), $devices, $routers, $pops, $settings. --}}
@php
    $__u = $u ?? null;
    $__device = old('device', $__u ? ($__u->device_connection . ':' . $__u->mikrotik_device_id) : '');
    $__iface = old('interface_name', $__u->interface_name ?? '');
@endphp
<div x-data="{
        device: @js((string) $__device),
        iface: @js((string) $__iface),
        list: [], loading: false, error: '',
        async discover() {
            if (!this.device) { this.error = 'Pilih router MikroTik dulu.'; return; }
            this.loading = true; this.error = ''; this.list = [];
            try {
                const r = await fetch(@js(route('traffic-setup.discover')) + '?device=' + encodeURIComponent(this.device), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const j = await r.json().catch(() => ({}));
                if (!r.ok || !j.ok) { this.error = j.message || 'Gagal membaca interface.'; }
                else { this.list = j.interfaces || []; if (!this.list.length) this.error = 'Tidak ada interface yang terbaca.'; }
            } catch (e) { this.error = 'Gagal menghubungi server.'; }
            this.loading = false;
        }
     }" class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
    <label class="block">
        <span class="text-gray-600">Router MikroTik (kredensial API) <span class="text-red-500">*</span></span>
        <div class="mt-1 flex gap-2">
            <select name="device" x-model="device" required class="flex-1 min-w-0 border border-gray-200 rounded-lg px-3 py-2">
                <option value="">— pilih —</option>
                @foreach($devices as $k => $l)<option value="{{ $k }}" @selected($__device === $k)>{{ $l }}</option>@endforeach
            </select>
            <button type="button" @click="discover()" :disabled="loading"
                    class="shrink-0 px-3 py-2 bg-gray-800 hover:bg-gray-900 text-white rounded-lg disabled:opacity-50">
                <i class="fas" :class="loading ? 'fa-spinner fa-spin' : 'fa-magnifying-glass'"></i> Baca interface
            </button>
        </div>
        <span class="text-xs text-red-600" x-show="error" x-text="error" x-cloak></span>
    </label>
    <label class="block">
        <span class="text-gray-600">Interface uplink (WAN) <span class="text-red-500">*</span></span>
        <input type="text" name="interface_name" x-model="iface" required maxlength="100" list="traffic-iface-list"
               placeholder="mis. ether1 / sfp-sfpplus1 / vlan100-upstream" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 font-mono">
        <datalist id="traffic-iface-list">
            <template x-for="i in list" :key="i.name"><option :value="i.name" x-text="i.type + (i.comment ? ' · ' + i.comment : '') + (i.running ? '' : ' (tidak running)')"></option></template>
        </datalist>
        <div class="mt-2 flex flex-wrap gap-1" x-show="list.length" x-cloak>
            <template x-for="i in list" :key="'b' + i.name">
                <button type="button" @click="iface = i.name"
                        class="px-2 py-1 rounded-lg border text-xs font-mono"
                        :class="iface === i.name ? 'bg-blue-600 text-white border-blue-600' : (i.running ? 'bg-white border-gray-200 text-gray-700 hover:bg-gray-50' : 'bg-gray-50 border-gray-200 text-gray-400')"
                        :title="i.type + (i.comment ? ' · ' + i.comment : '') + (i.disabled ? ' · disabled' : '')"
                        x-text="i.name"></button>
            </template>
        </div>
    </label>
    <label class="block">
        <span class="text-gray-600">Router peta jaringan <span class="text-red-500">*</span></span>
        <select name="router_id" required class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
            <option value="">— pilih —</option>
            @foreach($routers as $r)
            <option value="{{ $r->id }}" @selected((string) old('router_id', $__u->router_id ?? '') === (string) $r->id)>{{ $r->name }}{{ $r->host ? ' (' . $r->host . ')' : '' }}{{ $r->pop ? ' · POP ' . $r->pop->name : '' }}</option>
            @endforeach
        </select>
        @if($routers->isEmpty())
        <span class="text-xs text-amber-600">Belum ada router di Infrastruktur › Router — tambahkan dulu.</span>
        @endif
    </label>
    <label class="block">
        <span class="text-gray-600">POP</span>
        <select name="pop_id" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
            <option value="">— ikut POP router —</option>
            @foreach($pops as $p)
            <option value="{{ $p->id }}" @selected((string) old('pop_id', $__u->pop_id ?? '') === (string) $p->id)>{{ $p->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="block">
        <span class="text-gray-600">Label</span>
        <input type="text" name="label" maxlength="120" value="{{ old('label', $__u->label ?? '') }}" placeholder="mis. Uplink Utama ISP X" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
    </label>
    <label class="block">
        <span class="text-gray-600">Kapasitas kontrak (Mbps)</span>
        <input type="number" name="capacity_mbps" min="1" max="10000000" value="{{ old('capacity_mbps', $__u->capacity_mbps ?? '') }}" placeholder="mis. 1000" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
        <span class="text-xs text-gray-400">Tanpa kapasitas: status &amp; peringatan tidak dihitung.</span>
    </label>
    <label class="block">
        <span class="text-gray-600">Arah interface</span>
        <select name="direction_hint" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
            @php $__dir = old('direction_hint', $__u->direction_hint ?? 'wan'); @endphp
            <option value="wan" @selected($__dir === 'wan')>WAN — menghadap upstream (RX = unduh)</option>
            <option value="lan" @selected($__dir === 'lan')>LAN — menghadap pelanggan (TX = unduh)</option>
        </select>
    </label>
    <label class="block">
        <span class="text-gray-600">Ambang peringatan khusus (%)</span>
        <input type="number" name="warn_percent" min="1" max="100" value="{{ old('warn_percent', $__u->warn_percent ?? '') }}" placeholder="kosong = global {{ $settings['traffic_warn_percent'] }}%" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
    </label>
    <label class="flex items-center gap-2 md:col-span-2">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" class="rounded" @checked(old('is_active', $__u ? (int) $__u->is_active : 1))> Aktif dipantau
    </label>
</div>
