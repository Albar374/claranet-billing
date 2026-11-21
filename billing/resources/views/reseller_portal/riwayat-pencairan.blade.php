@extends('layouts.reseller-portal')
@section('title', 'Riwayat Pencairan')
@section('header', 'Riwayat Pencairan')

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between gap-4 flex-wrap">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Riwayat Pencairan</h1>
            <p class="text-gray-500 text-sm mt-1">Semua pengajuan pencairan dan statusnya.</p>
        </div>
        <a href="{{ route('reseller.saldo') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Ajukan Pencairan
        </a>
    </div>

    {{-- Card total dana dicairkan --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4">
            <p class="text-xs text-emerald-600 font-medium mb-1"><i class="fas fa-money-bill-transfer mr-1"></i>Total Dana Dicairkan</p>
            <p class="text-lg font-bold font-mono text-emerald-700">Rp {{ number_format($totalDicairkan, 0, ',', '.') }}</p>
            <p class="text-[10px] text-emerald-500 mt-0.5">Akumulasi seluruh pencairan disetujui (setelah PPh 21)</p>
        </div>
        <div class="bg-gray-50 border border-gray-200 rounded-xl p-4">
            <p class="text-xs text-gray-500 font-medium mb-1"><i class="fas fa-list-check mr-1"></i>Total Pengajuan</p>
            <p class="text-lg font-bold font-mono text-gray-700">{{ $withdrawals->total() }}</p>
            <p class="text-[10px] text-gray-400 mt-0.5">Semua status dalam filter ini</p>
        </div>
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4">
            <p class="text-xs text-amber-600 font-medium mb-1"><i class="fas fa-clock mr-1"></i>Dalam Proses</p>
            <p class="text-lg font-bold font-mono text-amber-700">
                {{ $withdrawals->getCollection()->where('status','pending')->count() }}
            </p>
            <p class="text-[10px] text-amber-500 mt-0.5">Menunggu persetujuan admin (halaman ini)</p>
        </div>
    </div>

    {{-- Filter --}}
    <div class="flex items-center gap-2 flex-wrap justify-between">
        <div class="flex items-center gap-2 flex-wrap">
            @foreach([''=>'Semua','pending'=>'Menunggu','processing'=>'Di Proses','completed'=>'Selesai','rejected'=>'Ditolak'] as $val=>$lbl)
            <a href="{{ route('reseller.withdrawals', array_filter(['status'=>$val, 'per_page'=>$perPage !== 10 ? $perPage : null])) }}"
               class="px-3 py-1.5 text-sm rounded-full border transition-colors
                      {{ request('status')===$val ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-600 border-gray-300 hover:border-blue-400 hover:text-blue-600' }}">
                {{ $lbl }}
            </a>
            @endforeach
        </div>
        <div class="flex items-center gap-2">
            <label class="text-xs text-gray-500 font-medium">Tampilkan</label>
            <select onchange="window.location.href=updateQs('per_page', this.value)"
                    class="px-2.5 py-1.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-300 bg-white">
                @foreach([10, 20, 30, 50] as $opt)
                    <option value="{{ $opt }}" @selected($perPage === $opt)>{{ $opt }} data</option>
                @endforeach
            </select>
        </div>
    </div>
    <script>
    function updateQs(key, val) {
        var u = new URL(window.location.href);
        u.searchParams.set(key, val);
        u.searchParams.delete('page');
        return u.toString();
    }
    </script>

    {{-- Tabel --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        @if($withdrawals->isEmpty())
        <div class="py-16 text-center">
            <i class="fas fa-clock-rotate-left text-4xl text-gray-200 mb-3 block"></i>
            <p class="text-gray-400 text-sm">Belum ada riwayat pencairan.</p>
            <a href="{{ route('reseller.saldo') }}" class="mt-3 inline-flex items-center gap-1.5 text-blue-600 text-sm hover:underline">
                <i class="fas fa-plus text-xs"></i> Ajukan pencairan pertama Anda
            </a>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Tanggal</th>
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
                        $suratUrl     = route('reseller.saldo.surat',     $wd);
                        $suratPdfUrl  = route('reseller.saldo.surat.pdf', $wd);
                        $kwitansiUrl  = $wd->status === 'completed' ? route('reseller.saldo.kwitansi',     $wd) : '';
                        $kwitansiPdf  = $wd->status === 'completed' ? route('reseller.saldo.kwitansi.pdf', $wd) : '';
                        $proofUrl     = $wd->proof_image ? asset('storage/' . $wd->proof_image) : '';
                        $uploadSurat    = route('reseller.saldo.surat.upload', $wd);
                        $uploadKwitansi = route('reseller.saldo.kwitansi.upload', $wd);
                    @endphp
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3 text-gray-700 whitespace-nowrap">
                            {{ $wd->created_at->format('d M Y') }}
                            <div class="text-xs text-gray-400">{{ $wd->created_at->format('H:i') }}</div>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            {{-- Net (yang diterima reseller) tampil utama --}}
                            <span class="font-mono font-bold text-green-700 text-base">Rp {{ number_format($wd->net_amount ?: $wd->amount, 0, ',', '.') }}</span>
                            <div class="text-[10px] text-gray-400 leading-tight">diterima</div>
                            @if($wd->pph21_amount > 0)
                            <div class="text-xs text-gray-500 mt-1 font-mono">
                                Gross: Rp {{ number_format($wd->amount, 0, ',', '.') }}
                            </div>
                            <div class="text-xs text-purple-600 font-mono">
                                PPh 21: Rp {{ number_format($wd->pph21_amount, 0, ',', '.') }}
                            </div>
                            @endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @if($wd->status === 'completed')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">
                                    <i class="fas fa-check-circle text-[10px]"></i> Selesai
                                </span>
                                @if($wd->approved_at)
                                <div class="text-xs text-gray-400 mt-0.5">{{ $wd->approved_at->format('d M Y') }}</div>
                                @endif
                            @elseif($wd->status === 'processing')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-700">
                                    <i class="fas fa-spinner text-[10px]"></i> Di Proses
                                </span>
                                <div class="text-[10px] text-gray-400 mt-0.5">Tidak bisa dibatalkan</div>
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
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-blue-100 text-blue-700 rounded text-[11px]" title="Surat ditandatangani sudah diunggah"><i class="fas fa-file-signature text-[9px]"></i> Surat ✓</span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-amber-100 text-amber-700 rounded text-[11px]" title="Unggah surat yang sudah ditandatangani"><i class="fas fa-file text-[9px]"></i> Surat?</span>
                                @endif
                                @if($wd->status === 'completed')
                                    @if($wd->kwitansi_admin_file)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-purple-100 text-purple-700 rounded text-[11px]" title="Admin sudah unggah kwitansi - silakan download & tandatangan"><i class="fas fa-stamp text-[9px]"></i> Kw.Admin ✓</span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-gray-100 text-gray-500 rounded text-[11px]" title="Menunggu admin unggah kwitansi"><i class="fas fa-stamp text-[9px]"></i> Kw.Admin</span>
                                    @endif
                                    @if($wd->kwitansi_signed_file)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-emerald-100 text-emerald-700 rounded text-[11px]" title="Selesai - kwitansi final sudah diunggah"><i class="fas fa-check-double text-[9px]"></i> Selesai</span>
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
                                    data-status="{{ $wd->status }}"
                                    data-surat="{{ $suratUrl }}"
                                    data-surat-pdf="{{ $suratPdfUrl }}"
                                    data-surat-signed="{{ $wd->surat_signed_file ? '1' : '' }}"
                                    data-upload-surat-url="{{ $uploadSurat }}"
                                    data-kwitansi="{{ $kwitansiUrl }}"
                                    data-kwitansi-pdf="{{ $kwitansiPdf }}"
                                    data-kwitansi-admin="{{ $wd->kwitansi_admin_file ? '1' : '' }}"
                                    data-kwitansi-signed="{{ $wd->kwitansi_signed_file ? '1' : '' }}"
                                    data-upload-kwitansi-url="{{ $uploadKwitansi }}"
                                    data-cancel-url="{{ $wd->status === 'pending' ? route('reseller.saldo.cancel', $wd) : '' }}"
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

{{-- Hidden form untuk Batalkan Pencairan --}}
<form id="cancelWdForm" method="POST" action="" style="display:none">
    @csrf
    @method('DELETE')
</form>

{{-- Modal Upload Surat --}}
<div id="uploadSuratModal" style="display:none;position:fixed;inset:0;z-index:2147483645;background:rgba(0,0,0,.5);align-items:center;justify-content:center;padding:20px">
    <form id="uploadSuratForm" method="POST" action="" enctype="multipart/form-data"
          style="background:#fff;border-radius:14px;max-width:480px;width:100%;padding:24px;box-shadow:0 20px 60px rgba(0,0,0,.5)">
        @csrf
        <h3 style="margin:0 0 6px;font-size:18px;font-weight:600;color:#111827">Upload Surat Pengajuan Ditandatangani</h3>
        <p style="margin:0 0 16px;font-size:13px;color:#6b7280">Cetak surat pengajuan, tandatangani, scan/foto kembali jadi PDF lalu unggah di sini.</p>
        <div style="margin-bottom:18px">
            <label style="display:block;font-size:12px;color:#6b7280;margin-bottom:4px;font-weight:500">File Surat (PDF, max 5MB)</label>
            <input type="file" name="surat_file" accept="application/pdf" required
                   style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;font-size:13px">
        </div>
        <div style="display:flex;justify-content:flex-end;gap:8px">
            <button type="button" onclick="closeUploadSurat()" style="padding:8px 16px;background:#f3f4f6;border:none;border-radius:8px;cursor:pointer;font-size:13px;color:#374151">Batal</button>
            <button type="submit" style="padding:8px 16px;background:#2563eb;border:none;border-radius:8px;cursor:pointer;font-size:13px;color:#fff;font-weight:500"><i class="fas fa-upload mr-1"></i> Upload</button>
        </div>
    </form>
</div>

{{-- Modal Upload Kwitansi Final --}}
<div id="uploadKwitansiModal" style="display:none;position:fixed;inset:0;z-index:2147483645;background:rgba(0,0,0,.5);align-items:center;justify-content:center;padding:20px">
    <form id="uploadKwitansiForm" method="POST" action="" enctype="multipart/form-data"
          style="background:#fff;border-radius:14px;max-width:480px;width:100%;padding:24px;box-shadow:0 20px 60px rgba(0,0,0,.5)">
        @csrf
        <h3 style="margin:0 0 6px;font-size:18px;font-weight:600;color:#111827">Upload Kwitansi Final (Ditandatangani)</h3>
        <p style="margin:0 0 16px;font-size:13px;color:#6b7280">Setelah admin mengunggah kwitansi, unduh, tandatangani, scan kembali jadi PDF, lalu unggah di sini untuk menyelesaikan proses.</p>
        <div style="margin-bottom:18px">
            <label style="display:block;font-size:12px;color:#6b7280;margin-bottom:4px;font-weight:500">File Kwitansi (PDF, max 5MB)</label>
            <input type="file" name="kwitansi_file" accept="application/pdf" required
                   style="width:100%;padding:8px;border:1px solid #d1d5db;border-radius:8px;font-size:13px">
        </div>
        <div style="display:flex;justify-content:flex-end;gap:8px">
            <button type="button" onclick="closeUploadKwitansi()" style="padding:8px 16px;background:#f3f4f6;border:none;border-radius:8px;cursor:pointer;font-size:13px;color:#374151">Batal</button>
            <button type="submit" style="padding:8px 16px;background:#059669;border:none;border-radius:8px;cursor:pointer;font-size:13px;color:#fff;font-weight:500"><i class="fas fa-upload mr-1"></i> Upload & Selesaikan</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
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

    var suratLabel = d.suratSigned ? 'Preview Surat (Ditandatangani)' : 'Preview Surat';
    _wdDrop.appendChild(_wdItem('button', 'fas fa-file-alt', d.suratSigned ? '#60a5fa' : '#9ca3af', suratLabel,
        function(){ openPreview(d.surat, 'Surat Pengajuan Pencairan', 'frame'); }));
    _wdDrop.appendChild(_wdItem('a', 'fas fa-file-pdf', '#f87171', 'Download PDF Surat', null, d.suratPdf));

    // Upload Surat Ditandatangani (selalu tersedia, bisa juga update kalau sudah upload)
    if (d.status !== 'rejected') {
        _wdDrop.appendChild(_wdItem('button', 'fas fa-upload', '#fbbf24',
            d.suratSigned ? 'Ganti Surat Ditandatangani' : 'Upload Surat Ditandatangani',
            function(){ openUploadSurat(d.uploadSuratUrl); }));
    }

    if (d.kwitansi) {
        var sep = document.createElement('div');
        sep.style.cssText = 'height:1px;background:#374151;margin:4px 8px';
        _wdDrop.appendChild(sep);

        var kwitansiLabel = d.kwitansiSigned ? 'Preview Kwitansi (Final)' : (d.kwitansiAdmin ? 'Preview Kwitansi (dari Admin)' : 'Preview Kwitansi');
        _wdDrop.appendChild(_wdItem('button', 'fas fa-receipt', '#4ade80', kwitansiLabel,
            function(){ openPreview(d.kwitansi, 'Kwitansi Pencairan', 'frame'); }));
        _wdDrop.appendChild(_wdItem('a', 'fas fa-file-pdf', '#4ade80', 'Download PDF Kwitansi', null, d.kwitansiPdf));

        // Upload kwitansi final (hanya jika admin sudah upload)
        if (d.kwitansiAdmin) {
            _wdDrop.appendChild(_wdItem('button', 'fas fa-upload', '#34d399',
                d.kwitansiSigned ? 'Ganti Kwitansi Final' : 'Upload Kwitansi Final',
                function(){ openUploadKwitansi(d.uploadKwitansiUrl); }));
        }
    }

    // Batalkan pencairan — hanya muncul untuk status pending
    if (d.status === 'pending' && d.cancelUrl) {
        var sep2 = document.createElement('div');
        sep2.style.cssText = 'height:1px;background:#374151;margin:4px 8px';
        _wdDrop.appendChild(sep2);
        _wdDrop.appendChild(_wdItem('button', 'fas fa-trash-can', '#f87171', 'Batalkan Pencairan',
            function(){ wdCancelWithdrawal(d.cancelUrl); }));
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
document.addEventListener('keydown', function(e){ if (e.key === 'Escape') { wdCloseDropdown(); wdClosePreview(); closeUploadSurat(); closeUploadKwitansi(); } });
window.addEventListener('scroll', wdCloseDropdown, true);

// ── Upload Modals ─────────────────────────────────────────────────────────
function openUploadSurat(url) {
    var f = document.getElementById('uploadSuratForm');
    f.action = url;
    f.reset();
    document.getElementById('uploadSuratModal').style.display = 'flex';
}
function closeUploadSurat() { document.getElementById('uploadSuratModal').style.display = 'none'; }

function openUploadKwitansi(url) {
    var f = document.getElementById('uploadKwitansiForm');
    f.action = url;
    f.reset();
    document.getElementById('uploadKwitansiModal').style.display = 'flex';
}
function closeUploadKwitansi() { document.getElementById('uploadKwitansiModal').style.display = 'none'; }

['uploadSuratModal','uploadKwitansiModal'].forEach(function(id){
    var el = document.getElementById(id);
    if (el) el.addEventListener('click', function(e){ if(e.target===el) el.style.display='none'; });
});

// ── Cancel pencairan ──────────────────────────────────────────────────────
function wdCancelWithdrawal(url) {
    if (!confirm('Batalkan permintaan pencairan ini?\n\nSaldo akan dikembalikan dan permintaan akan dihapus secara permanen.')) return;
    var f = document.getElementById('cancelWdForm');
    f.action = url;
    f.submit();
}
</script>
@endpush
