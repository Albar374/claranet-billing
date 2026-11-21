@extends('layouts.app')

@section('title', 'Log Notifikasi Absensi')

@section('content')
<div class="space-y-6" x-data="{ test: false, payload: null }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Log Notifikasi</h1>
            <p class="text-sm text-gray-500 mt-1">Notifikasi WhatsApp & email modul absensi (absen berhasil, izin, pengingat, fake GPS)</p>
        </div>
        <button @click="test=true" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
            <i class="fas fa-paper-plane"></i> Kirim Tes
        </button>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Kanal</label>
            <select name="channel" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                <option value="WHATSAPP" @selected(request('channel') === 'WHATSAPP')>WhatsApp</option>
                <option value="EMAIL" @selected(request('channel') === 'EMAIL')>Email</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Jenis</label>
            <select name="type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach($types as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ $t }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                <option value="SENT" @selected(request('status') === 'SENT')>Terkirim</option>
                <option value="FAILED" @selected(request('status') === 'FAILED')>Gagal</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i> Filter</button>
            <a href="{{ route('absensi.notifications.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Waktu</th>
                        <th class="px-4 py-3 text-left">Kanal</th>
                        <th class="px-4 py-3 text-left">Jenis</th>
                        <th class="px-4 py-3 text-left">Penerima</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($logs as $log)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ $log->sent_at->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-3"><i class="{{ $log->channel === 'WHATSAPP' ? 'fab fa-whatsapp text-green-600' : 'fas fa-envelope text-blue-600' }}"></i> <span class="text-gray-700">{{ $log->channel === 'WHATSAPP' ? 'WhatsApp' : 'Email' }}</span></td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded bg-gray-100 text-gray-700 text-xs font-mono">{{ $log->type }}</span></td>
                        <td class="px-4 py-3"><p class="text-gray-800">{{ $log->employee?->full_name ?? 'Admin' }}</p><p class="text-xs text-gray-400">{{ $log->recipient }}</p></td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $log->status === 'SENT' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">{{ $log->status === 'SENT' ? 'Terkirim' : 'Gagal' }}</span></td>
                        <td class="px-4 py-3 text-right"><button type="button" @click='payload = @json($log->payload)' class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50"><i class="fas fa-eye text-xs"></i></button></td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Belum ada notifikasi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $logs->links() }}</div>@endif
    </div>

    {{-- Detail payload --}}
    <div x-show="payload" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="payload=null">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-6">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-lg font-bold text-gray-800">Isi Notifikasi</h3>
                <button @click="payload=null" class="p-1.5 text-gray-400 hover:text-gray-600"><i class="fas fa-xmark"></i></button>
            </div>
            <p class="text-sm text-gray-700 whitespace-pre-line mb-3" x-text="payload?.message || payload?.subject || ''"></p>
            <pre class="text-xs bg-gray-50 rounded-lg p-3 overflow-x-auto text-gray-600" x-text="JSON.stringify(payload, null, 2)"></pre>
        </div>
    </div>

    {{-- Kirim tes --}}
    <div x-show="test" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="test=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form method="POST" action="{{ route('absensi.notifications.test.store') }}" class="p-6 space-y-4" x-data="{ ch: 'WHATSAPP' }">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Kirim Notifikasi Tes</h3>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Kanal</label>
                    <select name="channel" x-model="ch" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                        <option value="WHATSAPP">WhatsApp (gateway billing)</option>
                        <option value="EMAIL">Email (konfigurasi MAIL_*)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1" x-text="ch === 'WHATSAPP' ? 'Nomor WhatsApp' : 'Alamat email'"></label>
                    <input type="text" name="recipient" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" :placeholder="ch === 'WHATSAPP' ? '08xxxxxxxxxx' : 'nama@contoh.com'">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="test=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Kirim</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
