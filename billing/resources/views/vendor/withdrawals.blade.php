@extends('layouts.app')
@section('title', 'Pencairan Vendor')
@section('breadcrumb')
<a href="{{ route('vendor.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-screwdriver-wrench mr-1"></i> Vendor</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Pencairan</span>
@endsection

@php
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
    $badge = ['pending' => 'bg-yellow-100 text-yellow-800', 'processing' => 'bg-blue-100 text-blue-800', 'completed' => 'bg-green-100 text-green-800', 'rejected' => 'bg-red-100 text-red-700'];
    $next = ['pending' => ['processing' => 'Proses', 'rejected' => 'Tolak'], 'processing' => ['completed' => 'Selesaikan', 'rejected' => 'Tolak']];
@endphp

@section('content')
<div class="space-y-4" x-data="{ wd: null }">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Pencairan Vendor</h1>
        <p class="text-gray-500 text-sm mt-1">Pengajuan pencairan bagi hasil dari vendor. Alur: Menunggu → Diproses → Selesai (atau Ditolak).</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Menunggu</p>
            <p class="text-2xl font-bold text-yellow-600 mt-1">{{ $rp($summary['pending']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Diproses</p>
            <p class="text-2xl font-bold text-blue-600 mt-1">{{ $rp($summary['processing']) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
            <p class="text-xs text-gray-500 uppercase font-semibold">Selesai</p>
            <p class="text-2xl font-bold text-green-600 mt-1">{{ $rp($summary['completed']) }}</p>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <form method="GET" action="{{ route('vendor.withdrawals') }}" class="p-3 border-b border-gray-200 flex gap-2 flex-wrap items-center">
            <select name="status" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="">— Semua Status —</option>
                @foreach(['pending' => 'Menunggu', 'processing' => 'Diproses', 'completed' => 'Selesai', 'rejected' => 'Ditolak'] as $k => $l)
                    <option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>
                @endforeach
            </select>
            <select name="vendor_id" onchange="this.form.submit()" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="">— Semua Vendor —</option>
                @foreach($vendors as $v)
                    <option value="{{ $v->id }}" @selected(request('vendor_id') == $v->id)>{{ $v->name }}</option>
                @endforeach
            </select>
            @if(request()->hasAny(['status','vendor_id']))
            <a href="{{ route('vendor.withdrawals') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
            @endif
            <span class="text-xs text-gray-400 ml-auto">{{ $withdrawals->total() }} pengajuan</span>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Vendor</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Rekening</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Jumlah</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Catatan</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase w-28">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($withdrawals as $w)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5 text-xs text-gray-600">{{ $w->created_at?->format('d M Y H:i') }}</td>
                        <td class="px-4 py-1.5">
                            @if($w->vendor)
                                <a href="{{ route('vendor.show', $w->vendor) }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $w->vendor->name }}</a>
                            @else <span class="text-gray-400">Vendor #{{ $w->vendor_id }} (dihapus)</span> @endif
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-600">
                            @if($w->vendor && ($w->vendor->bank_name || $w->vendor->bank_account))
                                {{ $w->vendor->bank_name }} <span class="font-mono">{{ $w->vendor->bank_account }}</span>
                                @if($w->vendor->bank_holder)<div class="text-gray-400">a.n. {{ $w->vendor->bank_holder }}</div>@endif
                            @else <span class="text-gray-300">—</span> @endif
                        </td>
                        <td class="px-4 py-1.5 text-right font-mono font-semibold">{{ $rp($w->amount) }}</td>
                        <td class="px-4 py-1.5 text-center">
                            <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full {{ $badge[$w->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $w->statusLabel() }}</span>
                            @if($w->approver)<div class="text-[11px] text-gray-400 mt-0.5">{{ $w->approver->name }} · {{ $w->approved_at?->format('d/m/Y') }}</div>@endif
                        </td>
                        <td class="px-4 py-1.5 text-xs text-gray-600 max-w-[260px]">
                            {{ $w->notes ?: '—' }}
                            @if($w->proof_image)<div><a href="{{ asset('storage/' . $w->proof_image) }}" target="_blank" class="text-blue-600 hover:underline"><i class="fas fa-image mr-1"></i>Bukti transfer</a></div>@endif
                        </td>
                        <td class="px-4 py-1.5 text-center">
                            @if(isset($next[$w->status]))
                            <button type="button" @click="wd = @js(['id' => $w->id, 'vendor' => $w->vendor?->name ?? ('#' . $w->vendor_id), 'amount' => $rp($w->amount), 'status' => $w->status, 'notes' => $w->notes, 'url' => route('vendor.withdrawals.update', $w), 'options' => $next[$w->status]])"
                                    class="px-2.5 py-1 text-xs rounded-lg bg-blue-600 text-white hover:bg-blue-700"><i class="fas fa-gear mr-1"></i>Proses</button>
                            @else <span class="text-xs text-gray-300">—</span> @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="text-center py-12 text-gray-400">
                        <i class="fas fa-money-check-dollar text-4xl mb-2 block"></i>{{ request()->hasAny(['status','vendor_id']) ? 'Tidak ada pencairan yang cocok dengan filter.' : 'Belum ada pengajuan pencairan.' }}
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($withdrawals->hasPages())
        <div class="p-4 border-t border-gray-200">{{ $withdrawals->links() }}</div>
        @endif
    </div>

    {{-- Modal ubah status --}}
    <div x-show="wd" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @keydown.escape.window="wd = null">
        <form method="POST" :action="wd ? wd.url : '#'" enctype="multipart/form-data" @click.outside="wd = null"
              class="bg-white rounded-xl shadow-xl w-full max-w-md p-5 space-y-3">
            @csrf @method('PATCH')
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="font-semibold text-gray-800">Proses Pencairan</h3>
                    <p class="text-xs text-gray-500" x-text="wd ? (wd.vendor + ' · ' + wd.amount) : ''"></p>
                </div>
                <button type="button" @click="wd = null" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Status Baru</label>
                <select name="status" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <template x-for="(label, key) in (wd ? wd.options : {})" :key="key">
                        <option :value="key" x-text="label"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
                <textarea name="notes" rows="2" maxlength="500" :value="wd ? (wd.notes || '') : ''" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></textarea>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Bukti Transfer <span class="text-gray-400 font-normal">(opsional, gambar maks 5 MB)</span></label>
                <input type="file" name="proof_image" accept="image/*" class="w-full text-sm">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="wd = null" class="px-4 py-2 border border-gray-300 text-sm rounded-lg hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700">Simpan</button>
            </div>
        </form>
    </div>
</div>
@endsection
