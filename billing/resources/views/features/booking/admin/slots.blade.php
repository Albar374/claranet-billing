@extends('layouts.app')
@section('title', 'Slot Jadwal Pemasangan')
@section('breadcrumb')
<a href="{{ route('booking.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-calendar-plus mr-1"></i> Jadwal Pemasangan</a>
<span class="text-gray-300 mx-1">/</span><span class="text-gray-600">Slot &amp; Pengaturan</span>
@endsection

@use('App\Support\Features\Booking\InstallBooking')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $f = $editSlot;
    $oldDays = (array) old('weekday', $f ? [$f->weekday] : [1, 2, 3, 4, 5, 6]);
@endphp
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Slot &amp; Pengaturan Jadwal Pemasangan</h1>
        <p class="text-gray-500 text-sm mt-1">Template slot mingguan berlaku terus sampai diubah. Area yang punya slot khusus memakai slotnya sendiri; jika tidak ada, slot regional; jika tidak ada, slot umum (Semua area).</p>
    </div>

    @include('features.booking.admin._nav', ['current' => 'slots'])

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        {{-- Daftar slot --}}
        <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-clock text-blue-500 mr-1"></i> Template Slot Mingguan</h2>
                @if($canManage && \Illuminate\Support\Facades\Route::has('settings.import'))
                <a href="{{ route('settings.import') }}#form-imp-slot-jadwal-pasang" title="Impor / ekspor slot (Excel) di Pengaturan › Import Data"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-200 text-gray-600 bg-white hover:bg-gray-50"><i class="fas fa-file-import"></i> Impor</a>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-4 py-3 text-left">Hari</th>
                            <th class="px-4 py-3 text-left">Jam</th>
                            <th class="px-4 py-3 text-center">Kuota</th>
                            <th class="px-4 py-3 text-left">Cakupan</th>
                            <th class="px-4 py-3 text-left">Teknisi / Tim</th>
                            <th class="px-4 py-3 text-right"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($slots as $s)
                        <tr class="{{ $s->is_active ? '' : 'opacity-50' }}">
                            <td class="px-4 py-2.5">{{ $s->weekdayLabel() }} @unless($s->is_active)<span class="text-xs text-gray-400">(nonaktif)</span>@endunless</td>
                            <td class="px-4 py-2.5 font-medium">{{ $s->timeLabel() }}</td>
                            <td class="px-4 py-2.5 text-center">{{ $s->quota }}</td>
                            <td class="px-4 py-2.5 text-gray-600">{{ $s->areaLabel() }}</td>
                            <td class="px-4 py-2.5 text-gray-600">{{ $s->teamLabel() }}</td>
                            <td class="px-4 py-2.5 text-right whitespace-nowrap">
                                @if($canManage)
                                <a href="{{ route('booking.slots', ['edit' => $s->id]) }}" class="px-2 py-1 text-xs rounded-lg border border-gray-200 hover:bg-gray-50"><i class="fas fa-pen"></i></a>
                                <form method="POST" action="{{ route('booking.slots.destroy', $s->id) }}" class="inline" onsubmit="return confirm('Hapus slot ini? Slot yang sudah dipakai booking akan dinonaktifkan.')">
                                    @csrf @method('DELETE')
                                    <button class="px-2 py-1 text-xs rounded-lg bg-red-50 text-red-600 border border-red-200 hover:bg-red-100"><i class="fas fa-trash"></i></button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Belum ada slot.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Form slot --}}
        @if($canManage)
        <form method="POST" action="{{ $f ? route('booking.slots.update', $f->id) : route('booking.slots.store') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
            @csrf
            @if($f) @method('PUT') @endif
            <h2 class="font-semibold text-gray-800">{{ $f ? 'Ubah Slot ' . $f->weekdayLabel() . ' ' . $f->timeLabel() : 'Tambah Slot' }}</h2>
            <div>
                <label class="text-xs text-gray-500">Hari</label>
                @if($f)
                <select name="weekday[]" class="{{ $inp }} bg-white">
                    @foreach(InstallBooking::WEEKDAYS as $k => $v)
                    <option value="{{ $k }}" @selected(in_array($k, array_map('intval', $oldDays), true))>{{ $v }}</option>
                    @endforeach
                </select>
                @else
                <div class="flex flex-wrap gap-2 mt-1">
                    @foreach(InstallBooking::WEEKDAYS as $k => $v)
                    <label class="inline-flex items-center gap-1 text-sm"><input type="checkbox" name="weekday[]" value="{{ $k }}" @checked(in_array($k, array_map('intval', $oldDays), true))> {{ $v }}</label>
                    @endforeach
                </div>
                @endif
            </div>
            <div class="grid grid-cols-3 gap-2">
                <div><label class="text-xs text-gray-500">Mulai</label><input type="time" name="start_time" value="{{ old('start_time', $f?->start_time ?? '08:00') }}" class="{{ $inp }}" required></div>
                <div><label class="text-xs text-gray-500">Selesai</label><input type="time" name="end_time" value="{{ old('end_time', $f?->end_time ?? '10:00') }}" class="{{ $inp }}" required></div>
                <div><label class="text-xs text-gray-500">Kuota</label><input type="number" name="quota" min="1" max="999" value="{{ old('quota', $f?->quota ?? 2) }}" class="{{ $inp }}" required></div>
            </div>
            <div>
                <label class="text-xs text-gray-500">Area (opsional)</label>
                <select name="zone_id" class="{{ $inp }} bg-white">
                    <option value="">— Semua area / per regional —</option>
                    @foreach($zones as $zid => $zn)
                    <option value="{{ $zid }}" @selected((int) old('zone_id', $f?->zone_id) === (int) $zid)>{{ $zn }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="text-xs text-gray-500">Regional (bila area kosong)</label>
                <select name="regional_id" class="{{ $inp }} bg-white">
                    <option value="">— Semua regional —</option>
                    @foreach($regionals as $rid => $rn)
                    <option value="{{ $rid }}" @selected((int) old('regional_id', $f?->regional_id) === (int) $rid)>{{ $rn }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="text-xs text-gray-500">Teknisi default (opsional)</label>
                <select name="assigned_user_id" class="{{ $inp }} bg-white">
                    <option value="">—</option>
                    @foreach($users as $u)
                    <option value="{{ $u->id }}" @selected((int) old('assigned_user_id', $f?->assigned_user_id) === (int) $u->id)>{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="text-xs text-gray-500">Tim default (role, bila tanpa teknisi)</label>
                <select name="team_role" class="{{ $inp }} bg-white">
                    <option value="">—</option>
                    @foreach($roles as $r)
                    <option value="{{ $r }}" @selected(old('team_role', $f?->team_role) === $r)>{{ $r }}</option>
                    @endforeach
                </select>
            </div>
            <input type="text" name="notes" maxlength="255" value="{{ old('notes', $f?->notes) }}" placeholder="Catatan (opsional)" class="{{ $inp }}">
            <input type="hidden" name="is_active" value="0">
            <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $f ? (int) $f->is_active : 1))> Aktif</label>
            <div class="flex gap-2">
                <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700">{{ $f ? 'Simpan' : 'Tambah Slot' }}</button>
                @if($f)<a href="{{ route('booking.slots') }}" class="px-4 py-2 text-sm rounded-xl border border-gray-200 hover:bg-gray-50">Batal</a>@endif
            </div>
        </form>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Tanggal tutup --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-5 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-ban text-red-500 mr-1"></i> Tanggal Tutup / Libur</h2>
                @if($canManage && \Illuminate\Support\Facades\Route::has('settings.import'))
                <a href="{{ route('settings.import') }}#form-imp-tanggal-tutup-pasang" title="Impor daftar tanggal libur (Excel) di Pengaturan › Import Data"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-200 text-gray-600 bg-white hover:bg-gray-50"><i class="fas fa-file-import"></i> Impor</a>
                @endif
            </div>
            @if($canManage)
            <form method="POST" action="{{ route('booking.closed.store') }}" class="px-5 py-3 border-b border-gray-100 grid grid-cols-2 gap-2">
                @csrf
                <div><label class="text-xs text-gray-500">Dari</label><input type="date" name="date" class="{{ $inp }}" required></div>
                <div><label class="text-xs text-gray-500">Sampai (opsional)</label><input type="date" name="date_to" class="{{ $inp }}"></div>
                <select name="zone_id" class="{{ $inp }} bg-white">
                    <option value="">Semua area</option>
                    @foreach($zones as $zid => $zn)
                    <option value="{{ $zid }}">{{ $zn }}</option>
                    @endforeach
                </select>
                <input type="text" name="reason" maxlength="150" placeholder="Alasan (mis. Libur Nasional)" class="{{ $inp }}">
                <div class="col-span-2"><button class="px-4 py-2 bg-red-600 text-white text-sm rounded-xl hover:bg-red-700">Tutup Tanggal</button></div>
            </form>
            @endif
            <div class="divide-y divide-gray-100">
                @forelse($closed as $c)
                <div class="flex items-center justify-between px-5 py-2.5 text-sm">
                    <div>
                        <p class="font-medium text-gray-700">{{ InstallBooking::dateLabel($c->date->toDateString()) }}</p>
                        <p class="text-xs text-gray-500">{{ $c->areaLabel() }}{{ $c->reason ? ' · ' . $c->reason : '' }}</p>
                    </div>
                    @if($canManage)
                    <form method="POST" action="{{ route('booking.closed.destroy', $c->id) }}" onsubmit="return confirm('Buka kembali tanggal ini?')">
                        @csrf @method('DELETE')
                        <button class="px-2 py-1 text-xs rounded-lg border border-gray-200 hover:bg-gray-50">Buka</button>
                    </form>
                    @endif
                </div>
                @empty
                <p class="px-5 py-6 text-center text-sm text-gray-400">Tidak ada tanggal tutup.</p>
                @endforelse
            </div>
        </div>

        {{-- Pengaturan --}}
        <form method="POST" action="{{ route('booking.settings.update') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
            @csrf
            <h2 class="font-semibold text-gray-800"><i class="fas fa-gear text-gray-500 mr-1"></i> Pengaturan</h2>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="booking_enabled" value="1" @checked($settings['booking_enabled']) @disabled(!$canManage)> <b>Aktifkan Jadwal Pemasangan</b> (pelanggan memilih slot saat daftar online, booking manual admin)</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="booking_notify_technician" value="1" @checked($settings['booking_notify_technician']) @disabled(!$canManage)> Notifikasi teknisi/tim saat jadwal dibuat, diubah, dibatalkan</label>
            <div class="grid grid-cols-2 gap-3">
                @foreach([
                    ['booking_lead_days', 'Booking online paling cepat H+', 0, 30],
                    ['booking_window_days', 'Slot ditawarkan (hari ke depan)', 1, InstallBooking::MAX_DAYS],
                    ['booking_max_reschedule', 'Maks. ubah jadwal oleh pelanggan', 0, 10],
                    ['booking_reschedule_min_hours', 'Ubah jadwal ditolak bila < N jam', 0, 168],
                    ['booking_zone_radius_m', 'Radius ODP penentu area (meter)', 100, 20000],
                ] as [$key, $label, $min, $max])
                <div>
                    <label class="text-xs text-gray-500">{{ $label }}</label>
                    <input type="number" name="{{ $key }}" min="{{ $min }}" max="{{ $max }}" value="{{ $settings[$key] }}" class="{{ $inp }}" @disabled(!$canManage)>
                </div>
                @endforeach
            </div>
            <p class="text-xs text-gray-500">Area calon pelanggan ditentukan dari ODP aktif terdekat (dalam radius) titik peta pendaftaran. Template pesan WhatsApp pelanggan diatur di pengaturan booking_wa_*.</p>
            @if($canManage)
            <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700">Simpan Pengaturan</button>
            @endif
        </form>
    </div>
</div>
@endsection
