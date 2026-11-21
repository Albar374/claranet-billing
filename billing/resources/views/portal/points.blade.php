@extends('portal.layout')
@section('title', 'Poin Saya')

@section('content')

{{-- Header poin — gradient inline supaya pasti apply tanpa rebuild Tailwind --}}
<div class="rounded-2xl p-6 text-white" style="background:linear-gradient(90deg,#facc15 0%,#fb923c 100%);">
    <div class="flex items-center gap-4">
        <div class="w-16 h-16 bg-white/20 rounded-2xl flex items-center justify-center shrink-0">
            <i class="fas fa-star text-white text-3xl"></i>
        </div>
        <div>
            <p class="text-white opacity-90 text-sm font-medium">Total Poin Kamu</p>
            <p class="text-5xl font-extrabold leading-none">{{ number_format($totalPoints) }}</p>
            <p class="text-white opacity-90 text-sm mt-1">poin reward terkumpul</p>
        </div>
    </div>
</div>

{{-- Cara mendapatkan poin --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-3 flex items-center gap-2">
        <i class="fas fa-info-circle text-blue-500"></i> Cara Mendapatkan Poin
    </h3>
    <div class="grid grid-cols-2 gap-3">
        <div class="bg-blue-50 rounded-xl p-3 text-center">
            <i class="fas fa-credit-card text-blue-500 text-xl mb-1.5 block"></i>
            <p class="text-xs font-semibold text-blue-700">Bayar Tagihan</p>
            <p class="text-[11px] text-gray-500 mt-0.5">Dapatkan poin setiap pembayaran</p>
        </div>
        <div class="bg-purple-50 rounded-xl p-3 text-center">
            <i class="fas fa-user-plus text-purple-500 text-xl mb-1.5 block"></i>
            <p class="text-xs font-semibold text-purple-700">Referral</p>
            <p class="text-[11px] text-gray-500 mt-0.5">Ajak teman, dapat bonus poin</p>
        </div>
    </div>
</div>

{{-- Riwayat poin --}}
<div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
    <h3 class="text-sm font-bold text-gray-700 mb-4 flex items-center gap-2">
        <i class="fas fa-history text-yellow-500"></i> Riwayat Poin
    </h3>

    @if($history->isEmpty())
    <div class="text-center py-10">
        <div class="w-16 h-16 bg-yellow-50 rounded-2xl flex items-center justify-center mx-auto mb-3">
            <i class="fas fa-star text-yellow-300 text-2xl"></i>
        </div>
        <p class="text-sm font-semibold text-gray-500">Belum Ada Poin</p>
        <p class="text-xs text-gray-400 mt-1">Mulai kumpulkan poin dengan membayar tagihan tepat waktu.</p>
    </div>
    @else
    <div class="space-y-2">
        @foreach($history as $log)
        <div class="flex items-center gap-3 p-3 rounded-xl {{ $log->points > 0 ? 'bg-purple-50' : 'bg-red-50' }}">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0
                        {{ $log->points > 0 ? 'bg-purple-100' : 'bg-red-100' }}">
                <i class="fas {{ $log->points > 0 ? 'fa-plus text-purple-600' : 'fa-minus text-red-600' }} text-sm"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-gray-800 truncate">
                    {{ $log->description ?: $log->getTypeLabel() }}
                </p>
                <div class="flex items-center gap-2 mt-0.5">
                    <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-medium {{ $log->getTypeBadgeClass() }}">
                        {{ $log->getTypeLabel() }}
                    </span>
                    <span class="text-[11px] text-gray-400">{{ $log->created_at->diffForHumans() }}</span>
                </div>
            </div>
            <div class="text-right shrink-0">
                <span class="text-base font-extrabold {{ $log->points > 0 ? 'text-purple-600' : 'text-red-600' }}">
                    {{ $log->points > 0 ? '+' : '' }}{{ number_format($log->points) }}
                </span>
                <p class="text-[10px] text-gray-400">poin</p>
            </div>
        </div>
        @endforeach
    </div>

    @if($history->hasPages())
    <div class="mt-4">{{ $history->links() }}</div>
    @endif
    @endif
</div>

@endsection
