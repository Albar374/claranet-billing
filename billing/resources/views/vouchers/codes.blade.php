@extends('layouts.app')
@section('title', 'Kode Voucher')
@section('breadcrumb')
<a href="{{ route('vouchers.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-wifi mr-1"></i> Voucher Hotspot</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Kode Voucher</span>
@endsection

@section('content')
<div class="space-y-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Kode Voucher</h1>
        <p class="text-gray-500 text-sm mt-1">Cari voucher dan lihat status pemakaian (status diperbarui lewat Sync dari Router).</p>
    </div>
    @include('vouchers._tabs')

    <form method="GET" class="flex items-center gap-2 flex-wrap text-sm">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari kode…" class="border border-gray-300 rounded-lg px-3 py-1.5 w-48">
        <select name="status" class="border border-gray-300 rounded-lg px-2 py-1.5">
            <option value="">Semua status</option>
            @foreach(\App\Models\HotspotVoucher::STATUSES as $k => [$lbl])<option value="{{ $k }}" @selected(request('status') === $k)>{{ $lbl }}</option>@endforeach
        </select>
        <select name="profile_id" class="border border-gray-300 rounded-lg px-2 py-1.5">
            <option value="">Semua profil</option>
            @foreach($profiles as $p)<option value="{{ $p->id }}" @selected(request('profile_id') == $p->id)>{{ $p->name }}</option>@endforeach
        </select>
        <select name="reseller_id" class="border border-gray-300 rounded-lg px-2 py-1.5">
            <option value="">Semua pemilik</option>
            @foreach($resellers as $r)<option value="{{ $r->id }}" @selected(request('reseller_id') == $r->id)>{{ $r->name }}</option>@endforeach
        </select>
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white"><i class="fas fa-search"></i></button>
        @unless(auth()->user()?->hidesNominal())
        <a href="{{ route('vouchers.codes.export', request()->only('q', 'status', 'profile_id', 'reseller_id')) }}" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-emerald-600 text-white hover:bg-emerald-700"><i class="fas fa-file-excel"></i> Ekspor Excel</a>
        @endunless
    </form>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Username</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Password</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Profil</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Batch</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Mitra</th>
                    <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                    <th class="px-3 py-2 text-center text-xs font-semibold text-gray-500 uppercase">Router</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Login pertama</th>
                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Berlaku s/d</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($vouchers as $v)
                @php [$slbl, $scls] = $v->statusLabel(); @endphp
                <tr class="hover:bg-gray-50">
                    <td class="px-3 py-1.5 font-mono font-semibold">{{ $v->username }}</td>
                    <td class="px-3 py-1.5 font-mono text-gray-600">{{ $v->password }}</td>
                    <td class="px-3 py-1.5">{{ $v->profile?->name }}</td>
                    <td class="px-3 py-1.5"><a href="{{ route('vouchers.batches.show', $v->batch_id) }}" class="font-mono text-blue-700 hover:underline">{{ $v->batch?->code }}</a></td>
                    <td class="px-3 py-1.5 text-purple-700">{{ $v->reseller?->name ?? '—' }}</td>
                    <td class="px-3 py-1.5 text-center"><span class="text-[11px] px-2 py-0.5 rounded-full {{ $scls }}">{{ $slbl }}</span></td>
                    <td class="px-3 py-1.5 text-center">{!! $v->pushed ? '<i class="fas fa-check text-emerald-600"></i>' : '<i class="fas fa-minus text-gray-300"></i>' !!}</td>
                    <td class="px-3 py-1.5 text-xs text-gray-500">{{ $v->first_used_at?->format('d/m/Y H:i') ?? '—' }}</td>
                    <td class="px-3 py-1.5 text-xs text-gray-500">{{ $v->expires_at?->format('d/m/Y H:i') ?? '—' }}</td>
                </tr>
                @empty
                <tr><td colspan="9" class="px-4 py-8 text-center text-gray-400">Tidak ada voucher.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 py-3 border-t border-gray-100">{{ $vouchers->links() }}</div>
    </div>
</div>
@endsection
