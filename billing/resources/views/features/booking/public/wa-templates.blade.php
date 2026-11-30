@extends('layouts.app')
@section('title', 'Pesan WA Jadwal Pemasangan')
@section('breadcrumb')
@if(\Illuminate\Support\Facades\Route::has('booking.index'))
<a href="{{ route('booking.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-calendar-check mr-1"></i> Jadwal Pemasangan</a>
<span class="mx-2 text-gray-300">/</span>
@endif
<span class="text-gray-600">Pesan WhatsApp</span>
@endsection

@section('content')
<div class="space-y-5 max-w-4xl">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Pesan WhatsApp Jadwal Pemasangan</h1>
        <p class="text-gray-500 text-sm mt-1">Pesan otomatis ke calon pelanggan saat jadwal dibuat, diubah, dibatalkan, dan pengingat H-1 (dikirim tiap jam mulai jam yang dipilih, sekali per jadwal). Kosongkan isian untuk memakai template bawaan.</p>
    </div>

    @if(!$waGlobal)
    <div class="rounded-xl bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 text-sm">
        <i class="fas fa-triangle-exclamation mr-1"></i> WhatsApp global sedang nonaktif — pesan tidak akan terkirim sampai WhatsApp diaktifkan.
    </div>
    @endif

    <form method="POST" action="{{ route('booking.wa-templates.update') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-5">
        @csrf @method('PUT')

        <div class="flex flex-wrap items-center gap-6">
            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <input type="hidden" name="booking_wa_enabled" value="0">
                <input type="checkbox" name="booking_wa_enabled" value="1" class="rounded border-gray-300" @checked($waEnabled)>
                Kirim WhatsApp ke calon pelanggan
            </label>
            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                Pengingat H-1 mulai jam
                <select name="booking_remind_hour" class="border border-gray-200 rounded-lg px-2 py-1.5 text-sm">
                    @for($h = 0; $h < 24; $h++)
                    <option value="{{ $h }}" @selected($remindHour === $h)>{{ str_pad($h, 2, '0', STR_PAD_LEFT) }}:00</option>
                    @endfor
                </select>
            </label>
        </div>

        <p class="text-xs text-gray-500">Variabel:
            @foreach($variables as $var)<code class="px-1.5 py-0.5 bg-gray-100 rounded text-[11px] mr-1">{{ '{' . $var . '}' }}</code>@endforeach
        </p>

        @foreach($templates as $key => $t)
        <div>
            <label class="block text-sm font-semibold text-gray-700 mb-1" for="tpl_{{ $key }}">{{ $t['label'] }}</label>
            <textarea name="booking_wa_{{ $key }}" id="tpl_{{ $key }}" rows="6" maxlength="2000"
                      class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm font-mono"
                      placeholder="{{ $t['default'] }}">{{ old('booking_wa_' . $key, $t['value']) }}</textarea>
        </div>
        @endforeach

        <div class="flex justify-end">
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                <i class="fas fa-save"></i> Simpan
            </button>
        </div>
    </form>
</div>
@endsection
