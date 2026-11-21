@extends('layouts.app')

@section('title', 'Hutang Vendor')

@section('content')
@php
    $canEdit = auth()->user()->canEditMenu('finance.bills.index');
    // Kelas literal (bukan interpolasi) agar terdeteksi Tailwind saat build.
    $badge = ['unpaid' => 'bg-red-100 text-red-700', 'partial' => 'bg-amber-100 text-amber-700', 'paid' => 'bg-green-100 text-green-700', 'void' => 'bg-gray-100 text-gray-500'];
@endphp
<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Hutang Vendor</h1>
            <p class="text-sm text-gray-500 mt-1">Tagihan dari supplier/vendor yang wajib dibayar perusahaan</p>
        </div>
        @if($canEdit)
        <a href="{{ route('finance.bills.create') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
            <i class="fas fa-plus"></i> Tagihan Baru
        </a>
        @endif
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif

    {{-- Ringkasan hutang terbuka --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <a href="{{ route('finance.bills.index', ['due' => 'open']) }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 hover:border-blue-200">
            <p class="text-xs text-gray-500">Total Hutang (belum lunas)</p>
            <p class="text-xl font-bold text-gray-800">{{ format_currency($summary['open_total']) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $summary['open_count'] }} tagihan</p>
        </a>
        <a href="{{ route('finance.bills.index', ['due' => 'soon']) }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 hover:border-amber-200">
            <p class="text-xs text-gray-500">Jatuh Tempo ≤ 7 Hari</p>
            <p class="text-xl font-bold text-amber-600">{{ format_currency($summary['due_soon_total']) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $summary['due_soon_count'] }} tagihan</p>
        </a>
        <a href="{{ route('finance.bills.index', ['due' => 'overdue']) }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 hover:border-red-200">
            <p class="text-xs text-gray-500">Lewat Jatuh Tempo</p>
            <p class="text-xl font-bold text-red-600">{{ format_currency($summary['overdue_total']) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $summary['overdue_count'] }} tagihan</p>
        </a>
    </div>

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3">
        <select name="status" class="w-full min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <option value="">Semua Status</option>
            @foreach(\App\Models\FinanceBill::STATUSES as $v => $l)
            <option value="{{ $v }}" @selected(request('status') === $v)>{{ $l }}</option>
            @endforeach
        </select>
        <select name="due" class="w-full min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <option value="">Semua Jatuh Tempo</option>
            <option value="open" @selected(request('due') === 'open')>Belum lunas</option>
            <option value="soon" @selected(request('due') === 'soon')>Jatuh tempo ≤ 7 hari</option>
            <option value="overdue" @selected(request('due') === 'overdue')>Lewat jatuh tempo</option>
        </select>
        <select name="category_id" class="w-full min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <option value="">Semua Kategori</option>
            @foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category_id') == $c->id)>{{ $c->name }}</option>@endforeach
        </select>
        <input type="date" name="from" value="{{ request('from') }}" title="Tgl tagihan dari" class="w-full min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm">
        <input type="date" name="to" value="{{ request('to') }}" title="Tgl tagihan sampai" class="w-full min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm">
        <div class="flex gap-2 min-w-0">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari supplier / no..." class="flex-1 min-w-0 border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <button class="px-3 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-search"></i></button>
        </div>
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Supplier</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Tgl Tagihan</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Jatuh Tempo</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Nominal</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Sisa</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($bills as $b)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-xs font-mono text-gray-400 whitespace-nowrap">
                            <a href="{{ route('finance.bills.show', $b) }}" class="hover:text-blue-600">{{ $b->bill_number }}</a>
                        </td>
                        <td class="px-4 py-2 text-sm text-gray-700">
                            <a href="{{ route('finance.bills.show', $b) }}" class="font-medium hover:text-blue-600">{{ $b->supplier_name }}</a>
                            <span class="block text-[11px] text-gray-400">{{ $b->category->name ?? 'Tanpa kategori' }}{{ $b->description ? ' · ' . \Illuminate\Support\Str::limit($b->description, 50) : '' }}</span>
                        </td>
                        <td class="px-4 py-2 text-sm text-gray-500 whitespace-nowrap">{{ $b->bill_date->format('d/m/Y') }}</td>
                        <td class="px-4 py-2 text-sm whitespace-nowrap {{ $b->is_overdue ? 'text-red-600 font-semibold' : 'text-gray-500' }}">
                            {{ $b->due_date->format('d/m/Y') }}
                            @if($b->is_overdue)<span class="block text-[11px] font-normal">lewat {{ (int) $b->due_date->diffInDays(now()->startOfDay()) }} hari</span>@endif
                        </td>
                        <td class="px-4 py-2 text-sm text-right text-gray-700 whitespace-nowrap">{{ format_currency($b->amount) }}</td>
                        <td class="px-4 py-2 text-sm text-right font-semibold whitespace-nowrap {{ $b->remaining > 0 ? 'text-red-600' : 'text-gray-400' }}">{{ format_currency($b->remaining) }}</td>
                        <td class="px-4 py-2">
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $badge[$b->status] ?? 'bg-gray-100 text-gray-500' }} whitespace-nowrap">{{ $b->status_label }}</span>
                        </td>
                        <td class="px-4 py-2">
                            <div class="flex items-center justify-end gap-1">
                                @if($b->attachment)<a href="{{ asset('storage/'.$b->attachment) }}" target="_blank" class="p-1.5 text-gray-400 hover:text-gray-700" title="Lampiran"><i class="fas fa-paperclip text-xs"></i></a>@endif
                                @if($canEdit && in_array($b->status, \App\Models\FinanceBill::OPEN_STATUSES, true))
                                <a href="{{ route('finance.bills.show', $b) }}#bayar" class="px-2 py-1 rounded-lg text-xs font-medium text-white bg-green-600 hover:bg-green-700" title="Bayar">Bayar</a>
                                @endif
                                <a href="{{ route('finance.bills.show', $b) }}" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Detail"><i class="fas fa-eye text-xs"></i></a>
                                @if($canEdit && $b->status !== 'void')
                                <a href="{{ route('finance.bills.edit', $b) }}" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Edit"><i class="fas fa-pen text-xs"></i></a>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">Belum ada tagihan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-gray-100">{{ $bills->links() }}</div>
    </div>
</div>

{{-- Dropdown filter bisa dicari --}}
@include('partials.searchable-select')
@endsection
