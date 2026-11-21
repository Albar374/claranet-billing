@extends('layouts.app')
@section('title', 'Saldo & Pencairan — ' . $reseller->name)
@section('breadcrumb')
<a href="{{ route('kemitraan.resellers') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Reseller</a>
<span class="mx-1 text-gray-300">/</span>
<a href="{{ route('kemitraan.reseller.show', $reseller) }}" class="text-gray-400 hover:text-gray-600">{{ $reseller->name }}</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Saldo & Pencairan</span>
@endsection

@section('content')
@php
    // Beban reseller dihitung dari afterGov (sudah dikurangi PPN + beban pemerintah).
    $appliedDeds = $reseller->deductions;
    $dedRows = [];
    foreach ($appliedDeds as $d) {
        $amt = round($afterGov * (float)$d->percent / 100, 2);
        $dedRows[] = ['name' => $d->name, 'percent' => (float)$d->percent, 'amount' => $amt];
    }
@endphp

<div class="space-y-5">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-2">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Saldo & Pencairan</h1>
            <p class="text-gray-500 text-sm mt-0.5">{{ $reseller->name }} · akumulasi semua waktu</p>
        </div>
        <a href="{{ route('kemitraan.reseller.show', $reseller) }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-gray-100 text-gray-600 border border-gray-200 text-sm font-medium rounded-xl hover:bg-gray-200">
            <i class="fas fa-arrow-left text-xs"></i> Kembali ke Detail
        </a>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    {{-- Ringkasan Saldo (3 cards) --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <div class="flex items-center gap-3 mb-3">
                <div class="w-9 h-9 rounded-xl bg-blue-100 flex items-center justify-center shrink-0">
                    <i class="fas fa-chart-line text-blue-600 text-sm"></i>
                </div>
                <p class="text-sm font-medium text-gray-600">Pendapatan Bersih</p>
            </div>
            @if($canSeeRevenue ?? false)
            <p class="text-2xl font-bold text-gray-800 font-mono">Rp {{ number_format($netRevenueFull, 0, ',', '.') }}</p>
            <p class="text-xs text-gray-400 mt-1.5">
                PPN &minus;Rp {{ number_format($totalPpn, 0, ',', '.') }}
                @if($govTotal > 0) · Gov &minus;Rp {{ number_format($govTotal, 0, ',', '.') }} @endif
                @if($totalBeban > 0) · Beban &minus;Rp {{ number_format($totalBeban, 0, ',', '.') }} @endif
            </p>
            @else
            <p class="text-2xl">@include('kemitraan._hidden-revenue')</p>
            <p class="text-xs text-gray-400 mt-1.5">Hanya Developer yang dapat melihat pemasukan mitra</p>
            @endif
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <div class="flex items-center gap-3 mb-3">
                <div class="w-9 h-9 rounded-xl bg-red-100 flex items-center justify-center shrink-0">
                    <i class="fas fa-money-bill-transfer text-red-500 text-sm"></i>
                </div>
                <p class="text-sm font-medium text-gray-600">Sudah Dicairkan</p>
            </div>
            <p class="text-2xl font-bold text-red-600 font-mono">Rp {{ number_format($totalWithdrawn, 0, ',', '.') }}</p>
            <p class="text-xs text-gray-400 mt-1.5">{{ $withdrawals->where('status', 'completed')->count() }} transaksi selesai</p>
        </div>
        <div class="bg-white rounded-xl border border-emerald-200 shadow-sm p-5">
            <div class="flex items-center gap-3 mb-3">
                <div class="w-9 h-9 rounded-xl bg-emerald-100 flex items-center justify-center shrink-0">
                    <i class="fas fa-wallet text-emerald-600 text-sm"></i>
                </div>
                <p class="text-sm font-medium text-gray-600">{{ $saldo < 0 ? 'Kelebihan Pencairan' : 'Saldo Dapat Dicairkan' }}</p>
            </div>
            @if(!($canSeeRevenue ?? false))
            <p class="text-2xl">@include('kemitraan._hidden-revenue')</p>
            <p class="text-xs text-gray-400 mt-1.5">Saldo dihitung dari pemasukan mitra</p>
            @else
            <p class="text-2xl font-bold {{ $saldo < 0 ? 'text-red-600' : 'text-emerald-700' }} font-mono">Rp {{ number_format($saldo, 0, ',', '.') }}</p>
            @endif
            @if(!($canSeeRevenue ?? false))
            @elseif($saldo < 0)
            <p class="text-xs text-red-500 mt-1.5">Reseller telah mencairkan melebihi komisi (ada invoice yang dibatalkan). Pencairan berikutnya tertahan sampai komisi menutup kekurangan ini.</p>
            @else
            <p class="text-xs text-gray-400 mt-1.5">Setelah PPN {{ rtrim(rtrim(number_format($ppnPercent, 2, ',', '.'), '0'), ',') }}%, beban pemerintah &amp; beban reseller</p>
            @endif
        </div>
    </div>

    {{-- Riwayat Pencairan --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between flex-wrap gap-2">
            <div>
                <h3 class="font-semibold text-gray-800">Riwayat Pencairan</h3>
                <p class="text-xs text-gray-400 mt-0.5">PPN {{ rtrim(rtrim(number_format($ppnPercent, 2, ',', '.'), '0'), ',') }}% · beban pemerintah (USO/BHP/PPh 25) · beban reseller — semua sudah dipotong dari pendapatan bersih</p>
            </div>
            <span class="text-xs text-gray-400">{{ $withdrawals->count() }} transaksi</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                        <th class="px-4 py-2.5 text-right text-xs font-semibold text-gray-500 uppercase">Nominal</th>
                        <th class="px-4 py-2.5 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase">Catatan</th>
                        <th class="px-4 py-2.5 w-36"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($withdrawals as $w)
                    @php
                        $wNet = $w->net_amount ?: $w->amount;
                        $wData = json_encode([
                            'id'           => $w->id,
                            'amount'       => (float) $w->amount,
                            'net_amount'   => (float) $wNet,
                            'pph21_amount' => (float) $w->pph21_amount,
                            'status'       => $w->status,
                            'notes'        => $w->notes,
                            'created_at'   => $w->created_at->format('d M Y, H:i'),
                            'creator'      => $w->creator?->name,
                            'approved_at'  => $w->approved_at?->format('d M Y, H:i'),
                            'approver'     => $w->approver?->name,
                            'proof_url'    => $w->proof_image ? asset('storage/'.$w->proof_image) : null,
                        ], JSON_HEX_QUOT | JSON_HEX_APOS);
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 text-xs text-gray-500 whitespace-nowrap">
                            {{ $w->created_at->format('d M Y') }}
                            @if($w->creator)<div class="text-[10px] text-gray-400">{{ $w->creator->name }}</div>@endif
                        </td>
                        <td class="px-4 py-2.5 text-right whitespace-nowrap">
                            <div class="font-mono font-bold text-green-700">Rp {{ number_format($wNet, 0, ',', '.') }}</div>
                            <div class="text-[10px] text-gray-400">diterima</div>
                            @if($w->pph21_amount > 0)
                            <div class="text-[11px] text-gray-500 font-mono mt-0.5">Gross: Rp {{ number_format($w->amount, 0, ',', '.') }}</div>
                            <div class="text-[11px] text-purple-600 font-mono">PPh 21: Rp {{ number_format($w->pph21_amount, 0, ',', '.') }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 text-center">
                            @if($w->status === 'completed')
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-green-100 text-green-700">Selesai</span>
                            @elseif($w->status === 'rejected')
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-red-100 text-red-700">Ditolak</span>
                            @elseif($w->status === 'processing')
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-blue-100 text-blue-700">Di Proses</span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-amber-100 text-amber-700">Menunggu</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 text-xs text-gray-500 max-w-[180px] truncate">{{ $w->notes ?: '—' }}</td>
                        <td class="px-4 py-2.5">
                            <div class="flex items-center gap-1 justify-end">
                                {{-- Detail --}}
                                <button type="button"
                                        onclick="openDetailModal({{ $wData }})"
                                        class="px-2.5 py-1 text-[11px] font-medium bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-colors">
                                    <i class="fas fa-info-circle mr-0.5"></i> Detail
                                </button>

                                @if($w->status === 'pending')
                                <button type="button"
                                        onclick="openApproveModal('{{ route('kemitraan.reseller.withdrawal.update', [$reseller, $w]) }}', {{ $wNet }})"
                                        class="px-2.5 py-1 text-[11px] font-medium bg-green-100 text-green-700 rounded-lg hover:bg-green-200 transition-colors" title="Setujui">
                                    <i class="fas fa-check"></i>
                                </button>
                                <form method="POST" action="{{ route('kemitraan.reseller.withdrawal.update', [$reseller, $w]) }}">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="status" value="rejected">
                                    <button type="submit" title="Tolak"
                                            onclick="return confirm('Tolak pencairan ini?')"
                                            class="px-2.5 py-1 text-[11px] font-medium bg-red-100 text-red-700 rounded-lg hover:bg-red-200 transition-colors">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </form>
                                @endif

                                @if($w->status === 'completed')
                                <button type="button"
                                        onclick="openPreview('{{ route('kemitraan.reseller.withdrawal.kwitansi', [$reseller, $w]) }}','Kwitansi Pencairan','frame')"
                                        title="Preview Kwitansi"
                                        class="px-2.5 py-1 text-[11px] font-medium bg-blue-50 text-blue-600 rounded-lg hover:bg-blue-100 transition-colors">
                                    <i class="fas fa-receipt"></i>
                                </button>
                                <a href="{{ route('kemitraan.reseller.withdrawal.kwitansi.pdf', [$reseller, $w]) }}"
                                   title="Download PDF"
                                   class="px-2.5 py-1 text-[11px] font-medium bg-red-50 text-red-600 rounded-lg hover:bg-red-100 transition-colors">
                                    <i class="fas fa-file-pdf"></i>
                                </a>
                                @endif

                                <form id="wd-del-form-{{ $w->id }}" method="POST" action="{{ route('kemitraan.reseller.withdrawal.destroy', [$reseller, $w]) }}">
                                    @csrf @method('DELETE')
                                    <button type="button" title="Hapus"
                                            onclick="confirmDialog('Hapus pencairan Rp {{ number_format($w->amount,0,',','.') }} ({{ \Carbon\Carbon::parse($w->created_at)->format('d M Y') }})? Data akan dihapus permanen.', function(){ document.getElementById('wd-del-form-{{ $w->id }}').submit(); }, 'Ya, Hapus')"
                                            class="p-1.5 text-gray-300 hover:text-red-500 rounded-lg transition-colors">
                                        <i class="fas fa-trash text-xs"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="text-center py-12 text-gray-400">
                        <i class="fas fa-inbox text-3xl mb-2 block"></i>
                        Belum ada riwayat pencairan.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

{{-- Modal Detail Pencairan --}}
<div id="modal-detail-wd" class="hidden fixed inset-0 flex items-center justify-center p-4"
     style="z-index:9999;background:rgba(0,0,0,.55)"
     onclick="if(event.target===this) closeDetailModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-xl max-h-[90vh] flex flex-col" onclick="event.stopPropagation()">

        {{-- Header --}}
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-gray-100 flex items-center justify-center shrink-0">
                    <i class="fas fa-file-invoice-dollar text-gray-600"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800">Detail Pencairan</h3>
                    <p class="text-xs text-gray-400" id="detail-subtitle">—</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <span id="detail-status-badge" class="text-xs px-2.5 py-1 rounded-full font-medium"></span>
                <button type="button" onclick="closeDetailModal()"
                        class="w-8 h-8 flex items-center justify-center rounded-full hover:bg-gray-100 text-gray-400 hover:text-gray-600 transition-colors">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>

        {{-- Body scrollable --}}
        <div class="overflow-y-auto flex-1 px-6 py-5 space-y-5">

            {{-- Info dasar --}}
            <div class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Diterima Reseller (Net)</p>
                    <p id="detail-amount" class="font-bold text-green-700 font-mono text-base">—</p>
                    <p id="detail-gross-info" class="text-[11px] text-gray-500 font-mono mt-0.5 hidden"></p>
                </div>
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Tanggal Pengajuan</p>
                    <p id="detail-date" class="text-gray-700">—</p>
                </div>
                <div>
                    <p class="text-xs text-gray-400 mb-0.5">Diajukan oleh</p>
                    <p id="detail-creator" class="text-gray-700">—</p>
                </div>
                <div id="detail-approver-row">
                    <p class="text-xs text-gray-400 mb-0.5">Disetujui oleh</p>
                    <p id="detail-approver" class="text-gray-700">—</p>
                    <p id="detail-approved-at" class="text-[11px] text-gray-400"></p>
                </div>
                <div class="col-span-2">
                    <p class="text-xs text-gray-400 mb-0.5">Catatan</p>
                    <p id="detail-notes" class="text-gray-700">—</p>
                </div>
            </div>

            {{-- Bukti transfer --}}
            <div id="detail-proof-wrap" class="hidden">
                <p class="text-xs text-gray-400 mb-1.5">Bukti Transfer</p>
                <button type="button" id="detail-proof-btn" class="block">
                    <img id="detail-proof-img" src="" alt="Bukti"
                         class="h-20 rounded-xl border border-gray-200 object-cover hover:opacity-80 transition-opacity">
                </button>
            </div>

            {{-- Breakdown potongan --}}
            <div class="border border-gray-200 rounded-xl overflow-hidden">
                <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200">
                    <p class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Kalkulasi Potongan Saldo</p>
                    <p class="text-[11px] text-gray-400 mt-0.5">Akumulasi semua waktu · dasar perhitungan saldo bersih</p>
                </div>
                <div class="divide-y divide-gray-100 text-sm" id="detail-breakdown">
                    {{-- Filled by JS --}}
                </div>
            </div>

        </div>

        {{-- Footer --}}
        <div class="px-6 py-4 border-t border-gray-100 shrink-0 flex justify-end">
            <button type="button" onclick="closeDetailModal()"
                    class="px-5 py-2 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">
                Tutup
            </button>
        </div>
    </div>
</div>

{{-- Modal Approve Pencairan --}}
<div id="modal-approve-wd" class="hidden fixed inset-0 flex items-center justify-center p-4"
     style="z-index:9999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this) closeApproveModal()">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-6" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-bold text-gray-800 text-lg">Setujui Pencairan</h3>
            <button onclick="closeApproveModal()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <div class="bg-green-50 border border-green-100 rounded-xl px-4 py-3 mb-4 text-sm text-green-800">
            <i class="fas fa-circle-check mr-1"></i>
            Setujui pencairan sebesar <strong id="approve-amount-label" class="font-mono"></strong>
        </div>
        <form id="form-approve-wd" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf @method('PUT')
            <input type="hidden" name="status" value="completed">
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Bukti Transaksi <span class="text-gray-400">(opsional)</span></label>
                <input type="file" name="proof_image" accept="image/*"
                       class="w-full text-sm text-gray-600 border border-gray-300 rounded-lg px-3 py-2 file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                <p class="text-[11px] text-gray-400 mt-1">JPG / PNG / WebP / PDF, maks 10 MB</p>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Catatan <span class="text-gray-400">(opsional)</span></label>
                <textarea name="notes" rows="2" maxlength="500"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-500"
                          placeholder="Referensi transfer, nama bank, dll."></textarea>
            </div>
            <div class="flex gap-3 pt-1">
                <button type="submit"
                        class="flex-1 px-4 py-2.5 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                    <i class="fas fa-check mr-1"></i> Ya, Setujui
                </button>
                <button type="button" onclick="closeApproveModal()"
                        class="px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    Batal
                </button>
            </div>
        </form>
    </div>
</div>

@endsection

<script>
// ── Data kalkulasi (dari server) ──────────────────────────────────────────────
const SALDO_CALC = {
    visible       : {{ ($canSeeRevenue ?? false) ? 'true' : 'false' }},
    totalRevenue  : {{ $totalRevenue }},
    ppnPercent    : {{ $ppnPercent }},
    totalPpn      : {{ $totalPpn }},
    afterPpnFull  : {{ $afterPpnFull }},
    govLines      : @json($govLines),
    govTotal      : {{ $govTotal }},
    afterGov      : {{ $afterGov }},
    deductions    : @json($dedRows),
    totalBeban    : {{ $totalBeban }},
    netRevenueFull: {{ $netRevenueFull }},
    totalWithdrawn: {{ $totalWithdrawn }},
    saldo         : {{ $saldo }},
};

function fmt(n) {
    return 'Rp ' + Number(n).toLocaleString('id-ID');
}

// ── Detail Modal ──────────────────────────────────────────────────────────────
function openDetailModal(w) {
    // Status badge
    const badgeEl = document.getElementById('detail-status-badge');
    const badgeCfg = {
        completed:  ['bg-green-100 text-green-700', 'Selesai'],
        rejected:   ['bg-red-100 text-red-700',   'Ditolak'],
        processing: ['bg-blue-100 text-blue-700', 'Di Proses'],
        pending:    ['bg-amber-100 text-amber-700','Menunggu'],
    }[w.status] ?? ['bg-gray-100 text-gray-600', w.status];
    badgeEl.className = 'text-xs px-2.5 py-1 rounded-full font-medium ' + badgeCfg[0];
    badgeEl.textContent = badgeCfg[1];

    document.getElementById('detail-subtitle').textContent = w.created_at;
    // Tampilkan net (yang diterima reseller) sebagai utama, gross & PPh21 sebagai sub-info
    document.getElementById('detail-amount').textContent   = fmt(w.net_amount || w.amount);
    var grossInfo = document.getElementById('detail-gross-info');
    if (w.pph21_amount > 0 && grossInfo) {
        grossInfo.textContent = 'Gross: ' + fmt(w.amount) + ' · PPh 21: ' + fmt(w.pph21_amount);
        grossInfo.classList.remove('hidden');
    } else if (grossInfo) {
        grossInfo.classList.add('hidden');
    }
    document.getElementById('detail-date').textContent     = w.created_at;
    document.getElementById('detail-creator').textContent  = w.creator ?? '—';
    document.getElementById('detail-notes').textContent    = w.notes || '—';

    const approverRow = document.getElementById('detail-approver-row');
    if (w.approver) {
        approverRow.classList.remove('hidden');
        document.getElementById('detail-approver').textContent    = w.approver;
        document.getElementById('detail-approved-at').textContent = w.approved_at ?? '';
    } else {
        approverRow.classList.add('hidden');
    }

    // Bukti
    const proofWrap = document.getElementById('detail-proof-wrap');
    if (w.proof_url) {
        proofWrap.classList.remove('hidden');
        document.getElementById('detail-proof-img').src = w.proof_url;
        document.getElementById('detail-proof-btn').onclick = () => openPreview(w.proof_url, 'Bukti Transfer', 'image');
    } else {
        proofWrap.classList.add('hidden');
    }

    // Breakdown kalkulasi
    const c    = SALDO_CALC;
    let rows   = '';
    if (!c.visible) {
        document.getElementById('detail-breakdown').innerHTML = `<div class="px-4 py-6 text-center text-xs text-gray-400"><i class="fas fa-lock mr-1"></i> Disembunyikan — pemasukan mitra hanya dapat dilihat oleh Developer.</div>`;
        document.getElementById('modal-detail-wd').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        return;
    }
    const row  = (label, value, cls = 'text-gray-700', indent = false) =>
        `<div class="flex items-center justify-between px-4 py-2.5${indent ? ' pl-8' : ''}">
            <span class="text-gray-500 text-xs">${label}</span>
            <span class="font-mono text-xs font-semibold ${cls}">${value}</span>
         </div>`;
    const divider = (label) =>
        `<div class="px-4 py-1.5 bg-gray-50 text-[10px] font-semibold text-gray-400 uppercase tracking-wide">${label}</div>`;

    rows += row('Pendapatan Bruto (excl. admin fee)',   fmt(c.totalRevenue), 'text-green-700');
    rows += row(`PPN ${c.ppnPercent}%`,                `− ${fmt(c.totalPpn)}`, 'text-amber-600');
    rows += row('Setelah PPN',                          fmt(c.afterPpnFull), 'text-gray-700');

    if (c.govLines && c.govLines.length > 0) {
        rows += divider('Beban Pemerintah (paten)');
        c.govLines.forEach(g => {
            rows += row(`${g.name} (${g.percent}%)`, `− ${fmt(g.amount)}`, 'text-rose-600', true);
        });
        rows += row('Setelah Beban Pemerintah', fmt(c.afterGov), 'text-gray-700');
    }

    if (c.deductions.length > 0) {
        rows += divider('Beban Reseller');
        c.deductions.forEach(d => {
            rows += row(`${d.name} (${d.percent}%)`, `− ${fmt(d.amount)}`, 'text-red-600', true);
        });
    }

    rows += `<div class="flex items-center justify-between px-4 py-3 bg-blue-50">
                <span class="text-blue-800 text-xs font-semibold">Pendapatan Bersih</span>
                <span class="font-mono text-sm font-bold text-blue-700">${fmt(c.netRevenueFull)}</span>
             </div>`;
    rows += row('Total Dicairkan (selesai)', `− ${fmt(c.totalWithdrawn)}`, 'text-red-600');
    rows += `<div class="flex items-center justify-between px-4 py-3 bg-emerald-50 rounded-b-xl">
                <span class="text-emerald-800 text-xs font-semibold">Saldo Tersisa</span>
                <span class="font-mono text-sm font-bold text-emerald-700">${fmt(c.saldo)}</span>
             </div>`;

    document.getElementById('detail-breakdown').innerHTML = rows;

    document.getElementById('modal-detail-wd').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeDetailModal() {
    document.getElementById('modal-detail-wd').classList.add('hidden');
    document.body.style.overflow = '';
}

// ── Approve Modal ─────────────────────────────────────────────────────────────
function openApproveModal(url, amount) {
    document.getElementById('form-approve-wd').action = url;
    document.getElementById('approve-amount-label').textContent = 'Rp ' + Number(amount).toLocaleString('id-ID');
    document.getElementById('modal-approve-wd').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}
function closeApproveModal() {
    document.getElementById('modal-approve-wd').classList.add('hidden');
    document.getElementById('form-approve-wd').reset();
    document.body.style.overflow = '';
}

// ── Preview modal (dokumen / gambar) ─────────────────────────────────────────
(function () {
    const modal = document.createElement('div');
    modal.style.cssText = 'display:none;position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.75);padding:20px';
    modal.innerHTML = `
        <div style="background:#111827;border-radius:14px;max-width:980px;width:100%;height:100%;max-height:calc(100vh - 40px);margin:0 auto;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 24px 60px rgba(0,0,0,.6);border:1px solid #374151">
            <div style="display:flex;align-items:center;gap:8px;padding:12px 16px;background:#1f2937;border-bottom:1px solid #374151;flex-shrink:0">
                <i class="fas fa-file-alt" style="color:#60a5fa;font-size:14px;flex-shrink:0"></i>
                <span id="preview-title" style="font-weight:600;font-size:15px;color:#f3f4f6;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></span>
                <a id="preview-newtab" href="#" target="_blank"
                   style="display:inline-flex;align-items:center;gap:5px;padding:7px 14px;background:#2563eb;color:#fff;border-radius:8px;font-size:13px;font-weight:500;text-decoration:none;white-space:nowrap;flex-shrink:0">
                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    Buka Tab Baru
                </a>
                <button id="preview-close"
                        style="display:inline-flex;align-items:center;gap:5px;padding:7px 14px;background:#dc2626;color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:500;cursor:pointer;white-space:nowrap;flex-shrink:0">
                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    Tutup
                </button>
            </div>
            <div id="preview-body" style="flex:1;overflow:auto;display:flex;align-items:center;justify-content:center;background:#1f2937;min-height:0"></div>
        </div>`;
    document.body.appendChild(modal);

    document.getElementById('preview-close').addEventListener('click', closePreview);
    modal.addEventListener('click', e => { if (e.target === modal) closePreview(); });

    window.openPreview = function (url, title, type) {
        document.getElementById('preview-title').textContent = title;
        document.getElementById('preview-newtab').href = url;
        document.getElementById('preview-body').innerHTML = type === 'image'
            ? `<img src="${url}" style="max-width:100%;max-height:100%;object-fit:contain;padding:20px" alt="${title}">`
            : `<iframe src="${url}" style="width:100%;height:100%;border:none;background:#fff;border-radius:8px;margin:12px" allowfullscreen></iframe>`;
        modal.style.display = 'block';
        document.body.style.overflow = 'hidden';
    };

    function closePreview() {
        modal.style.display = 'none';
        document.getElementById('preview-body').innerHTML = '';
        document.body.style.overflow = '';
    }
    window.closePreview = closePreview;
}());

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { closeDetailModal(); closeApproveModal(); closePreview?.(); }
});
</script>
