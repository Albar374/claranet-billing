@extends('layouts.app')
@section('title', 'Invoice Double (A & B)')
@section('breadcrumb')
<span class="text-gray-600">Invoice Double</span>
@endsection

@section('content')
@php $dokuRecheck = $dokuChecks ?? []; @endphp
<div class="space-y-6">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Invoice Double</h1>
            <p class="text-gray-500 text-sm mt-1">Nomor invoice yang <strong>sama</strong> muncul di <strong>Perusahaan A</strong> dan <strong>Perusahaan B</strong>.</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            @if($paginator->count())
            <form method="POST" action="{{ route('monitoring.invoice-double.bulk-recheck') }}"
                  onsubmit="return confirm('Cek status ke DOKU untuk {{ $paginator->count() }} nomor double di halaman ini (kedua sisi A & B)? Proses bisa beberapa detik.');">
                @csrf
                <input type="hidden" name="month" value="{{ $month }}">
                <input type="hidden" name="search" value="{{ request('search') }}">
                <input type="hidden" name="per_page" value="{{ request('per_page', 25) }}">
                <input type="hidden" name="page" value="{{ $paginator->currentPage() }}">
                <button type="submit" class="inline-flex items-center gap-2 px-3 py-2 bg-indigo-600 text-white text-sm font-medium rounded-xl hover:bg-indigo-700">
                    <i class="fas fa-magnifying-glass-dollar"></i> Cek DOKU Semua
                </button>
            </form>
            @endif
            <a href="{{ route('monitoring.invoice-double', request()->only(['search','per_page','month']) + ['page' => $paginator->currentPage()]) }}" class="inline-flex items-center gap-2 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                <i class="fas fa-rotate"></i> Muat Ulang
            </a>
            <a href="{{ route('monitoring.missing-invoice') }}" class="inline-flex items-center gap-2 px-3 py-2 bg-gray-100 text-gray-600 text-sm font-medium rounded-xl hover:bg-gray-200">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>

    <p class="text-xs text-gray-400">Data diambil langsung (live) dari kedua database saat halaman dibuka. Terakhir dicek: <span class="font-medium text-gray-500">{{ $checkedAt->format('d M Y H:i:s') }}</span></p>

    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-triangle-exclamation mr-1"></i>
        Ditemukan <strong>{{ $paginator->total() }}</strong> nomor invoice yang double{{ $month ? ' di bulan '.\Carbon\Carbon::createFromFormat('Y-m', $month)->locale('id')->isoFormat('MMMM YYYY') : '' }}.
    </div>

    <div class="bg-blue-50 border border-blue-200 text-blue-800 px-4 py-3 rounded-xl text-xs">
        <i class="fas fa-circle-info mr-1"></i>
        <strong>Aturan:</strong> dua invoice dianggap <strong>double</strong> HANYA jika <strong>nomor invoice-nya PERSIS sama</strong> (huruf & spasi sama) di Perusahaan A dan B.
        Nomor yang sekadar mirip/beda huruf besar-kecil <strong>tidak</strong> dihitung double. Nomor baru sudah otomatis dibedakan (INV-PDW untuk A, INV-PGT untuk B), jadi daftar ini umumnya berisi bentrok nomor lama saja. Gunakan <strong>filter bulan</strong> untuk mengecek per periode.
    </div>

    <form method="GET" class="flex flex-wrap gap-3 items-end">
        <div>
            <label class="block text-[11px] font-medium text-gray-500 mb-0.5">Bulan</label>
            <input type="month" name="month" value="{{ $month }}" onchange="this.form.submit()"
                   class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        </div>
        <div>
            <label class="block text-[11px] font-medium text-gray-500 mb-0.5">Cari nomor</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nomor invoice..."
                   class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-56">
        </div>
        <select name="per_page" onchange="this.form.submit()" class="px-3 py-2 border border-gray-300 rounded-xl text-sm">
            @foreach([25,50,100] as $pp)
            <option value="{{ $pp }}" @selected((int) request('per_page',25)===$pp)>{{ $pp }} / halaman</option>
            @endforeach
        </select>
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700"><i class="fas fa-search mr-1"></i> Terapkan</button>
        @if(request('search') || request('per_page') || request('month'))
        <a href="{{ route('monitoring.invoice-double') }}" class="px-4 py-2 border border-gray-200 rounded-xl text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
                <tr>
                    <th class="px-4 py-3 text-left">Nomor Invoice</th>
                    <th class="px-4 py-3 text-left border-l border-gray-200">No. Invoice (A)</th>
                    <th class="px-4 py-3 text-left">Pelanggan A</th>
                    <th class="px-4 py-3 text-right">Total A</th>
                    <th class="px-4 py-3 text-left border-l border-gray-200">No. Invoice (B)</th>
                    <th class="px-4 py-3 text-left">Pelanggan B</th>
                    <th class="px-4 py-3 text-right">Total B</th>
                    <th class="px-4 py-3 text-center border-l border-gray-200">Cocok?</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($paginator as $number)
                    @php
                        $a = $aInv[$number] ?? null; $b = $bInv[$number] ?? null;
                        // Cocok HANYA bila nomor invoice di tabel invoice (bulanan) A & B PERSIS sama.
                        $match = $a && $b && (string) $a->invoice_number === (string) $b->invoice_number;
                    @endphp
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3 font-mono text-xs font-semibold text-gray-800">{{ $number }}</td>
                        {{-- Perusahaan A --}}
                        <td class="px-4 py-3 font-mono text-xs text-gray-800 border-l border-gray-100">{{ $a?->invoice_number ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-700">
                            {{ $a ? ($aNames[$a->customer_id] ?? ('#'.$a->customer_id)) : '—' }}
                            @if($a)
                            @php $__ownA = $aOwner[$a->customer_id] ?? null; @endphp
                            @if($__ownA)
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] bg-purple-100 text-purple-700 mt-0.5" title="Pelanggan reseller"><i class="fas fa-handshake text-[9px]"></i> {{ $__ownA }}</span>
                            @else
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] bg-blue-100 text-blue-700 mt-0.5" title="Pelanggan ISP"><i class="fas fa-building text-[9px]"></i> ISP</span>
                            @endif
                            <span class="block text-[10px] text-gray-400">{{ ucfirst($a->status) }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right text-gray-700 align-top">
                            {{ $a ? 'Rp '.number_format($a->total_amount,0,',','.') : '—' }}
                            @include('monitoring.partials.dup-side', ['side' => $a, 'company' => 'a', 'payInfo' => ($a ? ($aPay[$a->id] ?? null) : null), 'recheck' => ($a ? ($dokuRecheck['a-'.$a->id] ?? null) : null)])
                        </td>
                        {{-- Perusahaan B --}}
                        <td class="px-4 py-3 font-mono text-xs text-gray-800 border-l border-gray-100">{{ $b?->invoice_number ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-700">
                            {{ $b ? ($bNames[$b->customer_id] ?? ('#'.$b->customer_id)) : '—' }}
                            @if($b)
                            @php $__ownB = $bOwner[$b->customer_id] ?? null; @endphp
                            @if($__ownB)
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] bg-purple-100 text-purple-700 mt-0.5" title="Pelanggan reseller"><i class="fas fa-handshake text-[9px]"></i> {{ $__ownB }}</span>
                            @else
                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] bg-blue-100 text-blue-700 mt-0.5" title="Pelanggan ISP"><i class="fas fa-building text-[9px]"></i> ISP</span>
                            @endif
                            <span class="block text-[10px] text-gray-400">{{ ucfirst($b->status) }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right text-gray-700 align-top">
                            {{ $b ? 'Rp '.number_format($b->total_amount,0,',','.') : '—' }}
                            @include('monitoring.partials.dup-side', ['side' => $b, 'company' => 'b', 'payInfo' => ($b ? ($bPay[$b->id] ?? null) : null), 'recheck' => ($b ? ($dokuRecheck['b-'.$b->id] ?? null) : null)])
                        </td>
                        {{-- Cocok? --}}
                        <td class="px-4 py-3 text-center border-l border-gray-100 align-top">
                            @if($match)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-red-100 text-red-700" title="Nomor invoice benar-benar sama di A & B">
                                <i class="fas fa-triangle-exclamation text-[9px]"></i> Sama
                            </span>
                            @else
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-gray-100 text-gray-500" title="Tidak sama persis / hanya ada di satu perusahaan">
                                <i class="fas fa-minus text-[9px]"></i> Tidak
                            </span>
                            @endif
                            @php
                                $__aTxn = $a ? ($aPay[$a->id]['txn'] ?? null) : null;
                                $__bTxn = $b ? ($bPay[$b->id]['txn'] ?? null) : null;
                            @endphp
                            @if($__aTxn && $__bTxn)
                            <div class="mt-1">
                                @if((string) $__aTxn === (string) $__bTxn)
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] bg-orange-100 text-orange-700" title="Transaksi DOKU sama → 1 pembayaran ter-rekam dobel">TXN sama · 1 bayar</span>
                                @else
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] bg-red-100 text-red-700" title="Transaksi DOKU berbeda → pelanggan bayar 2×">TXN beda · bayar 2×</span>
                                @endif
                            </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-12 text-center text-gray-400">
                        <i class="fas fa-circle-check text-3xl text-green-300 mb-2 block"></i>Tidak ada nomor invoice yang double antara Perusahaan A & B.
                    </td></tr>
                @endforelse
            </tbody>
        </table>
        @if($paginator->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $paginator->links() }}</div>
        @endif
    </div>
