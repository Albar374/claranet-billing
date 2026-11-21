@extends('layouts.app')
@section('title', 'Pengaturan Notifikasi')
@section('breadcrumb')
<span class="text-gray-400">Pengaturan</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Notifikasi</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Pengaturan Notifikasi</h1>
            <p class="text-gray-500 text-sm mt-1">Atur role mana yang menerima notifikasi lonceng untuk setiap jenis kejadian</p>
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    <form method="POST" action="{{ route('notification-settings.update') }}">
        @csrf

        @php
        $roleColors = [
            'Developer'     => 'bg-purple-100 text-purple-700',
            'Administrator' => 'bg-blue-100 text-blue-700',
            'Teknisi'       => 'bg-green-100 text-green-700',
            'Gudang'        => 'bg-orange-100 text-orange-700',
        ];
        $roleIcons = [
            'Developer'     => 'fa-code',
            'Administrator' => 'fa-user-shield',
            'Teknisi'       => 'fa-wrench',
            'Gudang'        => 'fa-warehouse',
        ];
        $groupIcons = [
            'Tiket'            => 'fa-ticket text-blue-500',
            'Reseller'         => 'fa-handshake text-purple-500',
            'Teknisi & Gudang' => 'fa-hard-hat text-green-500',
        ];
        @endphp

        {{-- Keterangan default --}}
        <div class="bg-blue-50 border border-blue-200 rounded-xl px-4 py-3 text-sm text-blue-700 flex items-start gap-2">
            <i class="fas fa-info-circle mt-0.5 flex-shrink-0"></i>
            <span>Jika belum pernah disimpan, semua role <strong>menerima</strong> notifikasi secara default. Uncheck untuk menonaktifkan.</span>
        </div>

        @foreach($types as $groupName => $groupTypes)
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            {{-- Header grup --}}
            <div class="px-5 py-3.5 border-b border-gray-100 flex items-center gap-2 bg-gray-50">
                <i class="fas {{ $groupIcons[$groupName] ?? 'fa-bell text-gray-400' }} text-sm"></i>
                <span class="font-semibold text-gray-700 text-sm uppercase tracking-wide">{{ $groupName }}</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-100">
                            <th class="px-5 py-3 text-left text-xs text-gray-500 font-medium w-1/2">Jenis Notifikasi</th>
                            @foreach($roles as $role)
                            <th class="px-4 py-3 text-center text-xs font-medium w-24">
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full {{ $roleColors[$role] ?? 'bg-gray-100 text-gray-600' }}">
                                    <i class="fas {{ $roleIcons[$role] ?? 'fa-user' }} text-xs"></i>
                                    {{ $role }}
                                </span>
                            </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @foreach($groupTypes as $type => $label)
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="px-5 py-3.5 text-gray-700">
                                {{ $label }}
                                <span class="ml-1.5 text-xs text-gray-400 font-mono">{{ $type }}</span>
                            </td>
                            @foreach($roles as $role)
                            @php
                                // Default = true jika belum ada setting tersimpan
                                $checked = $settings[$type][$role] ?? true;
                            @endphp
                            <td class="px-4 py-3.5 text-center">
                                <label class="inline-flex items-center justify-center cursor-pointer">
                                    <input type="hidden" name="settings[{{ $type }}][{{ $role }}]" value="0">
                                    <input type="checkbox"
                                           name="settings[{{ $type }}][{{ $role }}]"
                                           value="1"
                                           {{ $checked ? 'checked' : '' }}
                                           class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500 cursor-pointer">
                                </label>
                            </td>
                            @endforeach
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endforeach

        {{-- Tombol Simpan --}}
        <div class="flex justify-end">
            <button type="submit"
                    class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl transition-colors">
                <i class="fas fa-save"></i> Simpan Pengaturan
            </button>
        </div>

    </form>

</div>
@endsection
