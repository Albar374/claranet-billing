@extends('layouts.app')
@section('title', 'Pencairan Dana')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Pencairan Dana</span>
@endsection

@section('content')
<div class="space-y-4">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Pencairan Dana</h1>
            <p class="text-gray-500 text-sm mt-1">Daftar permintaan pencairan dari semua reseller.</p>
        </div>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    {{-- Ringkasan — 5 card 1 baris di desktop, 2 kolom di mobile --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5">
        <div class="bg-white rounded-xl border border-gray-200 px-3 py-2.5">
            <p class="text-[11px] text-gray-400 mb-0.5">Total</p>
            <p class="text-lg font-bold text-gray-800 leading-tight">{{ $stats['total'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-amber-200 px-3 py-2.5">
            <p class="text-[11px] text-amber-500 mb-0.5">Menunggu</p>
            <p class="text-lg font-bold text-amber-700 leading-tight">{{ $stats['pending'] }}</p>
        </div>
        <div class="bg-white rounded-xl border border-blue-200 px-3 py-2.5">
            <p class="text-[11px] text-blue-500 mb-0.5">Di Proses</p>
            <p class="text-lg font-bold text-blue-700 leading-tight">{{ $stats['processing'] ?? 0 }}</p>
        </div>
        <div class="bg-white rounded-xl border border-emerald-200 px-3 py-2.5">
            <p class="text-[11px] text-emerald-500 mb-0.5">Selesai</p>
            <p class="text-lg font-bold text-emerald-700 leading-tight">{{ $stats['completed'] ?? 0 }}</p>
        </div>
        <div class="bg-white rounded-xl border border-red-200 px-3 py-2.5">
            <p class="text-[11px] text-red-500 mb-0.5">Ditolak</p>
            <p class="text-lg font-bold text-red-700 leading-tight">{{ $stats['rejected'] }}</p>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" action="{{ route('kemitraan.pencairan') }}" class="bg-white rounded-xl border border-gray-200 p-3 flex items-center gap-2 flex-wrap">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama reseller…"
               class="flex-1 min-w-[200px] px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        <select name="status" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Status</option>
            <option value="pending"    @selected(request('status')==='pending')>Menunggu</option>
            <option value="processing" @selected(request('status')==='processing')>Di Proses</option>
            <option value="completed"  @selected(request('status')==='completed')>Selesai</option>
            <option value="rejected"   @selected(request('status')==='rejected')>Ditolak</option>
        </select>
        <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter mr-1"></i> Filter</button>
        @if(request('q') || request('status'))
        <a href="{{ route('kemitraan.pencairan') }}" class="px-3 py-2 text-gray-500 text-sm hover:text-gray-700"><i class="fas fa-times mr-1"></i> Reset</a>
        @endif
    </form>

    {{-- Tabel --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        @if($withdrawals->isEmpty())
        <div class="py-16 text-center">
            <i class="fas fa-money-bill-transfer text-4xl text-gray-200 mb-3 block"></i>
            <p class="text-gray-400 text-sm">Belum ada permintaan pencairan.</p>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Tanggal</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Reseller</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Nominal</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Status</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Progres Dokumen</th>
                        <th class="text-center px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Bukti</th>
                        <th class="text-center px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($withdrawals as $wd)
                    @php
                        $suratUrl     = route('kemitraan.pencairan.surat', $wd);
                        $suratPdfUrl  = route('kemitraan.pencairan.surat.pdf', $wd);
                        $kwitansiUrl  = $wd->status === 'completed' ? route('kemitraan.pencairan.kwitansi',     $wd) : '';
                        $kwitansiPdf  = $wd->status === 'completed' ? route('kemitraan.pencairan.kwitansi.pdf', $wd) : '';
                        $proofUrl     = $wd->proof_image ? asset('storage/' . $wd->proof_image) : '';
                        $resellerName = $wd->reseller->name ?? '—';
                    @endphp
                    <tr id="wd-{{ $wd->id }}" class="hover:bg-gray-50 transition-colors {{ request('focus') == $wd->id ? 'bg-amber-50 ring-2 ring-amber-300' : '' }}">
                        <td class="px-4 py-3 text-gray-700 whitespace-nowrap">
                            {{ $wd->created_at->format('d M Y') }}
                            <div class="text-xs text-gray-400">{{ $wd->created_at->format('H:i') }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-800">{{ $resellerName }}</div>
                            @if($wd->reseller && $wd->reseller->owner_name)
                            <div class="text-xs text-gray-500">{{ $wd->reseller->owner_name }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            {{-- Net (yang diterima reseller) tampil utama --}}
                            <div class="font-mono font-bold text-green-700">Rp {{ number_format($wd->net_amount ?: $wd->amount, 0, ',', '.') }}</div>
                            <div class="text-[10px] text-gray-400 leading-tight">diterima reseller</div>
                            @if($wd->pph21_amount > 0)
                            <div class="text-xs text-gray-500 mt-1 font-mono">Gross: Rp {{ number_format($wd->amount, 0, ',', '.') }}</div>
                            <div class="text-xs text-purple-600 font-mono">PPh 21: Rp {{ number_format($wd->pph21_amount, 0, ',', '.') }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @if($wd->status === 'completed')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">
                                    <i class="fas fa-check-circle text-[10px]"></i> Selesai
                                </span>
                            @elseif($wd->status === 'processing')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-700">
                                    <i class="fas fa-spinner text-[10px]"></i> Di Proses
                                </span>
                            @elseif($wd->status === 'rejected')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                                    <i class="fas fa-times-circle text-[10px]"></i> Ditolak
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-700">
                                    <i class="fas fa-clock text-[10px]"></i> Menunggu
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                @if($wd->surat_signed_file)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-blue-100 text-blue-700 rounded text-[11px]" title="Reseller sudah upload surat ditandatangani"><i class="fas fa-file-signature text-[9px]"></i> Surat ✓</span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-gray-100 text-gray-500 rounded text-[11px]" title="Reseller belum upload surat ditandatangani"><i class="fas fa-file text-[9px]"></i> Surat</span>
                                @endif
                                @if($wd->status === 'completed')
                                    @if($wd->kwitansi_admin_file)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-purple-100 text-purple-700 rounded text-[11px]" title="Admin sudah upload kwitansi"><i class="fas fa-stamp text-[9px]"></i> Kw.Admin ✓</span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-gray-100 text-gray-500 rounded text-[11px]" title="Admin belum upload kwitansi"><i class="fas fa-stamp text-[9px]"></i> Kw.Admin</span>
                                    @endif
                                    @if($wd->kwitansi_signed_file)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-emerald-100 text-emerald-700 rounded text-[11px]" title="Reseller sudah upload kwitansi final — selesai"><i class="fas fa-check-double text-[9px]"></i> Final ✓</span>
                                    @endif
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($proofUrl)
                            <button type="button"
                                    onclick="event.stopPropagation(); openPreview('{{ $proofUrl }}', 'Bukti Transfer', 'image')"
                                    style="background:#f0fdf4;border:1px solid #bbf7d0;color:#15803d;border-radius:8px;padding:5px 10px;font-size:12px;cursor:pointer;display:inline-flex;align-items:center;gap:5px;white-space:nowrap">
                                <i class="fas fa-image" style="pointer-events:none;font-size:11px"></i> Lihat
                            </button>
                            @else
                            <span class="text-gray-300 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <button type="button"
                                    onclick="wdMenu(this, event)"
                                    data-id="{{ $wd->id }}"
                                    data-status="{{ $wd->status }}"
                                    data-amount="{{ number_format($wd->net_amount ?: $wd->amount, 0, ',', '.') }}"
                                    data-amount-gross="{{ number_format($wd->amount, 0, ',', '.') }}"
                                    data-pph21="{{ number_format($wd->pph21_amount, 0, ',', '.') }}"
                                    data-reseller="{{ $resellerName }}"
                                    data-surat="{{ $suratUrl }}"
                                    data-surat-pdf="{{ $suratPdfUrl }}"
                                    data-surat-signed="{{ $wd->surat_signed_file ? '1' : '' }}"
                                    data-kwitansi="{{ $kwitansiUrl }}"
                                    data-kwitansi-pdf="{{ $kwitansiPdf }}"
                                    data-kwitansi-admin="{{ $wd->kwitansi_admin_file ? '1' : '' }}"
                                    data-kwitansi-signed="{{ $wd->kwitansi_signed_file ? '1' : '' }}"
                                    data-upload-kwitansi-url="{{ route('kemitraan.pencairan.kwitansi.upload', $wd) }}"
                                    data-process-url="{{ route('kemitraan.pencairan.process', $wd) }}"
                                    data-approve-url="{{ route('kemitraan.pencairan.approve', $wd) }}"
                                    data-reject-url="{{ route('kemitraan.pencairan.reject', $wd) }}"
                                    data-destroy-url="{{ route('kemitraan.pencairan.destroy', $wd) }}"
                                    data-reseller-name="{{ $resellerName }}"
                                    style="width:32px;height:32px;border-radius:50%;background:#eff6ff;border:none;cursor:pointer;color:#2563eb;display:inline-flex;align-items:center;justify-content:center">
                                <i class="fas fa-ellipsis-v" style="pointer-events:none"></i>
                            </button>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($withdrawals->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $withdrawals->links() }}
        </div>
        @endif
        @endif
    </div>

</div>

{{-- Form Hapus (tersembunyi) --}}
<form id="destroyForm" method="POST" action="" style="display:none">
    @csrf @method('DELETE')
</form>

{{-- Modal Approve (Selesaikan Pencairan + Upload Bukti) --}}
<div id="approveModal" style="display:none;position:fixed;inset:0;z-index:2147483645;background:rgba(0,0,0,.5);align-items:center;justify-content:center;padding:20px">
    <form id="approveForm" method="POST" action="" enctype="multipart/form-data"
          style="background:#fff;border-radius:14px;max-width:480px;width:100%;padding:24px;box-shadow:0 20px 60px rgba(0,0,0,.5)">
        @csrf
        <h3 style="margin:0 0 6px;font-size:18px;font-weight:600;color:#111827">Selesaikan Pencairan</h3>
        <p id="approveInfo" style="margin:0 0 16px;font-size:13px;color:#6b7280"></p>
        <div style="margin-bottom:14px">
            <label style="display:block;font-size:12px;color:#6b7280;margin-bottom:4px;font-weight:500">Bukti Pembayaran (gambar atau PDF, opsional)</label>
            <input type="file" name="proof_image" accept="image/*,application/pdf"
                   style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;font-size:13px">
            <p style="margin:4px 0 0;font-size:11px;color:#9ca3af">Format: JPG / PNG / WEBP / PDF. Max 10MB.</p>
        </div>
        <div style="margin-bottom:18px">
            <label style="display:block;font-size:12px;color:#6b7280;margin-bottom:4px;font-weight:500">Catatan (opsional)</label>
            <textarea name="notes" rows="2" maxlength="500"
                      style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:8px;font-size:13px;font-family:inherit"></textarea>
        </div>
        <div style="display:flex;justify-content:flex-end;gap:8px">
            <button type="button" onclick="closeApprove()" style="padding:8px 16px;background:#f3f4f6;border:none;border-radius:8px;cursor:pointer;font-size:13px;color:#374151">Batal</button>
            <button type="submit" style="padding:8px 16px;background:#059669;border:none;border-radius:8px;cursor:pointer;font-size:13px;color:#fff;font-weight:500"><i class="fas fa-check-double mr-1"></i> Selesaikan</button>
        </div>
    </form>
</div>

{{-- Form hidden: Proses Pencairan (POST tanpa modal) --}}
<form id="processForm" method="POST" action="" style="display:none">
    @csrf
</form>

{{-- Modal Reject --}}
<div id="rejectModal" style="display:none;position:fixed;inset:0;z-index:2147483645;background:rgba(0,0,0,.5);align-items:center;justify-content:center;padding:20px">
    <form id="rejectForm" method="POST" action=""
          style="background:#fff;border-radius:14px;max-width:480px;width:100%;padding:24px;box-shadow:0 20px 60px rgba(0,0,0,.5)">
        @csrf
        <h3 style="margin:0 0 6px;font-size:18px;font-weight:600;color:#111827">Tolak Pencairan</h3>
        <p id="rejectInfo" style="margin:0 0 16px;font-size:13px;color:#6b7280"></p>
        <div style="margin-bottom:18px">
            <label style="display:block;font-size:12px;color:#6b7280;margin-bottom:4px;font-weight:500">Alasan (opsional)</label>
            <textarea name="notes" rows="3" maxlength="500" placeholder="Mis. data rekening tidak valid…"
                      style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:8px;font-size:13px;font-family:inherit"></textarea>
        </div>
        <div style="display:flex;justify-content:flex-end;gap:8px">
            <button type="button" onclick="closeReject()" style="padding:8px 16px;background:#f3f4f6;border:none;border-radius:8px;cursor:pointer;font-size:13px;color:#374151">Batal</button>
            <button type="submit" style="padding:8px 16px;background:#dc2626;border:none;border-radius:8px;cursor:pointer;font-size:13px;color:#fff;font-weight:500"><i class="fas fa-times mr-1"></i> Tolak</button>
        </div>
    </form>
</div>

{{-- Modal Upload Kwitansi Admin --}}
<div id="uploadKwitansiModal" style="display:none;position:fixed;inset:0;z-index:2147483645;background:rgba(0,0,0,.5);align-items:center;justify-content:center;padding:20px">
    <form id="uploadKwitansiForm" method="POST" action="" enctype="multipart/form-data"
          style="background:#fff;border-radius:14px;max-width:480px;width:100%;padding:24px;box-shadow:0 20px 60px rgba(0,0,0,.5)">
        @csrf
        <h3 style="margin:0 0 6px;font-size:18px;font-weight:600;color:#111827">Upload Kwitansi (Ditandatangani Admin)</h3>
        <p style="margin:0 0 16px;font-size:13px;color:#6b7280">Upload file PDF kwitansi yang sudah ditandatangani admin. Reseller akan dapat mengunduh & menandatanganinya kembali.</p>
        <div style="margin-bottom:18px">
            <label style="display:block;font-size:12px;color:#6b7280;margin-bottom:4px;font-weight:500">File Kwitansi (PDF, max 5MB)</label>
            <input type="file" name="kwitansi_file" accept="application/pdf" required
                   style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;font-size:13px">
        </div>
        <div style="display:flex;justify-content:flex-end;gap:8px">
            <button type="button" onclick="closeUploadKwitansi()" style="padding:8px 16px;background:#f3f4f6;border:none;border-radius:8px;cursor:pointer;font-size:13px;color:#374151">Batal</button>
            <button type="submit" style="padding:8px 16px;background:#2563eb;border:none;border-radius:8px;cursor:pointer;font-size:13px;color:#fff;font-weight:500"><i class="fas fa-upload mr-1"></i> Upload</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
// ── Auto-scroll & highlight saat dibuka dari notifikasi (?focus=ID) ────────
(function() {
    var params = new URLSearchParams(window.location.search);
    var focusId = params.get('focus');
    if (!focusId) return;
    var el = document.getElementById('wd-' + focusId);
    if (!el) return;
    setTimeout(function() {
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        el.classList.add('animate-pulse');
        setTimeout(function() { el.classList.remove('animate-pulse'); }, 2500);
    }, 200);
})();

// ── Preview Modal ─────────────────────────────────────────────────────────
var _previewModal = document.createElement('div');
_previewModal.style.cssText = 'display:none;position:fixed;top:0;left:0;right:0;bottom:0;z-index:2147483647;background:rgba(0,0,0,.75);padding:20px;box-sizing:border-box';
_previewModal.innerHTML =
    '<div style="background:#111827;border-radius:14px;max-width:980px;width:100%;height:100%;max-height:calc(100vh - 40px);margin:0 auto;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.6);border:1px solid #374151">' +
        '<div style="display:flex;align-items:center;gap:8px;padding:12px 16px;background:#1f2937;border-bottom:1px solid #374151;flex-shrink:0">' +
            '<i class="fas fa-file-alt" style="color:#60a5fa;font-size:14px;flex-shrink:0"></i>' +
            '<span id="_pvTitle" style="flex:1;font-weight:600;font-size:15px;color:#f3f4f6;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></span>' +
            '<a id="_pvNewTab" href="#" target="_blank" style="display:inline-flex;align-items:center;gap:5px;padding:7px 14px;background:#2563eb;color:#fff;border-radius:8px;font-size:13px;font-weight:500;text-decoration:none;white-space:nowrap;flex-shrink:0">' +
                '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>' +
                'Buka Tab Baru' +
            '</a>' +
            '<button onclick="wdClosePreview()" style="display:inline-flex;align-items:center;gap:5px;padding:7px 14px;background:#dc2626;color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:500;cursor:pointer;white-space:nowrap;flex-shrink:0">' +
                '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>' +
                'Tutup' +
            '</button>' +
        '</div>' +
        '<div id="_pvBody" style="flex:1;min-height:0;overflow:auto;display:flex;align-items:center;justify-content:center;background:#1f2937"></div>' +
    '</div>';
document.body.appendChild(_previewModal);
_previewModal.addEventListener('click', function(e){ if(e.target===_previewModal) wdClosePreview(); });

function openPreview(url, title, type) {
    document.getElementById('_pvTitle').textContent = title;
    document.getElementById('_pvNewTab').href = url;
    var body = document.getElementById('_pvBody');
    body.innerHTML = type === 'image'
        ? '<img src="'+url+'" style="max-width:100%;max-height:100%;object-fit:contain;padding:20px" alt="'+title+'">'
        : '<iframe src="'+url+'" style="width:100%;height:100%;border:none;background:#fff;border-radius:8px;margin:12px"></iframe>';
    _previewModal.style.display = 'block';
    document.body.style.overflow = 'hidden';
    wdCloseDropdown();
}
function wdClosePreview() {
    _previewModal.style.display = 'none';
    document.getElementById('_pvBody').innerHTML = '';
    document.body.style.overflow = '';
}

// ── Dropdown 3-titik ──────────────────────────────────────────────────────
var _wdDrop = document.createElement('div');
_wdDrop.style.cssText = 'display:none;position:fixed;z-index:2147483646;background:#1f2937;border:1px solid #374151;border-radius:12px;box-shadow:0 8px 30px rgba(0,0,0,.5);min-width:240px;padding:4px 0';
document.body.appendChild(_wdDrop);

function wdCloseDropdown() { _wdDrop.style.display = 'none'; }

function wdMenu(btn, evt) {
    if (evt) evt.stopPropagation();
    var d = btn.dataset;
    _wdDrop.innerHTML = '';

    // Preview surat
    var suratLabel = d.suratSigned ? 'Preview Surat (Ditandatangani)' : 'Preview Surat';
    _wdDrop.appendChild(_wdItem('button', 'fas fa-file-alt', d.suratSigned ? '#60a5fa' : '#9ca3af', suratLabel,
        function(){ openPreview(d.surat, 'Surat Pengajuan Pencairan', 'frame'); }));
    _wdDrop.appendChild(_wdItem('a', 'fas fa-file-pdf', '#f87171', 'Download PDF Surat', null, d.suratPdf));

    if (d.status === 'pending') {
        var sep1 = document.createElement('div');
        sep1.style.cssText = 'height:1px;background:#374151;margin:4px 8px';
        _wdDrop.appendChild(sep1);
        _wdDrop.appendChild(_wdItem('button', 'fas fa-spinner', '#60a5fa', 'Proses Pencairan',
            function(){ confirmProcess(d.processUrl, d.reseller, d.amount); }));
        _wdDrop.appendChild(_wdItem('button', 'fas fa-times', '#f87171', 'Tolak Pencairan',
            function(){ openReject(d.rejectUrl, d.reseller, d.amount); }));
    }

    if (d.status === 'processing') {
        var sepProc = document.createElement('div');
        sepProc.style.cssText = 'height:1px;background:#374151;margin:4px 8px';
        _wdDrop.appendChild(sepProc);
        _wdDrop.appendChild(_wdItem('button', 'fas fa-check-double', '#34d399', 'Selesaikan + Upload Bukti',
            function(){ openApprove(d.approveUrl, d.reseller, d.amount); }));
        _wdDrop.appendChild(_wdItem('button', 'fas fa-times', '#f87171', 'Tolak Pencairan',
            function(){ openReject(d.rejectUrl, d.reseller, d.amount); }));
    }

    if (d.status === 'completed') {
        var sep2 = document.createElement('div');
        sep2.style.cssText = 'height:1px;background:#374151;margin:4px 8px';
        _wdDrop.appendChild(sep2);

        var kwitansiLabel = d.kwitansiSigned ? 'Preview Kwitansi (Final)' : (d.kwitansiAdmin ? 'Preview Kwitansi (Admin)' : 'Preview Kwitansi (Generate)');
        _wdDrop.appendChild(_wdItem('button', 'fas fa-receipt', '#4ade80', kwitansiLabel,
            function(){ openPreview(d.kwitansi, 'Kwitansi Pencairan', 'frame'); }));
        _wdDrop.appendChild(_wdItem('a', 'fas fa-file-pdf', '#4ade80', 'Download PDF Kwitansi', null, d.kwitansiPdf));
        _wdDrop.appendChild(_wdItem('button', 'fas fa-upload', '#a78bfa', d.kwitansiAdmin ? 'Ganti Kwitansi (Admin)' : 'Upload Kwitansi (Admin)',
            function(){ openUploadKwitansi(d.uploadKwitansiUrl); }));
    }

    // Pencairan yang SUDAH SELESAI tidak boleh dihapus (dana sudah dibayar) → sembunyikan opsi.
    if (d.status !== 'completed') {
        var sepDel = document.createElement('div');
        sepDel.style.cssText = 'height:1px;background:#374151;margin:4px 8px';
        _wdDrop.appendChild(sepDel);
        _wdDrop.appendChild(_wdItem('button', 'fas fa-trash', '#f87171', 'Hapus Request',
            function(){ confirmDestroy(d.destroyUrl, d.resellerName, d.amount); }));
    }

    _wdDrop.style.visibility = 'hidden';
    _wdDrop.style.display    = 'block';
    var dh = _wdDrop.offsetHeight, dw = _wdDrop.offsetWidth;
    _wdDrop.style.visibility = 'visible';
    var r  = btn.getBoundingClientRect();
    var top  = (window.innerHeight - r.bottom >= dh + 8) ? r.bottom + 4 : r.top - dh - 4;
    var left = Math.max(8, Math.min(r.right - dw, window.innerWidth - dw - 8));
    _wdDrop.style.top  = top  + 'px';
    _wdDrop.style.left = left + 'px';
}

function _wdItem(tag, icon, iconColor, label, clickFn, href) {
    var el = document.createElement(tag);
    if (tag === 'a') { el.href = href; } else { el.type = 'button'; }
    el.style.cssText = 'display:flex;align-items:center;gap:10px;width:calc(100% - 8px);padding:8px 16px;margin:1px 4px;box-sizing:border-box;background:none;border:none;cursor:pointer;color:#f3f4f6;font-size:14px;border-radius:8px;text-decoration:none;text-align:left';
    el.innerHTML = '<i class="'+icon+'" style="width:16px;text-align:center;flex-shrink:0;color:'+iconColor+'"></i><span>'+label+'</span>';
    el.onmouseenter = function(){ el.style.background = '#374151'; };
    el.onmouseleave = function(){ el.style.background = 'none'; };
    if (clickFn) {
        el.onclick = function(e){ e.stopPropagation(); wdCloseDropdown(); clickFn(); };
    } else {
        el.onclick = function(e){ e.stopPropagation(); setTimeout(wdCloseDropdown, 80); };
    }
    return el;
}

document.addEventListener('click', function(e){ if (!_wdDrop.contains(e.target)) wdCloseDropdown(); });
document.addEventListener('keydown', function(e){ if (e.key === 'Escape') { wdCloseDropdown(); wdClosePreview(); closeApprove(); closeReject(); closeUploadKwitansi(); } });
window.addEventListener('scroll', wdCloseDropdown, true);

// ── Approve / Reject / Upload Modals ──────────────────────────────────────
function openApprove(url, reseller, amount) {
    var f = document.getElementById('approveForm');
    f.action = url;
    f.reset();
    document.getElementById('approveInfo').textContent = reseller + ' — Rp ' + amount;
    var m = document.getElementById('approveModal');
    m.style.display = 'flex';
}
function closeApprove() { document.getElementById('approveModal').style.display = 'none'; }

function openReject(url, reseller, amount) {
    var f = document.getElementById('rejectForm');
    f.action = url;
    f.reset();
    document.getElementById('rejectInfo').textContent = reseller + ' — Rp ' + amount;
    document.getElementById('rejectModal').style.display = 'flex';
}
function closeReject() { document.getElementById('rejectModal').style.display = 'none'; }

function openUploadKwitansi(url) {
    var f = document.getElementById('uploadKwitansiForm');
    f.action = url;
    f.reset();
    document.getElementById('uploadKwitansiModal').style.display = 'flex';
}
function closeUploadKwitansi() { document.getElementById('uploadKwitansiModal').style.display = 'none'; }

// klik backdrop modal → tutup
['approveModal','rejectModal','uploadKwitansiModal'].forEach(function(id){
    var el = document.getElementById(id);
    if (el) el.addEventListener('click', function(e){ if(e.target===el) el.style.display='none'; });
});

function confirmDestroy(url, reseller, amount) {
    confirmDialog('Hapus request pencairan ' + reseller + ' — Rp ' + amount + '?\n\nData akan dihapus permanen dan tidak bisa dikembalikan.', function () {
        var f = document.getElementById('destroyForm');
        f.action = url;
        f.submit();
    }, 'Ya, Hapus');
}

function confirmProcess(url, reseller, amount) {
    confirmDialog('Proses pencairan ' + reseller + ' — Rp ' + amount + '?\n\nReseller TIDAK BISA membatalkan / mengedit pencairan ini lagi setelah diproses.', function () {
        var f = document.getElementById('processForm');
        f.action = url;
        f.submit();
    }, 'Ya, Proses');
}
</script>
@endpush
