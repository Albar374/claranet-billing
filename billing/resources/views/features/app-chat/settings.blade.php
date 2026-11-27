@extends('layouts.app')
@section('title', 'Chat Aplikasi & MyAssistant')
@section('breadcrumb')
<a href="{{ route('cs-online.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-headset mr-1"></i> CS Online</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-400">Chat Aplikasi &amp; MyAssistant</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-gray-50';
    $curEnabled  = (bool) old('cs_app_chat_enabled', $enabled);
    $curEngine   = (string) old('cs_app_ai_engine', $engine);
    $curBaseUrl  = (string) old('myassistant_base_url', $baseUrl);
    $curGreeting = (string) old('cs_app_greeting', $greeting);
    $curName     = (string) old('cs_app_assistant_name', $assistantName);
    $engines = [
        'myassistant' => ['MyAssistant', 'Pesan pelanggan diteruskan ke MyAssistant (asisten WhatsApp Anda) dan dijawab di sana. Bila MyAssistant tidak terjangkau, otomatis dijawab AI billing.'],
        'billing'     => ['AI billing', 'Dijawab AI bawaan billing (pengaturan model di CS Online → Pengaturan AI / menu AI Assistant).'],
        'off'         => ['Tanpa AI', 'Semua chat langsung menunggu CS manusia di CS Online.'],
    ];
