@php
    $tabs = [
        ['route' => 'contracts.index',           'match' => 'contracts.index',       'icon' => 'fa-file-signature', 'label' => 'Kontrak Pelanggan'],
        ['route' => 'contracts.templates.index', 'match' => 'contracts.templates.*', 'icon' => 'fa-file-lines',     'label' => 'Template Kontrak'],
    ];
@endphp
<div class="flex flex-wrap gap-2">
    @foreach($tabs as $t)
    <a href="{{ route($t['route']) }}"
       class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border {{ request()->routeIs($t['match']) ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50' }}">
        <i class="fas {{ $t['icon'] }}"></i> {{ $t['label'] }}
    </a>
    @endforeach
</div>
@if(session('success'))
<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>
@endif
@if(session('contract_link'))
<div class="px-4 py-2.5 bg-blue-50 border border-blue-200 text-blue-800 text-sm rounded-xl flex flex-wrap items-center gap-2" x-data="{ copied: false }">
    <i class="fas fa-link"></i> Link tanda tangan:
    <code class="text-xs break-all">{{ session('contract_link') }}</code>
    <button type="button" class="px-2 py-1 bg-white border border-blue-200 rounded-lg text-xs hover:bg-blue-100"
            @click="navigator.clipboard.writeText(@js(session('contract_link'))); copied = true; setTimeout(() => copied = false, 1500)">
        <i class="fas fa-copy"></i> <span x-text="copied ? 'Tersalin' : 'Salin'"></span>
    </button>
</div>
@endif
@if(session('error'))
<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>
@endif
@if($errors->any())
<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ $errors->first() }}</div>
@endif
