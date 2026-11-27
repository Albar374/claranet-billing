@extends('layouts.app')
@section('title', 'Antrian Broadcast')
@section('breadcrumb')
<a href="{{ route('whatsapp.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fab fa-whatsapp mr-1"></i> WhatsApp</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-600">Antrian Broadcast</span>
@endsection

@section('content')
<div class="space-y-5">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Antrian Broadcast</h1>
            <p class="text-gray-500 text-sm mt-1">Broadcast massal Mode Aman — dikirim bertahap otomatis tiap menit.</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <a href="{{ route('whatsapp.safe.vcf') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-address-book"></i> Unduh Kontak (.vcf)
            </a>
            <a href="{{ route('whatsapp.index') }}#wa-safe-mode" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-shield-alt"></i> Pengaturan Mode Aman
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Mode Aman</p>
            <p class="text-lg font-bold {{ $cfg['enabled'] ? 'text-green-600' : 'text-gray-400' }}">{{ $cfg['enabled'] ? 'Aktif' : 'Nonaktif' }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Terkirim hari ini</p>
            <p class="text-lg font-bold text-gray-800">{{ $sentToday }} <span class="text-sm font-normal text-gray-400">/ {{ $cfg['daily_cap'] }}</span></p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">Aturan</p>
            <p class="text-sm text-gray-700">Jeda {{ $cfg['delay_min'] }}–{{ $cfg['delay_max'] }} dtk · batch {{ $cfg['batch_size'] }} / {{ $cfg['min_replies'] }} balasan · tunggu maks {{ $cfg['reply_timeout_min'] ? $cfg['reply_timeout_min'] . ' mnt' : 'tanpa batas' }}</p>
        </div>
    </div>

    @if(!$ready)
        <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
            Tabel antrian belum tersedia. Jalankan migrasi terlebih dahulu.
        </div>
    @else
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="divide-y divide-gray-100">
            @forelse($broadcasts as $b)
                @php
                    $done = $b->sent + $b->failed;
                    $pct = $b->total > 0 ? min(100, round($done / $b->total * 100)) : 100;
                    $badge = [
                        'queued' => 'bg-blue-100 text-blue-700', 'running' => 'bg-green-100 text-green-700',
                        'paused' => 'bg-amber-100 text-amber-700', 'done' => 'bg-gray-100 text-gray-600',
                        'cancelled' => 'bg-red-100 text-red-600',
                    ][$b->status] ?? 'bg-gray-100 text-gray-600';
                    $label = ['queued' => 'Antri', 'running' => 'Berjalan', 'paused' => 'Dijeda', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'][$b->status] ?? $b->status;
                @endphp
                <div class="px-5 py-4">
                    <div class="flex items-start justify-between gap-3 flex-wrap">
                        <div class="min-w-0">
                            <a href="{{ route('whatsapp.safe.show', $b->id) }}" class="font-semibold text-gray-800 hover:underline">{{ $b->title ?: 'Broadcast #' . $b->id }}</a>
                            <span class="ml-2 text-xs px-2 py-0.5 rounded-full {{ $badge }}">{{ $label }}</span>
                            <p class="text-xs text-gray-500 mt-0.5">
                                {{ \App\Support\Features\WaSafe\WaSafeBroadcast::SOURCES[$b->source] ?? $b->source }} · dibuat {{ $b->created_at?->format('d M Y H:i') }}
                            </p>
                            <p class="text-sm text-gray-700 mt-1">{{ $states[$b->id] ?? '' }}</p>
                        </div>
                        <div class="flex gap-2 flex-wrap">
                            @if(in_array($b->status, ['queued', 'running'], true))
                                <form method="POST" action="{{ route('whatsapp.safe.pause', $b->id) }}">@csrf
                                    <button class="px-3 py-1.5 text-xs font-medium rounded-lg bg-amber-500 text-white hover:bg-amber-600"><i class="fas fa-pause mr-1"></i> Jeda</button>
                                </form>
                            @endif
                            @if($b->status === 'paused')
                                <form method="POST" action="{{ route('whatsapp.safe.resume', $b->id) }}">@csrf
                                    <button class="px-3 py-1.5 text-xs font-medium rounded-lg bg-green-600 text-white hover:bg-green-700"><i class="fas fa-play mr-1"></i> Lanjutkan</button>
                                </form>
                            @endif
                            @if(in_array($b->status, ['queued', 'running', 'paused'], true))
                                <form method="POST" action="{{ route('whatsapp.safe.cancel', $b->id) }}" onsubmit="return confirm('Batalkan broadcast ini? Pesan yang belum terkirim tidak akan dikirim.')">@csrf
                                    <button class="px-3 py-1.5 text-xs font-medium rounded-lg bg-white border border-red-200 text-red-600 hover:bg-red-50"><i class="fas fa-times mr-1"></i> Batalkan</button>
                                </form>
                            @endif
                            <a href="{{ route('whatsapp.safe.vcf', ['broadcast' => $b->id]) }}" class="px-3 py-1.5 text-xs font-medium rounded-lg bg-white border border-gray-200 text-gray-600 hover:bg-gray-50"><i class="fas fa-address-book mr-1"></i> .vcf</a>
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="h-2 bg-gray-100 rounded-full overflow-hidden flex">
                            <div class="h-full bg-green-500" style="width: {{ $b->total ? round($b->sent / $b->total * 100, 1) : 0 }}%"></div>
                            <div class="h-full bg-red-400" style="width: {{ $b->total ? round($b->failed / $b->total * 100, 1) : 0 }}%"></div>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">
                            {{ $b->sent }}/{{ $b->total }} terkirim ({{ $pct }}%) · {{ $b->replied }} balasan · {{ $b->failed }} gagal
                        </p>
                    </div>
                </div>
            @empty
                <div class="px-5 py-10 text-center text-sm text-gray-500">
                    <i class="fas fa-stream text-gray-300 text-3xl mb-2 block"></i>
                    Belum ada broadcast dalam antrian.
                </div>
            @endforelse
        </div>
    </div>
    <div>{{ $broadcasts->links() }}</div>
    @endif
</div>
@endsection
