@extends('layouts.app')
@section('title', 'Aturan Peringatan IoT')
@section('breadcrumb')
<span class="text-gray-400">IoT</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Aturan</span>
@endsection

@use('App\Support\Features\Iot\Rules\IotRules')
@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Aturan Peringatan IoT</h1>
            <p class="text-gray-500 text-sm mt-1">Kondisi perangkat (PLN padam, baterai UPS, suhu, pintu, offline…) yang memicu peringatan ke WhatsApp, grup/nomor cabang, notifikasi staf, tiket, atau insiden. Kondisi harus bertahan selama durasi yang ditentukan; saat normal kembali peringatan selesai otomatis dan pesan "pulih" dikirim.</p>
        </div>
        @if($canEdit && $ready)
        <a href="{{ route('iot.rules.create') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">
            <i class="fas fa-plus"></i> Aturan Baru
        </a>
        @endif
    </div>

    @include('features.iot-rules._header')

    @if(!$ready)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm"><i class="fas fa-database mr-1"></i> Tabel aturan IoT belum dibuat. Jalankan migrasi terlebih dahulu.</div>
    @else
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="text-sm text-gray-600">
            <i class="fas fa-bell mr-1 {{ $enabled ? 'text-green-600' : 'text-gray-400' }}"></i>
            Evaluasi aturan: <b class="{{ $enabled ? 'text-green-700' : 'text-gray-500' }}">{{ $enabled ? 'berjalan' : 'tidak berjalan' }}</b>
            @if(!$iotEnabled) <span class="text-gray-500">— modul IoT nonaktif</span>@elseif(!$rulesOn) <span class="text-gray-500">— aturan dimatikan</span>@endif
        </div>
        @if($canEdit)
        <form method="POST" action="{{ route('iot.rules.settings.update') }}" class="flex items-center gap-3">
            @csrf
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="iot_rules_enabled" value="0">
                <input type="checkbox" name="iot_rules_enabled" value="1" @checked($rulesOn) class="rounded"> Aktifkan evaluasi aturan
            </label>
            <button class="px-3 py-1.5 bg-gray-800 text-white text-xs rounded-lg hover:bg-gray-900"><i class="fas fa-save mr-1"></i> Simpan</button>
        </form>
        @endif
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="px-4 py-3 text-left">Aturan</th>
                    <th class="px-4 py-3 text-left">Cakupan</th>
                    <th class="px-4 py-3 text-left">Kondisi</th>
                    <th class="px-4 py-3 text-left">Jadwal</th>
                    <th class="px-4 py-3 text-left">Aksi</th>
                    <th class="px-4 py-3 text-center">Terbuka</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    @if($canEdit)<th class="px-4 py-3"></th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($rules as $r)
                @php
                    $sev = IotRules::SEVERITIES[$r->severity] ?? IotRules::SEVERITIES['warning'];
                    $acts = [];
                    if ($r->action('wa_numbers')) $acts[] = count($r->action('wa_numbers')) . ' nomor WA';
                    if ($r->action('wa_groups')) $acts[] = count($r->action('wa_groups')) . ' grup WA';
                    if ($r->action('branch_targets')) $acts[] = 'Tujuan cabang';
                    if ($r->action('staff_roles') || $r->action('staff_users')) $acts[] = 'Notifikasi staf';
                    if ($r->action('create_ticket')) $acts[] = 'Tiket';
                    if ($r->action('create_incident')) $acts[] = 'Insiden';
                @endphp
                <tr class="hover:bg-gray-50 align-top">
                    <td class="px-4 py-3">
                        <div class="font-medium text-gray-800">{{ $r->name }}</div>
                        <span class="inline-flex mt-1 px-2 py-0.5 rounded-full text-xs font-semibold {{ $sev['badge'] }}">{{ $sev['label'] }}</span>
                        @if($r->template_key)<span class="inline-flex mt-1 px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-500">Template</span>@endif
                    </td>
                    <td class="px-4 py-3 text-gray-700">{{ IotRules::scopeText($r) }}</td>
                    <td class="px-4 py-3 text-gray-700">{{ IotRules::ruleText($r) }}
                        <div class="text-xs text-gray-400 mt-0.5">Jeda ulang {{ $r->cooldown_minutes }} menit · {{ $r->auto_resolve ? 'pulih otomatis' : 'selesai manual' }}</div>
                    </td>
                    <td class="px-4 py-3 text-gray-600 text-xs">{{ IotRules::scheduleText($r->schedule) }}</td>
                    <td class="px-4 py-3 text-gray-600 text-xs">{{ $acts ? implode(' · ', $acts) : '—' }}</td>
                    <td class="px-4 py-3 text-center">
                        @php $n = (int) ($openCounts[$r->id] ?? 0); @endphp
                        @if($n)
                        <a href="{{ route('iot.alerts.index', ['rule_id' => $r->id]) }}" class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">{{ $n }}</a>
                        @else <span class="text-gray-300">0</span> @endif
                    </td>
                    <td class="px-4 py-3 text-center">
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold {{ $r->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $r->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </td>
                    @if($canEdit)
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        <form method="POST" action="{{ route('iot.rules.toggle', $r->id) }}" class="inline">
                            @csrf
                            <button class="text-xs mr-2 {{ $r->is_active ? 'text-amber-600' : 'text-green-600' }} hover:underline"><i class="fas {{ $r->is_active ? 'fa-pause' : 'fa-play' }}"></i> {{ $r->is_active ? 'Matikan' : 'Aktifkan' }}</button>
                        </form>
                        <a href="{{ route('iot.rules.edit', $r->id) }}" class="text-blue-600 hover:underline text-xs mr-2"><i class="fas fa-pen"></i> Ubah</a>
                        <form method="POST" action="{{ route('iot.rules.destroy', $r->id) }}" class="inline" onsubmit="return confirm('Hapus aturan {{ addslashes($r->name) }}? Peringatan terbukanya ikut diselesaikan.')">
                            @csrf @method('DELETE')
                            <button class="text-red-600 hover:underline text-xs"><i class="fas fa-trash"></i> Hapus</button>
                        </form>
                    </td>
                    @endif
                </tr>
                @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">Belum ada aturan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="text-xs text-gray-400">Template bawaan (PLN padam di POP, UPS baterai &lt; 30%, suhu &gt; 40°C, pintu terbuka di luar jam kerja, perangkat offline &gt; 10 menit) awalnya nonaktif — periksa tujuan notifikasinya lalu aktifkan.</p>
    @endif
</div>
@endsection
