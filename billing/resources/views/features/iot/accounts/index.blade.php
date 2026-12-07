@extends('layouts.app')
@section('title', 'Akun Integrasi IoT')
@section('breadcrumb')
<span class="text-gray-400">IoT</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Akun Integrasi</span>
@endsection

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Akun Integrasi IoT</h1>
            <p class="text-gray-500 text-sm mt-1">Satu akun = satu koneksi ke ekosistem perangkat (akun cloud, broker MQTT, daftar perangkat lokal, atau webhook). Rahasia disimpan terenkripsi dan tidak ditampilkan kembali.</p>
        </div>
        @if($canEdit && count($drivers))
        <div x-data="{ open: false }" class="relative">
            <button type="button" @click="open = !open" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl"><i class="fas fa-plus"></i> Tambah Akun <i class="fas fa-chevron-down text-xs"></i></button>
            <div x-show="open" x-cloak @click.outside="open = false" class="absolute right-0 mt-2 w-60 bg-white border border-gray-100 rounded-xl shadow-lg z-20 py-1">
                @foreach($drivers as $key => $drv)
                <a href="{{ route('iot.accounts.create', ['driver' => $key]) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">{{ $drv['label'] }}</a>
                @endforeach
            </div>
        </div>
        @endif
    </div>

    @include('features.iot._tabs')

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="text-left px-5 py-2">Nama</th>
                    <th class="text-left px-3 py-2">Driver</th>
                    <th class="text-right px-3 py-2">Perangkat</th>
                    <th class="text-left px-3 py-2">Status</th>
                    <th class="text-left px-3 py-2">Sinkron Terakhir</th>
                    <th class="text-right px-5 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($accounts as $a)
                <tr>
                    <td class="px-5 py-3 font-medium text-gray-800">{{ $a->name }}</td>
                    <td class="px-3 py-3 text-gray-600">{{ $drivers[$a->driver]['label'] ?? $a->driver }}
                        @unless(isset($drivers[$a->driver]))<span class="text-xs text-red-500">(driver tidak tersedia)</span>@endunless
                    </td>
                    <td class="px-3 py-3 text-right">
                        <a href="{{ route('iot.devices.index', ['akun' => $a->id]) }}" class="text-blue-600 hover:underline">{{ $a->devices_count }}</a>
                    </td>
                    <td class="px-3 py-3">
                        @if(!$a->is_active)
                            <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-600">Nonaktif</span>
                        @elseif($a->last_error)
                            <span class="px-2 py-0.5 rounded-full text-xs bg-red-100 text-red-700" title="{{ $a->last_error }}">Error</span>
                            <div class="text-xs text-red-500 mt-1 max-w-xs truncate" title="{{ $a->last_error }}">{{ \Illuminate\Support\Str::limit($a->last_error, 80) }}</div>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-xs bg-green-100 text-green-700">Aktif</span>
                        @endif
                    </td>
                    <td class="px-3 py-3 text-gray-500 text-xs">{{ $a->last_sync_at?->format('d/m/Y H:i') ?? '-' }}</td>
                    <td class="px-5 py-3 text-right whitespace-nowrap">
                        @if($canEdit && isset($drivers[$a->driver]))
                        <form method="POST" action="{{ route('iot.accounts.test', $a->id) }}" class="inline">@csrf
                            <button class="px-2.5 py-1.5 text-xs bg-white border border-gray-200 rounded-lg hover:bg-gray-50"><i class="fas fa-vial"></i> Tes koneksi</button>
                        </form>
                        <form method="POST" action="{{ route('iot.accounts.sync', $a->id) }}" class="inline">@csrf
                            <button class="px-2.5 py-1.5 text-xs bg-white border border-gray-200 rounded-lg hover:bg-gray-50"><i class="fas fa-rotate"></i> Sinkronkan perangkat</button>
                        </form>
                        <a href="{{ route('iot.accounts.edit', $a->id) }}" class="px-2.5 py-1.5 text-xs bg-white border border-gray-200 rounded-lg hover:bg-gray-50 inline-block"><i class="fas fa-pen"></i> Ubah</a>
                        @endif
                        @if($canEdit)
                        <form method="POST" action="{{ route('iot.accounts.destroy', $a->id) }}" class="inline" onsubmit="return confirm(@js('Hapus akun ' . $a->name . '?'))">@csrf @method('DELETE')
                            <button class="px-2.5 py-1.5 text-xs text-red-600 bg-white border border-red-200 rounded-lg hover:bg-red-50"><i class="fas fa-trash"></i></button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="px-5 py-8 text-center text-gray-400">Belum ada akun integrasi.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
