@extends('layouts.reseller-portal')
@section('title', 'Template WhatsApp')
@section('header', 'Template WhatsApp')

@section('content')
<div class="space-y-4 max-w-4xl">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Template WhatsApp</h1>
        <p class="text-gray-500 text-sm mt-1">Sesuaikan pesan WA yang dikirim ke pelanggan & teknisi oleh gateway reseller <strong>{{ $r->name }}</strong>.</p>
    </div>

    <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-800 flex items-start gap-2">
        <i class="fas fa-circle-info text-amber-500 mt-0.5"></i>
        <div>
            <p class="font-semibold mb-0.5">Cara pakai variabel:</p>
            <p class="text-amber-700 leading-relaxed">Tulis variabel dalam kurung kurawal seperti <code class="bg-white px-1 rounded">{nama_pelanggan}</code> atau <code class="bg-white px-1 rounded">{total}</code>. Daftar variabel ada di header masing-masing template di bawah.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('reseller.whatsapp.templates.save') }}" class="space-y-4">
        @csrf

        @foreach ($types as $key => $meta)
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 bg-gray-50">
                <h3 class="font-semibold text-sm text-gray-800">
                    @if ($key === 'invoice')          <i class="fas fa-file-invoice mr-2 text-blue-500"></i>
                    @elseif ($key === 'payment_confirm') <i class="fas fa-check-circle mr-2 text-green-500"></i>
                    @else                              <i class="fas fa-bell mr-2 text-amber-500"></i>
                    @endif
                    {{ $meta['label'] }}
                </h3>
                <p class="text-[11px] text-gray-500 mt-0.5">{{ $meta['desc'] }}</p>
                <div class="flex flex-wrap gap-1 mt-2">
                    @foreach ($meta['vars'] as $v)
                    <code class="text-[10px] bg-blue-50 text-blue-700 px-1.5 py-0.5 rounded font-mono">{{ '{' . $v . '}' }}</code>
                    @endforeach
                </div>
            </div>
            <div class="p-5">
                <textarea name="templates[{{ $key }}]" rows="8" maxlength="4000"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono leading-relaxed focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old("templates.$key", $current[$key]) }}</textarea>
            </div>
        </div>
        @endforeach

        <div class="flex justify-end pt-2">
            <button class="px-5 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                <i class="fas fa-save mr-1"></i> Simpan Semua Template
            </button>
        </div>
    </form>
</div>
@endsection
