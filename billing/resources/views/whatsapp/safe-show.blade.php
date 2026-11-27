@extends('layouts.app')
@section('title', 'Detail Broadcast')
@section('breadcrumb')
<a href="{{ route('whatsapp.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fab fa-whatsapp mr-1"></i> WhatsApp</a>
<span class="text-gray-300 mx-1">/</span>
<a href="{{ route('whatsapp.safe.queue') }}" class="text-gray-400 hover:text-gray-600">Antrian Broadcast</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-600">#{{ $b->id }}</span>
@endsection

@section('content')
<div class="space-y-5">
    <div class="flex items-start justify-between flex-wrap gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold text-gray-800">{{ $b->title ?: 'Broadcast #' . $b->id }}</h1>
            <p class="text-gray-500 text-sm mt-1">
                {{ \App\Support\Features\WaSafe\WaSafeBroadcast::SOURCES[$b->source] ?? $b->source }} · dibuat {{ $b->created_at?->format('d M Y H:i') }}
            </p>
            <p class="text-sm text-gray-700 mt-1"><i class="fas fa-info-circle text-blue-500 mr-1"></i> {{ $state }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            @if(in_array($b->status, ['queued', 'running'], true))
                <form method="POST" action="{{ route('whatsapp.safe.pause', $b->id) }}">@csrf
                    <button class="px-4 py-2 text-sm font-medium rounded-xl bg-amber-500 text-white hover:bg-amber-600"><i class="fas fa-pause mr-1"></i> Jeda</button>
                </form>
            @endif
            @if($b->status === 'paused')
                <form method="POST" action="{{ route('whatsapp.safe.resume', $b->id) }}">@csrf
                    <button class="px-4 py-2 text-sm font-medium rounded-xl bg-green-600 text-white hover:bg-green-700"><i class="fas fa-play mr-1"></i> Lanjutkan</button>
                </form>
            @endif
            @if(in_array($b->status, ['queued', 'running', 'paused'], true))
                <form method="POST" action="{{ route('whatsapp.safe.cancel', $b->id) }}" onsubmit="return confirm('Batalkan broadcast ini?')">@csrf
                    <button class="px-4 py-2 text-sm font-medium rounded-xl bg-white border border-red-200 text-red-600 hover:bg-red-50"><i class="fas fa-times mr-1"></i> Batalkan</button>
                </form>
            @endif
            <a href="{{ route('whatsapp.safe.vcf', ['broadcast' => $b->id]) }}" class="px-4 py-2 text-sm font-medium rounded-xl bg-white border border-gray-200 text-gray-700 hover:bg-gray-50"><i class="fas fa-address-book mr-1"></i> Unduh Kontak (.vcf)</a>
        </div>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        @foreach([['Total', $b->total, 'text-gray-800'], ['Terkirim', $b->sent, 'text-green-600'], ['Dibalas', $b->replied, 'text-blue-600'], ['Gagal', $b->failed, 'text-red-600']] as $st)
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500">{{ $st[0] }}</p>
            <p class="text-xl font-bold {{ $st[2] }}">{{ $st[1] }}</p>
        </div>
        @endforeach
    </div>

    @if($b->message)
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
        <p class="text-xs text-gray-500 mb-1">Pesan asal</p>
        <p class="text-sm text-gray-700 whitespace-pre-line">{{ $b->message }}</p>
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex gap-2 flex-wrap text-xs">
            @foreach(['' => 'Semua', 'pending' => 'Menunggu', 'sent' => 'Terkirim', 'replied' => 'Dibalas', 'failed' => 'Gagal', 'skipped' => 'Dilewati'] as $k => $lbl)
                <a href="{{ route('whatsapp.safe.show', array_filter(['broadcast' => $b->id, 'status' => $k])) }}"
                   class="px-3 py-1 rounded-full border {{ (string) $status === (string) $k ? 'bg-green-600 text-white border-green-600' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }}">{{ $lbl }}</a>
            @endforeach
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs">
                    <tr>
                        <th class="px-4 py-2 text-left">Penerima</th>
                        <th class="px-4 py-2 text-left">Status</th>
                        <th class="px-4 py-2 text-left">Batch</th>
                        <th class="px-4 py-2 text-left">Terkirim</th>
                        <th class="px-4 py-2 text-left">Dibalas</th>
                        <th class="px-4 py-2 text-left">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($items as $it)
                    <tr>
                        <td class="px-4 py-2">
                            <p class="font-medium text-gray-800">{{ $it->name ?: '—' }}</p>
                            <p class="text-xs text-gray-500">{{ $it->phone }}</p>
                        </td>
                        <td class="px-4 py-2">
                            @php $cls = ['pending' => 'bg-blue-50 text-blue-700', 'sent' => 'bg-green-50 text-green-700', 'failed' => 'bg-red-50 text-red-600', 'skipped' => 'bg-gray-100 text-gray-500'][$it->status] ?? 'bg-gray-100 text-gray-500'; @endphp
                            <span class="text-xs px-2 py-0.5 rounded-full {{ $cls }}">{{ ['pending' => 'Menunggu', 'sent' => 'Terkirim', 'failed' => 'Gagal', 'skipped' => 'Dilewati'][$it->status] ?? $it->status }}</span>
                        </td>
                        <td class="px-4 py-2 text-gray-600">{{ $it->batch_no ?? '—' }}</td>
                        <td class="px-4 py-2 text-gray-600">{{ $it->sent_at?->format('d/m H:i:s') ?? '—' }}</td>
                        <td class="px-4 py-2 text-gray-600">{{ $it->replied_at?->format('d/m H:i') ?? '—' }}</td>
                        <td class="px-4 py-2 text-xs text-red-600 max-w-xs truncate" title="{{ $it->error }}">{{ $it->error }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Tidak ada penerima.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div>{{ $items->links() }}</div>
</div>
@endsection
