@extends('layouts.app')
@section('title', 'Konfigurasi GenieACS')

@section('breadcrumb')
<a href="{{ route('genieacs.index') }}" class="text-gray-400 hover:text-gray-600">GenieACS</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Konfigurasi</span>
@endsection

@section('content')
<div class="max-w-xl">

    <h1 class="text-xl font-bold text-gray-800 mb-1">Konfigurasi GenieACS</h1>
    <p class="text-gray-500 text-sm mb-5">Koneksi ke GenieACS ACS server eksternal</p>

    @if(session('success'))
        <div class="mb-4 px-4 py-3 bg-green-50 border border-green-200 text-green-700 rounded-lg text-sm">
            <i class="fas fa-check-circle mr-1"></i> {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="mb-4 px-4 py-3 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm">
            @foreach($errors->all() as $e)<div>• {{ $e }}</div>@endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('genieacs.settings.save') }}">
        @csrf

        {{-- ── Koneksi ── --}}
        <div class="bg-white border border-gray-200 rounded-xl mb-4">
            <div class="px-5 py-3 border-b border-gray-100 font-semibold text-sm text-gray-700">
                <i class="fas fa-server mr-2 text-indigo-500"></i>Koneksi
            </div>
            <div class="p-5 space-y-4">

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Host / IP Address <span class="text-red-500">*</span>
                    </label>
                    <input
                        type="text"
                        name="genieacs_host"
                        value="{{ old('genieacs_host', $settings['genieacs_host']) }}"
                        placeholder="Contoh: 192.168.1.10"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"
                    >
                    <p class="text-xs text-gray-400 mt-1">IP address atau hostname GenieACS server</p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Protokol</label>
                    <select
                        name="genieacs_scheme"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white"
                    >
                        <option value="http"  @selected(old('genieacs_scheme', $settings['genieacs_scheme']) === 'http')>HTTP</option>
                        <option value="https" @selected(old('genieacs_scheme', $settings['genieacs_scheme']) === 'https')>HTTPS</option>
                    </select>
                </div>

            </div>
        </div>

        {{-- ── Port ── --}}
        <div class="bg-white border border-gray-200 rounded-xl mb-4">
            <div class="px-5 py-3 border-b border-gray-100 font-semibold text-sm text-gray-700">
                <i class="fas fa-plug mr-2 text-blue-500"></i>Port
            </div>
            <div class="p-5 space-y-4">

                <div class="grid grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">
                            NBI <span class="text-red-500">*</span>
                        </label>
                        <input
                            type="number"
                            name="genieacs_port"
                            value="{{ old('genieacs_port', $settings['genieacs_port']) }}"
                            placeholder="7557"
                            min="1" max="65535"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"
                        >
                        <p class="text-xs text-gray-400 mt-1">API (default 7557)</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">CWMP</label>
                        <input
                            type="number"
                            name="genieacs_cwmp_port"
                            value="{{ old('genieacs_cwmp_port', $settings['genieacs_cwmp_port']) }}"
                            placeholder="7547"
                            min="1" max="65535"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"
                        >
                        <p class="text-xs text-gray-400 mt-1">TR-069 (default 7547)</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">UI</label>
                        <input
                            type="number"
                            name="genieacs_ui_port"
                            value="{{ old('genieacs_ui_port', $settings['genieacs_ui_port']) }}"
                            placeholder="3000"
                            min="1" max="65535"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"
                        >
                        <p class="text-xs text-gray-400 mt-1">Dashboard (default 3000)</p>
                    </div>
                </div>

            </div>
        </div>

        {{-- ── Autentikasi ── --}}
        <div class="bg-white border border-gray-200 rounded-xl mb-5">
            <div class="px-5 py-3 border-b border-gray-100 font-semibold text-sm text-gray-700">
                <i class="fas fa-key mr-2 text-yellow-500"></i>Autentikasi
                <span class="font-normal text-gray-400 ml-1">(opsional)</span>
            </div>
            <div class="p-5 space-y-4">

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Username</label>
                    <input
                        type="text"
                        name="genieacs_username"
                        value="{{ old('genieacs_username', $settings['genieacs_username']) }}"
                        placeholder="Kosongkan jika tidak ada autentikasi"
                        autocomplete="off"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"
                    >
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                    <input
                        type="text"
                        name="genieacs_password"
                        value="{{ old('genieacs_password', $settings['genieacs_password']) }}"
                        placeholder="Kosongkan jika tidak ada autentikasi"
                        autocomplete="off"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"
                    >
                </div>

            </div>
        </div>

        {{-- ── Tombol ── --}}
        <div style="display:flex;gap:12px;margin-top:8px;">
            <button
                type="submit"
                style="background:#4f46e5;color:#fff;border:none;padding:10px 24px;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer;"
            >
                <i class="fas fa-save" style="margin-right:6px;"></i> Simpan
            </button>
            <a
                href="{{ route('genieacs.index') }}"
                style="background:#f3f4f6;color:#374151;padding:10px 20px;border-radius:8px;font-size:14px;font-weight:500;text-decoration:none;"
            >
                Kembali
            </a>
        </div>

    </form>

</div>
@endsection
