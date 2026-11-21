@extends('layouts.app')
@section('title', 'Detail Calon Pelanggan')
@php $prospectBack = route('prospects.index', $prospect->reseller_id ? ['from' => 'kemitraan'] : []); @endphp
@section('breadcrumb')
<span class="text-gray-400"><a href="{{ $prospectBack }}" class="hover:text-gray-600"><i class="fas fa-user-plus mr-1"></i> Calon Pelanggan{{ $prospect->reseller_id ? ' Reseller' : '' }}</a></span>
<span class="text-gray-300 mx-2">/</span>
<span class="text-gray-600">{{ $prospect->name }}</span>
@endsection

@section('content')
<div class="space-y-4 max-w-4xl">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <h1 class="text-xl font-bold text-gray-800">Detail Calon Pelanggan</h1>
        <div class="flex items-center gap-2">
            {{-- Approve dipindah ke halaman ini (dulu di menu titik tiga daftar Calon
                 Pelanggan) supaya yang menyetujui wajib membuka detailnya dulu —
                 termasuk peta, ODP terdekat, dan cek redaman area. --}}
            @if($prospect->status === 'pending')
            <button type="button" onclick="openApprove()"
                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700 transition-colors">
                <i class="fas fa-check"></i> Approve
            </button>
            @endif
            <a href="{{ route('prospects.edit', $prospect) }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-gray-100 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-200 transition-colors">
                <i class="fas fa-edit"></i> Edit
            </a>
            <a href="{{ $prospectBack }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-50 transition-colors">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>

    {{-- Status Badge --}}
    <div class="flex items-center gap-2">
        @php
            $statusMap = [
                'pending'   => ['bg-yellow-100 text-yellow-700', 'fa-clock', 'Menunggu Approval'],
                'approved'  => ['bg-blue-100 text-blue-700',   'fa-check-circle', 'Disetujui'],
                'activated' => ['bg-green-100 text-green-700', 'fa-user-check', 'Aktif'],
                'rejected'  => ['bg-red-100 text-red-700',     'fa-times-circle', 'Ditolak'],
            ];
            [$cls, $icon, $label] = $statusMap[$prospect->status] ?? ['bg-gray-100 text-gray-600', 'fa-question', $prospect->status];
        @endphp
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold {{ $cls }}">
            <i class="fas {{ $icon }}"></i> {{ $label }}
        </span>
        <span class="text-xs text-gray-400">Terdaftar {{ $prospect->created_at->format('d M Y, H:i') }}</span>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

        {{-- Informasi Pribadi --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-user mr-2 text-blue-500"></i>Informasi Pribadi</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Nama</span>
                    <span class="font-medium text-gray-800">{{ $prospect->name }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">WhatsApp</span>
                    <span class="text-gray-700">{{ $prospect->whatsapp ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Email</span>
                    <span class="text-gray-700">{{ $prospect->email ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">No. KTP</span>
                    <span class="text-gray-700">{{ $prospect->id_card ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Zona</span>
                    <span class="text-gray-700">{{ $prospect->zone->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Paket</span>
                    @if($prospect->package)
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700">{{ $prospect->package->name }}</span>
                    @else
                    <span class="text-gray-400">—</span>
                    @endif
                </div>
            </div>
        </div>

        {{-- Alamat & Lokasi --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-map-marker-alt mr-2 text-red-500"></i>Alamat & Lokasi</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                <div>
                    <span class="text-gray-500 block mb-1">Alamat</span>
                    <span class="text-gray-700">{{ $prospect->address ?? '—' }}</span>
                </div>
                @if($prospect->latitude && $prospect->longitude)
                <div class="flex justify-between">
                    <span class="text-gray-500">Koordinat</span>
                    <a href="https://maps.google.com/?q={{ $prospect->latitude }},{{ $prospect->longitude }}" target="_blank"
                       class="text-blue-600 hover:underline text-xs">
                        <i class="fas fa-map-pin mr-1"></i>{{ number_format($prospect->latitude, 5) }}, {{ number_format($prospect->longitude, 5) }}
                    </a>
                </div>
                @endif
                @if($prospect->notes)
                <div>
                    <span class="text-gray-500 block mb-1">Catatan</span>
                    <span class="text-gray-700 text-xs">{{ $prospect->notes }}</span>
                </div>
                @endif
            </div>
        </div>

        {{-- Proses & Penugasan --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-users mr-2 text-purple-500"></i>Proses & Penugasan</h3>
            </div>
            <div class="px-5 py-4 space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Didaftarkan oleh</span>
                    <span class="text-gray-700">{{ $prospect->createdBy->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Sales</span>
                    <span class="text-gray-700">{{ $prospect->sales_display ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Teknisi</span>
                    <span class="text-gray-700">{{ $prospect->technician->name ?? '—' }}</span>
                </div>
                @if($prospect->approved_at)
                <div class="flex justify-between">
                    <span class="text-gray-500">Disetujui oleh</span>
                    <span class="text-gray-700">{{ $prospect->approvedBy->name ?? '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Tanggal Disetujui</span>
                    <span class="text-gray-700">{{ $prospect->approved_at->format('d M Y, H:i') }}</span>
                </div>
                @endif
            </div>
        </div>

        {{-- Foto Dokumen --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3.5 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-images mr-2 text-orange-500"></i>Foto Dokumen</h3>
            </div>
            <div class="px-5 py-4 space-y-3">
                @if($prospect->id_card_photo)
                <button type="button" onclick="openLightbox('{{ $prospect->id_card_photo_url }}', 'Foto KTP')"
                        class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 hover:bg-blue-50 border border-gray-200 hover:border-blue-300 rounded-xl transition-colors text-left">
                    <div class="w-9 h-9 rounded-lg bg-blue-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-id-card text-blue-600 text-sm"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-800">Foto KTP</p>
                        <p class="text-xs text-gray-400">Klik untuk lihat foto</p>
                    </div>
                    <i class="fas fa-eye text-gray-400 ml-auto text-sm"></i>
                </button>
                @else
                <div class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 border border-dashed border-gray-200 rounded-xl">
                    <div class="w-9 h-9 rounded-lg bg-gray-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-id-card text-gray-400 text-sm"></i>
                    </div>
                    <p class="text-sm text-gray-400">Foto KTP belum diupload</p>
                </div>
                @endif

                @if($prospect->house_photo)
                <button type="button" onclick="openLightbox('{{ $prospect->house_photo_url }}', 'Foto Rumah')"
                        class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 hover:bg-orange-50 border border-gray-200 hover:border-orange-300 rounded-xl transition-colors text-left">
                    <div class="w-9 h-9 rounded-lg bg-orange-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-house text-orange-600 text-sm"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-800">Foto Rumah</p>
                        <p class="text-xs text-gray-400">Klik untuk lihat foto</p>
                    </div>
                    <i class="fas fa-eye text-gray-400 ml-auto text-sm"></i>
                </button>
                @else
                <div class="w-full flex items-center gap-3 px-4 py-3 bg-gray-50 border border-dashed border-gray-200 rounded-xl">
                    <div class="w-9 h-9 rounded-lg bg-gray-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-house text-gray-400 text-sm"></i>
                    </div>
                    <p class="text-sm text-gray-400">Foto Rumah belum diupload</p>
                </div>
                @endif
            </div>
        </div>

    </div>

    {{-- Preview Map --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm" style="position:relative;z-index:0;overflow:hidden">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <div class="flex items-center gap-3">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-map-marked-alt mr-2 text-red-500"></i>Lokasi di Peta</h3>
                @if($prospect->latitude && $prospect->longitude)
                <span id="nearest-odp-badge" class="hidden inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-green-50 text-green-700 border border-green-200">
                    <i class="fas fa-circle-dot text-green-500" style="font-size:8px"></i>
                    <span id="nearest-odp-name"></span> &mdash; <span id="nearest-odp-dist"></span>
                </span>
                @endif
            </div>
            <div class="flex items-center gap-2">
                @if($prospect->latitude && $prospect->longitude)
                <button onclick="showNearestOdp()" id="btn-nearest-odp"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100 transition-colors border border-blue-200">
                    <i class="fas fa-location-crosshairs"></i> Cari ODP Terdekat
                </button>
                <button onclick="checkNearbyAttenuation()" id="btn-nearby-rx"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-amber-50 text-amber-700 text-xs font-medium rounded-lg hover:bg-amber-100 transition-colors border border-amber-200">
                    <i class="fas fa-signal"></i> Cek Redaman 10 Terdekat
                </button>
                {{-- Radius pencarian: kepadatan pelanggan beda-beda per area, jadi bisa disetel. --}}
                <select id="rx-max-km" title="Radius pencarian area"
                        class="text-xs border border-gray-200 rounded-lg px-2 py-1.5 text-gray-600 bg-white">
                    <option value="1">1 km</option>
                    <option value="3" selected>3 km</option>
                    <option value="5">5 km</option>
                    <option value="10">10 km</option>
                </select>
                <a href="https://maps.google.com/?q={{ $prospect->latitude }},{{ $prospect->longitude }}" target="_blank"
                   class="inline-flex items-center gap-1 text-xs text-gray-500 hover:text-gray-700">
                    <i class="fas fa-external-link-alt"></i> Google Maps
                </a>
                @else
                <span class="text-xs text-gray-400"><i class="fas fa-info-circle mr-1"></i>Koordinat belum diatur</span>
                @endif
            </div>
        </div>
        <div id="prospect-map" class="w-full" style="height:360px"></div>
    </div>

    {{-- ODP Terdekat List --}}
    @if($prospect->latitude && $prospect->longitude)
    <div id="odp-list-section" class="hidden bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center gap-2">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-tower-broadcast mr-2 text-indigo-500"></i>ODP Terdekat</h3>
            <span class="text-xs text-gray-400">(5 terdekat dari lokasi pelanggan)</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Nama ODP</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Kapasitas</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Jarak</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Peta</th>
                    </tr>
                </thead>
                <tbody id="odp-list-tbody" class="divide-y divide-gray-100"></tbody>
            </table>
        </div>
    </div>
    @endif

    {{-- Redaman Pelanggan Terdekat (satu area) — diisi checkNearbyAttenuation() --}}
    @if($prospect->latitude && $prospect->longitude)
    <div id="rx-section" class="hidden bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <div class="flex items-center gap-2">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-signal mr-2 text-amber-500"></i>Redaman Pelanggan Terdekat</h3>
                <span id="rx-scope" class="text-xs text-gray-400"></span>
            </div>
            <span class="text-[11px] text-gray-400">Makin negatif = redaman makin tinggi</span>
        </div>

        {{-- Ringkasan area --}}
        <div class="px-5 py-4 grid grid-cols-2 md:grid-cols-4 gap-3">
            <div class="rounded-lg border border-gray-100 bg-gray-50 px-3 py-2.5">
                <div class="text-[11px] text-gray-500 uppercase tracking-wide">Redaman Tertinggi</div>
                <div id="rx-worst" class="text-lg font-bold font-mono text-gray-800">—</div>
                <div class="text-[10px] text-gray-400">paling buruk di area</div>
            </div>
            <div class="rounded-lg border border-gray-100 bg-gray-50 px-3 py-2.5">
                <div class="text-[11px] text-gray-500 uppercase tracking-wide">Redaman Terendah</div>
                <div id="rx-best" class="text-lg font-bold font-mono text-gray-800">—</div>
                <div class="text-[10px] text-gray-400">paling baik di area</div>
            </div>
            <div class="rounded-lg border border-gray-100 bg-gray-50 px-3 py-2.5">
                <div class="text-[11px] text-gray-500 uppercase tracking-wide">Rata-rata</div>
                <div id="rx-avg" class="text-lg font-bold font-mono text-gray-800">—</div>
                <div id="rx-count" class="text-[10px] text-gray-400">—</div>
            </div>
            <div class="rounded-lg border border-gray-100 bg-gray-50 px-3 py-2.5">
                <div class="text-[11px] text-gray-500 uppercase tracking-wide">Radius Area</div>
                <div id="rx-radius" class="text-lg font-bold font-mono text-gray-800">—</div>
                <div id="rx-skipped" class="text-[10px] text-gray-400"></div>
            </div>
        </div>

        <div id="rx-verdict" class="hidden mx-5 mb-4 px-3 py-2.5 rounded-lg text-xs font-medium"></div>
        <div id="rx-message" class="hidden px-5 pb-4 text-xs text-gray-500"></div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Jarak</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Redaman</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">OLT / Port</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Peta</th>
                    </tr>
                </thead>
                <tbody id="rx-tbody" class="divide-y divide-gray-100"></tbody>
            </table>
        </div>
    </div>
    @endif

    {{-- Modal Approve (hanya relevan saat status masih menunggu approval) --}}
    @if($prospect->status === 'pending')
    <div id="modal-approve" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-sm">
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                <div>
                    <h3 class="font-semibold text-gray-800 text-sm">Approve Calon Pelanggan</h3>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $prospect->name }}</p>
                </div>
                <button type="button" onclick="closeApprove()"
                        class="text-gray-400 hover:text-gray-600 text-lg leading-none">&times;</button>
            </div>
            {{-- URL ditulis eksplisit, BUKAN route('prospects.approve'): nama route itu
                 dipakai dua kali (admin di routes/web.php:758 dan portal reseller di :313),
                 jadi hasil route() bergantung pada urutan registrasi. Kode lama di halaman
                 daftar juga menyusun URL-nya sendiri karena alasan yang sama. --}}
            <form id="form-approve" method="POST" action="{{ url('prospects/' . $prospect->id . '/approve') }}">
                @csrf
                <div class="px-4 py-3 space-y-3">
                    <p class="text-xs text-gray-500">Calon pelanggan akan dipindahkan ke <strong class="text-gray-700">Antrian Pelanggan Baru</strong>. Teknisi ditugaskan saat membuat tiket pemasangan.</p>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">Jenis Koneksi <span class="text-red-500">*</span></label>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="flex items-center gap-2 px-3 py-2 border border-gray-200 rounded-lg cursor-pointer hover:bg-blue-50 has-[:checked]:bg-blue-50 has-[:checked]:border-blue-400">
                                <input type="radio" name="connection_type" value="pppoe" checked class="text-blue-600">
                                <div>
                                    <div class="text-xs font-semibold text-gray-800">PPPoE</div>
                                    <div class="text-[10px] text-gray-500">Username/password auto-generated</div>
                                </div>
                            </label>
                            <label class="flex items-center gap-2 px-3 py-2 border border-gray-200 rounded-lg cursor-pointer hover:bg-purple-50 has-[:checked]:bg-purple-50 has-[:checked]:border-purple-400">
                                <input type="radio" name="connection_type" value="static" class="text-purple-600">
                                <div>
                                    <div class="text-xs font-semibold text-gray-800">Static IP</div>
                                    <div class="text-[10px] text-gray-500">IP diisi saat aktivasi</div>
                                </div>
                            </label>
                        </div>
                    </div>

                    {{-- Gerbang redaman area: diisi checkRxBeforeApprove() saat modal dibuka.
                         Ambang & keputusan blokir datang dari server, jadi tampilan di sini
                         tidak pernah beda dengan yang divalidasi. --}}
                    <div id="approve-rx" class="hidden rounded-lg px-3 py-2.5 text-xs"></div>
                    <label id="approve-rx-ack-wrap" class="hidden items-start gap-2 px-3 py-2.5 rounded-lg bg-red-50 border border-red-200 cursor-pointer">
                        <input type="checkbox" name="rx_ack" value="1" id="approve-rx-ack"
                               class="mt-0.5 w-4 h-4 text-red-600 rounded border-gray-300 flex-shrink-0">
                        <span class="text-[11px] leading-snug text-red-700">
                            Lanjutkan, saya bertanggung jawab atas pemasangan pelanggan dengan redaman tinggi ini.
                        </span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 px-5 pb-5">
                    <button type="button" onclick="closeApprove()"
                            class="px-4 py-2 border border-gray-200 rounded-lg text-xs hover:bg-gray-50">Batal</button>
                    <button type="submit" id="approve-submit" class="px-4 py-2 bg-green-600 text-white rounded-lg text-xs font-semibold hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed">
                        <i class="fas fa-check mr-1"></i> Approve
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    {{-- Lightbox --}}
    <div id="lightbox" onclick="closeLightbox()"
         class="hidden fixed inset-0 bg-black/75 flex items-center justify-center"
         style="padding:2rem;z-index:99999;">
        <div onclick="event.stopPropagation()"
             style="background:#1f2937;border-radius:12px;overflow:hidden;max-width:560px;width:100%;box-shadow:0 25px 50px rgba(0,0,0,.5)">
            <div style="display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-bottom:1px solid #374151">
                <span id="lightbox-title" style="color:#f9fafb;font-size:13px;font-weight:600"></span>
                <button onclick="closeLightbox()"
                        style="color:#9ca3af;background:none;border:none;font-size:20px;cursor:pointer;line-height:1;padding:0 4px"
                        onmouseover="this.style.color='#fff'" onmouseout="this.style.color='#9ca3af'">&times;</button>
            </div>
            <div style="padding:12px;display:flex;align-items:center;justify-content:center;background:#111827">
                <img id="lightbox-img" src="" alt=""
                     style="max-width:100%;max-height:65vh;object-fit:contain;border-radius:6px;display:block">
            </div>
        </div>
    </div>

</div>

<script>
function openLightbox(src, title) {
    document.getElementById('lightbox-img').src = src;
    document.getElementById('lightbox-title').textContent = title;
    document.getElementById('lightbox').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    const mapEl = document.getElementById('prospect-map');
    if (mapEl) mapEl.style.zIndex = '0';
}
function closeLightbox() {
    document.getElementById('lightbox').classList.add('hidden');
    document.body.style.overflow = '';
    const mapEl = document.getElementById('prospect-map');
    if (mapEl) mapEl.style.zIndex = '';
}
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeLightbox();
});
</script>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const defaultLat = {{ $prospect->latitude ?: -2.5 }};
const defaultLng = {{ $prospect->longitude ?: 118.0 }};
const hasCoord   = {{ ($prospect->latitude && $prospect->longitude) ? 'true' : 'false' }};

const odps = @json($odps);

const map = L.map('prospect-map', { scrollWheelZoom: true })
    .setView([defaultLat, defaultLng], hasCoord ? 16 : 5);

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap'
}).addTo(map);

// Icon marker lokasi prospect (merah)
const prospectIcon = L.divIcon({
    className: '',
    html: '<div style="width:14px;height:14px;background:#ef4444;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 2px #ef4444"></div>',
    iconSize: [14, 14], iconAnchor: [7, 7]
});

// Icon ODP (biru)
const odpIcon = L.divIcon({
    className: '',
    html: '<div style="width:12px;height:12px;background:#3b82f6;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 2px #3b82f6"></div>',
    iconSize: [12, 12], iconAnchor: [6, 6]
});

// Icon ODP terdekat (hijau)
const odpNearIcon = L.divIcon({
    className: '',
    html: '<div style="width:16px;height:16px;background:#16a34a;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 3px #16a34a"></div>',
    iconSize: [16, 16], iconAnchor: [8, 8]
});

let prospectMarker = null;
if (hasCoord) {
    prospectMarker = L.marker([defaultLat, defaultLng], { icon: prospectIcon })
        .addTo(map)
        .bindPopup('<strong>{{ addslashes($prospect->name) }}</strong><br><span style="font-size:11px;color:#6b7280">{{ addslashes(Str::limit($prospect->address, 60)) }}</span>');
}

// Tampilkan semua ODP di peta
const odpMarkers = {};
odps.forEach(odp => {
    const free = odp.capacity - odp.used;
    const marker = L.marker([odp.lat, odp.lng], { icon: odpIcon })
        .addTo(map)
        .bindPopup(
            `<strong style="font-size:12px">${odp.name}</strong><br>` +
            `<span style="font-size:11px;color:#6b7280">Kapasitas: ${odp.used}/${odp.capacity} &bull; Sisa: ${free}</span>`
        );
    odpMarkers[odp.id] = marker;
});

// Hitung jarak Haversine (km)
function haversine(lat1, lng1, lat2, lng2) {
    const R = 6371, dLat = (lat2-lat1)*Math.PI/180, dLng = (lng2-lng1)*Math.PI/180;
    const a = Math.sin(dLat/2)**2 + Math.cos(lat1*Math.PI/180)*Math.cos(lat2*Math.PI/180)*Math.sin(dLng/2)**2;
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
}

let nearestLine  = null;
let straightLine = null;

async function showNearestOdp() {
    if (!hasCoord || odps.length === 0) return;

    const btn = document.getElementById('btn-nearest-odp');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Mencari...';

    // Reset marker & layer sebelumnya
    odps.forEach(o => odpMarkers[o.id]?.setIcon(odpIcon));
    if (nearestLine)  { map.removeLayer(nearestLine);  nearestLine  = null; }
    if (straightLine) { map.removeLayer(straightLine); straightLine = null; }

    // Hitung jarak semua ODP → urutkan → ambil 5 terdekat
    const sorted = odps
        .map(odp => ({ ...odp, dist: haversine(defaultLat, defaultLng, odp.lat, odp.lng) }))
        .sort((a, b) => a.dist - b.dist);

    const top5   = sorted.slice(0, 5);
    const nearest = top5[0];
    if (!nearest) { resetBtn(btn); return; }

    // ── Populate tabel list ODP terdekat ─────────────────────────────────────
    const listSection = document.getElementById('odp-list-section');
    const tbody       = document.getElementById('odp-list-tbody');
    if (listSection && tbody) {
        tbody.innerHTML = '';
        top5.forEach((odp, i) => {
            const used  = odp.used  ?? 0;
            const cap   = odp.capacity ?? 0;
            const sisa  = cap - used;
            const pct   = cap > 0 ? Math.round(used / cap * 100) : 0;
            const bar   = pct >= 90 ? '#ef4444' : pct >= 70 ? '#f59e0b' : '#22c55e';
            const km    = odp.dist < 1
                ? (odp.dist * 1000).toFixed(0) + ' m'
                : odp.dist.toFixed(2) + ' km';
            const bdgClass = odp.dist <= 0.5
                ? 'bg-green-100 text-green-700'
                : odp.dist <= 2 ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-600';
            const isNearest = i === 0;

            tbody.insertAdjacentHTML('beforeend', `
                <tr class="${isNearest ? 'bg-green-50' : 'hover:bg-gray-50'}">
                    <td class="px-4 py-2">
                        <span class="font-semibold text-gray-800 text-sm">${odp.name}</span>
                        ${isNearest ? '<span class="ml-1.5 text-[10px] font-medium px-1.5 py-0.5 bg-green-600 text-white rounded-full">Terdekat</span>' : ''}
                    </td>
                    <td class="px-4 py-2 text-center">
                        <p class="text-xs font-medium text-gray-700">${used}/${cap}</p>
                        <div style="height:4px;background:#e5e7eb;border-radius:9999px;width:60px;margin:3px auto">
                            <div style="height:4px;background:${bar};border-radius:9999px;width:${pct}%"></div>
                        </div>
                        <p class="text-[10px] text-gray-400">${sisa} sisa</p>
                    </td>
                    <td class="px-4 py-2 text-center">
                        <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium rounded-full ${bdgClass}">${km}</span>
                    </td>
                    <td class="px-4 py-2 text-center">
                        <button onclick="focusOdpOnMap(${odp.lat},${odp.lng},${odp.id})"
                                class="px-2 py-1 text-xs bg-indigo-50 text-indigo-600 rounded-lg hover:bg-indigo-100">
                            <i class="fas fa-location-dot"></i>
                        </button>
                    </td>
                </tr>
            `);
        });
        listSection.classList.remove('hidden');
        // Scroll ke section list
        setTimeout(() => listSection.scrollIntoView({ behavior: 'smooth', block: 'nearest' }), 100);
    }

    // Highlight ODP terdekat di peta
    odpMarkers[nearest.id]?.setIcon(odpNearIcon);
    odpMarkers[nearest.id]?.openPopup();

    // ── Coba routing jalan via OSRM (public, gratis, tanpa API key) ──────────
    const osrmUrl =
        `https://router.project-osrm.org/route/v1/driving/` +
        `${defaultLng},${defaultLat};${nearest.lng},${nearest.lat}` +
        `?overview=full&geometries=geojson`;

    let routeDrawn = false;
    try {
        const res  = await fetch(osrmUrl, { signal: AbortSignal.timeout(8000) });
        const data = await res.json();

        if (data.code === 'Ok' && data.routes?.length > 0) {
            const route    = data.routes[0];
            const coords   = route.geometry.coordinates.map(([lng, lat]) => [lat, lng]);
            const roadDist = route.distance; // meter
            const distStr  = roadDist < 1000
                ? (roadDist).toFixed(0) + ' m'
                : (roadDist / 1000).toFixed(2) + ' km';

            nearestLine = L.polyline(coords, {
                color: '#16a34a', weight: 4, opacity: 0.85
            }).addTo(map);

            map.fitBounds(nearestLine.getBounds(), { padding: [50, 50] });
            updateBadge(nearest.name, distStr + ' (via jalan)');
            routeDrawn = true;
        }
    } catch (e) {
        // OSRM gagal (timeout / offline) → fallback ke garis lurus
    }

    // ── Fallback: garis lurus jika OSRM tidak merespons ──────────────────────
    if (!routeDrawn) {
        nearestLine = L.polyline([[defaultLat, defaultLng], [nearest.lat, nearest.lng]], {
            color: '#16a34a', weight: 2, dashArray: '6,6', opacity: 0.8
        }).addTo(map);

        map.fitBounds([[defaultLat, defaultLng], [nearest.lat, nearest.lng]], { padding: [50, 50] });
        const km = nearest.dist < 1 ? (nearest.dist * 1000).toFixed(0) + ' m' : nearest.dist.toFixed(2) + ' km';
        updateBadge(nearest.name, km + ' (garis lurus)');
    }

    resetBtn(btn);
}

function focusOdpOnMap(lat, lng, id) {
    map.setView([lat, lng], 17);
    odpMarkers[id]?.openPopup();
    document.getElementById('prospect-map').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function updateBadge(name, dist) {
    document.getElementById('nearest-odp-name').textContent = name;
    document.getElementById('nearest-odp-dist').textContent = dist;
    document.getElementById('nearest-odp-badge').classList.remove('hidden');
}

function resetBtn(btn) {
    btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-location-crosshairs"></i> Cari ODP Terdekat';
}

/* ═══════════════ Cek redaman pelanggan terdekat (kondisi optik satu area) ═══════════════
   Perhitungan jarak + pengambilan rx_power dilakukan di server (lihat
   ProspectCustomerController::nearbyAttenuation) supaya koordinat & data ONU
   seluruh pelanggan tidak perlu dikirim ke browser. */

const RX_URL = '{{ route('prospects.nearby-attenuation', $prospect) }}';

// Ambang warna disamakan dengan kolom Signal di halaman pelanggan & tiket.
function rxClass(rx) {
    if (rx === null || rx === undefined) return 'bg-gray-100 text-gray-400';
    if (rx >= -24) return 'bg-green-100 text-green-700';
    if (rx >= -26) return 'bg-amber-100 text-amber-700';
    if (rx >= -28) return 'bg-orange-100 text-orange-700';
    return 'bg-red-100 text-red-700';
}
function rxHex(rx) {
    if (rx >= -24) return '#16a34a';
    if (rx >= -26) return '#f59e0b';
    if (rx >= -28) return '#f97316';
    return '#ef4444';
}
function fmtDist(km) {
    return km < 1 ? (km * 1000).toFixed(0) + ' m' : km.toFixed(2) + ' km';
}

let rxMarkers = [];
let rxCircle  = null;

function clearRxLayers() {
    rxMarkers.forEach(m => map.removeLayer(m));
    rxMarkers = [];
    if (rxCircle) { map.removeLayer(rxCircle); rxCircle = null; }
}

async function checkNearbyAttenuation() {
    const btn = document.getElementById('btn-nearby-rx');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Mengecek...';

    try {
        const maxKm = document.getElementById('rx-max-km')?.value || '3';
        const res   = await fetch(RX_URL + '?max_km=' + encodeURIComponent(maxKm),
                                  { headers: { 'Accept': 'application/json' } });
        const data  = await res.json();

        const section = document.getElementById('rx-section');
        const tbody   = document.getElementById('rx-tbody');
        const verdict = document.getElementById('rx-verdict');
        const msg     = document.getElementById('rx-message');
        section.classList.remove('hidden');
        tbody.innerHTML = '';
        verdict.classList.add('hidden');
        msg.classList.add('hidden');
        clearRxLayers();

        if (!data.ok) {
            msg.textContent = data.message || 'Gagal mengambil data redaman.';
            msg.classList.remove('hidden');
            return;
        }

        if (!data.count) {
            ['rx-worst','rx-best','rx-avg','rx-radius'].forEach(id => document.getElementById(id).textContent = '—');
            document.getElementById('rx-count').textContent  = '—';
            document.getElementById('rx-skipped').textContent = '';
            document.getElementById('rx-scope').textContent   = '';
            msg.textContent = data.message || 'Tidak ada data redaman di sekitar lokasi ini.';
            msg.classList.remove('hidden');
            return;
        }

        // ── Ringkasan ────────────────────────────────────────────────────────
        const s = data.stats;
        const worstEl = document.getElementById('rx-worst');
        const bestEl  = document.getElementById('rx-best');
        const avgEl   = document.getElementById('rx-avg');
        worstEl.textContent = s.worst.toFixed(2) + ' dBm';
        bestEl.textContent  = s.best.toFixed(2) + ' dBm';
        avgEl.textContent   = s.avg.toFixed(2) + ' dBm';
        worstEl.className   = 'text-lg font-bold font-mono ' + (s.worst >= -26 ? 'text-gray-800' : 'text-red-600');
        bestEl.className    = 'text-lg font-bold font-mono text-gray-800';
        avgEl.className     = 'text-lg font-bold font-mono ' + (s.avg >= -26 ? 'text-gray-800' : 'text-orange-600');

        document.getElementById('rx-count').textContent  = 'dari ' + data.count + ' pelanggan';
        document.getElementById('rx-radius').textContent = fmtDist(data.radius_km);
        document.getElementById('rx-skipped').textContent = data.skipped_no_data
            ? data.skipped_no_data + ' pelanggan dilewati (tanpa data ONU)' : '';
        document.getElementById('rx-scope').textContent =
            '(' + data.count + ' pelanggan terdekat dengan data redaman, dalam radius ' + data.max_km + ' km)';

        // ── Kesimpulan area ──────────────────────────────────────────────────
        let vCls, vTxt;
        if (s.avg < -27 || s.worst < -29) {
            vCls = 'bg-red-50 text-red-700 border border-red-200';
            vTxt = '<i class="fas fa-triangle-exclamation mr-1.5"></i>Redaman area ini TINGGI. Rata-rata ' + s.avg.toFixed(2)
                 + ' dBm. Periksa jalur/ODP/splitter dulu — ONU baru di titik ini berisiko ikut jelek.';
        } else if (s.avg < -25) {
            vCls = 'bg-amber-50 text-amber-700 border border-amber-200';
            vTxt = '<i class="fas fa-circle-exclamation mr-1.5"></i>Redaman area ini mulai tinggi (rata-rata ' + s.avg.toFixed(2)
                 + ' dBm). Masih layak dipasang, tapi sebaiknya jalur diperiksa.';
        } else {
            vCls = 'bg-green-50 text-green-700 border border-green-200';
            vTxt = '<i class="fas fa-circle-check mr-1.5"></i>Redaman area ini sehat (rata-rata ' + s.avg.toFixed(2) + ' dBm).';
        }
        verdict.className  = 'mx-5 mb-4 px-3 py-2.5 rounded-lg text-xs font-medium ' + vCls;
        verdict.innerHTML  = vTxt;
        verdict.classList.remove('hidden');

        // ── Tabel + marker peta ──────────────────────────────────────────────
        data.customers.forEach(c => {
            const tr = document.createElement('tr');
            tr.className = 'hover:bg-gray-50';

            const tdName = document.createElement('td');
            tdName.className = 'px-4 py-2';
            const nm = document.createElement('div');
            nm.className = 'font-semibold text-gray-800 text-sm';
            nm.textContent = c.name;                      // textContent: nama pelanggan tidak dieksekusi sbg HTML
            const sub = document.createElement('div');
            sub.className = 'text-[11px] font-mono text-gray-400';
            sub.textContent = c.customer_id || '';
            tdName.appendChild(nm);
            tdName.appendChild(sub);
            if (c.is_reseller) {
                const b = document.createElement('span');
                b.className = 'inline-block mt-0.5 text-[10px] px-1.5 py-0.5 rounded-full bg-purple-100 text-purple-700';
                b.textContent = 'Reseller';
                tdName.appendChild(b);
            }
            if (c.is_isolir) {
                const b = document.createElement('span');
                b.className = 'inline-block mt-0.5 ml-1 text-[10px] px-1.5 py-0.5 rounded-full bg-red-100 text-red-700';
                b.textContent = 'Isolir';
                tdName.appendChild(b);
            }

            const tdDist = document.createElement('td');
            tdDist.className = 'px-4 py-2 text-center text-xs text-gray-600';
            tdDist.textContent = fmtDist(c.dist_km);

            const tdRx = document.createElement('td');
            tdRx.className = 'px-4 py-2 text-center';
            const badge = document.createElement('span');
            badge.className = 'inline-flex items-center px-2 py-0.5 text-[11px] font-semibold rounded-full font-mono ' + rxClass(c.rx);
            badge.textContent = c.rx.toFixed(2) + ' dBm';
            tdRx.appendChild(badge);

            const tdOlt = document.createElement('td');
            tdOlt.className = 'px-4 py-2';
            const o1 = document.createElement('div');
            o1.className = 'text-xs text-gray-700';
            o1.textContent = c.olt;
            const o2 = document.createElement('div');
            o2.className = 'text-[10px] font-mono text-gray-400';
            o2.textContent = 'Port ' + c.port;
            tdOlt.appendChild(o1); tdOlt.appendChild(o2);

            const tdMap = document.createElement('td');
            tdMap.className = 'px-4 py-2 text-center';
            const a = document.createElement('button');
            a.type = 'button';
            a.className = 'text-xs text-blue-600 hover:underline';
            a.textContent = 'Lihat';
            a.addEventListener('click', () => {
                map.setView([c.lat, c.lng], 18);
                document.getElementById('prospect-map').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
            tdMap.appendChild(a);

            tr.append(tdName, tdDist, tdRx, tdOlt, tdMap);
            tbody.appendChild(tr);

            // Marker pelanggan diwarnai sesuai redaman
            const icon = L.divIcon({
                className: '',
                html: '<div style="width:12px;height:12px;background:' + rxHex(c.rx)
                    + ';border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 2px ' + rxHex(c.rx) + '"></div>',
                iconSize: [12, 12], iconAnchor: [6, 6]
            });
            const mk = L.marker([c.lat, c.lng], { icon }).addTo(map);
            mk.bindPopup('<strong style="font-size:12px"></strong>');
            // Isi popup sebagai text supaya nama pelanggan tidak jadi HTML.
            const pop = document.createElement('div');
            const pn  = document.createElement('strong');
            pn.style.fontSize = '12px';
            pn.textContent = c.name;
            const pd = document.createElement('div');
            pd.style.cssText = 'font-size:11px;color:#6b7280';
            pd.textContent = c.rx.toFixed(2) + ' dBm · ' + fmtDist(c.dist_km) + ' · ' + c.olt + ' Port ' + c.port;
            pop.appendChild(pn); pop.appendChild(pd);
            mk.bindPopup(pop);
            rxMarkers.push(mk);
        });

        // Lingkaran radius area yang disurvei
        rxCircle = L.circle([data.center.lat, data.center.lng], {
            radius: Math.max(data.radius_km * 1000, 30),
            color: '#f59e0b', weight: 1, fillColor: '#f59e0b', fillOpacity: 0.05
        }).addTo(map);
        map.fitBounds(rxCircle.getBounds(), { padding: [40, 40] });

        document.getElementById('rx-section').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } catch (e) {
        const msg = document.getElementById('rx-message');
        document.getElementById('rx-section').classList.remove('hidden');
        msg.textContent = 'Gagal menghubungi server.';
        msg.classList.remove('hidden');
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-signal"></i> Cek Redaman 10 Terdekat';
    }
}

@if($prospect->status === 'pending')
/* ═══════════════ Approve (dipindah dari daftar Calon Pelanggan) ═══════════════
   Gerbang redaman memakai RX_URL yang sama dengan tombol "Cek Redaman 10 Terdekat"
   di atas, jadi tidak ada duplikasi endpoint maupun ambang. */

function openApprove() {
    document.getElementById('modal-approve').classList.remove('hidden');
    checkRxBeforeApprove();
}
function closeApprove() {
    document.getElementById('modal-approve').classList.add('hidden');
}

// Tiga kotak ringkasan: tertinggi / terendah / rata-rata. Semua nilai hasil
// toFixed(), jadi aman disusun lewat innerHTML.
function rxStatsHtml(s, highDbm) {
    const cell = (label, val, warn) =>
        '<div class="rounded-md bg-white border border-gray-200 px-1 py-1 text-center">'
      +   '<div class="text-[9px] text-gray-500 uppercase leading-tight">' + label + '</div>'
      +   '<div class="text-[11px] font-bold font-mono ' + (warn ? 'text-red-600' : 'text-gray-800') + '">'
      +     val.toFixed(2)
      +   '</div>'
      + '</div>';

    return '<div class="text-[10px] text-gray-500 mb-1">Redaman area (dBm) — makin negatif makin tinggi</div>'
         + '<div class="grid grid-cols-3 gap-1.5 mb-2">'
         +   cell('Tertinggi', s.worst, s.worst < highDbm)
         +   cell('Terendah',  s.best,  false)
         +   cell('Rata-rata', s.avg,   s.avg   < highDbm)
         + '</div>';
}

/* Cek redaman saat modal approve dibuka. Kalau jumlah yang redamannya tinggi
   mencapai ambang, tombol Approve dimatikan sampai pernyataan tanggung jawab
   dicentang. Server tetap memeriksa ulang (ProspectCustomerController::approve)
   — ini murni lapisan UX. */
async function checkRxBeforeApprove() {
    const box     = document.getElementById('approve-rx');
    const ackWrap = document.getElementById('approve-rx-ack-wrap');
    const ack     = document.getElementById('approve-rx-ack');
    const submit  = document.getElementById('approve-submit');

    ack.checked = false;
    ackWrap.classList.add('hidden');
    ackWrap.classList.remove('flex');
    submit.disabled = false;
    box.className   = 'rounded-lg px-3 py-2.5 text-xs bg-gray-50 text-gray-500';
    box.textContent = 'Mengecek redaman pelanggan terdekat…';
    box.classList.remove('hidden');

    try {
        const res  = await fetch(RX_URL, { headers: { 'Accept': 'application/json' } });
        const data = await res.json();

        if (!data.ok) {
            // Mis. koordinat belum diatur → tidak ada dasar menilai, approve tidak dihalangi.
            box.className   = 'rounded-lg px-3 py-2.5 text-xs bg-gray-50 text-gray-500';
            box.textContent = (data.message || 'Redaman tidak bisa dicek.') + ' Approve tetap bisa dilanjutkan.';
            return;
        }
        if (!data.count) {
            box.className   = 'rounded-lg px-3 py-2.5 text-xs bg-gray-50 text-gray-500';
            box.textContent = data.message || 'Belum ada data redaman di sekitar lokasi ini.';
            return;
        }

        let pesan;
        if (data.blocked) {
            box.className = 'rounded-lg px-3 py-2.5 text-xs bg-red-50 text-red-700 border border-red-200';
            pesan = 'Redaman area tinggi. ' + data.high_count + ' dari ' + data.count
                  + ' pelanggan terdekat di bawah ' + data.high_dbm + ' dBm'
                  + ' (ambang blokir: ' + data.block_count + ').';
            ackWrap.classList.remove('hidden');
            ackWrap.classList.add('flex');
            submit.disabled = true;
        } else if (data.high_count > 0) {
            box.className = 'rounded-lg px-3 py-2.5 text-xs bg-amber-50 text-amber-700 border border-amber-200';
            pesan = data.high_count + ' dari ' + data.count + ' pelanggan terdekat redamannya tinggi'
                  + ' (di bawah ' + data.high_dbm + ' dBm).';
        } else {
            box.className = 'rounded-lg px-3 py-2.5 text-xs bg-green-50 text-green-700 border border-green-200';
            pesan = 'Redaman area sehat, dari ' + data.count + ' pelanggan terdekat.';
        }

        box.innerHTML = rxStatsHtml(data.stats, data.high_dbm);
        const p = document.createElement('div');
        p.className = 'leading-snug';
        p.textContent = pesan;
        box.appendChild(p);
    } catch (e) {
        // Gagal cek ≠ area jelek. Jangan halangi approve, cukup beri tahu.
        box.className   = 'rounded-lg px-3 py-2.5 text-xs bg-gray-50 text-gray-500';
        box.textContent = 'Gagal mengecek redaman. Approve tetap bisa dilanjutkan.';
    }
}

document.addEventListener('change', e => {
    if (e.target && e.target.id === 'approve-rx-ack') {
        document.getElementById('approve-submit').disabled = !e.target.checked;
    }
});
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeApprove();
});
@endif
</script>
@endsection
