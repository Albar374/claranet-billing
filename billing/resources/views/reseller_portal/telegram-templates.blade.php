@extends('layouts.reseller-portal')
@section('title', 'Template Telegram')
@section('header', 'Template Telegram')

@section('content')
<div class="space-y-4 max-w-4xl">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Template Telegram</h1>
        <p class="text-gray-500 text-sm mt-1">Sesuaikan pesan Telegram yang dikirim bot <strong>{{ $r->name }}</strong> ke pelanggan &amp; teknisi yang sudah menautkan Telegram.</p>
    </div>

    {{-- Navigasi halaman Telegram --}}
    <div class="flex flex-wrap gap-2 text-sm">
        <a href="{{ route('reseller.telegram') }}" class="px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-50"><i class="fas fa-gear mr-1"></i>Konfigurasi</a>
        <a href="{{ route('reseller.telegram.templates') }}" class="px-3 py-1.5 rounded-lg bg-sky-600 text-white"><i class="fas fa-message mr-1"></i>Template Pesan</a>
        <a href="{{ route('reseller.telegram.links') }}" class="px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-50"><i class="fas fa-link mr-1"></i>Tautan Pelanggan &amp; Teknisi</a>
    </div>

    @if ($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl p-3 text-sm">
        <ul class="list-disc ml-5 text-xs">
            @foreach ($errors->all() as $err) <li>{{ $err }}</li> @endforeach
        </ul>
    </div>
    @endif

    <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-800 flex items-start gap-2">
        <i class="fas fa-circle-info text-amber-500 mt-0.5"></i>
        <div>
            <p class="font-semibold mb-0.5">Cara pakai variabel &amp; format:</p>
            <p class="text-amber-700 leading-relaxed">Tulis variabel dalam kurung kurawal seperti <code class="bg-white px-1 rounded">{nama_pelanggan}</code> atau <code class="bg-white px-1 rounded">{total}</code>. Gunakan <code class="bg-white px-1 rounded">*teks*</code> untuk <b>tebal</b> dan <code class="bg-white px-1 rounded">_teks_</code> untuk <i>miring</i> (sama seperti WhatsApp). Template yang dikosongkan atau tidak diubah memakai teks default.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('reseller.telegram.templates.save') }}" class="space-y-4">
        @csrf

        @foreach ($types as $key => $meta)
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden"
             x-data="{ body: @js(old("templates.$key", $current[$key])), def: @js($meta['default']) }">
            <div class="px-5 py-3 border-b border-gray-100 bg-gray-50">
                <div class="flex items-start justify-between gap-3">
                    <h3 class="font-semibold text-sm text-gray-800">
                        @if ($key === 'invoice')             <i class="fas fa-file-invoice mr-2 text-blue-500"></i>
                        @elseif ($key === 'payment_confirm') <i class="fas fa-check-circle mr-2 text-green-500"></i>
                        @elseif (str_starts_with($key, 'ticket_')) <i class="fas fa-screwdriver-wrench mr-2 text-sky-500"></i>
                        @else                                <i class="fas fa-bell mr-2 text-amber-500"></i>
                        @endif
                        {{ $meta['label'] }}
                    </h3>
                    <span x-show="body.trim() !== def.trim()" x-cloak class="shrink-0 px-2 py-0.5 rounded-full text-[10px] font-medium bg-sky-100 text-sky-700">Kustom</span>
                    <span x-show="body.trim() === def.trim()" x-cloak class="shrink-0 px-2 py-0.5 rounded-full text-[10px] font-medium bg-gray-100 text-gray-600">Default</span>
                </div>
                <p class="text-[11px] text-gray-500 mt-0.5">{{ $meta['desc'] }}</p>
                <div class="flex flex-wrap gap-1 mt-2">
                    @foreach ($meta['vars'] as $v)
                    <code class="text-[10px] bg-blue-50 text-blue-700 px-1.5 py-0.5 rounded font-mono">{{ '{' . $v . '}' }}</code>
                    @endforeach
                </div>
            </div>
            <div class="p-5">
                <textarea name="templates[{{ $key }}]" rows="8" maxlength="4000" x-model="body"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono leading-relaxed focus:outline-none focus:ring-2 focus:ring-sky-500">{{ old("templates.$key", $current[$key]) }}</textarea>
                <div class="flex justify-end mt-2">
                    <button type="button" @click="body = def" class="text-xs text-gray-500 hover:text-sky-700">
                        <i class="fas fa-rotate-left mr-1"></i> Kembalikan ke default
                    </button>
                </div>
            </div>
        </div>
        @endforeach

        <div class="flex justify-end pt-2">
            <button class="px-5 py-2 bg-sky-600 text-white text-sm font-medium rounded-xl hover:bg-sky-700">
                <i class="fas fa-save mr-1"></i> Simpan Semua Template
            </button>
        </div>
    </form>
</div>
@endsection
