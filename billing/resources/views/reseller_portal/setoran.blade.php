@extends('layouts.reseller-portal')
@section('title', 'Setoran ke ISP')
@section('header', 'Setoran ke ISP')

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $periodBadge = [
        'lunas'     => ['bg-emerald-100 text-emerald-700', 'fa-check-circle', 'Lunas'],
        'belum'     => ['bg-amber-100 text-amber-700', 'fa-clock', 'Belum Lunas'],
        'terlambat' => ['bg-red-100 text-red-700', 'fa-triangle-exclamation', 'Terlambat'],
        'nihil'     => ['bg-gray-100 text-gray-500', 'fa-minus', 'Nihil'],
    ];
    $depositBadge = [
        'approved' => ['bg-emerald-100 text-emerald-700', 'fa-check-circle', 'Diterima'],
        'rejected' => ['bg-red-100 text-red-700', 'fa-times-circle', 'Ditolak'],
        'pending'  => ['bg-amber-100 text-amber-700', 'fa-clock', 'Menunggu Verifikasi'],
    ];
    $methodLabel = ['transfer' => 'Transfer Bank', 'cash' => 'Tunai', 'gateway' => 'Payment Gateway'];
    $curObl = (int) ($current['obligation']['amount'] ?? 0);
@endphp

<div class="space-y-5">

    {{-- Header --}}
    <div class="flex items-center justify-between flex-wrap gap-2">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Setoran ke ISP</h1>
            <p class="text-gray-500 text-sm mt-0.5">
                Mode kemitraan:
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold {{ $isSetoran ? 'bg-indigo-100 text-indigo-700' : 'bg-emerald-100 text-emerald-700' }}">
                    <i class="fas {{ $isSetoran ? 'fa-building-columns' : 'fa-handshake' }} text-[10px]"></i> {{ $r->modeLabel() }}
                </span>
                @if($isSetoran && $modeSince)
                    <span class="text-xs text-gray-400 ml-1">sejak {{ \Carbon\Carbon::parse($modeSince)->locale('id')->isoFormat('D MMMM YYYY') }}</span>
                @endif
            </p>
        </div>
        @if($everSetoran)
        <button type="button" onclick="openSetorModal()"
                class="px-4 py-2 text-sm font-medium bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition inline-flex items-center gap-2">
            <i class="fas fa-paper-plane"></i> Setor Sekarang
        </button>
        @endif
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
    </div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">
        <ul class="list-disc list-inside space-y-0.5">
            @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
        </ul>
    </div>
    @endif

    @if(!$everSetoran)
    {{-- Info state: reseller masih mode Bagi Hasil dan belum pernah Setoran --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-8 text-center">
        <div class="w-14 h-14 mx-auto rounded-2xl bg-emerald-100 text-emerald-600 flex items-center justify-center mb-3">
            <i class="fas fa-handshake text-xl"></i>
        </div>
        <p class="text-lg font-semibold text-gray-800">Akun Anda menggunakan mode Bagi Hasil</p>
        <p class="text-sm text-gray-500 mt-2 max-w-xl mx-auto">
            Pada mode <b>Bagi Hasil</b>, pembayaran pelanggan diterima oleh ISP dan Anda memperoleh komisi
            yang masuk ke saldo dan dapat dicairkan. Anda tidak perlu menyetor apa pun ke ISP.
        </p>
        <p class="text-sm text-gray-500 mt-2 max-w-xl mx-auto">
            Pada mode <b>Setoran ke ISP</b>, Anda menagih &amp; menyimpan pembayaran pelanggan sendiri, lalu
            menyetorkan bagian ISP setiap bulan melalui halaman ini. Perubahan mode dilakukan oleh admin ISP —
            hubungi admin bila ingin beralih.
        </p>
        <a href="{{ route('reseller.saldo') }}" class="mt-4 inline-flex items-center gap-1.5 text-blue-600 text-sm hover:underline">
            <i class="fas fa-wallet text-xs"></i> Lihat Saldo &amp; Pencairan
        </a>
    </div>
    @else

    @if(!$isSetoran && $outstanding > 0)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm flex items-start gap-2">
        <i class="fas fa-triangle-exclamation mt-0.5"></i>
        <div>Akun Anda sudah kembali ke mode <b>Bagi Hasil</b>, namun masih ada sisa setoran dari periode Setoran sebesar
            <b>{{ $rp($outstanding) }}</b> yang tetap wajib disetorkan.</div>
    </div>
    @endif

    {{-- Kartu ringkasan --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="flex items-center gap-2 mb-1">
                <span class="w-8 h-8 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center shrink-0"><i class="fas fa-file-invoice-dollar text-xs"></i></span>
                <p class="text-xs text-gray-500 leading-tight">Kewajiban Setor<br><span class="text-[10px] text-gray-400">{{ $current['label'] ?? now()->locale('id')->isoFormat('MMMM YYYY') }}</span></p>
            </div>
            <p class="text-lg font-bold text-blue-700 font-mono">{{ $rp($curObl) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="flex items-center gap-2 mb-1">
                <span class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0"><i class="fas fa-check-double text-xs"></i></span>
                <p class="text-xs text-gray-500 leading-tight">Sudah Disetor<br><span class="text-[10px] text-gray-400">bulan ini</span></p>
            </div>
            <p class="text-lg font-bold text-emerald-600 font-mono">{{ $rp($current['approved'] ?? 0) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="flex items-center gap-2 mb-1">
                <span class="w-8 h-8 rounded-lg bg-amber-100 text-amber-600 flex items-center justify-center shrink-0"><i class="fas fa-hourglass-half text-xs"></i></span>
                <p class="text-xs text-gray-500 leading-tight">Menunggu Verifikasi<br><span class="text-[10px] text-gray-400">semua periode</span></p>
            </div>
            <p class="text-lg font-bold text-amber-600 font-mono">{{ $rp($pendingTotal) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="flex items-center gap-2 mb-1">
                <span class="w-8 h-8 rounded-lg bg-red-100 text-red-600 flex items-center justify-center shrink-0"><i class="fas fa-scale-unbalanced text-xs"></i></span>
                <p class="text-xs text-gray-500 leading-tight">Sisa Setoran<br><span class="text-[10px] text-gray-400">total</span></p>
            </div>
            <p class="text-lg font-bold {{ $outstanding > 0 ? 'text-red-600' : 'text-gray-700' }} font-mono">{{ $rp($outstanding) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 col-span-2 lg:col-span-1">
            <div class="flex items-center gap-2 mb-1">
                <span class="w-8 h-8 rounded-lg bg-purple-100 text-purple-600 flex items-center justify-center shrink-0"><i class="fas fa-calendar-day text-xs"></i></span>
                <p class="text-xs text-gray-500 leading-tight">Jatuh Tempo<br><span class="text-[10px] text-gray-400">berikutnya</span></p>
            </div>
            @if($nextDue)
                @php $nd = \Carbon\Carbon::parse($nextDue); @endphp
                <p class="text-lg font-bold {{ $outstanding > 0 && $nd->lt(today()) ? 'text-red-600' : 'text-purple-700' }}">{{ $nd->locale('id')->isoFormat('D MMM YYYY') }}</p>
            @else
                <p class="text-lg font-bold text-gray-400">—</p>
            @endif
        </div>
    </div>

    {{-- Dasar perhitungan --}}
    <div class="bg-blue-50 border border-blue-100 rounded-xl px-4 py-3 text-sm text-blue-800 flex items-start gap-3">
        <i class="fas fa-circle-info mt-0.5 text-blue-500"></i>
        <div>
            <p class="font-semibold">Dasar kewajiban setor: {{ $basisLabel }}</p>
            <p class="text-xs text-blue-700 mt-0.5">
                {{ $basisDesc }} Dihitung per bulan berdasarkan tanggal pelunasan invoice selama mode Setoran aktif.
                Jatuh tempo setiap tanggal {{ $dueDay }} bulan berikutnya. Setoran dianggap masuk setelah diverifikasi admin.
            </p>
        </div>
    </div>

    {{-- Tabel per periode --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center gap-2">
            <i class="fas fa-calendar-alt text-blue-500"></i>
            <p class="font-semibold text-gray-700 text-sm">Kewajiban per Periode</p>
            <span class="ml-auto text-[10px] text-gray-400">12 bulan terakhir</span>
        </div>
        @if(empty($periods))
        <div class="p-8 text-center text-sm text-gray-400">Belum ada periode setoran.</div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Periode</th>
                        <th class="text-right px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Pendapatan</th>
                        <th class="text-center px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Invoice</th>
                        <th class="text-right px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Kewajiban</th>
                        <th class="text-right px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Disetor</th>
                        <th class="text-right px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Sisa</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Jatuh Tempo</th>
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($periods as $p)
                    @php $b = $periodBadge[$p['status']] ?? $periodBadge['nihil']; @endphp
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3 font-medium text-gray-700 whitespace-nowrap">{{ $p['label'] }}</td>
                        <td class="px-4 py-3 text-right font-mono text-gray-700 whitespace-nowrap">{{ $rp($p['obligation']['revenue'] ?? 0) }}</td>
                        <td class="px-4 py-3 text-center text-gray-600">{{ number_format($p['obligation']['invoice_count'] ?? 0) }}</td>
                        <td class="px-4 py-3 text-right font-mono font-semibold text-blue-700 whitespace-nowrap">{{ $rp($p['obligation']['amount'] ?? 0) }}</td>
                        <td class="px-4 py-3 text-right font-mono text-emerald-600 whitespace-nowrap">
                            {{ $rp($p['approved'] ?? 0) }}
                            @if(($p['pending'] ?? 0) > 0)
                            <div class="text-[10px] text-amber-600">+{{ $rp($p['pending']) }} menunggu</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right font-mono whitespace-nowrap {{ ($p['outstanding'] ?? 0) > 0 ? 'text-red-600 font-semibold' : 'text-gray-400' }}">{{ $rp($p['outstanding'] ?? 0) }}</td>
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ \Carbon\Carbon::parse($p['due_date'])->locale('id')->isoFormat('D MMM YYYY') }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold {{ $b[0] }}">
                                <i class="fas {{ $b[1] }} text-[10px]"></i> {{ $b[2] }}
                            </span>
                            @if(($p['outstanding'] ?? 0) > 0)
                            <button type="button" onclick="openSetorModal('{{ $p['period'] }}', {{ (int) $p['outstanding'] }})"
                                    class="ml-1 text-xs text-blue-600 hover:underline">Setor</button>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    {{-- Riwayat setoran --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center gap-2">
            <i class="fas fa-clock-rotate-left text-blue-500"></i>
            <p class="font-semibold text-gray-700 text-sm">Riwayat Setoran</p>
        </div>
        @if($deposits->isEmpty())
        <div class="p-8 text-center">
            <p class="text-gray-400 text-sm">Belum ada riwayat setoran.</p>
            <button type="button" onclick="openSetorModal()" class="mt-3 inline-flex items-center gap-1.5 text-blue-600 text-sm hover:underline">
                <i class="fas fa-plus text-xs"></i> Ajukan setoran pertama Anda
            </button>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="text-left px-4 py-3 font-medium text-gray-500 text-xs uppercase tracking-wide">Tanggal</th>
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
                    @php
                        $db = $depositBadge[$d->status] ?? $depositBadge['pending'];
                        try { $dPeriodLabel = \Carbon\Carbon::createFromFormat('Y-m', $d->period)->locale('id')->isoFormat('MMMM YYYY'); }
                        catch (\Throwable) { $dPeriodLabel = $d->period; }
                    @endphp
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3 text-gray-700 whitespace-nowrap">
                            {{ $d->created_at->format('d M Y') }}
                            <div class="text-xs text-gray-400">{{ $d->created_at->format('H:i') }}</div>
                        </td>
                        <td class="px-4 py-3 text-gray-700 whitespace-nowrap">{{ $dPeriodLabel }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="font-mono font-bold text-gray-800">{{ $rp($d->amount) }}</span>
                        </td>
                        <td class="px-4 py-3 text-gray-600">
                            {{ $methodLabel[$d->method] ?? ucfirst((string) $d->method) }}
                            @if($d->bank_name)<div class="text-xs text-gray-400">{{ $d->bank_name }}</div>@endif
                            @if($d->reference)<div class="text-xs text-gray-400 font-mono">Ref: {{ $d->reference }}</div>@endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold {{ $db[0] }}">
                                <i class="fas {{ $db[1] }} text-[10px]"></i> {{ $db[2] }}
                            </span>
                            @if($d->status === 'approved' && $d->approved_at)
                                <div class="text-xs text-gray-400 mt-0.5">{{ $d->approved_at->format('d M Y') }}</div>
                            @elseif($d->status === 'rejected' && $d->reject_reason)
                                <div class="text-xs text-red-500 mt-0.5 max-w-[220px] whitespace-normal">{{ $d->reject_reason }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($d->proof_path)
                            <a href="{{ route('reseller.setoran.proof', $d) }}" target="_blank" rel="noopener"
                               style="background:#f0fdf4;border:1px solid #bbf7d0;color:#15803d;border-radius:8px;padding:5px 10px;font-size:12px;display:inline-flex;align-items:center;gap:5px;white-space:nowrap">
                                <i class="fas fa-image" style="font-size:11px"></i> Lihat
                            </a>
                            @else
                            <span class="text-gray-300 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($d->status === 'pending')
                            <form method="POST" action="{{ route('reseller.setoran.cancel', $d) }}"
                                  onsubmit="return confirm('Batalkan pengajuan setoran {{ $rp($d->amount) }}?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-2.5 py-1 text-xs font-medium bg-red-50 text-red-600 border border-red-200 rounded-full hover:bg-red-100 transition-colors">
                                    <i class="fas fa-times mr-0.5"></i> Batalkan
                                </button>
                            </form>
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

    @endif
</div>

@if($everSetoran)
{{-- Modal Setor Sekarang --}}
<div id="modal-setor" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 text-lg flex items-center gap-2">
                <i class="fas fa-paper-plane text-blue-500"></i> Setor ke ISP
            </h3>
            <button type="button" onclick="closeSetorModal()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.setoran.store') }}" enctype="multipart/form-data"
              class="px-6 py-4 space-y-4" onsubmit="this.querySelector('[type=submit]').disabled = true">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Periode <span class="text-red-500">*</span></label>
                <select name="period" id="setor-period" onchange="syncSetorAmount()"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    @forelse($periodOptions as $opt)
                    <option value="{{ $opt['value'] }}" data-outstanding="{{ $opt['outstanding'] }}"
                            @selected(old('period', $defaultPeriod) === $opt['value'])>
                        {{ $opt['label'] }}{{ $opt['outstanding'] > 0 ? ' — sisa ' . $rp($opt['outstanding']) : '' }}
                    </option>
                    @empty
                    <option value="{{ now()->format('Y-m') }}" data-outstanding="0">{{ now()->locale('id')->isoFormat('MMMM YYYY') }}</option>
                    @endforelse
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nominal Setoran <span class="text-red-500">*</span></label>
                <div class="relative">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-400">Rp</span>
                    <input type="number" name="amount" id="setor-amount" min="1" step="1" required
                           value="{{ old('amount') }}"
                           class="w-full pl-10 pr-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <p class="text-[11px] text-gray-400 mt-1" id="setor-hint"></p>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Metode <span class="text-red-500">*</span></label>
                    <select name="method" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        @foreach($methodLabel as $mv => $ml)
                        <option value="{{ $mv }}" @selected(old('method', 'transfer') === $mv)>{{ $ml }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Bank / Akun</label>
                    <input type="text" name="bank_name" maxlength="100" value="{{ old('bank_name') }}" placeholder="mis. BCA"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">No. Referensi</label>
                <input type="text" name="reference" maxlength="150" value="{{ old('reference') }}" placeholder="No. transaksi / berita transfer"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Bukti Setoran <span class="text-red-500">*</span></label>
                <input type="file" name="proof" accept="image/*,.heic,.heif,.pdf,application/pdf" required
                       class="w-full text-sm text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                <p class="text-[11px] text-gray-400 mt-1">Gambar (JPG, PNG, WEBP, GIF, HEIC) atau PDF — maks. 10 MB.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                <textarea name="notes" rows="2" maxlength="500"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('notes') }}</textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeSetorModal()"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50">Batal</button>
                <button type="submit"
                        class="px-4 py-2 text-sm font-medium bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-60">
                    <i class="fas fa-paper-plane mr-1"></i> Kirim Setoran
                </button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@if($everSetoran)
@push('scripts')
<script>
function syncSetorAmount(force) {
    const sel  = document.getElementById('setor-period');
    const amt  = document.getElementById('setor-amount');
    const hint = document.getElementById('setor-hint');
    if (!sel || !amt) return;
    const out = parseInt(sel.options[sel.selectedIndex]?.dataset.outstanding || '0', 10);
    if (force || !amt.value) amt.value = out > 0 ? out : '';
    hint.textContent = out > 0
        ? 'Sisa setoran periode ini: Rp ' + out.toLocaleString('id-ID')
        : 'Periode ini tidak memiliki sisa setoran.';
}
function openSetorModal(period, amount) {
    const sel = document.getElementById('setor-period');
    if (period && sel) sel.value = period;
    syncSetorAmount(!!period);
    if (amount) document.getElementById('setor-amount').value = amount;
    document.getElementById('modal-setor').classList.remove('hidden');
}
function closeSetorModal() {
    document.getElementById('modal-setor').classList.add('hidden');
}
@if($errors->any())
document.addEventListener('DOMContentLoaded', () => openSetorModal());
@endif
</script>
@endpush
@endif
