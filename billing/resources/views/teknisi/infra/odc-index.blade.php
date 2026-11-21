@extends('layouts.staff-portal')
@section('title', 'ODC — Infrastruktur')
@section('header', 'Data ODC')

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Data ODC</h1>
            <p class="text-gray-500 text-sm">Optical Distribution Cabinet — titik distribusi utama fiber optik</p>
        </div>
        <a href="{{ route('teknisi.infra.odc.request.create') }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Request Tambah ODC
        </a>
    </div>

    {{-- Filter bar --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-3">
        <div class="flex flex-wrap gap-2">
            <input type="text" id="odc-search" oninput="odcFilter()" placeholder="Cari nama / alamat…"
                   class="flex-1 min-w-[160px] text-sm border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-300">
            <select id="odc-status" onchange="odcFilter()"
                    class="text-sm border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-300">
                <option value="">Semua Status</option>
                <option value="aktif">Aktif</option>
                <option value="nonaktif">Nonaktif</option>
            </select>
            <span id="odc-count" class="self-center text-xs text-gray-400"></span>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100">
            <p class="text-sm text-gray-500">Total <span class="font-semibold text-gray-800">{{ $odcs->count() }}</span> ODC</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100">
                    <tr>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Nama ODC</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600">Alamat</th>
                        <th class="text-center px-4 py-3 font-semibold text-gray-600">ODP / Kapasitas</th>
                        <th class="text-center px-4 py-3 font-semibold text-gray-600">Status</th>
                        <th class="text-center px-4 py-3 font-semibold text-gray-600">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($odcs as $odc)
                    <tr class="odc-row hover:bg-gray-50 transition-colors"
                        data-name="{{ strtolower($odc->name . ' ' . $odc->address) }}"
                        data-status="{{ $odc->is_active ? 'aktif' : 'nonaktif' }}">
                        <td class="px-4 py-3 font-semibold text-gray-800">{{ $odc->name }}</td>
                        <td class="px-4 py-3 text-gray-600 max-w-xs truncate">{{ $odc->address ?: '-' }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="font-semibold {{ $odc->odps_count >= $odc->capacity ? 'text-red-600' : 'text-gray-800' }}">
                                {{ $odc->odps_count }}</span><span class="text-gray-400"> / {{ $odc->capacity }}</span>
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($odc->is_active)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">
                                <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>Aktif</span>
                            @else
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <div class="flex items-center justify-center gap-1.5">
                                <button onclick='openOdcDetailModal(@json($odc))'
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-gray-50 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-100 transition-colors">
                                    <i class="fas fa-eye text-[10px]"></i> Detail
                                </button>
                                <a href="{{ route('teknisi.infra.odc.request.edit', $odc) }}"
                                   class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100 transition-colors">
                                    <i class="fas fa-edit text-[10px]"></i> Request Edit
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Belum ada data ODC</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Modal Detail ODC --}}
<div id="modal-odc-detail-t" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this)document.getElementById('modal-odc-detail-t').classList.add('hidden')">
    <div id="modal-odc-detail-t-panel" class="rounded-2xl shadow-2xl w-full overflow-hidden" style="background:#f1f5f9;max-width:500px;max-height:90vh;overflow-y:auto;animation:dialogIn .2s ease">

        {{-- Gradient header --}}
        <div style="background:linear-gradient(135deg,#7c3aed 0%,#6d28d9 100%);padding:18px 20px;position:relative">
            <div style="display:flex;align-items:center;gap:12px">
                <div style="width:44px;height:44px;background:rgba(255,255,255,0.15);border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0">
                    <i class="fas fa-box-open" style="color:#fff;font-size:18px"></i>
                </div>
                <div style="flex:1;min-width:0">
                    <p id="t-odc-name" style="font-size:16px;font-weight:700;color:#fff;margin:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"></p>
                    <p id="t-odc-status-badge" style="font-size:12px;color:rgba(255,255,255,0.8);margin:2px 0 0"></p>
                </div>
            </div>
            <button onclick="document.getElementById('modal-odc-detail-t').classList.add('hidden')"
                    style="position:absolute;top:14px;right:14px;width:30px;height:30px;border-radius:8px;border:none;background:rgba(255,255,255,0.15);color:#fff;cursor:pointer;font-size:13px">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div style="padding:16px 20px;display:flex;flex-direction:column;gap:12px;font-size:13px;background:#f1f5f9">
            {{-- Photo --}}
            <div id="t-odc-photo-wrap" class="hidden">
                <img id="t-odc-photo" src="" alt="" style="width:100%;max-height:160px;object-fit:cover;border-radius:12px;border:1px solid #e5e7eb">
            </div>

            {{-- Info grid --}}
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <div style="background:#f8fafc;border-radius:10px;padding:10px 12px">
                    <p style="font-size:10px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin:0 0 3px">ODP / Kapasitas</p>
                    <p id="t-odc-cap" style="font-size:13px;font-weight:600;color:#1e293b;margin:0"></p>
                </div>
                <div style="background:#f8fafc;border-radius:10px;padding:10px 12px">
                    <p style="font-size:10px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin:0 0 3px">OLT Device</p>
                    <p id="t-odc-olt" style="font-size:13px;font-weight:600;color:#1e293b;margin:0"></p>
                </div>
            </div>

            {{-- Address --}}
            <div style="background:#f8fafc;border-radius:10px;padding:10px 12px">
                <p style="font-size:10px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin:0 0 3px">Alamat</p>
                <p id="t-odc-addr" style="font-size:13px;color:#374151;margin:0"></p>
            </div>

            {{-- Notes --}}
            <div id="t-odc-notes-wrap" class="hidden" style="background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:10px 12px">
                <p style="font-size:10px;font-weight:600;color:#92400e;text-transform:uppercase;letter-spacing:.05em;margin:0 0 3px">Catatan</p>
                <p id="t-odc-notes" style="font-size:13px;color:#78350f;margin:0"></p>
            </div>

            {{-- Map --}}
            <div id="t-odc-map-wrap" class="hidden">
                <p style="font-size:10px;font-weight:600;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin:0 0 6px">Lokasi</p>
                <div id="t-odc-map" style="height:200px;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0"></div>
                <p id="t-odc-coord" style="font-size:11px;font-family:monospace;color:#6b7280;margin:5px 0 0;text-align:center"></p>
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
function odcFilter() {
    const q  = document.getElementById('odc-search').value.toLowerCase();
    const st = document.getElementById('odc-status').value;
    let vis = 0;
    document.querySelectorAll('.odc-row').forEach(r => {
        const ok = (!q || r.dataset.name.includes(q))
                && (!st || r.dataset.status === st);
        r.style.display = ok ? '' : 'none';
        if (ok) vis++;
    });
    document.getElementById('odc-count').textContent = vis + ' ditampilkan';
}
odcFilter();

