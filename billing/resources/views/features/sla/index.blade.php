@extends('layouts.app')
@section('title', 'SLA Tiket & Eskalasi')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-stopwatch mr-1"></i> SLA Tiket</span>
@endsection

@use('App\Support\Features\Sla\Sla')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $enabled = $settings['sla_enabled'] === '1';
    $workDays = array_map('intval', explode(',', $settings['sla_work_days']));
    $dayNames = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
    $stateFilter = $filters['state'] ?? '';
@endphp
<div class="space-y-5">

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-3 rounded-xl"><i class="fas fa-circle-check mr-1"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl"><i class="fas fa-circle-exclamation mr-1"></i> {{ session('error') }}</div>
    @endif

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">SLA Tiket &amp; Eskalasi</h1>
            <p class="text-gray-500 text-sm mt-1">Target respons &amp; penyelesaian per jenis tiket dan prioritas. Tiket yang mendekati atau melewati target dieskalasi otomatis: teknisi → koordinator → owner/admin.</p>
        </div>
        @if($canManage)
        <form method="POST" action="{{ route('sla.recompute.store') }}" onsubmit="return confirm('Hitung ulang SLA semua tiket 90 hari terakhir?')">
            @csrf
            <button class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50">
                <i class="fas fa-rotate"></i> Hitung Ulang
            </button>
        </form>
        @endif
    </div>

    @include('features.sla._nav', ['current' => 'board'])

    @unless($enabled)
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur SLA Tiket sedang <b>nonaktif</b> — SLA tiket baru tidak dihitung dan eskalasi tidak dikirim. Kebijakan tetap bisa disiapkan.
    </div>
    @endunless
    @if($policyCount === 0)
    <div class="px-4 py-2.5 bg-blue-50 border border-blue-200 text-blue-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Belum ada kebijakan SLA. <a href="{{ route('sla.policies') }}" class="underline font-medium">Tambahkan kebijakan</a> agar tiket mendapat target waktu.
    </div>
    @endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['on_track', 'Sesuai Target', 'text-green-600', 'fa-circle-check'],
            ['at_risk', 'Berisiko', 'text-amber-600', 'fa-hourglass-half'],
            ['breached', 'Melewati SLA', 'text-red-600', 'fa-triangle-exclamation'],
        ] as [$k, $label, $cls, $icon])
        <a href="{{ route('sla.index', array_merge($filters, ['state' => $stateFilter === $k ? null : $k])) }}"
           class="bg-white rounded-xl border shadow-sm px-4 py-3 hover:bg-gray-50 {{ $stateFilter === $k ? 'border-blue-400 ring-1 ring-blue-300' : 'border-gray-100' }}">
            <p class="text-xs text-gray-500"><i class="fas {{ $icon }} {{ $cls }} mr-1"></i>{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ number_format($counts[$k] ?? 0) }}</p>
        </a>
        @endforeach
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500"><i class="fas fa-circle-question text-gray-400 mr-1"></i>Tiket aktif tanpa SLA</p>
            <p class="text-lg font-bold text-gray-700">{{ number_format($unmeasured) }}</p>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
        <input type="hidden" name="state" value="{{ $stateFilter }}">
        <div class="lg:col-span-2">
            <label class="text-xs text-gray-500">Cari</label>
            <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="No. tiket / judul" class="{{ $inp }}">
        </div>
        <div>
            <label class="text-xs text-gray-500">Jenis</label>
            <select name="type" class="{{ $inp }}">
                <option value="">Semua</option>
                @foreach(Sla::TICKET_TYPES as $k => $l)<option value="{{ $k }}" @selected(($filters['type'] ?? '') === $k)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="text-xs text-gray-500">Prioritas</label>
            <select name="priority" class="{{ $inp }}">
                <option value="">Semua</option>
                @foreach(Sla::PRIORITIES as $k => $l)<option value="{{ $k }}" @selected(($filters['priority'] ?? '') === $k)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="text-xs text-gray-500">Teknisi</label>
            <select name="technician" class="{{ $inp }}">
                <option value="">Semua</option>
                @foreach($technicians as $t)<option value="{{ $t->id }}" @selected((int) ($filters['technician'] ?? 0) === (int) $t->id)>{{ $t->name }}</option>@endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter mr-1"></i>Filter</button>
            <a href="{{ route('sla.index') }}" class="px-3 py-2 border border-gray-200 text-gray-600 text-sm rounded-lg hover:bg-gray-50">Reset</a>
        </div>
    </form>

    {{-- Papan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="px-4 py-3 text-left">Tiket</th>
                    <th class="px-4 py-3 text-left">Jenis / Prioritas</th>
                    <th class="px-4 py-3 text-left">Teknisi</th>
                    <th class="px-4 py-3 text-left">Target Respons</th>
                    <th class="px-4 py-3 text-left">Target Selesai</th>
                    <th class="px-4 py-3 text-left">Status SLA</th>
                    <th class="px-4 py-3 text-center">Eskalasi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($rows as $r)
                @php
                    $st = Sla::stateOf($r);
                    $stInfo = Sla::STATES[$st];
                    $url = Sla::ticketUrl((int) $r->ticket_id, (string) $r->ticket_type);
                @endphp
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3">
                        @if($url)<a href="{{ $url }}" class="font-mono text-xs font-semibold text-blue-600 hover:underline">{{ $r->ticket_number }}</a>@else<span class="font-mono text-xs">{{ $r->ticket_number }}</span>@endif
                        <p class="text-gray-700 truncate max-w-xs">{{ $r->ticket_title }}</p>
                        <p class="text-xs text-gray-400">Dibuat {{ \Carbon\Carbon::parse($r->ticket_created_at)->format('d/m H:i') }} · {{ $r->ticket_status === 'open' ? 'Open' : 'In Progress' }}</p>
                    </td>
                    <td class="px-4 py-3 text-gray-700">{{ Sla::TICKET_TYPES[$r->ticket_type] ?? $r->ticket_type }}<br><span class="text-xs text-gray-500">{{ Sla::PRIORITIES[$r->ticket_priority] ?? $r->ticket_priority }}</span></td>
                    <td class="px-4 py-3 text-gray-700 text-xs">{{ implode(', ', $techNames[$r->ticket_id] ?? []) ?: '—' }}</td>
                    <td class="px-4 py-3 text-xs">
                        @if($r->responded_at)
                            <span class="{{ $r->response_breached ? 'text-red-600' : 'text-green-600' }}"><i class="fas fa-check"></i> {{ $r->responded_at->format('d/m H:i') }}</span>
                        @else
                            {{ $r->response_due_at?->format('d/m H:i') ?? '—' }}<br><span class="{{ $r->response_due_at && now()->gt($r->response_due_at) ? 'text-red-600' : 'text-gray-500' }}">{{ Sla::humanLeft($r->response_due_at) }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-xs">{{ $r->resolve_due_at?->format('d/m H:i') ?? '—' }}<br><span class="{{ $r->resolve_due_at && now()->gt($r->resolve_due_at) ? 'text-red-600' : 'text-gray-500' }}">{{ Sla::humanLeft($r->resolve_due_at) }}</span></td>
                    <td class="px-4 py-3"><span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $stInfo['cls'] }}">{{ $stInfo['label'] }}</span></td>
                    <td class="px-4 py-3 text-center text-xs">{{ $r->escalation_level ? 'L' . $r->escalation_level : '—' }}</td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Tidak ada tiket aktif dengan SLA untuk filter ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $rows->links() }}

    {{-- Pengaturan --}}
    <details class="bg-white rounded-xl shadow-sm border border-gray-100" @if(!$enabled && $canManage) open @endif>
        <summary class="px-5 py-3 cursor-pointer font-semibold text-gray-800"><i class="fas fa-sliders text-gray-400 mr-1"></i> Pengaturan SLA</summary>
        <form method="POST" action="{{ route('sla.settings.update') }}" class="px-5 pb-5 space-y-4">
            @csrf
            <fieldset @disabled(!$canManage) class="space-y-4">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sla_enabled" value="1" @checked($enabled) class="rounded"> Aktifkan SLA Tiket &amp; Eskalasi</label>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="text-xs text-gray-500">Jam kerja mulai</label>
                    <input type="time" name="sla_work_start" value="{{ $settings['sla_work_start'] }}" class="{{ $inp }}">
                </div>
                <div>
                    <label class="text-xs text-gray-500">Jam kerja selesai</label>
                    <input type="time" name="sla_work_end" value="{{ $settings['sla_work_end'] }}" class="{{ $inp }}">
                </div>
                <div>
                    <label class="text-xs text-gray-500">Hari kerja</label>
                    <div class="flex flex-wrap gap-2 mt-1">
                        @foreach($dayNames as $d => $n)
                        <label class="inline-flex items-center gap-1 text-sm"><input type="checkbox" name="sla_work_days[]" value="{{ $d }}" @checked(in_array($d, $workDays, true)) class="rounded"> {{ $n }}</label>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="text-xs text-gray-500">Hari libur (satu tanggal per baris, format 2026-12-25 — keterangan boleh setelah tanggal)</label>
                    <textarea name="sla_holidays" rows="4" class="{{ $inp }}">{{ $settings['sla_holidays'] }}</textarea>
                    <p class="text-xs text-gray-400 mt-1">Jam kerja &amp; hari libur hanya berlaku untuk kebijakan bertanda "Jam kerja". Kebijakan lain dihitung 24/7.</p>
                </div>
                <div class="space-y-3">
                    <div>
                        <label class="text-xs text-gray-500">Role eskalasi level 2 (koordinator) — bawaan bila kebijakan tidak menentukan</label>
                        <select name="sla_l2_role" class="{{ $inp }}">
                            <option value="">— Pemegang izin Edit SLA (fallback: Administrator) —</option>
                            @foreach($roles as $role)<option value="{{ $role }}" @selected($settings['sla_l2_role'] === $role)>{{ $role }}</option>@endforeach
                        </select>
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sla_wa_enabled" value="1" @checked($settings['sla_wa_enabled'] === '1') class="rounded"> Kirim WhatsApp saat eskalasi level 3</label>
                    <div>
                        <label class="text-xs text-gray-500">Nomor WA level 3 (pisah koma; kosong = nomor Laporan Owner)</label>
                        <input type="text" name="sla_wa_numbers" value="{{ $settings['sla_wa_numbers'] }}" class="{{ $inp }}" placeholder="0812xxxx, 0813xxxx">
                    </div>
                    <div>
                        <label class="text-xs text-gray-500">Eskalasi hanya untuk tiket berumur ≤ (hari)</label>
                        <input type="number" name="sla_escalate_max_days" min="1" max="365" value="{{ $settings['sla_escalate_max_days'] }}" class="{{ $inp }}">
                    </div>
                </div>
            </div>
            @if($canManage)
            <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan Pengaturan</button>
            @endif
            </fieldset>
        </form>
    </details>
</div>
@endsection
