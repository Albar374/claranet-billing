@extends('portal.layout')
@section('title', 'Tagihan')

@section('content')
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <div class="flex items-center justify-between mb-5">
        <h2 class="text-base font-bold text-gray-800 flex items-center gap-2">
            <i class="fas fa-file-invoice text-blue-500"></i> Tagihan Saya
        </h2>
        {{-- Filter status --}}
        <form method="GET" class="flex items-center gap-2">
            <select name="status" onchange="this.form.submit()"
                    class="px-3 py-1.5 border border-gray-200 rounded-xl text-xs text-gray-700 focus:outline-none focus:ring-2 bg-white">
                <option value="">Semua Status</option>
                <option value="belum_lunas" {{ request('status') === 'belum_lunas' ? 'selected' : '' }}>Belum Lunas</option>
                <option value="unpaid" {{ request('status') === 'unpaid' ? 'selected' : '' }}>Unpaid</option>
                <option value="paid"   {{ request('status') === 'paid'   ? 'selected' : '' }}>Paid</option>
                <option value="overdue"{{ request('status') === 'overdue' ? 'selected' : '' }}>Overdue</option>
            </select>
        </form>
    </div>

    @forelse($invoices as $inv)
    @php
        $sc = [
            'paid'    => ['bg'=>'bg-purple-100','text'=>'text-purple-700','label'=>'Lunas'],
            'unpaid'  => ['bg'=>'bg-yellow-100','text'=>'text-yellow-700','label'=>'Belum Bayar'],
            'overdue' => ['bg'=>'bg-red-100','text'=>'text-red-700','label'=>'Jatuh Tempo'],
            'cancelled'=>['bg'=>'bg-gray-100','text'=>'text-gray-600','label'=>'Dibatalkan'],
        ];
        $s = $sc[$inv->status] ?? ['bg'=>'bg-gray-100','text'=>'text-gray-600','label'=>ucfirst($inv->status)];
    @endphp
    <div class="border border-gray-100 rounded-xl p-4 mb-3 hover:border-purple-200 transition-colors">
        <div class="flex items-start justify-between gap-3">
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2 mb-1 flex-wrap">
                    <span class="text-xs font-mono text-gray-400">{{ $inv->invoice_number }}</span>
                    <span class="text-xs px-2 py-0.5 rounded-full font-semibold {{ $s['bg'] }} {{ $s['text'] }}">
                        {{ $s['label'] }}
                    </span>
                </div>
                <p class="font-bold text-gray-800">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</p>
                <p class="text-xs text-gray-500 mt-0.5">
                    Periode: {{ \Carbon\Carbon::parse($inv->period_start)->isoFormat('D MMM') }} – {{ \Carbon\Carbon::parse($inv->period_end)->isoFormat('D MMM YYYY') }}
                </p>
                <p class="text-xs text-gray-400">
                    Jatuh tempo: {{ \Carbon\Carbon::parse($inv->due_date)->isoFormat('D MMMM YYYY') }}
                </p>
                @if($inv->due_at && $inv->status === 'unpaid')
                <div class="flex items-center gap-1 mt-1">
                    <i class="fas fa-clock text-amber-500 text-xs"></i>
                    <span class="text-xs font-mono font-bold text-amber-600"
                          data-countdown="{{ $inv->due_at->timestamp }}">--:--:--</span>
                </div>
                @elseif($inv->due_at && $inv->status === 'overdue')
                <div class="flex items-center gap-1 mt-1">
                    <i class="fas fa-clock text-red-500 text-xs"></i>
                    <span class="text-xs font-mono font-bold text-red-600">Waktu Habis</span>
                </div>
                @endif
            </div>
            <div class="flex flex-col gap-2 items-end shrink-0">
                <a href="{{ $inv->publicUrl() }}"
                   class="inline-flex items-center gap-1 px-3 py-1.5 bg-gray-100 text-gray-600 text-xs font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    <i class="fas fa-eye text-xs"></i> Lihat
                </a>
                @if(in_array($inv->status, ['unpaid','overdue']))
                <a href="{{ $inv->payUrl() }}"
                   class="inline-flex items-center gap-1 px-3 py-1.5 bg-purple-600 text-white text-xs font-semibold rounded-xl hover:bg-purple-600 transition-colors">
                    <i class="fas fa-credit-card text-xs"></i> Bayar
                </a>
                @elseif($inv->status === 'paid')
                <p class="text-xs text-purple-600 font-medium">
                    <i class="fas fa-check-circle"></i>
                    {{ $inv->paid_at ? \Carbon\Carbon::parse($inv->paid_at)->isoFormat('D MMM YYYY') : 'Lunas' }}
                </p>
                @endif
            </div>
        </div>
        @include('features.bank-mutation.partials.portal-invoice', ['inv' => $inv]) {{-- MUTASI BANK --}}
    </div>
    @empty
    <div class="text-center py-10">
        <i class="fas fa-file-invoice text-gray-200 text-4xl mb-3 block"></i>
        <p class="text-gray-400 text-sm">Tidak ada tagihan ditemukan.</p>
    </div>
    @endforelse

    @if($invoices->hasPages())
    <div class="mt-4">{{ $invoices->links() }}</div>
    @endif
@include('features.branch.profile.portal-invoices')
</div>
@endsection

@push('scripts')
<script>
(function() {
    function pad(n) { return String(n).padStart(2,'0'); }
    function tick(el, target) {
        var diff = target - Math.floor(Date.now() / 1000);
        if (diff <= 0) {
            el.innerHTML = '<span class="text-red-600 font-bold">Waktu Habis</span>';
            return;
        }
        var h = Math.floor(diff / 3600), m = Math.floor((diff % 3600) / 60), s = diff % 60;
        el.textContent = pad(h) + ':' + pad(m) + ':' + pad(s);
        setTimeout(function() { tick(el, target); }, 1000);
    }
    document.querySelectorAll('[data-countdown]').forEach(function(el) {
        tick(el, parseInt(el.dataset.countdown));
    });
})();
</script>
@endpush