</div>

@push('scripts')
<script>
function postDupForm(action, fields) {
    const f = document.createElement('form');
    f.method = 'POST'; f.action = action;
    const csrf = document.createElement('input');
    csrf.type = 'hidden'; csrf.name = '_token'; csrf.value = '{{ csrf_token() }}';
    f.appendChild(csrf);
    Object.entries(fields).forEach(([k, v]) => {
        const i = document.createElement('input');
        i.type = 'hidden'; i.name = k; i.value = v;
        f.appendChild(i);
    });
    document.body.appendChild(f); f.submit();
}
function dupRecheck(id, company, number) {
    // Cek langsung ke API DOKU (read-only). Halaman reload dgn hasil di notifikasi atas.
    postDupForm('{{ route("monitoring.invoice-double.recheck") }}', { id: id, company: company });
}
function dupDelete(id, company, number) {
    confirmDialog('Hapus invoice ' + number + ' (Perusahaan ' + company.toUpperCase() + ') beserta item & pembayarannya? Tindakan ini tidak dapat dibatalkan.',
        function() { postDupForm('{{ route("monitoring.invoice-double.delete") }}', { id: id, company: company }); },
        'Ya, Hapus');
}
function dupRegen(id, company, sendWa, number) {
    const wa = sendWa ? ' lalu KIRIM WhatsApp ke pelanggan' : '';
    confirmDialog('Buat ulang invoice ' + number + ' (Perusahaan ' + company.toUpperCase() + ')? Periode, tanggal & nominal TETAP sama, nomor diganti baru, dan status jadi UNPAID (pembayaran lama pada invoice ini DIHAPUS)' + wa + '.',
        function() { postDupForm('{{ route("monitoring.invoice-double.regenerate") }}', { id: id, company: company, send_wa: sendWa }); },
        sendWa ? 'Ya, Buat Ulang & Kirim WA' : 'Ya, Buat Ulang');
}
</script>
@endpush
@endsection
