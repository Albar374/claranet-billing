@extends('layouts.reseller-portal')
@section('title', 'Payment Gateway')
@section('header', 'Konfigurasi Payment Gateway')

@section('content')
@php $cfg = (array) ($r->payment_gateway_config ?? []); @endphp
<div class="max-w-2xl space-y-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Payment Gateway</h1>
        <p class="text-gray-500 text-sm mt-1">Kredensial gateway pembayaran untuk pelanggan reseller {{ $r->name }}.</p>
    </div>

    <form method="POST" action="{{ route('reseller.payment.save') }}"
          class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4">
        @csrf

        <div class="flex items-center gap-3 mb-2">
            <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center"><i class="fas fa-credit-card"></i></div>
            <div>
                <h3 class="font-semibold text-gray-800">Kredensial Gateway</h3>
                <p class="text-xs text-gray-500">Provider, API key, dan secret untuk integrasi pembayaran.</p>
            </div>
        </div>

        @php
            $pgProviders = [
                'midtrans' => 'Midtrans',
                'xendit'   => 'Xendit',
                'doku'     => 'DOKU',
                'ipaymu'   => 'iPaymu',
                'tripay'   => 'Tripay',
                'duitku'   => 'Duitku',
                'oy'       => 'OY!',
                'manual'   => 'Transfer Manual',
            ];
            $current = old('pg_provider', $cfg['provider'] ?? '');
        @endphp
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Provider</label>
            <select name="pg_provider" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                <option value="">— Pilih Provider —</option>
                @foreach ($pgProviders as $val => $label)
                <option value="{{ $val }}" @selected($current === $val)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">API Key</label>
            <input type="text" name="pg_api_key" value="{{ old('pg_api_key', $cfg['api_key'] ?? '') }}"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Secret Key</label>
            <input type="text" name="pg_secret" value="{{ old('pg_secret', $cfg['secret'] ?? '') }}"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
        </div>

        <p class="text-xs text-blue-700 bg-blue-50 border border-blue-200 rounded-lg p-2 leading-relaxed">
            <i class="fas fa-info-circle mr-1"></i>
            Konfigurasi ini hanya berlaku untuk pelanggan di bawah Anda. Jaga kerahasiaan API key & secret.
        </p>

        <div class="flex justify-end pt-2 border-t border-gray-100">
            <button class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                <i class="fas fa-save mr-1"></i> Simpan
            </button>
        </div>
    </form>
</div>
@endsection
