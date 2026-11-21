@extends('layouts.staff-portal')
@section('title', 'ODP — Infrastruktur')
@section('header', 'Data ODP')

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Data ODP</h1>
            <p class="text-gray-500 text-sm">Optical Distribution Point — titik distribusi fiber ke pelanggan</p>
        </div>
        <a href="{{ route('teknisi.infra.odp.request.create') }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Request Tambah ODP
        </a>
    </div>

    {{-- Filter bar (server-side) --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-3">
        <form method="GET" class="flex flex-wrap gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / alamat…"
                   class="flex-1 min-w-[160px] text-sm border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-300">
            <select name="status" onchange="this.form.submit()"
                    class="text-sm border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-300">
                <option value="">Semua Status</option>
                <option value="aktif" @selected(request('status')==='aktif')>Aktif</option>
                <option value="nonaktif" @selected(request('status')==='nonaktif')>Nonaktif</option>
            </select>
            <select name="odc" onchange="this.form.submit()"
                    class="text-sm border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-300">
                <option value="">Semua ODC</option>
                @foreach($odcOptions as $odc)
                <option value="{{ $odc->id }}" @selected((string) request('odc') === (string) $odc->id)>{{ $odc->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="text-sm px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700"><i class="fas fa-search"></i></button>
            @if(request()->hasAny(['search','status','odc']))
            <a href="{{ route('teknisi.infra.odp') }}" class="self-center text-xs text-gray-400 hover:text-gray-600">Reset</a>
            @endif
        </form>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100">
            <p class="text-sm text-gray-500">Total <span class="font-semibold text-gray-800">{{ $odps->total() }}</span> ODP</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100">
                    <tr>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Nama ODP</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">ODC</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Alamat</th>
                        <th class="text-center px-4 py-3 font-semibold text-gray-600">Pelanggan/Kapasitas</th>
                        <th class="text-center px-4 py-3 font-semibold text-gray-600">Status</th>
                        <th class="text-center px-4 py-3 font-semibold text-gray-600">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($odps as $odp)
                    <tr class="odp-row hover:bg-gray-50 transition-colors"
                        data-name="{{ strtolower($odp->name . ' ' . $odp->address) }}"
                        data-status="{{ $odp->is_active ? 'aktif' : 'nonaktif' }}"
                        data-odc="{{ strtolower($odp->odc?->name ?? '') }}">
                        <td class="px-4 py-3 font-semibold text-gray-800">{{ $odp->name }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $odp->odc?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-600 max-w-xs truncate">{{ $odp->address ?: '-' }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="font-semibold {{ $odp->customers_count >= $odp->capacity ? 'text-red-600' : 'text-gray-800' }}">
                                {{ $odp->customers_count }}</span><span class="text-gray-400"> / {{ $odp->capacity }}</span>
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($odp->is_active)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">
                                <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>Aktif</span>
                            @else
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <div class="flex items-center justify-center gap-1.5">
                                <button onclick='openOdpDetailModal(@json($odp))'
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-gray-50 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-100 transition-colors">
                                    <i class="fas fa-eye text-[10px]"></i> Detail
                                </button>
                                <a href="{{ route('teknisi.infra.odp.request.edit', $odp) }}"
                                   class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100 transition-colors">
                                    <i class="fas fa-edit text-[10px]"></i> Request Edit
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Belum ada data ODP</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($odps->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $odps->withQueryString()->links() }}</div>
        @endif
    </div>
</div>

{{-- Modal Detail ODP --}}
<div id="modal-odp-detail-t" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this)document.getElementById('modal-odp-detail-t').classList.add('hidden')">
    <div id="modal-odp-detail-t-panel" class="rounded-2xl shadow-2xl w-full overflow-hidden" style="background:#f1f5f9;max-width:500px;max-height:90vh;overflow-y:auto;animation:dialogIn .2s ease">

        {{-- Gradient header --}}
        <div style="background:linear-gradient(135deg,#2563eb 0%,#1d4ed8 100%);padding:18px 20px;position:relative">
            <div style="display:flex;align-items:center;gap:12px">
                <div style="width:44px;height:44px;background:rgba(255,255,255,0.15);border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                    <i class="fas fa-code-branch" style="color:#fff;font-size:18px"></i>
                </div>
                <div style="flex:1;min-width:0">
                    <p id="t-odp-name" style="font-size:16px;font-weight:700;color:#fff;margin:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"></p>
                    <p id="t-odp-status-badge" style="font-size:12px;color:rgba(255,255,255,0.8);margin:2px 0 0"></p>
                </div>
            </div>
            <button onclick="document.getElementById('modal-odp-detail-t').classList.add('hidden')"
                    style="position:absolute;top:14px;right:14px;width:30px;height:30px;border-radius:8px;border:none;background:rgba(255,255,255,0.15);color:#fff;cursor:pointer;font-size:13px">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div style="padding:16px 20px;display:flex;flex-direction:column;gap:12px;font-size:13px;background:#f1f5f9">
            {{-- Photo --}}
            <div id="t-odp-photo-wrap" class="hidden">
                <img id="t-odp-photo" src="" alt="" style="width:100%;max-height:160px;object-fit:cover;border-radius:12px;border:1px solid #e5e7eb">
            </div>

            {{-- Info grid --}}
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <div style="background:#f8fafc;border-radius:10px;padding:10px 12px">
                    <p style="font-size:10px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin:0 0 3px">ODC Induk</p>
                    <p id="t-odp-odc" style="font-size:13px;font-weight:600;color:#1e293b;margin:0"></p>
                </div>
                <div style="background:#f8fafc;border-radius:10px;padding:10px 12px">
                    <p style="font-size:10px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin:0 0 3px">Pelanggan / Kapasitas</p>
                    <p id="t-odp-cap" style="font-size:13px;font-weight:600;color:#1e293b;margin:0"></p>
                </div>
            </div>

            {{-- Address --}}
            <div style="background:#f8fafc;border-radius:10px;padding:10px 12px">
                <p style="font-size:10px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin:0 0 3px">Alamat</p>
                <p id="t-odp-addr" style="font-size:13px;color:#374151;margin:0"></p>
            </div>

            {{-- Notes --}}
            <div id="t-odp-notes-wrap" class="hidden" style="background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:10px 12px">
                <p style="font-size:10px;font-weight:600;color:#92400e;text-transform:uppercase;letter-spacing:.05em;margin:0 0 3px">Catatan</p>
                <p id="t-odp-notes" style="font-size:13px;color:#78350f;margin:0"></p>
            </div>

            {{-- Map --}}
            <div id="t-odp-map-wrap" class="hidden">
                <p style="font-size:10px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin:0 0 6px">Lokasi</p>
                <div id="t-odp-map" style="height:200px;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0"></div>
                <p id="t-odp-coord" style="font-size:11px;font-family:monospace;color:#6b7280;margin:5px 0 0;text-align:center"></p>
            </div>
        </div>
    </div>
</div>

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<style>
@keyframes dialogIn {
    from { opacity:0;transform:scale(.95) translateY(8px) }
    to   { opacity:1;transform:scale(1)  translateY(0) }
}
</style>
@endpush

@push('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
let odpDMap = null, odpDMarker = null;

function openOdpDetailModal(odp) {
    document.getElementById('t-odp-name').textContent = odp.name;
    document.getElementById('t-odp-odc').textContent  = odp.odc ? odp.odc.name : '—';
    document.getElementById('t-odp-cap').textContent  = (odp.customers_count ?? 0) + ' / ' + odp.capacity + ' port';
    document.getElementById('t-odp-addr').textContent = odp.address || '—';
    document.getElementById('t-odp-status-badge').textContent = odp.is_active ? '● Aktif' : '○ Nonaktif';

    const nw = document.getElementById('t-odp-notes-wrap');
    nw.classList.toggle('hidden', !odp.notes);
    document.getElementById('t-odp-notes').textContent = odp.notes || '';

    const pw = document.getElementById('t-odp-photo-wrap');
    if (odp.photo_url) { document.getElementById('t-odp-photo').src = odp.photo_url; pw.classList.remove('hidden'); }
    else pw.classList.add('hidden');

    const lat = odp.latitude ? parseFloat(odp.latitude) : null;
    const lng = odp.longitude ? parseFloat(odp.longitude) : null;
    const mw  = document.getElementById('t-odp-map-wrap');
    if (lat && lng) {
        mw.classList.remove('hidden');
        document.getElementById('t-odp-coord').textContent = lat.toFixed(6) + ', ' + lng.toFixed(6);
        setTimeout(() => {
            if (!odpDMap) {
                odpDMap = L.map('t-odp-map').setView([lat, lng], 16);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OSM' }).addTo(odpDMap);
            } else {
                odpDMap.setView([lat, lng], 16);
            }
            odpDMap.invalidateSize();
            if (odpDMarker) odpDMarker.remove();
            odpDMarker = L.circleMarker([lat, lng], { radius:9, fillColor:'#2563eb', color:'#fff', weight:2, fillOpacity:.95 })
                .bindPopup('<strong>' + odp.name + '</strong>').addTo(odpDMap).openPopup();
        }, 200);
    } else {
        mw.classList.add('hidden');
    }

    document.getElementById('modal-odp-detail-t').classList.remove('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') document.getElementById('modal-odp-detail-t').classList.add('hidden'); });
</script>
@endpush
@endsection
