@extends('layouts.app')
@section('title', 'Tagihan Reseller')
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Tagihan</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Tagihan Reseller</h1>
            <p class="text-gray-500 text-sm mt-1">Invoice yang berasal dari pelanggan-pelanggan reseller.</p>
        </div>
        <button type="button" onclick="document.getElementById('modal-bulk').classList.remove('hidden')"
                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-magic"></i> Bulk Generate Invoice
        </button>
    </div>

    @if(session('success'))<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>@endif

    {{-- Modal Bulk Generate --}}
    <div id="modal-bulk" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-magic mr-2 text-blue-500"></i>Bulk Generate Invoice Reseller</h3>
                <button onclick="document.getElementById('modal-bulk').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
            </div>
            <form method="POST" action="{{ route('kemitraan.invoices.bulk-generate') }}" class="p-5 space-y-3">
                @csrf
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Reseller</label>
                    <select name="reseller_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                        <option value="">— Semua Reseller —</option>
                        @foreach ($resellers as $r)
                        <option value="{{ $r->id }}" @selected(request('reseller_id') == $r->id)>{{ $r->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Bulan Periode <span class="text-red-500">*</span></label>
                    <input type="month" name="month" value="{{ now()->format('Y-m') }}" required
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal Invoice (opsional)</label>
                    <input type="date" name="invoice_date" value="{{ now()->toDateString() }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <p class="text-[11px] text-gray-400 mt-1">Default: hari ini.</p>
                </div>
                <p class="text-[11px] text-blue-700 bg-blue-50 border border-blue-200 rounded-lg p-2 leading-relaxed">
                    <i class="fas fa-info-circle"></i> Hanya pelanggan <strong>aktif</strong> dari reseller yang dipilih yang akan di-generate. Harga otomatis pakai harga reseller jika ada, fallback ke harga paket utama.
                </p>
                <div class="flex gap-2 pt-2">
                    <button type="button" onclick="document.getElementById('modal-bulk').classList.add('hidden')"
                            class="flex-1 px-3 py-2 border border-gray-300 text-gray-700 text-sm rounded-lg hover:bg-gray-50">Batal</button>
                    <button type="submit" class="flex-1 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                        <i class="fas fa-magic mr-1"></i> Generate
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <form method="GET" class="p-4 border-b border-gray-200 flex flex-wrap gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nomor invoice / pelanggan…"
                   class="flex-1 min-w-[240px] border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <select name="reseller_id" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="">— Semua Reseller —</option>
                @foreach ($resellers as $r)
                <option value="{{ $r->id }}" @selected(request('reseller_id') == $r->id)>{{ $r->name }}</option>
                @endforeach
            </select>
            <select name="status" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <option value="">— Semua Status —</option>
                <option value="paid"    @selected(request('status')==='paid')>Paid</option>
                <option value="unpaid"  @selected(request('status')==='unpaid')>Unpaid</option>
                <option value="partial" @selected(request('status')==='partial')>Partial</option>
                <option value="overdue" @selected(request('status')==='overdue')>Overdue</option>
            </select>
            <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800"><i class="fas fa-filter"></i></button>
            @if(request()->hasAny(['search','reseller_id','status']))
            <a href="{{ route('kemitraan.invoices') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">No. Invoice</th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Reseller</th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Periode</th>
                        <th class="px-4 py-1 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Jatuh Tempo</th>
                        <th class="px-4 py-1 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($invoices as $inv)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1">
                            <div class="text-sm font-mono font-medium text-blue-600">{{ $inv->invoice_number }}</div>
                            <div class="text-[11px] text-gray-400">{{ \Carbon\Carbon::parse($inv->invoice_date)->format('d M Y') }}</div>
                        </td>
                        <td class="px-4 py-1">
                            <div class="text-sm font-medium text-gray-800">{{ $inv->customer?->name ?? '—' }}</div>
                            <div class="text-xs text-gray-400">{{ $inv->customer?->customer_id }}</div>
                        </td>
                        <td class="px-4 py-1">
                            @if ($inv->customer?->reseller)
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full bg-purple-100 text-purple-700">{{ $inv->customer->reseller->name }}</span>
                            @else <span class="text-xs text-gray-300">—</span> @endif
                        </td>
                        <td class="px-4 py-1 text-xs text-gray-700">{{ $inv->package?->name ?? '—' }}</td>
                        <td class="px-4 py-1 text-xs text-gray-500">
                            {{ \Carbon\Carbon::parse($inv->period_start)->format('d M') }} - {{ \Carbon\Carbon::parse($inv->period_end)->format('d M Y') }}
                        </td>
                        <td class="px-4 py-1 text-right text-sm font-semibold font-mono">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</td>
                        <td class="px-4 py-1 text-xs text-gray-500">{{ \Carbon\Carbon::parse($inv->due_date)->format('d M Y') }}</td>
                        <td class="px-4 py-1">
                            @if($inv->status === 'temporarily_off')
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">Temporarily Off</span>
                            @else
                            <span class="badge-{{ $inv->status }}">{{ ucfirst($inv->status) }}</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="text-center py-12 text-gray-400">
                        <i class="fas fa-file-invoice text-4xl mb-2 block"></i>Belum ada tagihan reseller.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-gray-200">{{ $invoices->links() }}</div>
    </div>
</div>
@endsection
