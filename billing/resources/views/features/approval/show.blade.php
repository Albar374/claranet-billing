@extends('layouts.app')
@section('title', 'Persetujuan #' . $r->id)
@section('breadcrumb')
@php $backRoute = $mode === 'mine' ? 'approval-mine.index' : 'approvals.index'; @endphp
<span class="text-gray-400">Laporan</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<a href="{{ route($backRoute) }}" class="text-gray-400 hover:text-gray-600">{{ $mode === 'mine' ? 'Permintaan Saya' : 'Persetujuan Berjenjang' }}</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">#{{ $r->id }}</span>
@endsection

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $url = $r->subjectUrl();
    $backRoute = $mode === 'mine' ? 'approval-mine.index' : 'approvals.index';
    $relRoute = $canViewInbox ? 'approvals.show' : 'approval-mine.show';
@endphp
<div class="space-y-5 max-w-5xl">

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $r->statusBadge() }}">{{ $r->statusLabel() }}</span>
                <span class="text-xs text-gray-400">{{ $r->actionLabel() }}</span>
            </div>
            <h1 class="text-xl font-bold text-gray-800">#{{ $r->id }} · {{ $r->summary }}</h1>
        </div>
        <a href="{{ route($backRoute) }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ $errors->first() }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-gray-100 p-5">
            <h3 class="font-semibold text-gray-800 mb-3">Rincian</h3>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                <div><dt class="text-gray-500">Aksi</dt><dd class="text-gray-800">{{ $r->actionLabel() }}</dd></div>
                <div><dt class="text-gray-500">Subjek</dt>
                    <dd class="text-gray-800">
                        @if($r->subject_type || $r->subject_label)
                        {{ $r->subjectShort() }} {{ $r->subject_label ?: ('#' . $r->subject_id) }}
                        @if($url) <a href="{{ $url }}" class="text-blue-600 hover:underline ml-1"><i class="fas fa-up-right-from-square text-xs"></i></a> @endif
                        @else - @endif
                    </dd></div>
                <div><dt class="text-gray-500">Nominal</dt><dd class="text-gray-800 font-mono">{{ $r->amount !== null ? $rp($r->amount) : '-' }}</dd></div>
                <div><dt class="text-gray-500">Diajukan oleh</dt><dd class="text-gray-800">{{ $r->requested_name ?: '-' }}</dd></div>
                <div><dt class="text-gray-500">Diajukan</dt><dd class="text-gray-800">{{ $r->created_at?->format('d/m/Y H:i') }}</dd></div>
                @if($r->isPending())
                <div><dt class="text-gray-500">Kedaluwarsa</dt><dd class="text-gray-800">{{ $r->expiresAt()?->format('d/m/Y H:i') }}</dd></div>
                @endif
                @if($r->reason)
                <div class="sm:col-span-2"><dt class="text-gray-500">Alasan pembuat</dt><dd class="text-gray-800 whitespace-pre-line">{{ $r->reason }}</dd></div>
                @endif
            </dl>

            @if($rows)
            <div class="mt-5 border-t border-gray-100 pt-4">
                <table class="w-full text-sm">
                    @foreach($rows as $label => $value)
                    <tr class="align-top">
                        <td class="py-1.5 pr-4 text-gray-500 w-48">{{ $label }}</td>
                        <td class="py-1.5 text-gray-800 break-all">{{ $value }}</td>
                    </tr>
                    @endforeach
                </table>
            </div>
            @endif
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
            <h3 class="font-semibold text-gray-800">Keputusan</h3>
            @if($r->decided_at)
            <div class="text-sm text-gray-600">
                {{ $r->statusLabel() }}@if($r->decided_name) oleh <b>{{ $r->decided_name }}</b>@endif<br>
                <span class="text-xs text-gray-400">{{ $r->decided_at->format('d/m/Y H:i') }}</span>
            </div>
            @endif
            @if($r->decision_note)
            <div class="text-sm bg-gray-50 rounded-lg p-3 whitespace-pre-line">{{ $r->decision_note }}</div>
            @endif
            @if($r->result_message)
            <div class="text-sm bg-green-50 text-green-800 rounded-lg p-3 whitespace-pre-line"><i class="fas fa-circle-check mr-1"></i>{{ $r->result_message }}</div>
            @endif
            @if($r->error)
            <div class="text-sm bg-red-50 text-red-700 rounded-lg p-3 whitespace-pre-line"><i class="fas fa-triangle-exclamation mr-1"></i>{{ $r->error }}</div>
            @endif

            @if($canDecide)
            <form method="POST" action="{{ route('approvals.approve', $r->id) }}" class="space-y-2 text-sm" onsubmit="return confirm('Setujui & jalankan aksi ini sekarang?')">
                @csrf
                <label class="block"><span class="text-gray-600">Catatan (opsional)</span>
                    <textarea name="decision_note" rows="2" maxlength="1000" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2"></textarea></label>
                <button type="submit" class="w-full px-4 py-2 bg-green-600 hover:bg-green-700 text-white font-semibold rounded-xl"><i class="fas fa-check mr-1"></i> Setujui & Jalankan</button>
            </form>
            <form method="POST" action="{{ route('approvals.reject', $r->id) }}" class="space-y-2 text-sm border-t border-gray-100 pt-4">
                @csrf
                <label class="block"><span class="text-gray-600">Alasan penolakan</span>
                    <textarea name="decision_note" rows="2" maxlength="1000" required class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2" placeholder="Wajib diisi"></textarea></label>
                <button type="submit" class="w-full px-4 py-2 bg-red-600 hover:bg-red-700 text-white font-semibold rounded-xl"><i class="fas fa-xmark mr-1"></i> Tolak</button>
            </form>
            @elseif($r->isPending() && $isMaker)
            <p class="text-sm text-gray-500">Menunggu keputusan atasan. Anda tidak dapat menyetujui permintaan sendiri.</p>
            @elseif($r->isPending())
            <p class="text-sm text-gray-500">Menunggu keputusan penyetuju.</p>
            @endif

            @if($canCancel)
            <form method="POST" action="{{ route('approval-mine.cancel', $r->id) }}" onsubmit="return confirm('Batalkan permintaan ini?')">
                @csrf
                <button type="submit" class="w-full px-4 py-2 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl"><i class="fas fa-ban mr-1"></i> Batalkan Permintaan</button>
            </form>
            @endif
        </div>
    </div>

    @if($related->isNotEmpty() && $canViewInbox)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 font-semibold text-gray-800">Permintaan lain untuk subjek ini</div>
        <div class="divide-y divide-gray-100 text-sm">
            @foreach($related as $x)
            <a href="{{ route($relRoute, $x->id) }}" class="flex items-center justify-between gap-3 px-5 py-2.5 hover:bg-gray-50">
                <span><span class="px-2 py-0.5 rounded-full text-xs {{ $x->statusBadge() }}">{{ $x->statusLabel() }}</span> #{{ $x->id }} · {{ $x->summary }}</span>
                <span class="text-xs text-gray-400 whitespace-nowrap">{{ $x->created_at?->format('d/m/Y') }} · {{ $x->requested_name }}</span>
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection
