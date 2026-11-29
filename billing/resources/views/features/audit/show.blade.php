@extends('layouts.app')
@section('title', 'Temuan Audit #' . $f->id)
@section('breadcrumb')
<span class="text-gray-400">Laporan</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<a href="{{ route('audit-findings.index') }}" class="text-gray-400 hover:text-gray-600">Audit & Anti-Kecurangan</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">#{{ $f->id }}</span>
@endsection

@section('content')
@php $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); $url = $f->subjectUrl(); @endphp
<div class="space-y-5 max-w-5xl">

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $f->severityBadge() }}">{{ $f->severityLabel() }}</span>
                <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $f->statusBadge() }}">{{ $f->statusLabel() }}</span>
                <span class="text-xs text-gray-400">{{ $f->ruleLabel() }}</span>
            </div>
            <h1 class="text-xl font-bold text-gray-800">{{ $f->title }}</h1>
        </div>
        <a href="{{ route('audit-findings.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl">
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
                <div><dt class="text-gray-500">Subjek</dt>
                    <dd class="text-gray-800">
                        {{ $f->subjectShort() }} {{ $f->subject_label ?: ('#' . $f->subject_id) }}
                        @if($url) <a href="{{ $url }}" class="text-blue-600 hover:underline ml-1"><i class="fas fa-up-right-from-square text-xs"></i></a> @endif
                    </dd></div>
                <div><dt class="text-gray-500">Pelaku</dt><dd class="text-gray-800">{{ $f->actor_name ?: '-' }}</dd></div>
                <div><dt class="text-gray-500">Nominal</dt><dd class="text-gray-800 font-mono">{{ $f->amount !== null ? $rp($f->amount) : '-' }}</dd></div>
                <div><dt class="text-gray-500">Periode</dt><dd class="text-gray-800">{{ $f->period ?: '-' }}</dd></div>
                <div><dt class="text-gray-500">Kejadian</dt><dd class="text-gray-800">{{ $f->occurred_at?->format('d/m/Y H:i') ?? '-' }}</dd></div>
                <div><dt class="text-gray-500">Terdeteksi</dt><dd class="text-gray-800">{{ $f->created_at?->format('d/m/Y H:i') }}</dd></div>
                @if($f->customer)
                <div class="sm:col-span-2"><dt class="text-gray-500">Pelanggan</dt>
                    <dd><a href="{{ route('customers.show', $f->customer_id) }}" class="text-blue-600 hover:underline">{{ $f->customer->name }}</a>
                        <span class="text-xs text-gray-400 font-mono">{{ $f->customer->customer_id }}</span></dd></div>
                @endif
            </dl>

            @if($f->detailLines())
            <div class="mt-5 border-t border-gray-100 pt-4">
                <table class="w-full text-sm">
                    @foreach($f->detailLines() as $label => $value)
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
            <h3 class="font-semibold text-gray-800">Tinjauan</h3>
            @if($f->reviewed_at)
            <div class="text-sm text-gray-600">
                {{ $f->statusLabel() }} oleh <b>{{ $f->reviewer_name ?: '-' }}</b><br>
                <span class="text-xs text-gray-400">{{ $f->reviewed_at->format('d/m/Y H:i') }}</span>
            </div>
            @endif
            @if($f->review_note)
            <div class="text-sm bg-gray-50 rounded-lg p-3 whitespace-pre-line">{{ $f->review_note }}</div>
            @endif

            @if($canEdit)
            <form method="POST" action="{{ route('audit-findings.update', $f->id) }}" class="space-y-3 text-sm">
                @csrf @method('PUT')
                <label class="block"><span class="text-gray-600">Status</span>
                    <select name="status" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                        @foreach(\App\Support\Features\Audit\AuditFinding::STATUSES as $k => $label)
                        <option value="{{ $k }}" @selected($f->status === $k || ($f->status === 'open' && $k === 'ok'))>{{ $label }}</option>
                        @endforeach
                    </select></label>
                <label class="block"><span class="text-gray-600">Catatan peninjau</span>
                    <textarea name="review_note" rows="4" maxlength="1000" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2"
                              placeholder="Mis. sudah dikonfirmasi ke kasir, diskon disetujui owner">{{ old('review_note') }}</textarea></label>
                <button type="submit" class="w-full px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-xl">Simpan Tinjauan</button>
            </form>
            @endif
        </div>
    </div>

    @if($related->isNotEmpty())
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 font-semibold text-gray-800">Temuan terkait (subjek / pelaku sama)</div>
        <div class="divide-y divide-gray-100 text-sm">
            @foreach($related as $r)
            <a href="{{ route('audit-findings.show', $r->id) }}" class="flex items-center justify-between gap-3 px-5 py-2.5 hover:bg-gray-50">
                <span><span class="px-2 py-0.5 rounded-full text-xs {{ $r->severityBadge() }}">{{ $r->severityLabel() }}</span> {{ $r->title }}</span>
                <span class="text-xs text-gray-400 whitespace-nowrap">{{ $r->created_at?->format('d/m/Y') }} · {{ $r->statusLabel() }}</span>
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection
