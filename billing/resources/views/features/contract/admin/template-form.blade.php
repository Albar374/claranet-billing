@extends('layouts.app')
@section('title', $template->exists ? 'Edit Template Kontrak' : 'Template Kontrak Baru')
@section('breadcrumb')
<a href="{{ route('contracts.templates.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-file-lines mr-1"></i> Template Kontrak</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">{{ $template->exists ? 'Edit' : 'Baru' }}</span>
@endsection

@section('content')
@php $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500'; @endphp
<div class="space-y-5"
     x-data="{ html: '', loading: false,
        async preview() {
            this.loading = true;
            try {
                const r = await fetch('{{ route('contracts.templates.preview-draft') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: JSON.stringify({ body: this.$refs.body.value })
                });
                this.html = r.ok ? (await r.json()).html : '<p>Gagal memuat pratinjau.</p>';
            } catch (e) { this.html = '<p>Gagal memuat pratinjau.</p>'; }
            this.loading = false;
        } }">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">{{ $template->exists ? 'Edit Template Kontrak' : 'Template Kontrak Baru' }}</h1>
    </div>
    @include('features.contract.admin._tabs')

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 items-start">
        <form method="POST" action="{{ $template->exists ? route('contracts.templates.update', $template) : route('contracts.templates.store') }}"
              class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
            @csrf
            @if($template->exists) @method('PUT') @endif
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Template</label>
                <input type="text" name="name" required maxlength="150" value="{{ old('name', $template->name) }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Isi Kontrak</label>
                <textarea name="body" x-ref="body" rows="24" required class="{{ $inp }} font-mono text-xs leading-relaxed">{{ old('body', $template->body) }}</textarea>
                <p class="text-xs text-gray-400 mt-1">
                    Format: <code># Judul</code>, <code>## Sub judul</code> di awal baris, <code>**tebal**</code>, baris kosong = paragraf baru.
                    HTML tidak diproses (ditampilkan apa adanya).
                </p>
            </div>
            <div class="flex flex-wrap gap-4">
                <input type="hidden" name="is_active" value="0">
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $template->is_active ?? true)) class="rounded"> Aktif
                </label>
                <input type="hidden" name="is_default" value="0">
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_default" value="1" @checked(old('is_default', $template->is_default)) class="rounded"> Jadikan template default
                </label>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                    <i class="fas fa-save"></i> Simpan
                </button>
                <button type="button" @click="preview()" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-200">
                    <i class="fas fa-eye"></i> Pratinjau
                </button>
                <a href="{{ route('contracts.templates.index') }}" class="inline-flex items-center px-4 py-2 text-sm text-gray-500 hover:text-gray-700">Batal</a>
            </div>
        </form>

        <div class="space-y-4">
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <h2 class="font-semibold text-gray-800 mb-2"><i class="fas fa-code text-blue-500 mr-1"></i> Placeholder</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1 text-xs">
                    @foreach(\App\Support\Features\Contract::PLACEHOLDERS as $key => $label)
                    <div><code class="text-blue-700">{{ '{' . $key . '}' }}</code> <span class="text-gray-500">— {{ $label }}</span></div>
                    @endforeach
                </div>
            </div>
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <h2 class="font-semibold text-gray-800 mb-2"><i class="fas fa-eye text-blue-500 mr-1"></i> Pratinjau <span class="text-xs font-normal text-gray-400">(data pelanggan aktif terbaru / contoh)</span></h2>
                <p x-show="!html && !loading" class="text-sm text-gray-400">Klik "Pratinjau" untuk melihat hasil.</p>
                <p x-show="loading" x-cloak class="text-sm text-gray-400"><i class="fas fa-spinner fa-spin"></i> Memuat...</p>
                <div class="contract-doc max-h-[70vh] overflow-y-auto" x-html="html"></div>
            </div>
        </div>
    </div>
</div>
@include('features.contract.admin._doc-style')
@endsection
