@extends('layouts.app')
@section('title', 'Request Import')

@section('content')
<div class="space-y-5">

    {{-- Header --}}
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Request Import</h1>
            <p class="text-sm text-gray-500 mt-0.5">Permintaan import data dari reseller yang memerlukan persetujuan.</p>
        </div>
    </div>

    @if(session('success'))
    <div class="p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-sm flex items-center gap-2">
        <i class="fas fa-check-circle text-emerald-500"></i> {{ session('success') }}
    </div>
    @endif

    {{-- Stats --}}
    <div class="grid grid-cols-3 gap-4">
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-center">
            <p class="text-2xl font-bold text-amber-700">{{ $stats['pending'] }}</p>
            <p class="text-xs text-amber-600 mt-0.5">Menunggu</p>
        </div>
        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4 text-center">
            <p class="text-2xl font-bold text-emerald-700">{{ $stats['approved'] }}</p>
            <p class="text-xs text-emerald-600 mt-0.5">Disetujui</p>
        </div>
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 text-center">
            <p class="text-2xl font-bold text-red-700">{{ $stats['rejected'] }}</p>
            <p class="text-xs text-red-600 mt-0.5">Ditolak</p>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-xl border border-gray-200 p-4 flex flex-wrap gap-3 items-end">
        <div class="flex-1 min-w-[160px]">
            <label class="block text-xs font-medium text-gray-600 mb-1">Reseller</label>
            <select name="reseller_id" class="w-full text-sm border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-300">
                <option value="">Semua Reseller</option>
                @foreach($resellers as $rs)
                <option value="{{ $rs->id }}" @selected(request('reseller_id') == $rs->id)>{{ $rs->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-[140px]">
            <label class="block text-xs font-medium text-gray-600 mb-1">Tipe</label>
            <select name="type" class="w-full text-sm border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-300">
                <option value="">Semua Tipe</option>
                @foreach(\App\Models\ResellerImportRequest::$typeLabels as $key => $label)
                <option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-[140px]">
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="w-full text-sm border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-300">
                <option value="">Semua Status</option>
                <option value="pending"  @selected(request('status') === 'pending')>Menunggu</option>
                <option value="approved" @selected(request('status') === 'approved')>Disetujui</option>
                <option value="rejected" @selected(request('status') === 'rejected')>Ditolak</option>
            </select>
        </div>
        <button type="submit" class="px-4 py-2 bg-purple-600 hover:bg-purple-700 text-white text-sm font-medium rounded-lg transition-colors">
            <i class="fas fa-filter mr-1"></i> Filter
        </button>
        @if(request()->hasAny(['reseller_id','type','status']))
        <a href="{{ route('kemitraan.import-requests') }}" class="px-4 py-2 border border-gray-200 text-gray-600 text-sm rounded-lg hover:bg-gray-50 transition-colors">Reset</a>
        @endif
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-100">
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Reseller</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Tipe</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">File</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide">Baris</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Status</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Tanggal</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($importRequests as $req)
                @php
                    $statusCfg = match($req->status) {
                        'pending'  => ['bg'=>'bg-amber-100',   'text'=>'text-amber-700',  'label'=>'Menunggu'],
                        'approved' => ['bg'=>'bg-emerald-100', 'text'=>'text-emerald-700','label'=>'Disetujui'],
                        'rejected' => ['bg'=>'bg-red-100',     'text'=>'text-red-700',    'label'=>'Ditolak'],
                        default    => ['bg'=>'bg-gray-100',    'text'=>'text-gray-700',   'label'=>$req->status],
                    };
                @endphp
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-3 font-medium text-gray-800">{{ $req->reseller?->name ?? '—' }}</td>
                    <td class="px-4 py-3">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-purple-100 text-purple-700">
                            {{ $req->typeLabel() }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-gray-500 text-xs max-w-[180px] truncate">{{ $req->filename ?? '—' }}</td>
                    <td class="px-4 py-3 text-center">
                        <span class="font-semibold text-gray-700">{{ $req->rowCount() }}</span>
                        @if($req->total_rows && $req->rowCount() < $req->total_rows)
                        <span class="text-gray-400 text-xs">/{{ $req->total_rows }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold {{ $statusCfg['bg'] }} {{ $statusCfg['text'] }}">
                            {{ $statusCfg['label'] }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-gray-500 text-xs">{{ $req->created_at->locale('id')->isoFormat('D MMM YY, HH:mm') }}</td>
                    <td class="px-4 py-3">
                        <a href="{{ route('kemitraan.import-requests.show', $req) }}"
                           class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 transition-colors">
                            <i class="fas fa-eye text-[10px]"></i> Detail
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="px-4 py-10 text-center text-gray-400 text-sm">
                        <i class="fas fa-inbox text-2xl mb-2 block opacity-30"></i>
                        Belum ada permintaan import
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>

        @if($importRequests->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $importRequests->links() }}
        </div>
        @endif
    </div>

</div>
@endsection