let odcDMap = null, odcDMarker = null;

function openOdcDetailModal(odc) {
    document.getElementById('t-odc-name').textContent = odc.name;
    document.getElementById('t-odc-cap').textContent  = (odc.odps_count ?? 0) + ' / ' + odc.capacity + ' port';
    document.getElementById('t-odc-addr').textContent = odc.address || '—';
    document.getElementById('t-odc-olt').textContent  = odc.olt_device ? odc.olt_device.name : '—';
    document.getElementById('t-odc-status-badge').textContent = odc.is_active ? '● Aktif' : '○ Nonaktif';

    const nw = document.getElementById('t-odc-notes-wrap');
    nw.classList.toggle('hidden', !odc.notes);
    document.getElementById('t-odc-notes').textContent = odc.notes || '';

    const pw = document.getElementById('t-odc-photo-wrap');
    if (odc.photo_url) { document.getElementById('t-odc-photo').src = odc.photo_url; pw.classList.remove('hidden'); }
    else pw.classList.add('hidden');

    const lat = odc.latitude ? parseFloat(odc.latitude) : null;
    const lng = odc.longitude ? parseFloat(odc.longitude) : null;
    const mw  = document.getElementById('t-odc-map-wrap');
    if (lat && lng) {
        mw.classList.remove('hidden');
        document.getElementById('t-odc-coord').textContent = lat.toFixed(6) + ', ' + lng.toFixed(6);
        setTimeout(() => {
            if (!odcDMap) {
                odcDMap = L.map('t-odc-map').setView([lat, lng], 16);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OSM' }).addTo(odcDMap);
            } else {
                odcDMap.setView([lat, lng], 16);
            }
            odcDMap.invalidateSize();
            if (odcDMarker) odcDMarker.remove();
            odcDMarker = L.circleMarker([lat, lng], { radius:9, fillColor:'#7c3aed', color:'#fff', weight:2, fillOpacity:.95 })
                .bindPopup('<strong>' + odc.name + '</strong>').addTo(odcDMap).openPopup();
        }, 200);
    } else {
        mw.classList.add('hidden');
    }

    document.getElementById('modal-odc-detail-t').classList.remove('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') document.getElementById('modal-odc-detail-t').classList.add('hidden'); });
</script>
@endpush
@endsection