@endphp
<div class="max-w-3xl space-y-4">
    @if(session('success'))
    <div class="bg-green-50 border border-green-200 rounded-xl px-4 py-3 text-green-700 text-sm"><i class="fas fa-check-circle mr-1"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 rounded-xl px-4 py-3 text-red-700 text-sm"><i class="fas fa-circle-exclamation mr-1"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 rounded-xl px-4 py-3 text-red-700 text-sm">
        <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-lg font-bold text-gray-800 flex items-center gap-2"><i class="fas fa-mobile-screen-button text-indigo-500"></i> Chat Aplikasi &amp; MyAssistant</h1>
            <p class="text-xs text-gray-500 mt-0.5">Chat CS dari Aplikasi Pelanggan masuk ke inbox CS Online bersama WhatsApp. Atur siapa yang menjawab lebih dulu.</p>
        </div>
        <a href="{{ route('cs-online.index') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 border border-gray-300 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali ke CS Online
        </a>
    </div>

    @unless($ready)
    <div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 text-amber-700 text-sm">
        <i class="fas fa-triangle-exclamation mr-1"></i> Database chat aplikasi belum siap. Jalankan <span class="font-mono">php artisan migrate</span>; pengaturan tetap bisa disimpan.
    </div>
    @endunless
    @unless($canManage)
    <div class="bg-gray-50 border border-gray-200 rounded-xl px-4 py-3 text-gray-600 text-sm">
        <i class="fas fa-eye mr-1"></i> Anda hanya memiliki akses lihat. Perubahan pengaturan butuh akses Edit CS Online.
    </div>
    @endunless

    <form method="POST" action="{{ route('cs-online.app-chat.update') }}" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-5">
        @csrf
        <fieldset @disabled(!$canManage) class="space-y-5">
            <label class="flex items-start gap-2 cursor-pointer">
                <input type="hidden" name="cs_app_chat_enabled" value="0">
                <input type="checkbox" name="cs_app_chat_enabled" value="1" @checked($curEnabled) class="rounded mt-0.5">
                <span>
                    <span class="text-sm font-medium text-gray-700">Aktifkan chat CS di Aplikasi Pelanggan</span>
                    <span class="block text-[11px] text-gray-400">Bila dimatikan, menu chat di aplikasi disembunyikan dan pesan baru ditolak. Percakapan lama tetap ada di CS Online.</span>
                </span>
            </label>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Penjawab pertama (mesin AI)</label>
                <div class="space-y-2">
                    @foreach($engines as $val => $eng)
                    @php [$label, $help] = $eng; @endphp
                    <label class="flex items-start gap-2 p-3 border rounded-lg cursor-pointer {{ $curEngine === $val ? 'border-indigo-400 bg-indigo-50' : 'border-gray-200 hover:bg-gray-50' }}">
                        <input type="radio" name="cs_app_ai_engine" value="{{ $val }}" @checked($curEngine === $val) class="mt-0.5">
                        <span>
                            <span class="text-sm font-medium text-gray-800">{{ $label }}</span>
                            <span class="block text-[11px] text-gray-500">{{ $help }}</span>
                        </span>
                    </label>
                    @endforeach
                </div>
                <p class="text-[11px] text-gray-400 mt-1">CS bisa mengambil alih percakapan kapan saja dari CS Online ("Ambil alih"), lalu menyerahkannya kembali.</p>
            </div>

            <div class="border-t border-gray-100 pt-4 space-y-4">
                <h2 class="text-sm font-semibold text-gray-800"><i class="fas fa-robot text-indigo-500 mr-1"></i> Koneksi MyAssistant</h2>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">URL MyAssistant</label>
                    <input type="url" name="myassistant_base_url" value="{{ $curBaseUrl }}" placeholder="https://asisten.domainanda.com" class="{{ $inp }}">
                    <p class="text-[11px] text-gray-400 mt-1">Alamat dashboard/API MyAssistant (tanpa garis miring di akhir).</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">API key MyAssistant
                        @if($apiKeySaved)
                        <span class="ml-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] bg-green-100 text-green-700"><i class="fas fa-lock"></i> tersimpan</span>
                        @else
                        <span class="ml-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] bg-gray-100 text-gray-500">belum diisi</span>
                        @endif
                    </label>
                    <input type="password" name="myassistant_api_key" value="" autocomplete="new-password"
                           placeholder="{{ $apiKeySaved ? 'Kosongkan bila tidak diubah' : 'Tempel API key dari MyAssistant' }}" class="{{ $inp }}">
                    @if($apiKeySaved)
                    <label class="flex items-center gap-2 mt-1.5 text-[11px] text-gray-500 cursor-pointer">
                        <input type="checkbox" name="clear_api_key" value="1" class="rounded"> Hapus API key tersimpan
                    </label>
                    @endif
                    <p class="text-[11px] text-gray-400 mt-1">Disimpan terenkripsi dan tidak pernah ditampilkan lagi.</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama asisten <span class="text-xs text-gray-400">(opsional)</span></label>
                    <input type="text" name="cs_app_assistant_name" value="{{ $curName }}" maxlength="60" placeholder="MyAssistant" class="{{ $inp }}">
                    <p class="text-[11px] text-gray-400 mt-1">Nama yang terlihat pelanggan di aplikasi.</p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Sapaan awal <span class="text-xs text-gray-400">(opsional)</span></label>
                    <textarea name="cs_app_greeting" rows="3" maxlength="1000" class="{{ $inp }}" placeholder="Halo! Saya asisten virtual. Ada yang bisa kami bantu?">{{ $curGreeting }}</textarea>
                    <p class="text-[11px] text-gray-400 mt-1">Dikirim otomatis saat pelanggan pertama kali memulai chat.</p>
                </div>
            </div>
        </fieldset>

        @if($canManage)
        <div class="flex justify-end gap-2 pt-1">
            <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg text-sm font-medium hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
        </div>
        @endif
    </form>

    @if($canManage)
    <form method="POST" action="{{ route('cs-online.app-chat.test') }}" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex items-center justify-between flex-wrap gap-3">
        @csrf
        <div>
            <div class="text-sm font-medium text-gray-800">Tes koneksi ke MyAssistant</div>
            <div class="text-[11px] text-gray-500">Memakai URL &amp; API key yang <b>sudah disimpan</b> — simpan dulu bila baru diubah.</div>
        </div>
        <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-indigo-600 text-white text-xs font-medium rounded-lg hover:bg-indigo-700">
            <i class="fas fa-plug"></i> Tes koneksi
        </button>
    </form>
    @endif

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 text-sm text-gray-700 space-y-2">
        <h2 class="text-sm font-semibold text-gray-800"><i class="fas fa-circle-info text-blue-500 mr-1"></i> Petunjuk menghubungkan</h2>
        <ol class="list-decimal pl-5 space-y-1.5 text-[13px]">
            <li>Buka dashboard MyAssistant → menu <b>API</b>, buat API key baru, lalu tempel di kolom <b>API key MyAssistant</b> di atas bersama URL MyAssistant. Simpan, lalu klik <b>Tes koneksi</b>.</li>
            <li>Pastikan MyAssistant juga terhubung ke billing ini (agar balasan asisten bisa dikirim balik):
                di pengaturan MyAssistant isi <span class="font-mono text-xs bg-gray-100 px-1 rounded">billing.base_url</span> =
                <span class="font-mono text-xs bg-gray-100 px-1 rounded">{{ $billingUrl }}</span> dan
                <span class="font-mono text-xs bg-gray-100 px-1 rounded">billing.service_key</span> = <b>Kunci Integrasi</b> billing.
                @if($integrasiKeySet)
                <span class="text-green-700"><i class="fas fa-check-circle"></i> Kunci Integrasi billing sudah dibuat.</span>
                @else
                <span class="text-amber-700"><i class="fas fa-triangle-exclamation"></i> Kunci Integrasi billing belum dibuat.</span>
                @endif
                @if(\Illuminate\Support\Facades\Route::has('integrasi-myasistant.index'))
                <a href="{{ route('integrasi-myasistant.index') }}" class="text-blue-600 hover:underline">Kelola Kunci Integrasi</a>
                @endif
            </li>
            <li>Pilih <b>MyAssistant</b> sebagai penjawab pertama. Bila asisten meneruskan ke CS (atau pelanggan menekan "Bicara dengan CS"), percakapan muncul di CS Online dengan status <b>Menunggu CS</b>.</li>
        </ol>
    </div>
</div>
@endsection
