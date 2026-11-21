@extends('layouts.app')
@section('title', 'Reseller — ' . $reseller->name)
@section('breadcrumb')
<a href="{{ route('kemitraan.resellers') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Reseller</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">{{ $reseller->name }}</span>
@endsection

@section('content')
<div class="space-y-4">
    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('warning'))
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-2.5 rounded-xl text-sm"><i class="fas fa-triangle-exclamation mr-1"></i> {{ session('warning') }}</div>
    @endif

    <div class="flex items-center justify-between flex-wrap gap-2">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">{{ $reseller->name }}</h1>
            <p class="text-gray-500 text-sm mt-0.5">{{ $reseller->customers_count }} pelanggan · {{ $reseller->packages->count() }} paket</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="{{ route('kemitraan.reseller.saldo', $reseller) }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-50 text-emerald-700 border border-emerald-200 text-sm font-medium rounded-xl hover:bg-emerald-100">
                <i class="fas fa-wallet"></i> Saldo & Pencairan
            </a>
            <button type="button" onclick="openQiscusModal()"
                    class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-xl border transition-colors
                           {{ $reseller->qiscus_invoice_template
                               ? 'bg-blue-50 text-blue-700 border-blue-200 hover:bg-blue-100'
                               : 'bg-gray-50 text-gray-600 border-gray-200 hover:bg-gray-100' }}">
                <i class="fas fa-comment-dots"></i> Set Qiscus
                @if($reseller->qiscus_invoice_template)
                    <span class="text-[10px] px-1.5 py-0.5 bg-blue-200 text-blue-800 rounded-full font-semibold">Kustom</span>
                @endif
            </button>
            <a href="{{ route('kemitraan.reseller.edit', $reseller) }}"
               class="inline-flex items-center gap-2 px-4 py-2 bg-amber-50 text-amber-700 border border-amber-200 text-sm font-medium rounded-xl hover:bg-amber-100">
                <i class="fas fa-edit"></i> Edit
            </a>
        </div>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-7 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 px-4 py-3">
            <p class="text-xs text-gray-400 mb-1">Total Invoice</p>
            <p class="text-xl font-bold text-gray-800">{{ number_format($stats['total_invoice']) }}</p>
            @if($canSeeRevenue ?? false)
            <p class="text-[11px] text-gray-400 mt-0.5 font-mono">Rp {{ number_format($stats['total_invoice_amount'], 0, ',', '.') }}</p>
            @else
            <p class="mt-0.5">@include('kemitraan._hidden-revenue')</p>
            @endif
        </div>
        <div class="bg-white rounded-xl border border-gray-200 px-4 py-3">
            <p class="text-xs text-gray-400 mb-1">Invoice Lunas</p>
            <p class="text-xl font-bold text-green-600">{{ number_format($stats['paid_invoice']) }}</p>
            @if($canSeeRevenue ?? false)
            <p class="text-[11px] text-green-500 mt-0.5 font-mono">Rp {{ number_format($stats['paid_invoice_amount'], 0, ',', '.') }}</p>
            @else
            <p class="mt-0.5">@include('kemitraan._hidden-revenue')</p>
            @endif
        </div>
        <div class="bg-white rounded-xl border border-gray-200 px-4 py-3">
            <p class="text-xs text-gray-400 mb-1">Belum Lunas</p>
            <p class="text-xl font-bold text-amber-600">{{ number_format($stats['unpaid_invoice']) }}</p>
            <p class="text-[11px] text-amber-500 mt-0.5 font-mono">Rp {{ number_format($stats['unpaid_invoice_amount'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 px-4 py-3">
            <p class="text-xs text-gray-400 mb-1">Pelanggan Aktif</p>
            <p class="text-xl font-bold text-blue-600">{{ number_format($stats['active_customer']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 px-4 py-3">
            <p class="text-xs text-gray-400 mb-1">Pelanggan Isolir</p>
            <p class="text-xl font-bold text-red-500">{{ number_format($stats['isolir_customer']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 px-4 py-3">
            <p class="text-xs text-gray-400 mb-1">Inactive</p>
            <p class="text-xl font-bold text-gray-400">{{ number_format($stats['inactive_customer']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 px-4 py-3">
            <p class="text-xs text-gray-400 mb-1">Off Sementara</p>
            <p class="text-xl font-bold text-purple-500">{{ number_format($stats['off_sementara']) }}</p>
        </div>
    </div>

    {{-- Sistem Kemitraan: Bagi Hasil ⇄ Setoran ke ISP --}}
    @php
        $isSetoran     = $reseller->isSetoran();
        $canSwitch     = (bool) auth()->user()?->canEditMenu('kemitraan.resellers');
        $modeSince     = $reseller->revenue_mode_changed_at ?? $reseller->created_at;
        $targetMode    = $isSetoran ? \App\Models\Reseller::MODE_BAGI_HASIL : \App\Models\Reseller::MODE_SETORAN;
        $targetLabel   = $isSetoran ? 'Bagi Hasil' : 'Setoran ke ISP';
        $stOutstanding = $setoran['outstanding'] ?? 0;
        $stBasisLabel  = $reseller->setoran_basis === \App\Models\Reseller::BASIS_PER_INVOICE
            ? 'Rp ' . number_format((float) $reseller->setoran_flat_amount, 0, ',', '.') . ' / invoice lunas'
            : rtrim(rtrim(number_format((float) $reseller->setoran_percent, 2, ',', '.'), '0'), ',') . '% dari pendapatan';
        $modeLabels    = ['bagi_hasil' => 'Bagi Hasil', 'setoran' => 'Setoran ke ISP'];
    @endphp
    <div class="bg-white rounded-xl border {{ $isSetoran ? 'border-indigo-200' : 'border-gray-200' }} overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl {{ $isSetoran ? 'bg-indigo-100' : 'bg-emerald-100' }} flex items-center justify-center shrink-0">
                    <i class="fas {{ $isSetoran ? 'fa-hand-holding-dollar text-indigo-600' : 'fa-percent text-emerald-600' }}"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                        Sistem Kemitraan
                        <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full font-semibold {{ $isSetoran ? 'bg-indigo-100 text-indigo-700' : 'bg-emerald-100 text-emerald-700' }}">
                            {{ $reseller->modeLabel() }}
                        </span>
                    </h3>
                    <p class="text-xs text-gray-400">
                        Berlaku sejak {{ $modeSince ? \Carbon\Carbon::parse($modeSince)->isoFormat('D MMM YYYY HH:mm') : '—' }}
                        · {{ $isSetoran ? 'Reseller menagih sendiri & menyetor bagian ISP tiap bulan.' : 'ISP menagih pelanggan, reseller menerima komisi (saldo → pencairan).' }}
                    </p>
                </div>
            </div>
            @if($canSwitch)
            {{-- Toggle switch --}}
            <button type="button" onclick="openModeModal()"
                    class="inline-flex items-center gap-3 px-3 py-2 rounded-xl border border-gray-200 bg-gray-50 hover:bg-gray-100 transition-colors"
                    title="Ubah sistem ke {{ $targetLabel }}">
                <span class="text-xs font-semibold {{ !$isSetoran ? 'text-emerald-700' : 'text-gray-400' }}">Bagi Hasil</span>
                <span class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors {{ $isSetoran ? 'bg-indigo-600' : 'bg-emerald-500' }}">
                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition-transform {{ $isSetoran ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                </span>
                <span class="text-xs font-semibold {{ $isSetoran ? 'text-indigo-700' : 'text-gray-400' }}">Setoran ke ISP</span>
            </button>
            @endif
        </div>

        @if($setoran)
        <div class="px-5 py-4 space-y-3">
            @if(!$isSetoran && $stOutstanding > 0)
            <div class="bg-amber-50 border border-amber-200 text-amber-800 px-3 py-2 rounded-lg text-xs flex items-start gap-2">
                <i class="fas fa-triangle-exclamation mt-0.5"></i>
                <span>Masih ada sisa setoran dari periode Setoran ke ISP sebelumnya yang wajib dilunasi.</span>
            </div>
            @endif
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div class="rounded-xl border border-gray-200 px-4 py-3">
                    <p class="text-xs text-gray-400 mb-1">Kewajiban {{ $setoran['current']['label'] ?? 'Bulan Ini' }}</p>
                    <p class="text-lg font-bold text-gray-800 font-mono">Rp {{ number_format($setoran['current']['obligation']['amount'] ?? 0, 0, ',', '.') }}</p>
                    <p class="text-[11px] text-gray-400 mt-0.5">
                        {{ number_format($setoran['current']['obligation']['invoice_count'] ?? 0) }} invoice ·
                        jatuh tempo {{ !empty($setoran['current']['due_date']) ? \Carbon\Carbon::parse($setoran['current']['due_date'])->isoFormat('D MMM YYYY') : '—' }}
                    </p>
                </div>
                <div class="rounded-xl border border-emerald-200 px-4 py-3">
                    <p class="text-xs text-emerald-500 mb-1">Disetor (disetujui) Bulan Ini</p>
                    <p class="text-lg font-bold text-emerald-700 font-mono">Rp {{ number_format($setoran['current']['approved'] ?? 0, 0, ',', '.') }}</p>
                </div>
                <div class="rounded-xl border {{ $stOutstanding > 0 ? 'border-red-200' : 'border-gray-200' }} px-4 py-3">
                    <p class="text-xs {{ $stOutstanding > 0 ? 'text-red-500' : 'text-gray-400' }} mb-1">Sisa Setoran (total)</p>
                    <p class="text-lg font-bold font-mono {{ $stOutstanding > 0 ? 'text-red-600' : 'text-gray-800' }}">Rp {{ number_format($stOutstanding, 0, ',', '.') }}</p>
                </div>
                <div class="rounded-xl border border-amber-200 px-4 py-3">
                    <p class="text-xs text-amber-500 mb-1">Menunggu Verifikasi</p>
                    <p class="text-lg font-bold text-amber-700 font-mono">Rp {{ number_format($setoran['pending'] ?? 0, 0, ',', '.') }}</p>
                </div>
            </div>
            <div class="flex items-center justify-between flex-wrap gap-2 text-xs">
                <span class="text-gray-500">
                    <i class="fas fa-calculator mr-1 text-gray-400"></i>
                    Dasar setoran: <strong class="text-gray-700">{{ $stBasisLabel }}</strong>
                    · jatuh tempo tgl <strong class="text-gray-700">{{ $reseller->setoran_due_day ?: 10 }}</strong> bulan berikutnya
                    <a href="{{ route('kemitraan.reseller.edit', $reseller) }}" class="text-blue-600 hover:underline ml-1">ubah</a>
                </span>
                <a href="{{ route('kemitraan.setoran.index', ['reseller_id' => $reseller->id]) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-indigo-50 text-indigo-700 border border-indigo-200 rounded-lg font-medium hover:bg-indigo-100">
                    <i class="fas fa-receipt"></i> Lihat Setoran Reseller Ini
                </a>
            </div>
        </div>
        @endif

        {{-- Riwayat perubahan sistem --}}
        <details class="border-t border-gray-100 group">
            <summary class="px-5 py-2.5 text-xs text-gray-500 cursor-pointer hover:bg-gray-50 flex items-center gap-2 select-none">
                <i class="fas fa-clock-rotate-left text-gray-400"></i>
                Riwayat perubahan sistem ({{ $modeHistories->count() }})
                <i class="fas fa-chevron-down text-[10px] ml-auto group-open:rotate-180 transition-transform"></i>
            </summary>
            @if($modeHistories->isEmpty())
            <div class="px-5 py-4 text-center text-xs text-gray-400">Belum pernah diubah — memakai {{ $reseller->modeLabel() }} sejak awal.</div>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 border-y border-gray-100">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Waktu</th>
                            <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Perubahan</th>
                            <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Oleh</th>
                            <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($modeHistories as $h)
                        <tr>
                            <td class="px-4 py-2 text-xs text-gray-600 whitespace-nowrap">{{ $h->effective_at ? \Carbon\Carbon::parse($h->effective_at)->isoFormat('D MMM YYYY HH:mm') : '—' }}</td>
                            <td class="px-4 py-2 text-xs whitespace-nowrap">
                                <span class="text-gray-500">{{ $modeLabels[$h->from_mode] ?? $h->from_mode }}</span>
                                <i class="fas fa-arrow-right text-[10px] text-gray-300 mx-1"></i>
                                <span class="font-semibold {{ $h->to_mode === 'setoran' ? 'text-indigo-700' : 'text-emerald-700' }}">{{ $modeLabels[$h->to_mode] ?? $h->to_mode }}</span>
                            </td>
                            <td class="px-4 py-2 text-xs text-gray-600">{{ $historyUsers[$h->changed_by] ?? '—' }}</td>
                            <td class="px-4 py-2 text-xs text-gray-500">{{ $h->note ?: '—' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </details>
    </div>

    {{-- Profil + Paket --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-gray-100">

            {{-- Info Reseller --}}
            <div class="p-5 space-y-2 text-sm">
                <h3 class="font-semibold text-gray-800 mb-3">Info Reseller</h3>
                <div class="flex justify-between"><span class="text-gray-500">Status</span>
                    @if ($reseller->is_active)
                        <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-green-100 text-green-700">Aktif</span>
                    @else
                        <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-gray-100 text-gray-500">Nonaktif</span>
                    @endif
                </div>
                @if($reseller->owner_name)
                <div class="flex justify-between gap-2"><span class="text-gray-500">Pemilik</span><span class="text-gray-800 text-right truncate">{{ $reseller->owner_name }}</span></div>
                @endif
                <div class="flex justify-between"><span class="text-gray-500">Telepon</span><span class="text-gray-800 font-mono">{{ $reseller->phone ?: '—' }}</span></div>
                <div class="flex justify-between gap-2"><span class="text-gray-500">Email</span><span class="text-gray-800 truncate ml-2">{{ $reseller->email ?: '—' }}</span></div>

                {{-- Identitas Legal --}}
                @if($reseller->nik || $reseller->npwp || $reseller->ktp_file || $reseller->npwp_file)
                <div class="pt-2 border-t border-gray-100 space-y-2">
                    <span class="text-xs text-gray-400 uppercase tracking-wide block">Identitas Legal</span>

                    @if($reseller->nik)
                    <div class="flex justify-between items-center gap-2">
                        <span class="text-gray-500">No. KTP</span>
                        <div class="flex items-center gap-1.5">
                            <span class="text-gray-800 font-mono text-xs">{{ $reseller->nik }}</span>
                            @if($reseller->ktp_file)
                            <a href="/storage/{{ $reseller->ktp_file }}" target="_blank" rel="noopener"
                               class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-purple-50 text-purple-700 hover:bg-purple-100 rounded text-[10px] font-medium transition-colors"
                               title="Lihat foto KTP">
                                <i class="fas fa-eye text-[9px]"></i> Show
                            </a>
                            @endif
                        </div>
                    </div>
                    @elseif($reseller->ktp_file)
                    <div class="flex justify-between items-center">
                        <span class="text-gray-500">KTP</span>
                        <a href="/storage/{{ $reseller->ktp_file }}" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-purple-50 text-purple-700 hover:bg-purple-100 rounded text-[10px] font-medium transition-colors">
                            <i class="fas fa-eye text-[9px]"></i> Show
                        </a>
                    </div>
                    @endif

                    @if($reseller->npwp)
                    <div class="flex justify-between items-center gap-2">
                        <span class="text-gray-500">NPWP</span>
                        <div class="flex items-center gap-1.5">
                            <span class="text-gray-800 font-mono text-xs">{{ $reseller->npwp }}</span>
                            @if($reseller->npwp_file)
                            <a href="/storage/{{ $reseller->npwp_file }}" target="_blank" rel="noopener"
                               class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-purple-50 text-purple-700 hover:bg-purple-100 rounded text-[10px] font-medium transition-colors"
                               title="Lihat foto NPWP">
                                <i class="fas fa-eye text-[9px]"></i> Show
                            </a>
                            @endif
                        </div>
                    </div>
                    @elseif($reseller->npwp_file)
                    <div class="flex justify-between items-center">
                        <span class="text-gray-500">NPWP</span>
                        <a href="/storage/{{ $reseller->npwp_file }}" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-purple-50 text-purple-700 hover:bg-purple-100 rounded text-[10px] font-medium transition-colors">
                            <i class="fas fa-eye text-[9px]"></i> Show
                        </a>
                    </div>
                    @endif
                </div>
                @endif

                {{-- Rekening Bank --}}
                @if($reseller->bank_name || $reseller->bank_account)
                <div class="pt-2 border-t border-gray-100 space-y-1.5">
                    <span class="text-xs text-gray-400 uppercase tracking-wide block">Rekening Bank</span>
                    @if($reseller->bank_name)
                    <div class="flex justify-between gap-2"><span class="text-gray-500">Bank</span><span class="text-gray-800">{{ $reseller->bank_name }}</span></div>
                    @endif
                    @if($reseller->bank_account)
                    <div class="flex justify-between gap-2"><span class="text-gray-500">No. Rekening</span><span class="text-gray-800 font-mono text-xs text-right">{{ $reseller->bank_account }}</span></div>
                    @endif
                </div>
                @endif

                @if($reseller->pks_file)
                <div class="pt-2 border-t border-gray-100">
                    <div class="flex justify-between items-center">
                        <span class="text-gray-500">PKS</span>
                        <a href="/storage/{{ $reseller->pks_file }}" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-amber-50 text-amber-700 hover:bg-amber-100 rounded text-[10px] font-medium transition-colors">
                            <i class="fas fa-file-contract text-[9px]"></i> Show
                        </a>
                    </div>
                </div>
                @endif

                @if($reseller->address)
                <div class="pt-2 border-t border-gray-100"><span class="text-gray-500 block mb-0.5">Alamat</span><span class="text-gray-700">{{ $reseller->address }}</span></div>
                @endif
                @if($reseller->notes)
                <div class="pt-2 border-t border-gray-100"><span class="text-gray-500 block mb-0.5">Catatan</span><span class="text-gray-700">{{ $reseller->notes }}</span></div>
                @endif
            </div>

        </div>
    </div>

    {{-- Perangkat MikroTik --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                <i class="fas fa-server text-blue-500"></i> Perangkat MikroTik
            </h3>
            <a href="{{ route('mikrotik.create') }}?reseller_id={{ $reseller->id }}"
               class="text-xs text-blue-600 hover:text-blue-800 flex items-center gap-1">
                <i class="fas fa-plus"></i> Tambah
            </a>
        </div>
        @if($reseller->mikrotikDevices->isEmpty())
        <div class="px-5 py-6 text-center text-sm text-gray-400">
            <i class="fas fa-server text-2xl mb-2 block"></i>
            Belum ada perangkat MikroTik terdaftar untuk reseller ini.
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Host : Port</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Username</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($reseller->mikrotikDevices as $mk)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-2.5 font-medium text-gray-800">{{ $mk->name }}</td>
                        <td class="px-4 py-2.5 font-mono text-xs text-gray-600">{{ $mk->host }}:{{ $mk->port }}</td>
                        <td class="px-4 py-2.5 text-gray-500 text-xs">{{ $mk->username }}</td>
                        <td class="px-4 py-2.5 text-center">
                            @if($mk->is_active)
                                <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-green-100 text-green-700">Aktif</span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 text-center">
                            <div class="flex items-center justify-center gap-1.5">
                                <a href="{{ route('mikrotik.show', $mk) }}"
                                   class="px-2 py-1 bg-blue-50 text-blue-700 text-xs rounded-lg hover:bg-blue-100">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <a href="{{ route('mikrotik.edit', $mk) }}"
                                   class="px-2 py-1 bg-gray-50 text-gray-700 text-xs rounded-lg hover:bg-gray-100">
                                    <i class="fas fa-edit"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    {{-- Pendapatan & Beban Biaya --}}
    <div class="grid grid-cols-1 lg:grid-cols-5 gap-4">

        {{-- Pilih Beban Biaya --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between">
                <h3 class="font-semibold text-gray-800">Beban Biaya</h3>
                <a href="{{ route('kemitraan.deductions') }}" class="text-xs text-blue-600 hover:text-blue-800">
                    <i class="fas fa-sliders mr-1"></i> Kelola
                </a>
            </div>
            @if($allDeductions->isEmpty())
            <div class="px-5 py-8 text-center text-sm text-gray-400">
                <i class="fas fa-sliders text-2xl mb-2 block"></i>
                Belum ada beban biaya.<br>
                <a href="{{ route('kemitraan.deductions') }}" class="text-blue-600 hover:underline text-xs mt-1 inline-block">Tambah di Pengaturan Bagi Hasil</a>
            </div>
            @else
            <form method="POST" action="{{ route('kemitraan.reseller.deductions.sync', $reseller) }}">
                @csrf
                <div class="divide-y divide-gray-100">
                    @foreach($allDeductions as $d)
                    <label class="flex items-center gap-3 px-5 py-3 hover:bg-gray-50 cursor-pointer">
                        <input type="checkbox" name="deduction_ids[]" value="{{ $d->id }}"
                               {{ in_array($d->id, $selectedIds) ? 'checked' : '' }}
                               class="w-4 h-4 text-blue-600 rounded border-gray-300">
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-gray-800">{{ $d->name }}</p>
                            <p class="text-xs text-gray-400">
                                {{ rtrim(rtrim(number_format($d->percent, 2, ',', '.'), '0'), ',') }}%
                                @if(!$d->is_active)
                                    <span class="text-amber-500">· nonaktif di global</span>
                                @endif
                            </p>
                        </div>
                    </label>
                    @endforeach
                </div>
                <div class="px-5 py-3 border-t border-gray-100">
                    <button type="submit"
                            class="w-full px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                        <i class="fas fa-save mr-1"></i> Simpan Beban
                    </button>
                </div>
            </form>
            @endif
        </div>

        {{-- Kalkulasi Pendapatan --}}
        @if(!($canSeeRevenue ?? false))
        <div class="lg:col-span-3 bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-semibold text-gray-800">Kalkulasi Pendapatan</h3>
                @include('kemitraan._hidden-revenue')
            </div>
            <div class="px-5 py-10 text-center text-sm text-gray-400">
                <i class="fas fa-lock text-gray-300 text-3xl mb-2 block"></i>
                Total pemasukan mitra hanya dapat dilihat oleh Developer.
            </div>
        </div>
        @else
        <div class="lg:col-span-3 bg-white rounded-xl border border-gray-200 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-200 flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-semibold text-gray-800">Kalkulasi Pendapatan</h3>
                <form method="GET" class="flex items-center gap-2">
                    <input type="month" name="month" value="{{ $month }}"
                           class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <button type="submit" class="px-3 py-1.5 bg-gray-700 text-white text-xs rounded-lg hover:bg-gray-800">
                        <i class="fas fa-filter"></i>
                    </button>
                </form>
            </div>
            @php $periodLabel = $start->isoFormat('MMMM YYYY'); @endphp
            @if($setoran)
            <div class="px-5 py-2 bg-indigo-50/60 border-b border-indigo-100 text-[11px] text-indigo-700 flex items-start gap-2">
                <i class="fas fa-circle-info mt-0.5"></i>
                <span>Hanya invoice yang dibayar saat sistem <strong>Bagi Hasil</strong> yang dihitung sebagai komisi. Invoice periode Setoran ke ISP masuk ke kewajiban setoran.</span>
            </div>
            @endif
            <div class="divide-y divide-gray-100">
                {{-- Total pendapatan --}}
                <div class="px-5 py-3.5 flex items-center justify-between text-sm">
                    <span class="text-gray-600 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-green-400 shrink-0"></span>
                        Total Pendapatan
                        <span class="text-xs text-gray-400">(bruto &bull; {{ $periodLabel }})</span>
                    </span>
                    <span class="font-mono font-semibold text-green-700">
                        Rp {{ number_format($revenue, 0, ',', '.') }}
                    </span>
                </div>

                {{-- PPN 11% --}}
                <div class="px-5 py-3 flex items-center justify-between text-sm">
                    <span class="text-gray-600 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-amber-400 shrink-0"></span>
                        PPN {{ rtrim(rtrim(number_format($ppnPercent, 1, ',', '.'), '0'), ',') }}%
                        <span class="text-xs text-gray-400">(reverse: bruto &times; 11 &divide; 111)</span>
                    </span>
                    <span class="font-mono font-semibold text-amber-600">
                        &minus; Rp {{ number_format($ppnAmount, 0, ',', '.') }}
                    </span>
                </div>

                {{-- Setelah PPN --}}
                <div class="px-5 py-2.5 flex items-center justify-between text-sm bg-gray-50">
                    <span class="text-gray-500 flex items-center gap-2 text-xs uppercase tracking-wide font-medium">
                        Setelah PPN
                    </span>
                    <span class="font-mono font-semibold text-gray-700">
                        Rp {{ number_format($afterPpn, 0, ',', '.') }}
                    </span>
                </div>

                {{-- Beban Pemerintah: USO + BHP + PPh 25 --}}
                <div class="px-5 py-2 text-[10px] uppercase tracking-wide font-semibold text-orange-600 bg-orange-50/50">
                    <i class="fas fa-landmark mr-1"></i> Beban Pemerintah
                    <span class="text-gray-400 font-normal normal-case">({{ rtrim(rtrim(number_format($govPercent, 1, ',', '.'), '0'), ',') }}% dari setelah PPN — wajib)</span>
                </div>
                @foreach($govLines as $g)
                <div class="px-5 py-2.5 flex items-center justify-between text-sm">
                    <span class="text-gray-600 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-orange-400 shrink-0"></span>
                        {{ $g['name'] }}
                        <span class="text-xs text-gray-400">({{ rtrim(rtrim(number_format($g['percent'], 2, ',', '.'), '0'), ',') }}%)</span>
                    </span>
                    <span class="font-mono font-semibold text-orange-600">
                        &minus; Rp {{ number_format($g['amount'], 0, ',', '.') }}
                    </span>
                </div>
                @endforeach

                {{-- Setelah Beban Pemerintah --}}
                <div class="px-5 py-2.5 flex items-center justify-between text-sm bg-gray-50">
                    <span class="text-gray-500 flex items-center gap-2 text-xs uppercase tracking-wide font-medium">
                        Setelah Beban Pemerintah
                    </span>
                    <span class="font-mono font-semibold text-gray-700">
                        Rp {{ number_format($afterGov, 0, ',', '.') }}
                    </span>
                </div>

                {{-- Beban Reseller --}}
                <div class="px-5 py-2 text-[10px] uppercase tracking-wide font-semibold text-red-600 bg-red-50/40">
                    <i class="fas fa-coins mr-1"></i> Beban Reseller
                    <span class="text-gray-400 font-normal normal-case">(dari setelah beban pemerintah)</span>
                </div>
                @if(empty($bebanLines))
                <div class="px-5 py-3 text-center text-xs text-gray-400">
                    Belum ada beban biaya yang dipilih untuk reseller ini.
                </div>
                @else
                @foreach($bebanLines as $b)
                <div class="px-5 py-2.5 flex items-center justify-between text-sm">
                    <span class="text-gray-600 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-red-400 shrink-0"></span>
                        {{ $b['name'] }}
                        <span class="text-xs text-gray-400">({{ rtrim(rtrim(number_format($b['percent'], 2, ',', '.'), '0'), ',') }}%)</span>
                    </span>
                    <span class="font-mono font-semibold text-red-600">
                        &minus; Rp {{ number_format($b['amount'], 0, ',', '.') }}
                    </span>
                </div>
                @endforeach
                @endif

                {{-- Komisi Bersih --}}
                <div class="px-5 py-4 flex items-center justify-between bg-blue-50">
                    <span class="font-semibold text-blue-900 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-blue-500 shrink-0"></span>
                        Komisi Bersih
                        <span class="text-xs text-blue-400 font-normal">(saldo gross — sebelum PPh 21)</span>
                    </span>
                    <span class="font-mono font-bold text-blue-700 text-base">
                        Rp {{ number_format($netRevenue, 0, ',', '.') }}
                    </span>
                </div>

                {{-- Info PPh 21 (dipotong saat pencairan) --}}
                <div class="px-5 py-3 bg-gray-50 rounded-b-xl text-xs text-gray-500 flex items-start gap-2">
                    <i class="fas fa-info-circle text-gray-400 mt-0.5"></i>
                    <span>
                        <strong>PPh 21 {{ rtrim(rtrim(number_format($pph21Percent, 2, ',', '.'), '0'), ',') }}%</strong>
                        dipotong dari nominal pencairan (bukan dari saldo). Estimasi:
                        <span class="font-mono text-gray-700">Rp {{ number_format(round($netRevenue * $pph21Percent / 100, 0), 0, ',', '.') }}</span>
                        kalau seluruh komisi dicairkan.
                    </span>
                </div>
            </div>
        </div>
        @endif

    </div>



</div>

{{-- Modal: Konfirmasi ubah sistem kemitraan --}}
@if($canSwitch)
<div id="modal-mode" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.55)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] flex flex-col" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl {{ $isSetoran ? 'bg-emerald-100' : 'bg-indigo-100' }} flex items-center justify-center shrink-0">
                    <i class="fas fa-right-left {{ $isSetoran ? 'text-emerald-600' : 'text-indigo-600' }}"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800">Ubah ke {{ $targetLabel }}?</h3>
                    <p class="text-xs text-gray-400">{{ $reseller->name }} · saat ini {{ $reseller->modeLabel() }}</p>
                </div>
            </div>
            <button type="button" onclick="closeModeModal()"
                    class="w-8 h-8 flex items-center justify-center rounded-full hover:bg-gray-100 text-gray-400 hover:text-gray-600 transition-colors">
                <i class="fas fa-times text-sm"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('kemitraan.reseller.mode', $reseller) }}" class="flex flex-col flex-1 min-h-0">
            @csrf
            <input type="hidden" name="mode" value="{{ $targetMode }}">
            <div class="overflow-y-auto flex-1 px-6 py-5 space-y-4 text-sm text-gray-700">
                <p class="text-xs text-gray-500">Perubahan berlaku <strong>mulai sekarang</strong>. Setiap invoice dihitung sesuai sistem yang aktif saat invoice dibayar — tidak ada perhitungan ganda.</p>
                @if(!$isSetoran)
                <ul class="space-y-2 text-xs">
                    <li class="flex gap-2"><i class="fas fa-check text-indigo-500 mt-0.5"></i><span>Pembayaran pelanggan yang lunas mulai sekarang <strong>tidak lagi menambah saldo komisi</strong> reseller.</span></li>
                    <li class="flex gap-2"><i class="fas fa-check text-indigo-500 mt-0.5"></i><span>Reseller wajib <strong>menyetor bagian ISP</strong> tiap bulan ({{ $stBasisLabel }}), jatuh tempo tgl {{ $reseller->setoran_due_day ?: 10 }} bulan berikutnya, dengan bukti setor yang diverifikasi admin.</span></li>
                    <li class="flex gap-2"><i class="fas fa-check text-indigo-500 mt-0.5"></i><span>Saldo komisi dari periode Bagi Hasil sebelumnya <strong>tetap bisa dicairkan</strong>.</span></li>
                </ul>
                @if(!$reseller->setoran_percent && !$reseller->setoran_flat_amount)
                <div class="bg-amber-50 border border-amber-200 text-amber-800 px-3 py-2 rounded-lg text-xs flex items-start gap-2">
                    <i class="fas fa-triangle-exclamation mt-0.5"></i>
                    <span>Persentase / nominal setoran belum diatur — kewajiban akan bernilai Rp 0. Atur dulu di <a href="{{ route('kemitraan.reseller.edit', $reseller) }}" class="underline font-semibold">Edit Reseller</a>.</span>
                </div>
                @endif
                @else
                <ul class="space-y-2 text-xs">
                    <li class="flex gap-2"><i class="fas fa-check text-emerald-500 mt-0.5"></i><span>Pembayaran pelanggan yang lunas mulai sekarang <strong>kembali menjadi komisi</strong> (saldo → pencairan).</span></li>
                    <li class="flex gap-2"><i class="fas fa-check text-emerald-500 mt-0.5"></i><span>Tidak ada kewajiban setoran baru setelah perubahan ini.</span></li>
                </ul>
                @if($stOutstanding > 0)
                <div class="bg-red-50 border border-red-200 text-red-700 px-3 py-2 rounded-lg text-xs flex items-start gap-2">
                    <i class="fas fa-triangle-exclamation mt-0.5"></i>
                    <span>Reseller masih punya <strong>sisa setoran Rp {{ number_format($stOutstanding, 0, ',', '.') }}</strong>. Sisa ini <strong>tetap wajib dilunasi</strong> walau sistem diubah ke Bagi Hasil.</span>
                </div>
                @endif
                @endif
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan <span class="text-gray-400 font-normal">(opsional)</span></label>
                    <input type="text" name="note" maxlength="255" placeholder="cth: sesuai kesepakatan PKS baru"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 shrink-0 flex items-center justify-end gap-2">
                <button type="button" onclick="closeModeModal()"
                        class="px-4 py-2 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">
                    Batal
                </button>
                <button type="submit"
                        class="px-4 py-2 text-sm font-medium text-white rounded-lg transition-colors {{ $isSetoran ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-indigo-600 hover:bg-indigo-700' }}">
                    <i class="fas fa-right-left mr-1"></i> Ya, Ubah ke {{ $targetLabel }}
                </button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Modal: Set Qiscus Invoice Template --}}
@php
    $qt = $reseller->qiscus_invoice_template ?? [];
    $qtVarGroups = [
        ['label' => 'Pelanggan', 'color' => 'blue', 'vars' => [
            ['key' => 'nama_pelanggan',  'label' => 'Nama Pelanggan'],
            ['key' => 'id_pelanggan',    'label' => 'ID Pelanggan'],
            ['key' => 'no_hp',           'label' => 'No. HP / WA'],
            ['key' => 'email',           'label' => 'Email'],
            ['key' => 'alamat',          'label' => 'Alamat'],
            ['key' => 'paket',           'label' => 'Paket'],
            ['key' => 'zona',            'label' => 'Zona'],
            ['key' => 'pppoe_username',  'label' => 'PPPoE Username'],
        ]],
        ['label' => 'Invoice', 'color' => 'emerald', 'vars' => [
            ['key' => 'nomor_invoice', 'label' => 'No. Invoice'],
            ['key' => 'periode',       'label' => 'Periode'],
            ['key' => 'total',         'label' => 'Total Tagihan'],
            ['key' => 'jatuh_tempo',   'label' => 'Jatuh Tempo'],
            ['key' => 'link_invoice',  'label' => 'Link Invoice'],
            ['key' => 'link_bayar',    'label' => 'Link Bayar'],
        ]],
        ['label' => 'Reseller', 'color' => 'violet', 'vars' => [
            ['key' => 'nama_reseller',     'label' => 'Nama Reseller'],
            ['key' => 'no_hp_reseller',    'label' => 'No. HP Reseller'],
            ['key' => 'whatsapp_reseller', 'label' => 'WA Reseller'],
        ]],
        ['label' => 'Lainnya', 'color' => 'amber', 'vars' => [
            ['key' => 'nama_isp',          'label' => 'Nama ISP'],
            ['key' => 'wa_cs',             'label' => 'WA Customer Service'],
            ['key' => 'wa_admin_pembayaran','label' => 'WA Admin Pembayaran'],
            ['key' => 'tanggal_bergabung', 'label' => 'Tgl Bergabung'],
            ['key' => 'status',            'label' => 'Status'],
        ]],
    ];
    $colorMap = [
        'blue'    => ['chip' => 'bg-blue-50 text-blue-700 border-blue-200 hover:bg-blue-100',    'active' => 'bg-blue-600 text-white border-blue-600',    'badge' => 'bg-blue-800',    'label' => 'text-blue-700'],
        'emerald' => ['chip' => 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100', 'active' => 'bg-emerald-600 text-white border-emerald-600', 'badge' => 'bg-emerald-800', 'label' => 'text-emerald-700'],
        'violet'  => ['chip' => 'bg-violet-50 text-violet-700 border-violet-200 hover:bg-violet-100',   'active' => 'bg-violet-600 text-white border-violet-600',   'badge' => 'bg-violet-800',  'label' => 'text-violet-700'],
        'amber'   => ['chip' => 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100',    'active' => 'bg-amber-500 text-white border-amber-500',    'badge' => 'bg-amber-700',   'label' => 'text-amber-700'],
    ];
@endphp

<div id="modal-qiscus" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.55)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col" onclick="event.stopPropagation()">

        {{-- Header --}}
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-blue-100 flex items-center justify-center shrink-0">
                    <i class="fas fa-comment-dots text-blue-600"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800">Template Qiscus Invoice</h3>
                    <p class="text-xs text-gray-400">Per-reseller override · kosongkan Template Name untuk pakai template global</p>
                </div>
            </div>
            <button type="button" onclick="closeQiscusModal()"
                    class="w-8 h-8 flex items-center justify-center rounded-full hover:bg-gray-100 text-gray-400 hover:text-gray-600 transition-colors">
                <i class="fas fa-times text-sm"></i>
            </button>
        </div>

        {{-- Scrollable body --}}
        <form method="POST" action="{{ route('kemitraan.reseller.qiscus-invoice-template', $reseller) }}"
              class="flex flex-col flex-1 min-h-0">
            @csrf
            <div class="overflow-y-auto flex-1 px-6 py-5 space-y-5">

                {{-- Status --}}
                <div class="flex items-center gap-2">
                    <span id="qt-status-badge"
                          class="text-xs px-2.5 py-1 rounded-full font-medium {{ $qt ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500' }}">
                        <i class="fas fa-circle text-[8px] mr-1"></i>
                        <span id="qt-status-text">{{ $qt ? 'Template kustom aktif' : 'Menggunakan template global' }}</span>
                    </span>
                </div>

                {{-- Fields baris 1 --}}
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Template Name <span class="text-red-400">*</span></label>
                        <input type="text" name="template_name" id="qt-name" value="{{ $qt['template_name'] ?? '' }}"
                               placeholder="e.g. invoice_notification"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Language Code</label>
                        <input type="text" name="language_code" value="{{ $qt['language_code'] ?? 'id' }}"
                               placeholder="id"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Template Namespace <span class="text-gray-400 font-normal">(opsional)</span></label>
                    <input type="text" name="template_namespace" value="{{ $qt['template_namespace'] ?? '' }}"
                           placeholder="Namespace Qiscus"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                {{-- Kredensial Qiscus Reseller (opsional) --}}
                <div class="border border-amber-200 bg-amber-50/40 rounded-xl p-4 space-y-3">
                    <div class="flex items-start gap-2">
                        <i class="fas fa-key text-amber-600 mt-0.5"></i>
                        <div class="flex-1">
                            <p class="text-xs font-semibold text-amber-800">Kredensial Qiscus Reseller <span class="text-amber-500 font-normal">(opsional)</span></p>
                            <p class="text-[11px] text-amber-600 mt-0.5">Isi hanya jika reseller punya akun Qiscus sendiri (template-nya hanya valid di app itu). Kosongkan untuk pakai kredensial admin.</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] font-medium text-gray-600 mb-1">App ID</label>
                            <input type="text" name="qiscus_app_id" value="{{ $qt['qiscus_app_id'] ?? '' }}"
                                   placeholder="contoh: ipl-abc123"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-amber-400">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-gray-600 mb-1">Channel ID</label>
                            <input type="number" name="qiscus_channel_id" value="{{ $qt['qiscus_channel_id'] ?? '' }}"
                                   placeholder="contoh: 12345"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-amber-400">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-gray-600 mb-1">Secret Key</label>
                            <input type="password" name="qiscus_secret_key"
                                   value="{{ $qt['qiscus_secret_key'] ?? '' }}"
                                   placeholder="{{ !empty($qt['qiscus_secret_key']) ? '••••••• (sudah diisi)' : 'Qiscus secret key' }}"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-amber-400">
                        </div>
                    </div>
                    <p class="text-[10px] text-gray-500"><i class="fas fa-info-circle mr-1"></i>3 field harus diisi semua untuk override aktif. Jika salah satu kosong, kredensial admin tetap dipakai.</p>
                </div>

                {{-- Variable Picker --}}
                <div class="border border-gray-200 rounded-xl overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between">
                        <span class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Variabel Template</span>
                        <span class="text-[11px] text-gray-400">Klik untuk pilih · urutan = posisi parameter</span>
                    </div>
                    <div class="px-4 py-3 space-y-3">
                        @foreach($qtVarGroups as $grp)
                        @php $c = $colorMap[$grp['color']]; @endphp
                        <div>
                            <p class="text-[10px] font-semibold uppercase tracking-wider {{ $c['label'] }} mb-1.5">{{ $grp['label'] }}</p>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($grp['vars'] as $v)
                                <button type="button"
                                        id="qchip-{{ $v['key'] }}"
                                        data-varkey="{{ $v['key'] }}"
                                        onclick="qtToggleVar('{{ $v['key'] }}')"
                                        class="qt-chip inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg border transition-all cursor-pointer {{ $c['chip'] }}">
                                    <span class="qt-chip-badge hidden text-[10px] font-bold px-1 py-0 rounded {{ $c['badge'] }} text-white leading-tight"></span>
                                    <span class="qt-chip-label">{{ $v['label'] }}</span>
                                    <span class="qt-chip-key text-[10px] opacity-60 font-mono">{{ $v['key'] }}</span>
                                </button>
                                @endforeach
                            </div>
                        </div>
                        @endforeach
                    </div>
                    <div class="bg-gray-50 border-t border-gray-200 px-4 py-2 flex items-center justify-between">
                        <span class="text-[11px] text-gray-400">
                            <span id="qt-selected-count">0</span> variabel dipilih
                        </span>
                        <button type="button" onclick="qtClearAll()"
                                class="text-[11px] text-red-500 hover:text-red-700 font-medium">
                            <i class="fas fa-times mr-0.5"></i> Hapus semua
                        </button>
                    </div>
                </div>

                {{-- Template Params JSON (auto-generated + editable) --}}
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="text-xs font-medium text-gray-600">
                            Template Params <span class="text-gray-400 font-normal">— JSON mapping variabel → indeks posisi</span>
                        </label>
                        <button type="button" onclick="qtSyncFromJson()"
                                class="text-[11px] text-blue-600 hover:text-blue-800 font-medium">
                            <i class="fas fa-sync text-[10px] mr-0.5"></i> Sync dari JSON
                        </button>
                    </div>
                    <textarea name="template_params" id="qt-params" rows="3"
                              placeholder='{"nomor_invoice":0,"nama_pelanggan":1,"total":2,"jatuh_tempo":3,"link_bayar":4}'
                              oninput="qtSyncFromJson()"
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">{{ $qt && !empty($qt['template_params']) ? json_encode($qt['template_params'], JSON_UNESCAPED_UNICODE) : '' }}</textarea>
                    <p class="text-[11px] text-gray-400 mt-1">
                        Indeks menentukan urutan parameter Qiscus (0 = parameter pertama).
                        Edit JSON langsung atau gunakan chip di atas.
                    </p>
                </div>

            </div>{{-- /scroll --}}

            {{-- Footer --}}
            <div class="px-6 py-4 border-t border-gray-100 shrink-0 flex items-center justify-between gap-3">
                @if($qt)
                <form method="POST" action="{{ route('kemitraan.reseller.qiscus-invoice-template', $reseller) }}" class="inline">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium text-gray-500 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">
                        <i class="fas fa-rotate-left"></i> Reset ke Global
                    </button>
                </form>
                @else
                <div></div>
                @endif
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeQiscusModal()"
                            class="px-4 py-2 text-sm font-medium text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">
                        Batal
                    </button>
                    <button type="submit"
                            class="px-4 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700 transition-colors">
                        <i class="fas fa-save mr-1"></i> Simpan
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

@endsection

<script>
// ── Qiscus Modal ──────────────────────────────────────────────────────────────
(function () {
    const CHIP_STYLES = {
        blue:    { inactive: 'bg-blue-50 text-blue-700 border-blue-200 hover:bg-blue-100',    active: 'bg-blue-600 text-white border-blue-600',    badge: 'bg-blue-900' },
        emerald: { inactive: 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100', active: 'bg-emerald-600 text-white border-emerald-600', badge: 'bg-emerald-900' },
        violet:  { inactive: 'bg-violet-50 text-violet-700 border-violet-200 hover:bg-violet-100',   active: 'bg-violet-600 text-white border-violet-600',   badge: 'bg-violet-900' },
        amber:   { inactive: 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100',    active: 'bg-amber-500 text-white border-amber-500',    badge: 'bg-amber-800' },
    };
    // Daftarkan warna setiap variabel
    const VAR_COLOR = {
        nama_pelanggan:'blue', id_pelanggan:'blue', no_hp:'blue', email:'blue', alamat:'blue', paket:'blue', zona:'blue', pppoe_username:'blue',
        nomor_invoice:'emerald', periode:'emerald', total:'emerald', jatuh_tempo:'emerald', link_invoice:'emerald', link_bayar:'emerald',
        nama_reseller:'violet', no_hp_reseller:'violet', whatsapp_reseller:'violet',
        nama_isp:'amber', tanggal_bergabung:'amber', status:'amber',
    };

    let selectedVars = []; // ordered array — index in array = Qiscus param index

    function qtRenderJson() {
        const obj = {};
        selectedVars.forEach((k, i) => { obj[k] = i; });
        document.getElementById('qt-params').value = selectedVars.length
            ? JSON.stringify(obj)
            : '';
    }

    function qtRenderChips() {
        document.getElementById('qt-selected-count').textContent = selectedVars.length;
        document.querySelectorAll('.qt-chip').forEach(chip => {
            const key   = chip.dataset.varkey;
            const idx   = selectedVars.indexOf(key);
            const color = VAR_COLOR[key] ?? 'blue';
            const st    = CHIP_STYLES[color];
            const badge = chip.querySelector('.qt-chip-badge');
            if (idx >= 0) {
                chip.className = chip.className.replace(/(?:bg|text|border|hover:\S+)-\S+/g, '');
                chip.classList.add(...('qt-chip inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg border transition-all cursor-pointer ' + st.active).split(' '));
                badge.classList.remove('hidden');
                badge.className = 'qt-chip-badge text-[10px] font-bold px-1 py-0 rounded text-white leading-tight ' + st.badge;
                badge.textContent = idx;
            } else {
                chip.className = chip.className.replace(/(?:bg|text|border|hover:\S+)-\S+/g, '');
                chip.classList.add(...('qt-chip inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg border transition-all cursor-pointer ' + st.inactive).split(' '));
                badge.classList.add('hidden');
            }
        });
    }

    window.qtToggleVar = function (key) {
        const idx = selectedVars.indexOf(key);
        if (idx >= 0) selectedVars.splice(idx, 1);
        else selectedVars.push(key);
        qtRenderChips();
        qtRenderJson();
    };

    window.qtClearAll = function () {
        selectedVars = [];
        qtRenderChips();
        qtRenderJson();
    };

    window.qtSyncFromJson = function () {
        try {
            const raw = document.getElementById('qt-params').value.trim();
            if (!raw) { selectedVars = []; qtRenderChips(); return; }
            const obj = JSON.parse(raw);
            selectedVars = Object.entries(obj)
                .sort((a, b) => a[1] - b[1])
                .map(([k]) => k);
            qtRenderChips();
        } catch (e) { /* ignore invalid JSON while typing */ }
    };

    window.openQiscusModal = function () {
        document.getElementById('modal-qiscus').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        qtSyncFromJson(); // initialise chips from existing value
        document.getElementById('qt-name').focus();
    };

    window.closeQiscusModal = function () {
        document.getElementById('modal-qiscus').classList.add('hidden');
        document.body.style.overflow = '';
    };

    document.getElementById('modal-qiscus').addEventListener('click', function (e) {
        if (e.target === this) closeQiscusModal();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeQiscusModal();
    });

    // Init chips on page load so they reflect saved state
    qtSyncFromJson();
})();

// ── Modal ubah sistem kemitraan ───────────────────────────────────────────
window.openModeModal = function () {
    const m = document.getElementById('modal-mode');
    if (!m) return;
    m.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
};
window.closeModeModal = function () {
    const m = document.getElementById('modal-mode');
    if (!m) return;
    m.classList.add('hidden');
    document.body.style.overflow = '';
};
document.getElementById('modal-mode')?.addEventListener('click', function (e) {
    if (e.target === this) closeModeModal();
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeModeModal();
});

// ── Preview modal (append to body, bebas dari overflow) ────────────────────
(function () {
    const modal = document.createElement('div');
    modal.style.cssText = 'display:none;position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.75);padding:20px';
    modal.innerHTML = `
        <div style="background:#111827;border-radius:14px;max-width:980px;width:100%;height:100%;max-height:calc(100vh - 40px);margin:0 auto;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 24px 60px rgba(0,0,0,.6);border:1px solid #374151">
            <div style="display:flex;align-items:center;gap:8px;padding:12px 16px;background:#1f2937;border-bottom:1px solid #374151;flex-shrink:0">
                <i class="fas fa-file-alt" style="color:#60a5fa;font-size:14px;flex-shrink:0"></i>
                <span id="admin-preview-title" style="font-weight:600;font-size:15px;color:#f3f4f6;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></span>
                <a id="admin-preview-newtab" href="#" target="_blank"
                   style="display:inline-flex;align-items:center;gap:5px;padding:7px 14px;background:#2563eb;color:#fff;border-radius:8px;font-size:13px;font-weight:500;text-decoration:none;white-space:nowrap;flex-shrink:0">
                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    Buka Tab Baru
                </a>
                <button id="admin-preview-close"
                        style="display:inline-flex;align-items:center;gap:5px;padding:7px 14px;background:#dc2626;color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:500;cursor:pointer;white-space:nowrap;flex-shrink:0">
                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    Tutup
                </button>
            </div>
            <div id="admin-preview-body" style="flex:1;overflow:auto;display:flex;align-items:center;justify-content:center;background:#1f2937;min-height:0"></div>
        </div>`;
    document.body.appendChild(modal);

    document.getElementById('admin-preview-close').addEventListener('click', closeAdminPreview);
    modal.addEventListener('click', e => { if (e.target === modal) closeAdminPreview(); });

    window.openAdminPreview = function (url, title, type) {
        document.getElementById('admin-preview-title').textContent = title;
        document.getElementById('admin-preview-newtab').href = url;
        const body = document.getElementById('admin-preview-body');
        body.innerHTML = type === 'image'
            ? `<img src="${url}" style="max-width:100%;max-height:100%;object-fit:contain;padding:20px" alt="${title}">`
            : `<iframe src="${url}" style="width:100%;height:100%;border:none;background:#fff;border-radius:8px;margin:12px" allowfullscreen></iframe>`;
        modal.style.display = 'block';
        document.body.style.overflow = 'hidden';
    };

    window.closeAdminPreview = function () {
        modal.style.display = 'none';
        document.getElementById('admin-preview-body').innerHTML = '';
        document.body.style.overflow = '';
    };
}());

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeAdminPreview();
});
</script>
