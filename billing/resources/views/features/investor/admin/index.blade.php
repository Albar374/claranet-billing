@extends('layouts.app')
@section('title', 'Bagi Hasil Investor')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-handshake-angle mr-1"></i> Bagi Hasil Investor</span>
@endsection

@use('App\Support\Features\Investor\InvestorService')
@use('App\Support\Features\Investor\InvestorStatement')
@use('App\Support\Features\Investor\InvestorContract')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $tone = ['draft' => 'bg-gray-100 text-gray-700', 'approved' => 'bg-yellow-100 text-yellow-800', 'paid' => 'bg-green-100 text-green-700',
             'active' => 'bg-green-100 text-green-700', 'paused' => 'bg-yellow-100 text-yellow-800', 'completed' => 'bg-blue-100 text-blue-700', 'ended' => 'bg-gray-100 text-gray-600'];
@endphp
<div class="space-y-5">

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Bagi Hasil Investor</h1>
            <p class="text-gray-500 text-sm mt-1">Investor membiayai area jaringan (ODP / ODC / POP / Area / Regional) dan menerima persentase pendapatan pelanggan di area tsb. Laporan bulanan dibuat otomatis tanggal 1 untuk bulan lalu (draft) → disetujui → dibayar.</p>
        </div>
        @if($canManage)
        <div class="flex flex-wrap gap-2">
            @if(\Illuminate\Support\Facades\Route::has('settings.import'))
            <a href="{{ route('settings.import') }}#form-imp-investor" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50" title="Impor investor & kontrak dari Excel (Pengaturan › Import Data)"><i class="fas fa-file-import"></i> Impor</a>
            @endif
            <a href="{{ route('investor.investors.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50"><i class="fas fa-user-plus"></i> Investor</a>
            <a href="{{ route('investor.contracts.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-file-signature"></i> Kontrak</a>
        </div>
        @endif
    </div>

    @unless($settings['investor_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Bagi Hasil Investor sedang <b>nonaktif</b> — laporan bulanan tidak dibuat otomatis dan link laporan investor tidak bisa dibuka. Data tetap bisa diatur di sini.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-6 gap-3">
        @foreach([
            ['Investor Aktif', number_format($summary['investors']), 'text-gray-800'],
            ['Kontrak Aktif', number_format($summary['contracts']), 'text-gray-800'],
            ['Total Modal', InvestorService::rp($summary['capital']), 'text-blue-600'],
            ['Sudah Dibayar', InvestorService::rp($summary['paid']), 'text-green-600'],
            ['Draft Menunggu', number_format($summary['to_approve']), $summary['to_approve'] ? 'text-yellow-600' : 'text-gray-800'],
            ['Disetujui Belum Dibayar', InvestorService::rp($summary['to_pay']), $summary['to_pay'] > 0 ? 'text-red-600' : 'text-gray-800'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    {{-- Laporan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-end justify-between gap-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-file-invoice-dollar text-blue-500 mr-1"></i> Laporan Bagi Hasil</h2>
            <div class="flex flex-wrap items-end gap-2">
                <form method="GET" class="flex flex-wrap items-end gap-2">
                    <div><label class="block text-xs text-gray-500">Periode</label><input type="month" name="period" value="{{ $period }}" class="{{ $inp }}"></div>
                    <div><label class="block text-xs text-gray-500">Status</label>
                        <select name="status" class="{{ $inp }} bg-white">
                            <option value="">Semua</option>
                            @foreach(InvestorStatement::STATUSES as $k => $v)<option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div><label class="block text-xs text-gray-500">Investor</label>
                        <select name="investor_id" class="{{ $inp }} bg-white">
                            <option value="">Semua</option>
                            @foreach($investors as $i)<option value="{{ $i->id }}" @selected($investorId === $i->id)>{{ $i->name }}</option>@endforeach
                        </select>
                    </div>
                    <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter"></i></button>
                </form>
                <a href="{{ route('investor.statements.export', array_filter(['period' => $period, 'status' => $status, 'investor_id' => $investorId ?: null])) }}"
                   class="inline-flex items-center gap-2 px-3 py-2 bg-white border border-gray-300 text-gray-700 text-sm rounded-lg hover:bg-gray-50" title="Ekspor daftar laporan sesuai filter">
                    <i class="fas fa-file-excel text-green-600"></i> Ekspor Excel
                </a>
                @if($canManage)
                <form method="POST" action="{{ route('investor.statements.generate.store') }}" class="flex items-end gap-2" onsubmit="return confirm('Buat laporan draft untuk semua kontrak aktif pada periode ini? Laporan yang sudah ada dilewati.')">
                    @csrf
                    <div><label class="block text-xs text-gray-500">Buat laporan periode</label><input type="month" name="period" value="{{ $period ?: $defaultPeriod }}" required class="{{ $inp }}"></div>
                    <button type="submit" class="px-3 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-calculator mr-1"></i> Buat</button>
                </form>
                @endif
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">No. / Periode</th>
                        <th class="px-4 py-3 text-left">Investor · Kontrak</th>
                        <th class="px-4 py-3 text-center">Pelanggan</th>
                        <th class="px-4 py-3 text-right">Dasar</th>
                        <th class="px-4 py-3 text-right">Bagi Hasil</th>
                        <th class="px-4 py-3 text-right">Potongan</th>
                        <th class="px-4 py-3 text-right">Bersih</th>
                        <th class="px-4 py-3 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($statements as $s)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3"><a href="{{ route('investor.statements.show', $s->id) }}" class="font-medium text-blue-600 hover:underline">{{ $s->number }}</a><div class="text-xs text-gray-500">{{ $s->periodLabel() }}</div></td>
                        <td class="px-4 py-3">{{ $s->investor?->name ?? '-' }}<div class="text-xs text-gray-500">{{ $s->contract?->name ?? '-' }} · {{ InvestorContract::BASIS[$s->basis] ?? $s->basis }} {{ rtrim(rtrim(number_format((float) $s->share_percent, 2, ',', ''), '0'), ',') }}%</div></td>
                        <td class="px-4 py-3 text-center">{{ $s->customers_count }}</td>
                        <td class="px-4 py-3 text-right">{{ InvestorService::rp($s->base_amount) }}</td>
                        <td class="px-4 py-3 text-right">{{ InvestorService::rp($s->share_amount) }}</td>
                        <td class="px-4 py-3 text-right text-gray-600">{{ InvestorService::rp($s->cost_amount) }}</td>
                        <td class="px-4 py-3 text-right font-semibold">{{ InvestorService::rp($s->net_amount) }} @if($s->capped)<i class="fas fa-flag-checkered text-blue-500" title="Dibatasi sisa modal (balik modal)"></i>@endif</td>
                        <td class="px-4 py-3 text-center"><span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $tone[$s->status] ?? 'bg-gray-100 text-gray-700' }}">{{ $s->statusLabel() }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-gray-400">Belum ada laporan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($statements->hasPages())<div class="px-5 py-3 border-t border-gray-100">{{ $statements->links() }}</div>@endif
    </div>

    {{-- Kontrak --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-file-signature text-blue-500 mr-1"></i> Kontrak Investasi</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Kontrak</th>
                        <th class="px-4 py-3 text-left">Cakupan</th>
                        <th class="px-4 py-3 text-right">Modal</th>
                        <th class="px-4 py-3 text-center">Bagi Hasil</th>
                        <th class="px-4 py-3 text-left">Balik Modal</th>
                        <th class="px-4 py-3 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($contracts as $k)
                    @php $pb = $paybacks[$k->id]; @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3"><a href="{{ route('investor.contracts.show', $k->id) }}" class="font-medium text-blue-600 hover:underline">{{ $k->name }}</a><div class="text-xs text-gray-500">{{ $k->investor?->name ?? '-' }} · mulai {{ $k->start_date?->format('d/m/Y') }}</div></td>
                        <td class="px-4 py-3 text-gray-600 max-w-xs truncate" title="{{ $k->areaLabel() }}">{{ $k->areaLabel() }}</td>
                        <td class="px-4 py-3 text-right">{{ InvestorService::rp($k->capital_amount) }}</td>
                        <td class="px-4 py-3 text-center">{{ rtrim(rtrim(number_format((float) $k->share_percent, 2, ',', ''), '0'), ',') }}% <div class="text-xs text-gray-500">{{ $k->basisLabel() }}</div></td>
                        <td class="px-4 py-3 min-w-[160px]">
                            <div class="w-full bg-gray-100 rounded-full h-2"><div class="bg-green-500 h-2 rounded-full" style="width: {{ min(100, $pb['percent']) }}%"></div></div>
                            <div class="text-xs text-gray-500 mt-1">{{ $pb['percent'] }}% · {{ InvestorService::rp($pb['paid']) }}</div>
                        </td>
                        <td class="px-4 py-3 text-center"><span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $tone[$k->status] ?? '' }}">{{ $k->statusLabel() }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">Belum ada kontrak.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Investor --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-100"><h2 class="font-semibold text-gray-800"><i class="fas fa-users text-blue-500 mr-1"></i> Investor</h2></div>
            <div class="divide-y divide-gray-100">
                @forelse($investors as $i)
                <div class="px-5 py-3 flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="font-medium text-gray-800">{{ $i->name }} @unless($i->is_active)<span class="text-xs text-gray-400">(nonaktif)</span>@endunless</p>
                        <p class="text-xs text-gray-500">{{ $i->phone ?: 'WA -' }} · {{ $i->contracts_count }} kontrak · {{ $i->bankLabel() }}</p>
                        @if($url = InvestorService::shareUrl($i))
                        <p class="text-xs mt-1"><i class="fas fa-link text-green-600"></i> <a href="{{ $url }}" target="_blank" class="text-green-700 hover:underline break-all">{{ $url }}</a></p>
                        @endif
                    </div>
                    @if($canManage)
                    <div class="flex flex-wrap gap-1">
                        <a href="{{ route('investor.investors.edit', $i->id) }}" class="px-2 py-1 text-xs bg-gray-100 rounded-lg hover:bg-gray-200"><i class="fas fa-pen"></i></a>
                        <a href="{{ route('investor.contracts.create', ['investor_id' => $i->id]) }}" class="px-2 py-1 text-xs bg-blue-50 text-blue-700 rounded-lg hover:bg-blue-100" title="Tambah kontrak"><i class="fas fa-plus"></i></a>
                        <form method="POST" action="{{ route('investor.investors.share.update', $i->id) }}">
                            @csrf @method('PUT')
                            @if($i->share_enabled)
                            <input type="hidden" name="action" value="disable">
                            <button class="px-2 py-1 text-xs bg-yellow-50 text-yellow-800 rounded-lg hover:bg-yellow-100" title="Matikan link laporan"><i class="fas fa-link-slash"></i></button>
                            @else
                            <input type="hidden" name="action" value="enable">
                            <button class="px-2 py-1 text-xs bg-green-50 text-green-700 rounded-lg hover:bg-green-100" title="Aktifkan link laporan tanpa login"><i class="fas fa-link"></i></button>
                            @endif
                        </form>
                        @if($i->share_token)
                        <form method="POST" action="{{ route('investor.investors.share.update', $i->id) }}" onsubmit="return confirm('Buat ulang link? Link lama tidak berlaku lagi.')">
                            @csrf @method('PUT')
                            <input type="hidden" name="action" value="regenerate">
                            <button class="px-2 py-1 text-xs bg-gray-100 rounded-lg hover:bg-gray-200" title="Buat ulang link"><i class="fas fa-rotate"></i></button>
                        </form>
                        @endif
                    </div>
                    @endif
                </div>
                @empty
                <p class="px-5 py-6 text-center text-gray-400 text-sm">Belum ada investor.</p>
                @endforelse
            </div>
        </div>

        {{-- Pengaturan --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <h2 class="font-semibold text-gray-800 mb-3"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan</h2>
            @if($canManage)
            <form method="POST" action="{{ route('investor.settings.update') }}" class="space-y-3">
                @csrf
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="investor_enabled" value="1" @checked($settings['investor_enabled']) class="rounded"> Aktifkan Bagi Hasil Investor (laporan otomatis tanggal 1 + link laporan investor)</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="investor_notify_staff" value="1" @checked($settings['investor_notify_staff']) class="rounded"> Notifikasi penyetuju saat laporan draft baru dibuat</label>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Template WA ringkasan (kosong = bawaan)</label>
                    <textarea name="investor_wa_message" rows="6" class="{{ $inp }}" placeholder="{{ InvestorService::DEFAULT_WA_MESSAGE }}">{{ $settings['investor_wa_message'] }}</textarea>
                    <p class="text-xs text-gray-400 mt-1">Variabel: {nama_investor} {kontrak} {periode} {dasar} {persen} {bagi_hasil} {potongan} {bersih} {status} {progres} {link} {nama_isp}</p>
                </div>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
            </form>
            @else
            <p class="text-sm text-gray-500">Status: <b>{{ $settings['investor_enabled'] ? 'Aktif' : 'Nonaktif' }}</b></p>
            @endif
            <p class="text-xs text-gray-400 mt-4">Laporan basis <b>Pembayaran diterima</b> menghitung pembayaran yang masuk di bulan tsb dari pelanggan dalam cakupan; basis <b>Tagihan terbit</b> menghitung invoice periode bulan tsb (kecuali dibatalkan). PPN dikeluarkan bila opsi kontrak "tanpa PPN" aktif. Pelanggan prabayar (masa aktif dari saldo) tidak ikut dihitung.</p>
        </div>
    </div>
</div>
@endsection
