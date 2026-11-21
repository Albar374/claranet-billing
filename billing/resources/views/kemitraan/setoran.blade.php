@extends('layouts.app')
@section('title', 'Setoran Reseller')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Setoran Reseller</span>
@endsection

@section('content')
@php
    $statusChip = [
        'lunas'     => ['bg-emerald-100 text-emerald-700', 'Lunas'],
        'belum'     => ['bg-amber-100 text-amber-700', 'Belum'],
        'terlambat' => ['bg-red-100 text-red-700', 'Terlambat'],
        'nihil'     => ['bg-gray-100 text-gray-500', 'Nihil'],
    ];
    $methodOptions = ['transfer' => 'Transfer Bank', 'cash' => 'Tunai', 'gateway' => 'Payment Gateway'];
    $hasFilter = request('status') || request('reseller_id') || request('period');
@endphp
<div class="space-y-4"
     x-data="{
        recordOpen: {{ $errors->any() && old('reseller_id') ? 'true' : 'false' }},
        rec: { reseller_id: @js((string) old('reseller_id', $resellerId ?? '')), period: @js(old('period', now()->format('Y-m'))), amount: @js((string) old('amount', '')) },
        rejectOpen: false, rejectUrl: '', rejectInfo: '',
        openRecord(rid, period, amount) {
            this.rec.reseller_id = rid ? String(rid) : this.rec.reseller_id;
            this.rec.period = period || this.rec.period;
            this.rec.amount = amount ? String(amount) : '';
            this.recordOpen = true;
        },
        openReject(url, info) { this.rejectUrl = url; this.rejectInfo = info; this.rejectOpen = true; }
     }"
     @keydown.escape.window="recordOpen = false; rejectOpen = false">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Setoran Reseller</h1>
            <p class="text-gray-500 text-sm mt-1">Setoran bagian ISP dari reseller dengan sistem <strong>Setoran ke ISP</strong>.</p>
        </div>
        @if($canEdit)
        <button type="button" @click="openRecord(null, null, null)"
                class="inline-flex items-center gap-2 px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-xl hover:bg-indigo-700">
            <i class="fas fa-plus"></i> Catat Setoran
        </button>
        @endif
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">
        @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
    </div>
    @endif

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
        <div class="bg-white rounded-xl border border-red-200 px-3 py-2.5">
            <p class="text-[11px] text-red-500 mb-0.5">Sisa Setoran (semua reseller)</p>
            <p class="text-lg font-bold text-red-700 leading-tight font-mono">Rp {{ number_format($stats['outstanding'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-amber-200 px-3 py-2.5">
            <p class="text-[11px] text-amber-500 mb-0.5">Menunggu Verifikasi</p>
            <p class="text-lg font-bold text-amber-700 leading-tight">{{ $stats['pending'] }}
                <span class="text-xs font-mono font-semibold">· Rp {{ number_format($stats['pending_amount'], 0, ',', '.') }}</span></p>
        </div>
        <div class="bg-white rounded-xl border border-emerald-200 px-3 py-2.5">
            <p class="text-[11px] text-emerald-500 mb-0.5">Diterima Bulan Ini</p>
            <p class="text-lg font-bold text-emerald-700 leading-tight font-mono">Rp {{ number_format($stats['approved_month'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 px-3 py-2.5">
            <p class="text-[11px] text-gray-400 mb-0.5">Ditolak</p>
            <p class="text-lg font-bold text-gray-700 leading-tight">{{ $stats['rejected'] }}</p>
        </div>
    </div>

    {{-- Kewajiban per reseller --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-scale-balanced text-indigo-500"></i> Kewajiban Setoran per Reseller</h3>
            <span class="text-[11px] text-gray-400">6 periode terakhir · status: lunas / belum / terlambat</span>
        </div>
        @if(empty($summaries))
        <div class="py-10 text-center">
            <i class="fas fa-hand-holding-dollar text-3xl text-gray-200 mb-2 block"></i>
            <p class="text-gray-400 text-sm">Belum ada reseller dengan sistem Setoran ke ISP.</p>
            <p class="text-gray-400 text-xs mt-1">Ubah sistem lewat tombol switch di halaman detail reseller.</p>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Reseller</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Periode</th>
                        <th class="text-right px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Sisa Total</th>
                        <th class="text-right px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Menunggu</th>
                        <th class="text-center px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($summaries as $row)
                    @php
                        $r = $row['reseller'];
                        // Periode tertua yang masih punya sisa → default untuk "Catat Setoran"
                        $oldestOpen = collect($row['periods'])->reverse()->first(fn($p) => $p['outstanding'] > 0);
                    @endphp
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3">
                            <a href="{{ route('kemitraan.reseller.show', $r) }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $r->name }}</a>
                            <div class="mt-0.5">
                                @if($r->isSetoran())
                                <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] rounded-full font-semibold bg-indigo-100 text-indigo-700">Setoran ke ISP</span>
                                @else
                                <span class="inline-flex items-center px-1.5 py-0.5 text-[10px] rounded-full font-semibold bg-emerald-50 text-emerald-700" title="Sudah kembali ke Bagi Hasil — sisa setoran lama tetap wajib dilunasi">Bagi Hasil (sisa lama)</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($row['periods'] as $p)
                                @php [$chipCls, $chipLbl] = $statusChip[$p['status']] ?? $statusChip['nihil']; @endphp
                                <div class="rounded-lg border border-gray-100 px-2 py-1 min-w-[110px]"
                                     title="Kewajiban Rp {{ number_format($p['obligation']['amount'], 0, ',', '.') }} · disetor Rp {{ number_format($p['approved'], 0, ',', '.') }} · jatuh tempo {{ $p['due_date']->isoFormat('D MMM YYYY') }}">
                                    <div class="flex items-center justify-between gap-1">
                                        <span class="text-[11px] font-medium text-gray-700">{{ $p['label'] }}</span>
                                        <span class="px-1.5 py-0 rounded-full text-[10px] font-semibold {{ $chipCls }}">{{ $chipLbl }}</span>
                                    </div>
                                    <div class="text-[10px] font-mono text-gray-500 leading-tight mt-0.5">
                                        @if($p['outstanding'] > 0)
                                            sisa Rp {{ number_format($p['outstanding'], 0, ',', '.') }}
                                        @else
                                            Rp {{ number_format($p['obligation']['amount'], 0, ',', '.') }}
                                        @endif
                                    </div>
                                </div>
                                @endforeach
                            </div>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap font-mono font-semibold {{ $row['outstanding'] > 0 ? 'text-red-600' : 'text-gray-500' }}">
                            Rp {{ number_format($row['outstanding'], 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap font-mono {{ $row['pending'] > 0 ? 'text-amber-600' : 'text-gray-400' }}">
                            Rp {{ number_format($row['pending'], 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-3 text-center whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <a href="{{ route('kemitraan.setoran.index', ['reseller_id' => $r->id]) }}" title="Lihat setoran"
                                   class="px-2 py-1 text-xs rounded-lg bg-gray-100 text-gray-700 hover:bg-blue-50 hover:text-blue-600"><i class="fas fa-list"></i></a>
                                @if($canEdit)
                                <button type="button" title="Catat setoran"
                                        @click="openRecord({{ $r->id }}, @js($oldestOpen['period'] ?? now()->format('Y-m')), {{ (int) ($oldestOpen['outstanding'] ?? 0) }})"
                                        class="px-2 py-1 text-xs rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100"><i class="fas fa-plus"></i></button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    {{-- Filter --}}
    <form method="GET" action="{{ route('kemitraan.setoran.index') }}" class="bg-white rounded-xl border border-gray-200 p-3 flex items-center gap-2 flex-wrap">
        <select name="reseller_id" class="flex-1 min-w-[200px] px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Reseller</option>
            @foreach($resellers as $rs)
            <option value="{{ $rs->id }}" @selected((string) request('reseller_id') === (string) $rs->id)>{{ $rs->name }}</option>
            @endforeach
        </select>
        <select name="status" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Status</option>
            <option value="pending"  @selected(request('status')==='pending')>Menunggu Verifikasi</option>
            <option value="approved" @selected(request('status')==='approved')>Diterima</option>
            <option value="rejected" @selected(request('status')==='rejected')>Ditolak</option>
        </select>
        <input type="month" name="period" value="{{ request('period') }}" title="Periode setoran"
               class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter mr-1"></i> Filter</button>
        @if($hasFilter)
        <a href="{{ route('kemitraan.setoran.index') }}" class="px-3 py-2 text-gray-500 text-sm hover:text-gray-700"><i class="fas fa-times mr-1"></i> Reset</a>
        @endif
    </form>

    {{-- Daftar setoran --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        @if($deposits->isEmpty())
        <div class="py-16 text-center">
            <i class="fas fa-receipt text-4xl text-gray-200 mb-3 block"></i>
            <p class="text-gray-400 text-sm">Belum ada setoran{{ $hasFilter ? ' yang cocok dengan filter' : '' }}.</p>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Tanggal</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Reseller</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Periode</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Nominal</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Metode</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Status</th>
                        <th class="text-center px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Bukti</th>
                        <th class="text-center px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($deposits as $d)
                    @php $dName = $d->reseller->name ?? '—'; @endphp
                    <tr class="hover:bg-gray-50 transition-colors align-top">
                        <td class="px-4 py-3 text-gray-700 whitespace-nowrap">
                            {{ $d->created_at->format('d M Y') }}
                            <div class="text-xs text-gray-400">{{ $d->created_at->format('H:i') }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-800">{{ $dName }}</div>
                            <div class="text-xs text-gray-400">oleh {{ $d->submitter->name ?? '—' }}</div>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ \App\Support\ResellerSetoran::periodLabel($d->period) }}</td>
                        <td class="px-4 py-3 whitespace-nowrap font-mono font-bold text-gray-800">Rp {{ number_format($d->amount, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-xs text-gray-600">
                            <div>{{ $d->methodLabel() }}</div>
                            @if($d->bank_name)<div class="text-gray-400">{{ $d->bank_name }}</div>@endif
                            @if($d->reference)<div class="text-gray-400 font-mono">Ref: {{ $d->reference }}</div>@endif
                            @if($d->notes)<div class="text-gray-400 italic max-w-[220px]">{{ $d->notes }}</div>@endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @if($d->status === 'approved')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">
                                    <i class="fas fa-check-circle text-[10px]"></i> {{ $d->statusLabel() }}
                                </span>
                                @if($d->approved_at)
                                <div class="text-[10px] text-gray-400 mt-1">{{ $d->approved_at->format('d M Y H:i') }} · {{ $d->approver->name ?? '—' }}</div>
                                @endif
                            @elseif($d->status === 'rejected')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                                    <i class="fas fa-times-circle text-[10px]"></i> {{ $d->statusLabel() }}
                                </span>
                                @if($d->reject_reason)
                                <div class="text-[11px] text-red-500 mt-1 max-w-[200px] whitespace-normal">{{ $d->reject_reason }}</div>
                                @endif
                            @else
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-700">
                                    <i class="fas fa-clock text-[10px]"></i> {{ $d->statusLabel() }}
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($d->proof_path)
                            <a href="{{ route('kemitraan.setoran.proof', $d) }}" target="_blank" rel="noopener"
                               style="background:#f0fdf4;border:1px solid #bbf7d0;color:#15803d;border-radius:8px;padding:5px 10px;font-size:12px;display:inline-flex;align-items:center;gap:5px;white-space:nowrap">
                                <i class="fas fa-image" style="font-size:11px"></i> Lihat
                            </a>
                            @else
                            <span class="text-gray-300 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center whitespace-nowrap">
                            @if($d->status === 'pending' && $canEdit)
                            <div class="inline-flex items-center gap-1">
                                <form method="POST" action="{{ route('kemitraan.setoran.approve', $d) }}"
                                      onsubmit="return confirm('Setujui setoran Rp {{ number_format($d->amount, 0, ',', '.') }} dari {{ addslashes($dName) }}?')">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1 text-xs font-medium rounded-lg bg-emerald-600 text-white hover:bg-emerald-700">
                                        <i class="fas fa-check mr-0.5"></i> Setujui
                                    </button>
                                </form>
                                <button type="button"
                                        @click="openReject(@js(route('kemitraan.setoran.reject', $d)), @js($dName . ' · ' . \App\Support\ResellerSetoran::periodLabel($d->period) . ' · Rp ' . number_format($d->amount, 0, ',', '.')))"
                                        class="px-2.5 py-1 text-xs font-medium rounded-lg bg-red-50 text-red-700 border border-red-200 hover:bg-red-100">
                                    <i class="fas fa-times mr-0.5"></i> Tolak
                                </button>
                            </div>
                            @else
                            <span class="text-gray-300 text-xs">—</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($deposits->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $deposits->links() }}
        </div>
        @endif
        @endif
    </div>

    @if($canEdit)
    {{-- Modal: Catat setoran (diterima admin, langsung disetujui) --}}
    <div x-show="recordOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.55)"
         @click.self="recordOpen = false">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] flex flex-col">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 shrink-0">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-indigo-100 flex items-center justify-center shrink-0">
                        <i class="fas fa-receipt text-indigo-600"></i>
                    </div>
                    <div>
                        <h3 class="font-semibold text-gray-800">Catat Setoran Reseller</h3>
                        <p class="text-xs text-gray-400">Setoran yang sudah diterima ISP (tunai/transfer) — langsung berstatus Diterima.</p>
                    </div>
                </div>
                <button type="button" @click="recordOpen = false"
                        class="w-8 h-8 flex items-center justify-center rounded-full hover:bg-gray-100 text-gray-400 hover:text-gray-600 transition-colors">
                    <i class="fas fa-times text-sm"></i>
                </button>
            </div>
            <form method="POST" action="{{ route('kemitraan.setoran.store') }}" enctype="multipart/form-data" class="flex flex-col flex-1 min-h-0">
                @csrf
                <div class="overflow-y-auto flex-1 px-6 py-5 space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Reseller <span class="text-red-400">*</span></label>
                        <select name="reseller_id" x-model="rec.reseller_id" required
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            <option value="">— Pilih reseller —</option>
                            @foreach($setoranResellers as $sr)
                            <option value="{{ $sr->id }}">{{ $sr->name }}{{ $sr->isSetoran() ? '' : ' (Bagi Hasil — sisa lama)' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Periode <span class="text-red-400">*</span></label>
                            <input type="month" name="period" x-model="rec.period" required
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Nominal (Rp) <span class="text-red-400">*</span></label>
                            <input type="number" name="amount" x-model="rec.amount" min="1" step="any" required
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Metode</label>
                            <select name="method" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                                @foreach($methodOptions as $mk => $ml)
                                <option value="{{ $mk }}" @selected(old('method', 'transfer') === $mk)>{{ $ml }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Bank <span class="text-gray-400 font-normal">(opsional)</span></label>
                            <input type="text" name="bank_name" value="{{ old('bank_name') }}" maxlength="100" placeholder="cth: BCA"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">No. Referensi <span class="text-gray-400 font-normal">(opsional)</span></label>
                        <input type="text" name="reference" value="{{ old('reference') }}" maxlength="100"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Bukti <span class="text-gray-400 font-normal">(opsional · gambar/PDF, maks 10 MB)</span></label>
                        <input type="file" name="proof" accept="image/*,.pdf"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:text-xs file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Catatan <span class="text-gray-400 font-normal">(opsional)</span></label>
                        <textarea name="notes" rows="2" maxlength="1000"
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">{{ old('notes') }}</textarea>
                    </div>
                </div>
                <div class="px-6 py-4 border-t border-gray-100 shrink-0 flex items-center justify-end gap-2">
                    <button type="button" @click="recordOpen = false"
                            class="px-4 py-2 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">Batal</button>
                    <button type="submit"
                            class="px-4 py-2 text-sm font-medium text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition-colors">
                        <i class="fas fa-save mr-1"></i> Simpan & Setujui
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Tolak setoran --}}
    <div x-show="rejectOpen" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.55)"
         @click.self="rejectOpen = false">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
            <form method="POST" :action="rejectUrl">
                @csrf
                <div class="px-6 py-4 border-b border-gray-100">
                    <h3 class="font-semibold text-gray-800"><i class="fas fa-times-circle text-red-500 mr-1"></i> Tolak Setoran</h3>
                    <p class="text-xs text-gray-400 mt-0.5" x-text="rejectInfo"></p>
                </div>
                <div class="px-6 py-5">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Alasan penolakan <span class="text-red-400">*</span></label>
                    <textarea name="reason" rows="3" maxlength="255" required placeholder="cth: bukti transfer tidak terbaca / nominal tidak sesuai"
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-400"></textarea>
                    <p class="text-[11px] text-gray-400 mt-1">Alasan akan dikirim ke reseller.</p>
                </div>
                <div class="px-6 py-4 border-t border-gray-100 flex items-center justify-end gap-2">
                    <button type="button" @click="rejectOpen = false"
                            class="px-4 py-2 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">Batal</button>
                    <button type="submit"
                            class="px-4 py-2 text-sm font-medium text-white bg-red-600 rounded-lg hover:bg-red-700 transition-colors">
                        <i class="fas fa-times mr-1"></i> Tolak Setoran
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection
