@extends('layouts.app')
@section('title', 'Izin Jaringan')
@section('breadcrumb')
<a href="{{ route('poles.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-tower-broadcast mr-1"></i> Sewa Tiang &amp; Izin</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">Izin Jaringan</span>
@endsection

@use('App\Support\Features\Poles\Poles')
@section('content')
@php $inp = 'px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Izin Jaringan</h1>
            <p class="text-gray-500 text-sm mt-1">Izin pemasangan tiang, galian, crossing, rekomendasi Pemda, izin penyelenggara — beserta masa berlaku dan dokumennya.</p>
        </div>
        @if($canManage)
        <div class="flex flex-wrap items-center gap-2">
            @if(\Illuminate\Support\Facades\Route::has('settings.import'))
            <a href="{{ route('settings.import') }}#form-imp-izin-jaringan" title="Impor izin jaringan (Excel) di Pengaturan › Import Data"
               class="inline-flex items-center gap-2 px-4 py-2 border border-gray-200 bg-white text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50"><i class="fas fa-file-import"></i> Impor</a>
            @endif
            <a href="{{ route('poles.permits.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-plus"></i> Izin Baru</a>
        </div>
        @endif
    </div>

    @include('features.poles.admin._nav', ['current' => 'permits'])

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="GET" class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-end gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama / penerbit / nomor izin..." class="{{ $inp }} flex-1 min-w-[180px]">
            <select name="permit_type" class="{{ $inp }} bg-white">
                <option value="">Semua jenis</option>
                @foreach(Poles::PERMIT_TYPES as $k => $v)<option value="{{ $k }}" @selected($type === $k)>{{ $v }}</option>@endforeach
            </select>
            <select name="state" class="{{ $inp }} bg-white">
                <option value="">Semua status</option>
                @foreach(['expired' => 'Kedaluwarsa', 'expiring' => 'Segera habis', 'valid' => 'Berlaku', 'revoked' => 'Dicabut'] as $k => $v)
                <option value="{{ $k }}" @selected($state === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700"><i class="fas fa-filter"></i></button>
            @unless(auth()->user()?->hidesNominal())
            <a href="{{ route('poles.permits.export', request()->only(['search', 'permit_type', 'state'])) }}" class="px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700" title="Ekspor sesuai filter"><i class="fas fa-file-excel mr-1"></i> Ekspor Excel</a>
            @endunless
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Izin</th>
                        <th class="px-4 py-3 text-left">Penerbit</th>
                        <th class="px-4 py-3 text-left">Cakupan</th>
                        <th class="px-4 py-3 text-left">Berlaku</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($permits as $p)
                    @php $st = $p->validityState(); @endphp
                    <tr class="hover:bg-gray-50 {{ $p->status === 'revoked' ? 'opacity-60' : '' }}">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-800">{{ $p->title }}</p>
                            <p class="text-xs text-gray-500">{{ $p->typeLabel() }}{{ $p->permit_number ? ' · No. ' . $p->permit_number : '' }}</p>
                        </td>
                        <td class="px-4 py-3 text-gray-700">{{ $p->issuer }}</td>
                        <td class="px-4 py-3 text-gray-600 text-xs">{{ $p->scopeLabel() }}</td>
                        <td class="px-4 py-3 text-gray-600">
                            {{ $p->valid_from?->format('d/m/Y') ?? '…' }} – {{ $p->valid_until?->format('d/m/Y') ?? 'tanpa batas' }}
                            @if($p->valid_until && in_array($st, ['expiring', 'expired'], true))
                            @php $dd = $p->daysToExpiry(); @endphp
                            <span class="block text-xs {{ $dd < 0 ? 'text-red-600 font-semibold' : 'text-yellow-700' }}">{{ $dd < 0 ? 'habis ' . abs($dd) . ' hari lalu' : ($dd === 0 ? 'habis hari ini' : $dd . ' hari lagi') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">@include('features.poles.admin._state', ['state' => $st])</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($p->document_path)
                            <a href="{{ route('poles.files.show', ['kind' => 'dokumen', 'id' => $p->id]) }}" target="_blank" rel="noopener" class="px-2 py-1 text-xs text-gray-700 hover:bg-gray-100 rounded" title="Dokumen"><i class="fas fa-paperclip"></i></a>
                            @endif
                            @if($canManage)
                            <a href="{{ route('poles.permits.edit', $p->id) }}" class="px-2 py-1 text-xs text-blue-700 hover:bg-blue-50 rounded"><i class="fas fa-pen"></i></a>
                            <form method="POST" action="{{ route('poles.permits.destroy', $p->id) }}" class="inline">
                                @csrf @method('DELETE')
                                <button type="submit" data-confirm="Hapus izin {{ $p->title }} beserta dokumennya?" class="px-2 py-1 text-xs text-red-600 hover:bg-red-50 rounded"><i class="fas fa-trash"></i></button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">Belum ada izin jaringan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $permits->links() }}</div>
    </div>
</div>
@endsection
