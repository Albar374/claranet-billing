@extends('layouts.app')
@section('title', 'Template Invoice')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-file-invoice mr-1"></i> Template Invoice</span>
@endsection

@section('content')
@php
    $themeColor   = $s['invoice_theme_color']->value    ?? '#1e40af';
    $headerText   = $s['invoice_header_text']->value    ?? '';
    $footerText   = $s['invoice_footer_text']->value    ?? '';
    $sigName      = $s['invoice_signature_name']->value ?? '';
    $showLogo     = ($s['invoice_show_logo']->value      ?? '1') === '1';
    $showSig      = ($s['invoice_show_signature']->value ?? '1') === '1';
    $showStempel  = ($s['invoice_show_stempel']->value   ?? '1') === '1';
    $invoiceLogo  = $s['invoice_logo']->value            ?? null;
    $invoiceSig   = $s['invoice_signature']->value       ?? null;
@endphp

<div x-data="invoiceTemplateApp()" class="space-y-4">

    {{-- Page header --}}
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Template Invoice</h1>
            <p class="text-gray-500 text-sm mt-1">Kustomisasi tampilan invoice sesuka hati</p>
        </div>
        <a href="{{ route('settings.invoice-template.preview') }}" target="_blank"
           class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 rounded-xl text-sm font-medium shadow-sm transition-colors">
            <i class="fas fa-eye text-blue-500"></i> Preview PDF
        </a>
    </div>

    @if(session('success'))
    <div class="flex items-center gap-3 p-3.5 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <form method="POST" action="{{ route('settings.invoice-template.update') }}">
            @csrf
            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">

                {{-- Warna Tema --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-3">
                        <i class="fas fa-palette text-purple-500 mr-1"></i> Warna Tema
                    </label>
                    <div class="flex items-center gap-3 mb-3">
                        <input type="color" x-model="themeColor" name="invoice_theme_color"
                            class="w-12 h-10 rounded-lg border border-gray-200 cursor-pointer p-0.5"
                            @input="syncHex($event.target.value)">
                        <input type="text" x-model="themeColorHex" maxlength="7"
                            @input="syncPicker($event.target.value)"
                            class="w-28 px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-300">
                        <span class="text-xs text-gray-400">Warna header, tabel, dan judul</span>
                    </div>
                    <div class="flex gap-2 flex-wrap mb-4">
                        @foreach(['#1e40af','#7c3aed','#0f766e','#b45309','#be123c','#374151','#0369a1','#15803d'] as $c)
                        <button type="button" @click="setColor('{{ $c }}')"
                            class="w-7 h-7 rounded-full border-2 border-white shadow-sm hover:scale-110 transition-transform"
                            style="background:{{ $c }}"></button>
                        @endforeach
                    </div>
                    {{-- Live preview swatch --}}
                    <div class="p-4 border border-gray-100 rounded-xl bg-gray-50">
                        <p class="text-xs text-gray-400 mb-2 uppercase tracking-wide">Preview</p>
                        <div class="rounded h-2 mb-3" :style="'background:'+themeColor"></div>
                        <div class="text-sm font-bold" :style="'color:'+themeColor">INVOICE</div>
                        <div class="text-xs text-gray-400 mt-0.5">INV-202504-00001</div>
                        <div class="mt-2 h-px" :style="'background:'+themeColor"></div>
                        <div class="flex justify-between mt-2 text-xs">
                            <span class="text-gray-500">TOTAL</span>
                            <span class="font-bold" :style="'color:'+themeColor">Rp 150.000</span>
                        </div>
                    </div>
                </div>

                {{-- Teks & Toggle --}}
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Teks Header Invoice</label>
                        <textarea name="invoice_header_text" rows="3"
                            placeholder="Contoh: Terima kasih telah menggunakan layanan kami."
                            class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-300 resize-none">{{ $headerText }}</textarea>
                        <p class="text-xs text-gray-400 mt-1">Tampil di bawah nama perusahaan.</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Teks Footer Invoice</label>
                        <textarea name="invoice_footer_text" rows="2"
                            placeholder="Contoh: Hubungi kami di cs@isp.id"
                            class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-300 resize-none">{{ $footerText }}</textarea>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Nama Penanda Tangan</label>
                        <input type="text" name="invoice_signature_name" value="{{ $sigName }}"
                            placeholder="Contoh: Manager Keuangan"
                            class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-300">
                    </div>
                    <div class="flex flex-wrap gap-x-6 gap-y-2">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="invoice_show_logo" value="0">
                            <input type="checkbox" name="invoice_show_logo" value="1" {{ $showLogo ? 'checked' : '' }}
                                class="w-4 h-4 rounded text-purple-600 focus:ring-purple-300">
                            <span class="text-sm text-gray-700">Tampilkan logo</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="invoice_show_signature" value="0">
                            <input type="checkbox" name="invoice_show_signature" value="1" {{ $showSig ? 'checked' : '' }}
                                class="w-4 h-4 rounded text-purple-600 focus:ring-purple-300">
                            <span class="text-sm text-gray-700">Tampilkan tanda tangan</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="invoice_show_stempel" value="0">
                            <input type="checkbox" name="invoice_show_stempel" value="1" {{ $showStempel ? 'checked' : '' }}
                                class="w-4 h-4 rounded text-purple-600 focus:ring-purple-300">
                            <span class="text-sm text-gray-700">Tampilkan stempel</span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="flex justify-end px-6 pb-5">
                <button type="submit"
                    style="background:#7c3aed;color:#fff;padding:9px 24px;border-radius:10px;font-size:14px;font-weight:600;border:none;cursor:pointer">
                    <i class="fas fa-save mr-1"></i> Simpan Pengaturan
                </button>
            </div>
        </form>

        {{-- Divider --}}
        <div class="border-t border-gray-100 mx-6"></div>

        {{-- Logo & Aset --}}
        <div class="p-6">
            <p class="text-sm font-medium text-gray-700 mb-1"><i class="fas fa-image text-purple-400 mr-1"></i> Logo & Tanda Tangan</p>
            <p class="text-xs text-gray-400 mb-4">Format PNG (transparan) terbaik. Maks. 2 MB per file.</p>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">

                @foreach([
                    [
                        'label'    => 'Logo Invoice',
                        'icon'     => 'fa-image',
                        'iconClr'  => 'text-blue-400',
                        'border'   => 'border-blue-200',
                        'btnColor' => '#3b82f6',
                        'route'    => 'settings.invoice-logo.upload',
                        'delRoute' => 'settings.invoice-logo.delete',
                        'field'    => 'invoice_logo',
                        'inputId'  => 'file-invoice-logo',
                        'previewId'=> 'prev-invoice-logo',
                        'delMsg'   => 'Hapus logo invoice?',
                        'current'  => $invoiceLogo ?? null,
                    ],
                    [
                        'label'    => 'Tanda Tangan',
                        'icon'     => 'fa-signature',
                        'iconClr'  => 'text-green-400',
                        'border'   => 'border-green-200',
                        'btnColor' => '#16a34a',
                        'route'    => 'settings.invoice-signature.upload',
                        'delRoute' => 'settings.invoice-signature.delete',
                        'field'    => 'invoice_signature',
                        'inputId'  => 'file-invoice-sig',
                        'previewId'=> 'prev-invoice-sig',
                        'delMsg'   => 'Hapus tanda tangan?',
                        'current'  => $invoiceSig ?? null,
                    ],
                    [
                        'label'    => 'Stempel',
                        'icon'     => 'fa-stamp',
                        'iconClr'  => 'text-orange-400',
                        'border'   => 'border-orange-200',
                        'btnColor' => '#ea580c',
                        'route'    => 'settings.invoice-stempel.upload',
                        'delRoute' => 'settings.invoice-stempel.delete',
                        'field'    => 'invoice_stempel',
                        'inputId'  => 'file-invoice-stempel',
                        'previewId'=> 'prev-invoice-stempel',
                        'delMsg'   => 'Hapus stempel?',
                        'current'  => $invoiceStempel ?? null,
                    ],
                    [
                        'label'    => 'Stempel Lunas',
                        'icon'     => 'fa-circle-check',
                        'iconClr'  => 'text-emerald-400',
                        'border'   => 'border-emerald-200',
                        'btnColor' => '#059669',
                        'route'    => 'settings.invoice-stempel-lunas.upload',
                        'delRoute' => 'settings.invoice-stempel-lunas.delete',
                        'field'    => 'invoice_stempel_lunas',
                        'inputId'  => 'file-invoice-stempel-lunas',
                        'previewId'=> 'prev-invoice-stempel-lunas',
                        'delMsg'   => 'Hapus stempel lunas?',
                        'current'  => $invoiceStempelLunas ?? null,
                    ],
                ] as $item)
                <div class="border {{ $item['border'] }} rounded-lg overflow-hidden bg-white">

                    {{-- Label --}}
                    <div class="flex items-center gap-1.5 px-3 py-2 bg-gray-50 border-b border-gray-100">
                        <i class="fas {{ $item['icon'] }} {{ $item['iconClr'] }} text-xs"></i>
                        <span class="text-xs font-semibold text-gray-700">{{ $item['label'] }}</span>
                        @if($item['current'])
                        <span class="ml-auto w-1.5 h-1.5 rounded-full bg-green-400" title="Terupload"></span>
                        @endif
                    </div>

                    {{-- Preview --}}
                    <div class="flex items-center justify-center bg-gray-50 border-b border-gray-100"
                         style="height:64px" id="wrap-{{ $item['previewId'] }}">
                        @if($item['current'])
                        <img id="{{ $item['previewId'] }}"
                             src="{{ storage_url($item['current']) }}"
                             alt="{{ $item['label'] }}"
                             style="max-height:52px;max-width:100%;object-fit:contain">
                        @else
                        <div id="{{ $item['previewId'] }}" class="text-center text-gray-300">
                            <i class="fas {{ $item['icon'] }} text-xl"></i>
                        </div>
                        @endif
                    </div>

                    {{-- Upload + Hapus --}}
                    <div class="p-2 space-y-1.5">
                        <form method="POST" action="{{ route($item['route']) }}" enctype="multipart/form-data">
                            @csrf
                            <label for="{{ $item['inputId'] }}"
                                   class="flex items-center gap-1 px-2 py-1 border border-gray-200 rounded-md cursor-pointer hover:bg-gray-50 transition-colors mb-1">
                                <i class="fas fa-folder-open text-gray-400 text-xs shrink-0"></i>
                                <span id="lbl-{{ $item['inputId'] }}" class="text-xs text-gray-400 truncate">Pilih file...</span>
                                <input type="file" id="{{ $item['inputId'] }}" name="{{ $item['field'] }}"
                                       accept="image/*" class="hidden"
                                       onchange="assetFileSelected(this,'lbl-{{ $item['inputId'] }}','{{ $item['previewId'] }}')">
                            </label>
                            <button type="submit"
                                style="background:{{ $item['btnColor'] }};color:#fff;width:100%;padding:4px 0;border-radius:6px;font-size:11px;font-weight:600;border:none;cursor:pointer">
                                <i class="fas fa-upload mr-1"></i> Upload
                            </button>
                        </form>

                        @if($item['current'])
                        <form method="POST" action="{{ route($item['delRoute']) }}"
                              onsubmit="return confirm('{{ $item['delMsg'] }}')">
                            @csrf @method('DELETE')
                            <button type="submit"
                                class="w-full py-1 text-xs text-red-400 border border-red-100 rounded-md hover:bg-red-50 transition-colors">
                                <i class="fas fa-trash mr-1"></i> Hapus
                            </button>
                        </form>
                        @endif
                    </div>
                </div>
                @endforeach

            </div>
        </div>
    </div>
</div>

<script>
function invoiceTemplateApp() {
    return {
        themeColor: '{{ $themeColor }}',
        themeColorHex: '{{ $themeColor }}',

        setColor(hex) {
            this.themeColor    = hex;
            this.themeColorHex = hex;
        },
        syncHex(val) {
            this.themeColorHex = val;
        },
        syncPicker(val) {
            if (/^#[0-9a-fA-F]{6}$/.test(val)) this.themeColor = val;
        },
    };
}

function assetFileSelected(input, labelId, previewId) {
    const label = document.getElementById(labelId);
    if (!input.files || !input.files[0]) return;

    label.textContent = input.files[0].name;

    const reader = new FileReader();
    reader.onload = function(e) {
        const wrap = document.getElementById(previewId);
        if (!wrap) return;
        if (wrap.tagName === 'IMG') {
            wrap.src = e.target.result;
        } else {
            wrap.innerHTML = '';
            const img = document.createElement('img');
            img.src = e.target.result;
            img.style.cssText = 'max-height:52px;max-width:100%;object-fit:contain';
            wrap.appendChild(img);
        }
    };
    reader.readAsDataURL(input.files[0]);
}
</script>
@endsection
