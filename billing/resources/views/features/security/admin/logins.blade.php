@extends('layouts.app')
@section('title', 'Riwayat Login')
@section('breadcrumb')
<span class="text-gray-400">Sistem</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Riwayat Login</span>
@endsection

@section('content')
@php $E = \App\Support\Features\Security\LoginEvent::class; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Riwayat Login</h1>
            <p class="text-gray-500 text-sm mt-1">Login berhasil/gagal, akun terkunci, verifikasi 2FA & logout — web dan aplikasi staf</p>
        </div>
        <div class="flex items-center gap-2">
            @if(Route::has('security.index') && auth()->user()->can('security.index'))
            <a href="{{ route('security.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl"><i class="fas fa-shield-halved"></i> Keamanan Login</a>
            @endif
            <a href="{{ route('security.logins.export', request()->query()) }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl"><i class="fas fa-file-excel text-green-600"></i> Ekspor Excel</a>
        </div>
    </div>

    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif
    @unless($enabled)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm"><i class="fas fa-power-off mr-1"></i> Pencatatan riwayat login sedang <b>nonaktif</b> (Keamanan Login → Pengaturan). Data lama tetap ditampilkan.</div>
    @endunless

    <form method="GET" class="bg-white rounded-xl border border-gray-100 p-4 flex flex-wrap gap-2 items-end text-sm">
        @if(request('user_id'))<input type="hidden" name="user_id" value="{{ (int) request('user_id') }}">@endif
        <label class="block"><span class="text-xs text-gray-500">Cari (user / login / IP)</span>
            <input type="text" name="q" value="{{ request('q') }}" class="mt-1 border border-gray-200 rounded-lg px-3 py-2 w-56"></label>
        <label class="block"><span class="text-xs text-gray-500">Kejadian</span>
            <select name="event" class="mt-1 border border-gray-200 rounded-lg px-3 py-2">
                <option value="">Semua</option>
                @foreach($E::EVENTS as $k => $v)<option value="{{ $k }}" @selected(request('event') === $k)>{{ $v }}</option>@endforeach
            </select></label>
        <label class="block"><span class="text-xs text-gray-500">Kanal</span>
            <select name="channel" class="mt-1 border border-gray-200 rounded-lg px-3 py-2">
                <option value="">Semua</option>
                @foreach($E::CHANNELS as $k => $v)<option value="{{ $k }}" @selected(request('channel') === $k)>{{ $v }}</option>@endforeach
            </select></label>
        <label class="block"><span class="text-xs text-gray-500">Dari</span><input type="date" name="from" value="{{ request('from') }}" class="mt-1 border border-gray-200 rounded-lg px-3 py-2"></label>
        <label class="block"><span class="text-xs text-gray-500">Sampai</span><input type="date" name="to" value="{{ request('to') }}" class="mt-1 border border-gray-200 rounded-lg px-3 py-2"></label>
        <button class="px-4 py-2 bg-gray-800 text-white rounded-lg">Filter</button>
        @if(request()->query())<a href="{{ route('security.logins') }}" class="px-3 py-2 text-gray-500 underline">Reset</a>@endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase"><tr>
                <th class="px-4 py-2 text-left">Waktu</th><th class="px-4 py-2 text-left">User / login</th><th class="px-4 py-2 text-left">Kejadian</th>
                <th class="px-4 py-2 text-left">Kanal</th><th class="px-4 py-2 text-left">Perangkat</th><th class="px-4 py-2 text-left">IP</th><th class="px-4 py-2 text-left">Catatan</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-50">
            @forelse($events as $ev)
            @php $bad = in_array($ev->event, ['failed', 'locked', '2fa_failed'], true); @endphp
            <tr>
                <td class="px-4 py-2 text-xs text-gray-500 whitespace-nowrap">{{ $ev->created_at?->format('d/m/Y H:i:s') }}</td>
                <td class="px-4 py-2"><div class="font-medium text-gray-800">{{ $ev->user?->name ?? '—' }}</div><div class="text-xs text-gray-500">{{ $ev->login }}</div></td>
                <td class="px-4 py-2 text-xs"><span class="px-2 py-0.5 rounded-full {{ $bad ? 'bg-red-100 text-red-700' : ($ev->event === 'logout' ? 'bg-gray-100 text-gray-600' : 'bg-green-100 text-green-700') }}">{{ $E::EVENTS[$ev->event] ?? $ev->event }}</span></td>
                <td class="px-4 py-2 text-xs">{{ $E::CHANNELS[$ev->channel] ?? $ev->channel }}</td>
                <td class="px-4 py-2 text-xs" title="{{ $ev->user_agent }}">{{ $ev->device }}</td>
                <td class="px-4 py-2 text-xs font-mono">{{ $ev->ip }}</td>
                <td class="px-4 py-2 text-xs text-gray-500">{{ $ev->note }}</td>
            </tr>
            @empty
            <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">Belum ada riwayat login.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $events->links() }}</div>
    </div>
</div>
@endsection
