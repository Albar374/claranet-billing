@extends('layouts.app')
@section('title', $account ? 'Ubah Akun IoT' : 'Tambah Akun IoT')
@section('breadcrumb')
<span class="text-gray-400">IoT</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<a href="{{ route('iot.accounts.index') }}" class="text-gray-400 hover:text-gray-600">Akun Integrasi</a>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">{{ $account ? $account->name : 'Tambah' }}</span>
@endsection

@section('content')
@php
    $drv = $drivers[$driver];
    $cfg = $account && is_array($account->config) ? $account->config : [];
@endphp
<div class="space-y-5 max-w-3xl">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">{{ $account ? 'Ubah Akun: ' . $account->name : 'Tambah Akun Integrasi' }}</h1>
        <p class="text-gray-500 text-sm mt-1">Driver: <b>{{ $drv['label'] }}</b>. Field rahasia disimpan terenkripsi; kosongkan untuk mempertahankan nilai lama.</p>
    </div>

    @include('features.iot._tabs')

    @unless($account)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 text-sm flex flex-wrap items-center gap-2">
        <span class="text-gray-500">Jenis integrasi:</span>
        @foreach($drivers as $k => $d)
        <a href="{{ route('iot.accounts.create', ['driver' => $k]) }}" class="px-3 py-1.5 rounded-lg border {{ $k === $driver ? 'bg-blue-600 text-white border-blue-600' : 'bg-white border-gray-200 text-gray-600 hover:bg-gray-50' }}">{{ $d['label'] }}</a>
        @endforeach
    </div>
    @endunless

    <form method="POST" action="{{ $account ? route('iot.accounts.update', $account->id) : route('iot.accounts.store') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4 text-sm" autocomplete="off">
        @csrf
        @if($account) @method('PUT') @else <input type="hidden" name="driver" value="{{ $driver }}"> @endif

        <label class="block">
            <span class="text-gray-600">Nama akun <span class="text-red-500">*</span></span>
            <input type="text" name="name" maxlength="100" required value="{{ old('name', $account?->name) }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2" placeholder="mis. Tuya Kantor Pusat">
        </label>

        @foreach($drv['fields'] as $f)
        @php
            $name = "fields[{$driver}][{$f['key']}]";
            $oldKey = "fields.{$driver}.{$f['key']}";
            $val = old($oldKey, $f['secret'] ? '' : ($cfg[$f['key']] ?? $f['default']));
        @endphp
        <div class="block">
            @if($f['type'] === 'checkbox')
            <label class="flex items-center gap-2">
                <input type="hidden" name="{{ $name }}" value="0">
                <input type="checkbox" name="{{ $name }}" value="1" class="rounded" @checked((bool) $val)>
                <span class="text-gray-700">{{ $f['label'] }}</span>
            </label>
            @else
            <span class="text-gray-600">{{ $f['label'] }} @if($f['required'])<span class="text-red-500">*</span>@endif</span>
            @if($f['secret'])
                @php $isSet = $secretSet[$f['key']] ?? false; @endphp
                <div x-data="{ change: {{ $isSet ? 'false' : 'true' }} }" class="mt-1">
                    <div x-show="!change" class="flex items-center gap-2">
                        <span class="px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg text-gray-500 tracking-widest">••••••••</span>
                        <button type="button" @click="change = true" class="text-blue-600 hover:underline text-xs font-semibold">ganti</button>
                    </div>
                    <input x-show="change" x-cloak :disabled="!change" type="password" name="{{ $name }}" value="" autocomplete="new-password"
                           class="w-full border border-gray-200 rounded-lg px-3 py-2" placeholder="{{ $isSet ? 'Isi untuk mengganti' : '' }}">
                </div>
            @elseif($f['type'] === 'select')
                <select name="{{ $name }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
                    @unless($f['required'])<option value="">—</option>@endunless
                    @foreach($f['options'] as $ok => $ol)
                        @php $optVal = is_int($ok) && array_is_list($f['options']) ? (string) $ol : (string) $ok; @endphp
                        <option value="{{ $optVal }}" @selected((string) $val === $optVal)>{{ $ol }}</option>
                    @endforeach
                </select>
            @elseif($f['type'] === 'textarea')
                <textarea name="{{ $name }}" rows="4" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 font-mono text-xs">{{ is_array($val) ? json_encode($val) : $val }}</textarea>
            @else
                <input type="{{ $f['type'] === 'number' ? 'number' : 'text' }}" @if($f['type'] === 'number') step="any" @endif name="{{ $name }}" value="{{ is_array($val) ? json_encode($val) : $val }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2">
            @endif
            @endif
            @if($f['help'])<span class="block text-xs text-gray-400 mt-1">{{ $f['help'] }}</span>@endif
        </div>
        @endforeach

        <label class="flex items-center gap-2">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" class="rounded" @checked(old('is_active', $account ? $account->is_active : true))>
            <span>Akun aktif (ikut dibaca otomatis)</span>
        </label>

        <div class="flex justify-end gap-2">
            <a href="{{ route('iot.accounts.index') }}" class="px-4 py-2 bg-white border border-gray-200 text-gray-700 rounded-xl">Batal</a>
            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-xl">Simpan</button>
        </div>
    </form>
</div>
@endsection
