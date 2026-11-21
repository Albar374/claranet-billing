@extends('layouts.reseller-portal')
@section('title', 'Telegram Bot')
@section('header', 'Konfigurasi Telegram Bot')

@section('content')
@php
    $hasToken = trim((string) ($cfg['token'] ?? '')) !== '';
    $botUser  = (string) ($cfg['username'] ?? '');
    $enabled  = (bool) old('enabled', $cfg['enabled'] ?? false);
    $custNotif = (bool) old('customer_notif', $cfg['customer_notif'] ?? false);
    $tekNotif  = (bool) old('teknisi_notif', $cfg['teknisi_notif'] ?? false);
    $maskedToken = $hasToken ? str_repeat('•', 8) . substr((string) $cfg['token'], -4) : '';
@endphp
<div class="max-w-2xl space-y-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Telegram Bot</h1>
        <p class="text-gray-500 text-sm mt-1">Pasang <strong>bot Telegram milik mitra {{ $r->name }} sendiri</strong>. Pelanggan &amp; teknisi Anda menautkan Telegram mereka ke bot ini, lalu menerima notifikasi tagihan, konfirmasi bayar, pengingat, dan tugas tiket — sebagai tambahan dari WhatsApp.</p>
    </div>

    {{-- Navigasi halaman Telegram --}}
    <div class="flex flex-wrap gap-2 text-sm">
        <a href="{{ route('reseller.telegram') }}" class="px-3 py-1.5 rounded-lg bg-sky-600 text-white"><i class="fas fa-gear mr-1"></i>Konfigurasi</a>
        <a href="{{ route('reseller.telegram.templates') }}" class="px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-50"><i class="fas fa-message mr-1"></i>Template Pesan</a>
        <a href="{{ route('reseller.telegram.links') }}" class="px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-50"><i class="fas fa-link mr-1"></i>Tautan Pelanggan &amp; Teknisi</a>
    </div>

    @if ($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl p-3 text-sm">
        <p class="font-semibold mb-1"><i class="fas fa-circle-exclamation mr-1"></i>Form belum bisa disimpan:</p>
        <ul class="list-disc ml-5 text-xs">
            @foreach ($errors->all() as $err) <li>{{ $err }}</li> @endforeach
        </ul>
    </div>
    @endif

    {{-- Status bot --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-sky-100 text-sky-600 flex items-center justify-center"><i class="fab fa-telegram text-lg"></i></div>
            <div class="flex-1 min-w-0">
                <h3 class="font-semibold text-gray-800">Status Bot</h3>
                @if ($hasToken && $botUser !== '')
                <p class="text-xs text-gray-500 truncate">
                    {{ $cfg['bot_name'] ?? $botUser }} ·
                    <a href="https://t.me/{{ $botUser }}" target="_blank" rel="noopener" class="text-sky-600 hover:underline">{{ '@' . $botUser }}</a>
                </p>
                @else
                <p class="text-xs text-gray-500">Belum ada bot terpasang.</p>
                @endif
            </div>
            @if ($hasToken && !empty($cfg['enabled']))
            <span class="px-2 py-0.5 rounded-full text-[11px] font-medium bg-green-100 text-green-700">Aktif</span>
            @elseif ($hasToken)
            <span class="px-2 py-0.5 rounded-full text-[11px] font-medium bg-amber-100 text-amber-700">Nonaktif</span>
            @else
            <span class="px-2 py-0.5 rounded-full text-[11px] font-medium bg-gray-100 text-gray-600">Belum diatur</span>
            @endif
        </div>

        @if ($hasToken)
        <div class="grid grid-cols-2 gap-3 mt-4">
            <div class="bg-gray-50 rounded-lg p-3">
                <p class="text-[11px] text-gray-500">Pelanggan tertaut</p>
                <p class="text-lg font-bold text-gray-800">{{ $counts['customer'] }}</p>
            </div>
            <div class="bg-gray-50 rounded-lg p-3">
                <p class="text-[11px] text-gray-500">Teknisi tertaut</p>
                <p class="text-lg font-bold text-gray-800">{{ $counts['teknisi'] }}</p>
            </div>
        </div>

        <div class="flex flex-wrap items-end gap-2 mt-4 pt-4 border-t border-gray-100">
            <form method="POST" action="{{ route('reseller.telegram.sync') }}">
                @csrf
                <button class="px-3 py-2 text-sm bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200">
                    <i class="fas fa-rotate mr-1"></i> Sinkronkan
                </button>
            </form>
            <form method="POST" action="{{ route('reseller.telegram.test') }}" class="flex flex-wrap items-end gap-2">
                @csrf
                @if ($links->isNotEmpty())
                <select name="link_id" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white max-w-[16rem]">
                    @foreach ($links as $l)
                    <option value="{{ $l->id }}">{{ $l->linkable_type === 'teknisi' ? 'Teknisi' : 'Pelanggan' }} · {{ $names[$l->id]['name'] ?? $l->chat_id }}</option>
                    @endforeach
                </select>
                @endif
                <button class="px-3 py-2 text-sm bg-sky-600 text-white rounded-lg hover:bg-sky-700" @disabled($links->isEmpty())>
                    <i class="fas fa-paper-plane mr-1"></i> Kirim Tes
                </button>
            </form>
        </div>
        <p class="text-[11px] text-gray-400 mt-2">Tautan baru diproses otomatis tiap menit. Klik <strong>Sinkronkan</strong> untuk memproses sekarang.</p>
        @endif
    </div>

    <form method="POST" action="{{ route('reseller.telegram.save') }}"
          class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4" novalidate>
        @csrf

        <div class="flex items-center gap-3 mb-2">
            <div class="w-10 h-10 rounded-xl bg-sky-100 text-sky-600 flex items-center justify-center"><i class="fas fa-key"></i></div>
            <div>
                <h3 class="font-semibold text-gray-800">Token Bot</h3>
                <p class="text-xs text-gray-500">Token dari @BotFather untuk bot milik Anda.</p>
            </div>
        </div>

        <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 text-xs text-blue-800 flex items-start gap-2">
            <i class="fas fa-circle-info text-blue-500 mt-0.5"></i>
            <div>
                <p class="font-semibold mb-0.5">Cara membuat bot</p>
                <ol class="list-decimal ml-4 text-blue-700 leading-relaxed space-y-0.5">
                    <li>Buka Telegram, cari <a href="https://t.me/BotFather" target="_blank" rel="noopener" class="underline">@BotFather</a>, kirim <code class="bg-white px-1 rounded">/newbot</code>.</li>
                    <li>Isi nama bot (mis. nama usaha Anda) dan username yang diakhiri <code class="bg-white px-1 rounded">bot</code>.</li>
                    <li>Salin token yang diberikan (format <code class="bg-white px-1 rounded">123456789:AAH...</code>) ke kolom di bawah, lalu Simpan.</li>
                    <li>Buka menu <strong>Tautan Pelanggan &amp; Teknisi</strong> untuk membagikan link tautan.</li>
                </ol>
                <p class="mt-1 text-blue-700">Jangan pasang webhook pada bot ini — pesan bot diambil otomatis oleh sistem.</p>
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Token Bot @if (!$hasToken)<span class="text-red-500">*</span>@endif</label>
            <input type="text" name="token" value="{{ old('token') }}" autocomplete="off"
                   placeholder="{{ $hasToken ? $maskedToken . ' (kosongkan bila tidak diganti)' : '123456789:AAH...' }}"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
            @if ($hasToken)
            <p class="text-[11px] text-gray-400 mt-1">Kosongkan untuk mempertahankan token sekarang. Mengganti ke bot lain akan menghapus semua tautan lama.</p>
            @endif
        </div>

        <div class="border border-gray-200 rounded-lg p-3 bg-gray-50 space-y-3">
            <label class="flex items-start gap-2 cursor-pointer">
                <input type="checkbox" name="enabled" value="1" @checked($enabled)
                       class="mt-0.5 rounded border-gray-300 text-sky-600 focus:ring-sky-500">
                <span>
                    <span class="block text-sm font-medium text-gray-700">Aktifkan Telegram bot</span>
                    <span class="block text-[11px] text-gray-500 mt-0.5">Bila mati, bot tidak mengirim notifikasi apa pun.</span>
                </span>
            </label>
            <label class="flex items-start gap-2 cursor-pointer">
                <input type="checkbox" name="customer_notif" value="1" @checked($custNotif)
                       class="mt-0.5 rounded border-gray-300 text-sky-600 focus:ring-sky-500">
                <span>
                    <span class="block text-sm font-medium text-gray-700">Kirim notifikasi pelanggan (tagihan, konfirmasi bayar, pengingat)</span>
                    <span class="block text-[11px] text-gray-500 mt-0.5">Hanya ke pelanggan yang sudah menautkan Telegram. WhatsApp tetap dikirim seperti biasa.</span>
                </span>
            </label>
            <label class="flex items-start gap-2 cursor-pointer">
                <input type="checkbox" name="teknisi_notif" value="1" @checked($tekNotif)
                       class="mt-0.5 rounded border-gray-300 text-sky-600 focus:ring-sky-500">
                <span>
                    <span class="block text-sm font-medium text-gray-700">Kirim notifikasi tugas tiket ke teknisi</span>
                    <span class="block text-[11px] text-gray-500 mt-0.5">Tiket gangguan &amp; pemasangan, ke teknisi yang sudah menautkan Telegram.</span>
                </span>
            </label>
        </div>

        <div class="flex justify-end pt-2 border-t border-gray-100">
            <button class="px-4 py-2 bg-sky-600 text-white text-sm font-medium rounded-lg hover:bg-sky-700">
                <i class="fas fa-save mr-1"></i> Simpan
            </button>
        </div>
    </form>
</div>
@endsection
