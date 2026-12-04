@extends('layouts.app')
@section('title', 'Aset Tetap & Penyusutan')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-boxes-stacked mr-1"></i> Aset Tetap &amp; Penyusutan</span>
@endsection

@use('App\Support\Features\FixedAsset\FixedAsset')
@use('App\Support\Features\FixedAsset\FixedAssetJournal')
@section('content')
@php $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Aset Tetap &amp; Penyusutan</h1>
            <p class="text-gray-500 text-sm mt-1">Register aset (OLT, router, switch, kabel, kendaraan, server, peralatan kantor) dengan penyusutan bulanan garis lurus / saldo menurun ganda, nilai buku, dan pelepasan (jual/hapus).</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($canManage)
            <a href="{{ route('fixed-assets.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-plus"></i> Aset</a>
            @endif
            <a href="{{ route('fixed-assets.export', array_filter($filters)) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50"><i class="fas fa-file-excel text-green-600"></i> Excel</a>
        </div>
    </div>

    @include('features.fixed-assets._nav', ['current' => 'index'])

    @unless($settings['fixed_assets_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Aset Tetap &amp; Penyusutan sedang <b>nonaktif</b> — penyusutan bulanan otomatis belum dibukukan dan tidak tampil di Laba per POP. Register aset tetap bisa disiapkan di sini.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3">
        @foreach([
            ['Aset Aktif', number_format($summary['active'], 0, ',', '.') . ($summary['disposed'] ? ' (+' . number_format($summary['disposed'], 0, ',', '.') . ' dilepas)' : ''), 'text-gray-800'],
            ['Harga Perolehan', FixedAsset::rp($summary['cost']), 'text-gray-800'],
            ['Akumulasi Penyusutan', FixedAsset::rp($summary['accumulated']), 'text-orange-600'],
            ['Nilai Buku', FixedAsset::rp($summary['book_value']), 'text-blue-600'],
            ['Penyusutan Bulan Ini', FixedAsset::rp($summary['month_dep']), 'text-gray-800'],
            ['Dibukukan s.d.', $summary['last_period'] ? FixedAsset::periodLabel($summary['last_period']) : 'Belum ada', 'text-gray-800'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    @if($canManage)
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h2 class="font-semibold text-gray-800 mb-1"><i class="fas fa-calculator text-blue-500 mr-1"></i> Bukukan Penyusutan</h2>
            <p class="text-xs text-gray-500 mb-3">Membukukan penyusutan semua aset sampai periode yang dipilih (bulan terlewat ikut disusul, aman dijalankan ulang). Otomatis tiap tanggal 1 untuk bulan lalu bila fitur aktif.</p>
            <form method="POST" action="{{ route('fixed-assets.run') }}" class="flex flex-wrap items-end gap-2" onsubmit="return confirm('Bukukan penyusutan sampai periode ini?')">
                @csrf
                <div><label class="block text-xs text-gray-500">Sampai periode</label>
                    <input type="month" name="period" value="{{ $defaultPeriod }}" max="{{ now()->format('Y-m') }}" class="{{ $inp }}" required>
                </div>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700" @disabled(!$settings['fixed_assets_enabled'])><i class="fas fa-play mr-1"></i> Bukukan</button>
            </form>
        </div>

        <details class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <summary class="font-semibold text-gray-800 cursor-pointer"><i class="fas fa-gear text-gray-500 mr-1"></i> Pengaturan &amp; Jurnal Akuntansi</summary>
            <form method="POST" action="{{ route('fixed-assets.settings.update') }}" class="space-y-3 mt-3">
                @csrf
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="fixed_assets_enabled" value="1" @checked($settings['fixed_assets_enabled']) class="rounded"> Aktifkan Aset Tetap &amp; Penyusutan (penyusutan otomatis bulanan)</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="fixed_assets_journal_enabled" value="1" @checked($settings['fixed_assets_journal_enabled']) class="rounded"> Posting jurnal ke Akuntansi</label>
                <p class="text-xs text-gray-500">Jurnal penyusutan: Dr Beban Penyusutan / Cr Akumulasi Penyusutan. Jurnal pelepasan: Dr Akumulasi + Dr Penerimaan (harga jual) + Dr Rugi / Cr Aset Tetap (harga perolehan) + Cr Laba. Perolehan aset tidak dijurnal di sini (catat lewat Transaksi Kas / jurnal manual / saldo awal). Akun kas/bank &amp; akun induk tidak bisa dipilih. Jurnal hanya dibuat bila akun yang dibutuhkan lengkap dan seimbang.</p>
                <div><label class="block text-xs text-gray-500">Jurnal mulai periode (opsional)</label>
                    <input type="month" name="fixed_assets_journal_start" value="{{ $settings['fixed_assets_journal_start'] }}" class="{{ $inp }}">
                    <p class="text-xs text-gray-400 mt-1">Penyusutan sebelum periode ini tidak dijurnal (dianggap sudah ada di saldo awal akun Akumulasi Penyusutan).</p>
                </div>
                @foreach(FixedAssetJournal::ACCOUNT_SETTINGS as $key => $label)
                <div><label class="block text-xs text-gray-500">Akun {{ $label }}</label>
                    <select name="{{ $key }}" class="{{ $inp }} bg-white">
                        <option value="0">— belum diatur —</option>
                        @foreach($accountOptions as $id => $name)<option value="{{ $id }}" @selected($settings[$key] === $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                @endforeach
                @if(!$accountOptions)<p class="text-xs text-yellow-700">Bagan Akun (COA) belum tersedia — jurnal tidak bisa dibuat.</p>@endif
                <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-save mr-1"></i> Simpan Pengaturan</button>
            </form>
        </details>
    </div>
    @endif

    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 grid grid-cols-2 md:grid-cols-5 gap-3 items-end">
        <div class="col-span-2 md:col-span-1"><label class="block text-xs text-gray-500">Cari</label>
            <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Kode / nama / nomor seri" class="{{ $inp }}"></div>
        <div><label class="block text-xs text-gray-500">Kategori</label>
            <select name="category" class="{{ $inp }} bg-white"><option value="">Semua</option>
                @foreach(FixedAsset::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected($filters['category'] === $k)>{{ $v }}</option>@endforeach
            </select></div>
        <div><label class="block text-xs text-gray-500">Lokasi</label>
            <select name="location_type" class="{{ $inp }} bg-white"><option value="">Semua</option>
                @foreach(FixedAsset::LOCATION_TYPES as $k => $v)<option value="{{ $k }}" @selected($filters['location_type'] === $k)>{{ $v }}</option>@endforeach
                <option value="none" @selected($filters['location_type'] === 'none')>Tanpa lokasi</option>
            </select></div>
        <div><label class="block text-xs text-gray-500">Status</label>
            <select name="status" class="{{ $inp }} bg-white"><option value="">Semua</option>
                <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                <option value="disposed" @selected($filters['status'] === 'disposed')>Dilepas</option>
            </select></div>
        <div class="flex gap-2">
            <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter mr-1"></i> Filter</button>
            <a href="{{ route('fixed-assets.index') }}" class="px-3 py-2 text-sm text-gray-500 hover:text-gray-700">Reset</a>
        </div>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr>
                    <th class="px-4 py-2 text-left">Aset</th>
                    <th class="px-4 py-2 text-left">Kategori</th>
                    <th class="px-4 py-2 text-left">Lokasi</th>
                    <th class="px-4 py-2 text-left">Perolehan</th>
                    <th class="px-4 py-2 text-right">Harga</th>
                    <th class="px-4 py-2 text-right">Akumulasi</th>
                    <th class="px-4 py-2 text-right">Nilai Buku</th>
                    <th class="px-4 py-2 text-left">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($assets as $a)
                @php $pos = $positions[$a->id]; @endphp
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-2">
                        <a href="{{ route('fixed-assets.show', $a->id) }}" class="font-medium text-blue-600 hover:underline">{{ $a->code }}</a>
                        <p class="text-xs text-gray-500">{{ $a->name }}@if($a->serial_number) · SN {{ $a->serial_number }}@endif</p>
                    </td>
                    <td class="px-4 py-2">{{ $a->categoryLabel() }}<p class="text-xs text-gray-400">{{ $a->methodLabel() }} · {{ $a->useful_life_months }} bln</p></td>
                    <td class="px-4 py-2">{{ $a->locationLabel() }}</td>
                    <td class="px-4 py-2 whitespace-nowrap">{{ $a->acquisition_date?->format('d/m/Y') }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($a->cost) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap">{{ FixedAsset::rp($pos['accumulated']) }}</td>
                    <td class="px-4 py-2 text-right whitespace-nowrap font-medium">{{ FixedAsset::rp($pos['book_value']) }}</td>
                    <td class="px-4 py-2">
                        @if($a->isDisposed())
                        <span class="px-2 py-0.5 text-xs rounded-full bg-gray-100 text-gray-600">{{ $a->statusLabel() }}</span>
                        @elseif($pos['book_value'] <= (float) $a->residual_value && $pos['acquired'])
                        <span class="px-2 py-0.5 text-xs rounded-full bg-yellow-50 text-yellow-700">Habis disusutkan</span>
                        @else
                        <span class="px-2 py-0.5 text-xs rounded-full bg-green-50 text-green-700">Aktif</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">Belum ada aset tetap{{ array_filter($filters) ? ' yang cocok dengan filter' : '' }}.@if($canManage && !array_filter($filters)) Tambahkan aset atau impor lewat Pengaturan → Import Data.@endif</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $assets->links() }}
</div>
@endsection
