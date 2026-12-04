@extends('layouts.app')
@section('title', $mode === 'mine' ? 'Permintaan Persetujuan Saya' : 'Persetujuan Berjenjang')
@section('breadcrumb')
<span class="text-gray-400">Laporan</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">{{ $mode === 'mine' ? 'Permintaan Saya' : 'Persetujuan Berjenjang' }}</span>
@endsection

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $S = \App\Support\Features\Approval\ApprovalRequest::class;
    $listRoute = $mode === 'mine' ? 'approval-mine.index' : 'approvals.index';
    $showRoute = $mode === 'mine' ? 'approval-mine.show' : 'approvals.show';
    $tabCls = fn (bool $on) => 'px-4 py-2 text-sm font-semibold rounded-lg ' . ($on ? 'bg-blue-600 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50');
    $isInbox = $mode === 'inbox' && $tab === 'list' && $filters['status'] === 'pending';
    $isHistory = $mode === 'inbox' && $tab === 'list' && $filters['status'] !== 'pending';
@endphp
<div class="space-y-5">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Persetujuan Berjenjang</h1>
            <p class="text-gray-500 text-sm mt-1">Aksi sensitif (diskon besar, batal/hapus invoice & pembayaran, turun harga paket, debit saldo manual) ditahan sampai disetujui atasan</p>
        </div>
    </div>

    {{-- Tab --}}
    <div class="flex flex-wrap gap-2">
        @if($canViewInbox)
        <a href="{{ route('approvals.index') }}" class="{{ $tabCls($isInbox) }}">
            <i class="fas fa-inbox mr-1"></i> Kotak Masuk
            @if((int) ($summary['status']['pending'] ?? 0) > 0)<span class="ml-1 px-1.5 rounded-full text-xs {{ $isInbox ? 'bg-white text-blue-700' : 'bg-amber-100 text-amber-700' }}">{{ (int) $summary['status']['pending'] }}</span>@endif
        </a>
        <a href="{{ route('approvals.index', ['status' => 'history']) }}" class="{{ $tabCls($isHistory) }}"><i class="fas fa-clock-rotate-left mr-1"></i> Riwayat</a>
        @endif
        <a href="{{ route('approval-mine.index') }}" class="{{ $tabCls($mode === 'mine') }}">
            <i class="fas fa-user-pen mr-1"></i> Permintaan Saya
            @if($myPending > 0)<span class="ml-1 px-1.5 rounded-full text-xs {{ $mode === 'mine' ? 'bg-white text-blue-700' : 'bg-amber-100 text-amber-700' }}">{{ $myPending }}</span>@endif
        </a>
        @if($canEdit && $canViewInbox)
        <a href="{{ route('approvals.index', ['tab' => 'settings']) }}" class="{{ $tabCls($mode === 'inbox' && $tab === 'settings') }}"><i class="fas fa-gear mr-1"></i> Pengaturan</a>
        @endif
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
    </div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ $errors->first() }}</div>
    @endif

    @if(!$enabled)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-power-off mr-1"></i> Fitur Persetujuan Berjenjang sedang <b>nonaktif</b> — semua aksi langsung dijalankan seperti biasa. Permintaan lama tetap bisa dilihat & diputuskan.
    </div>
    @endif

    @if(!$ready)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-14 text-center text-gray-500">
        <i class="fas fa-database text-3xl text-gray-300 mb-3"></i>
        <p>Tabel persetujuan belum tersedia. Jalankan migrasi terlebih dahulu.</p>
    </div>
    @elseif($mode === 'inbox' && $tab === 'settings')

    {{-- Pengaturan --}}
    @php $s = $settings; $inp = 'mt-1 w-full border border-gray-200 rounded-lg px-3 py-2'; @endphp
    <form method="POST" action="{{ route('approvals.settings.update') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-5 text-sm">
        @csrf
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="space-y-3">
                <h4 class="font-semibold text-gray-700">Umum</h4>
                <label class="flex items-center gap-2"><input type="checkbox" name="approval_enabled" value="1" class="rounded" @checked($s['approval_enabled'])> Aktifkan Persetujuan Berjenjang</label>
                <label class="block"><span class="text-gray-600">Kedaluwarsa bila tidak diputuskan (jam)</span>
                    <input type="number" name="approval_expire_hours" min="1" max="720" value="{{ (int) $s['approval_expire_hours'] }}" class="{{ $inp }}"></label>
                <label class="block"><span class="text-gray-600">Nomor WA penyetuju (opsional, pisah koma)</span>
                    <input type="text" name="approval_wa_numbers" value="{{ $s['approval_wa_numbers'] }}" placeholder="0812xxxx, 0813xxxx" class="{{ $inp }}"></label>
                <p class="text-xs text-gray-500">Penyetuju = Administrator dan role yang punya akses <b>Edit</b> menu Persetujuan Berjenjang (atur di Manajemen Role). Mereka tidak perlu persetujuan untuk aksinya sendiri. Setiap permintaan baru dikirim ke lonceng notifikasi penyetuju, dan ke WA di atas bila gateway WhatsApp aktif.</p>
            </div>

            <div class="lg:col-span-2 space-y-3">
                <h4 class="font-semibold text-gray-700">Aksi yang butuh persetujuan</h4>
                @if(empty($s['actions']))
                <p class="text-gray-500">Belum ada aksi terdaftar.</p>
                @else
                <div class="overflow-x-auto border border-gray-100 rounded-lg">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                            <tr>
                                <th class="text-left px-4 py-2">Aksi</th>
                                <th class="text-center px-3 py-2">Aktif</th>
                                <th class="text-left px-3 py-2">Ambang</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($s['actions'] as $key => $a)
                            <tr>
                                <td class="px-4 py-2">
                                    <div class="font-medium text-gray-800">{{ $a['label'] }}</div>
                                    <div class="text-xs text-gray-400 font-mono">{{ $key }}</div>
                                </td>
                                <td class="px-3 py-2 text-center">
                                    <input type="checkbox" name="actions[{{ $key }}][on]" value="1" class="rounded" @checked($a['enabled'])>
                                </td>
                                <td class="px-3 py-2">
                                    @if($a['threshold_type'])
                                    <div class="flex items-center gap-2">
                                        <span class="text-gray-500 w-6">{{ $a['threshold_type'] === 'amount' ? 'Rp' : '%' }}</span>
                                        <input type="number" step="{{ $a['threshold_type'] === 'amount' ? '1' : '0.1' }}" min="0" name="actions[{{ $key }}][threshold]"
                                               value="{{ $a['threshold_type'] === 'amount' ? (int) $a['threshold'] : $a['threshold'] }}" class="w-36 border border-gray-200 rounded-lg px-3 py-1.5">
                                    </div>
                                    <div class="text-xs text-gray-400 mt-1">Butuh persetujuan bila nilai ≥ ambang (0 = semua nilai)</div>
                                    @else
                                    <span class="text-xs text-gray-400">Selalu butuh persetujuan</span>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">Simpan</button>
        </div>
    </form>

    @else

    @if($mode === 'inbox')
    {{-- Kartu ringkasan --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500">Menunggu</div>
            <div class="text-2xl font-bold text-amber-600">{{ (int) ($summary['status']['pending'] ?? 0) }}</div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500">Nominal menunggu</div>
            <div class="text-lg font-bold text-gray-800">{{ $rp($summary['pending_amount']) }}</div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500">Permintaan hari ini</div>
            <div class="text-2xl font-bold text-gray-800">{{ (int) $summary['today'] }}</div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500">Disetujui / ditolak</div>
            <div class="text-2xl font-bold text-gray-800">
                <span class="text-green-600">{{ (int) ($summary['status']['executed'] ?? 0) }}</span>
                <span class="text-gray-300">/</span>
                <span class="text-red-600">{{ (int) ($summary['status']['rejected'] ?? 0) }}</span>
            </div>
        </div>
    </div>
    @endif

    {{-- Filter --}}
    <form method="GET" action="{{ route($listRoute) }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 grid grid-cols-2 lg:grid-cols-6 gap-3 text-sm">
        <select name="status" class="border border-gray-200 rounded-lg px-3 py-2">
            <option value="all" @selected($filters['status'] === 'all')>Semua status</option>
            @if($mode === 'inbox')<option value="history" @selected($filters['status'] === 'history')>Sudah diputuskan</option>@endif
            @foreach($S::STATUSES as $k => $label)
            <option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="action" class="border border-gray-200 rounded-lg px-3 py-2">
            <option value="">Semua aksi</option>
            @foreach($actions as $k => $label)
            <option value="{{ $k }}" @selected($filters['action'] === (string) $k)>{{ $label }}</option>
            @endforeach
        </select>
        @if($mode === 'inbox')
        <select name="requester" class="border border-gray-200 rounded-lg px-3 py-2">
            <option value="">Semua pembuat</option>
            @foreach($requesters as $id => $name)
            <option value="{{ $id }}" @selected($filters['requester'] === (string) $id)>{{ $name }}</option>
            @endforeach
        </select>
        @endif
        <input type="date" name="from" value="{{ $filters['from'] }}" class="border border-gray-200 rounded-lg px-3 py-2" title="Dari tanggal">
        <input type="date" name="to" value="{{ $filters['to'] }}" class="border border-gray-200 rounded-lg px-3 py-2" title="Sampai tanggal">
        <div class="flex gap-2">
            <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Cari…" class="w-full border border-gray-200 rounded-lg px-3 py-2">
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white rounded-lg"><i class="fas fa-filter"></i></button>
            @if($mode === 'inbox')
            <a href="{{ route('approvals.export', array_filter($filters, fn ($v) => $v !== '')) }}" title="Ekspor Excel (sesuai filter)"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 rounded-lg whitespace-nowrap">
                <i class="fas fa-file-excel text-green-600"></i><span class="hidden xl:inline">Ekspor Excel</span>
            </a>
            @endif
        </div>
    </form>

    {{-- Daftar --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-5 py-2">Permintaan</th>
                        <th class="text-left px-3 py-2">Aksi</th>
                        @if($mode === 'inbox')<th class="text-left px-3 py-2">Pembuat</th>@endif
                        <th class="text-right px-3 py-2">Nominal</th>
                        <th class="text-left px-3 py-2">Diajukan</th>
                        <th class="text-left px-3 py-2">Status</th>
                        <th class="text-right px-5 py-2">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($requests as $r)
                    <tr class="align-top">
                        <td class="px-5 py-2.5">
                            <a href="{{ route($showRoute, $r->id) }}" class="text-blue-600 hover:underline font-medium">#{{ $r->id }} · {{ $r->summary }}</a>
                            @if($r->subject_label)<div class="text-xs text-gray-400">{{ $r->subjectShort() }} {{ $r->subject_label }}</div>@endif
                            @if($r->reason)<div class="text-xs text-gray-500 italic">"{{ \Illuminate\Support\Str::limit($r->reason, 90) }}"</div>@endif
                        </td>
                        <td class="px-3 py-2.5 text-gray-700">{{ $r->actionLabel() }}</td>
                        @if($mode === 'inbox')<td class="px-3 py-2.5 text-gray-700">{{ $r->requested_name ?: '-' }}</td>@endif
                        <td class="px-3 py-2.5 text-right font-mono">{{ $r->amount !== null ? $rp($r->amount) : '-' }}</td>
                        <td class="px-3 py-2.5 text-gray-500 whitespace-nowrap">{{ $r->created_at?->format('d/m/Y H:i') }}</td>
                        <td class="px-3 py-2.5">
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $r->statusBadge() }}">{{ $r->statusLabel() }}</span>
                            @if($r->decided_name)<div class="text-xs text-gray-400">{{ $r->decided_name }}</div>@endif
                        </td>
                        <td class="px-5 py-2.5 text-right whitespace-nowrap">
                            @if($mode === 'inbox' && $canEdit && $r->isPending() && (int) $r->requested_by !== (int) auth()->id())
                            <form method="POST" action="{{ route('approvals.approve', $r->id) }}" class="inline" onsubmit="return confirm('Setujui & jalankan permintaan #{{ $r->id }}?')">
                                @csrf
                                <button type="submit" class="px-2.5 py-1 text-xs rounded-lg bg-green-50 text-green-700 hover:bg-green-100"><i class="fas fa-check"></i> Setujui</button>
                            </form>
                            @endif
                            @if($mode === 'mine' && $r->isPending())
                            <form method="POST" action="{{ route('approval-mine.cancel', $r->id) }}" class="inline" onsubmit="return confirm('Batalkan permintaan #{{ $r->id }}?')">
                                @csrf
                                <button type="submit" class="px-2.5 py-1 text-xs rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200"><i class="fas fa-xmark"></i> Batalkan</button>
                            </form>
                            @endif
                            <a href="{{ route($showRoute, $r->id) }}" class="px-2.5 py-1 text-xs rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200">Detail</a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="{{ $mode === 'inbox' ? 7 : 6 }}" class="px-5 py-10 text-center text-gray-400">
                        {{ $isInbox ? 'Tidak ada permintaan yang menunggu persetujuan.' : 'Tidak ada permintaan untuk filter ini.' }}
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($requests && $requests->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $requests->links() }}</div>
        @endif
    </div>
    @endif
</div>
@endsection
