@extends('layouts.app')
@section('title', 'Integrasi Mitra')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-key mr-1"></i> Integrasi Mitra</span>
@endsection

@use('App\Support\Features\PartnerApi\PartnerApi')
@use('App\Support\Features\PartnerApi\WebhookDelivery')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $enabled = $settings['partner_api_enabled'] === '1';
    $badge = fn (string $s) => match ($s) {
        'aktif' => 'bg-green-100 text-green-700',
        'kedaluwarsa' => 'bg-amber-100 text-amber-700',
        default => 'bg-gray-100 text-gray-600',
    };
@endphp
<div class="space-y-5">

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-3 rounded-xl"><i class="fas fa-circle-check mr-1"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl"><i class="fas fa-circle-exclamation mr-1"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl">
        <ul class="list-disc list-inside">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    @if(is_array($newKey))
    <div class="bg-blue-50 border border-blue-300 rounded-xl p-4">
        <p class="text-sm font-semibold text-blue-800"><i class="fas fa-key mr-1"></i> Kunci API untuk "{{ $newKey['name'] }}" — salin sekarang, kunci ini <b>tidak akan ditampilkan lagi</b>.</p>
        <div class="mt-2 flex gap-2">
            <input type="text" readonly value="{{ $newKey['key'] }}" id="pa-new-key" class="{{ $inp }} font-mono bg-white">
            <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('pa-new-key').value); this.innerText='Tersalin'" class="px-3 py-2 bg-blue-600 text-white text-sm rounded-lg whitespace-nowrap">Salin</button>
        </div>
    </div>
    @endif
    @if(is_array($newSecret))
    <div class="bg-blue-50 border border-blue-300 rounded-xl p-4">
        <p class="text-sm font-semibold text-blue-800"><i class="fas fa-lock mr-1"></i> Secret webhook "{{ $newSecret['name'] }}" — berikan ke mitra untuk verifikasi tanda tangan. <b>Tidak akan ditampilkan lagi</b>.</p>
        <div class="mt-2 flex gap-2">
            <input type="text" readonly value="{{ $newSecret['secret'] }}" id="pa-new-secret" class="{{ $inp }} font-mono bg-white">
            <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('pa-new-secret').value); this.innerText='Tersalin'" class="px-3 py-2 bg-blue-600 text-white text-sm rounded-lg whitespace-nowrap">Salin</button>
        </div>
    </div>
    @endif

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Integrasi Mitra (API &amp; Webhook)</h1>
            <p class="text-gray-500 text-sm mt-1">Kunci API untuk aplikasi mitra (baca pelanggan, tagihan, pembayaran, tiket) dan webhook keluar saat tagihan dibuat/lunas, pelanggan baru/diisolir/dibuka, tiket dibuat/selesai.</p>
        </div>
        <a href="{{ route('partner-api.docs') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50">
            <i class="fas fa-book"></i> Dokumentasi API
        </a>
    </div>

    @unless($enabled)
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Integrasi Mitra sedang <b>nonaktif</b> — API menjawab 503 dan webhook tidak dikirim. Kunci &amp; webhook tetap bisa disiapkan. Aktifkan di tab <a href="{{ route('partner-api.index', ['tab' => 'settings']) }}" class="underline font-medium">Pengaturan</a>.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        @foreach([
            ['Kunci aktif', $counts['keys'], 'fa-key', 'text-blue-600'],
            ['Webhook aktif', $counts['webhooks'], 'fa-paper-plane', 'text-indigo-600'],
            ['Antrian kirim', $counts['pending'], 'fa-hourglass-half', 'text-amber-600'],
            ['Gagal (24 jam)', $counts['failed24'], 'fa-triangle-exclamation', 'text-red-600'],
            ['Permintaan API (24 jam)', $counts['req24'], 'fa-arrow-right-arrow-left', 'text-gray-700'],
        ] as [$label, $val, $icon, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500"><i class="fas {{ $icon }} {{ $cls }} mr-1"></i>{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ number_format($val) }}</p>
        </div>
        @endforeach
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach([
            ['keys', 'fa-key', 'Kunci API'],
            ['webhooks', 'fa-paper-plane', 'Webhook'],
            ['deliveries', 'fa-list-check', 'Log Pengiriman'],
            ['logs', 'fa-clock-rotate-left', 'Log Permintaan API'],
            ['settings', 'fa-sliders', 'Pengaturan'],
        ] as [$k, $icon, $label])
        <a href="{{ route('partner-api.index', ['tab' => $k]) }}"
           class="inline-flex items-center gap-2 px-3 py-2 text-sm rounded-xl border {{ $tab === $k ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50' }}">
            <i class="fas {{ $icon }}"></i> {{ $label }}
        </a>
        @endforeach
    </div>

    {{-- ── Kunci API ─────────────────────────────────────────────────────── --}}
    @if($tab === 'keys')
        @if($canManage)
        <details class="bg-white rounded-xl border border-gray-100 shadow-sm" @if($errors->any() && old('_form') === 'key-new') open @endif>
            <summary class="px-4 py-3 cursor-pointer text-sm font-semibold text-blue-700"><i class="fas fa-plus mr-1"></i> Buat Kunci API</summary>
            <form method="POST" action="{{ route('partner-api.keys.store') }}" class="p-4 pt-0 grid grid-cols-1 md:grid-cols-2 gap-3">
                @csrf
                <input type="hidden" name="_form" value="key-new">
                @include('features.partner-api._key-fields', ['k' => null])
                <div class="md:col-span-2"><button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-key mr-1"></i> Buat Kunci</button></div>
            </form>
        </details>
        @endif

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Mitra / Kunci</th>
                        <th class="px-4 py-3 text-left">Scope</th>
                        <th class="px-4 py-3 text-left">Batas / IP</th>
                        <th class="px-4 py-3 text-left">Kedaluwarsa</th>
                        <th class="px-4 py-3 text-left">Terakhir Dipakai</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        @if($canManage)<th class="px-4 py-3 text-right">Aksi</th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($keys as $k)
                    <tr class="align-top">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-800">{{ $k->name }}</p>
                            <p class="font-mono text-xs text-gray-500">{{ $k->key_prefix }}…</p>
                            @if($k->note)<p class="text-xs text-gray-400">{{ $k->note }}</p>@endif
                        </td>
                        <td class="px-4 py-3 text-xs">
                            @foreach((array) $k->scopes as $s)<span class="inline-block bg-gray-100 text-gray-700 rounded px-1.5 py-0.5 mr-1 mb-1 font-mono">{{ $s }}</span>@endforeach
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">
                            {{ $k->effectiveRateLimit() }}/menit{{ (int) $k->rate_limit === 0 ? ' (default)' : '' }}<br>
                            {{ $k->allowlist() ? implode(', ', $k->allowlist()) : 'Semua IP' }}
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">{{ $k->expires_at?->format('d/m/Y') ?? 'Tidak ada' }}</td>
                        <td class="px-4 py-3 text-xs text-gray-600">{{ $k->last_used_at?->format('d/m/Y H:i') ?? '—' }}@if($k->last_used_ip)<br><span class="font-mono">{{ $k->last_used_ip }}</span>@endif</td>
                        <td class="px-4 py-3"><span class="text-xs px-2 py-0.5 rounded-full {{ $badge($k->state()) }}">{{ ucfirst($k->state()) }}</span></td>
                        @if($canManage)
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <details class="inline-block text-left">
                                <summary class="cursor-pointer text-blue-600 text-xs inline">Ubah</summary>
                                <form method="POST" action="{{ route('partner-api.keys.update', $k->id) }}" class="mt-2 p-3 bg-gray-50 rounded-lg grid grid-cols-1 gap-2 w-80">
                                    @csrf @method('PUT')
                                    @include('features.partner-api._key-fields', ['k' => $k])
                                    <label class="text-xs text-gray-600"><input type="checkbox" name="is_active" value="1" @checked($k->is_active)> Aktif</label>
                                    <button class="px-3 py-1.5 bg-blue-600 text-white text-xs rounded-lg">Simpan</button>
                                </form>
                            </details>
                            <form method="POST" action="{{ route('partner-api.keys.rotate.update', $k->id) }}" class="inline" onsubmit="return confirm('Ganti kunci? Kunci lama langsung tidak berlaku.')">
                                @csrf <button class="text-amber-600 text-xs ml-2">Ganti Kunci</button>
                            </form>
                            <form method="POST" action="{{ route('partner-api.keys.destroy', $k->id) }}" class="inline" onsubmit="return confirm('Cabut (hapus) kunci ini?')">
                                @csrf @method('DELETE') <button class="text-red-600 text-xs ml-2">Cabut</button>
                            </form>
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Belum ada kunci API.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- ── Webhook ───────────────────────────────────────────────────────── --}}
    @if($tab === 'webhooks')
        @if($canManage)
        <details class="bg-white rounded-xl border border-gray-100 shadow-sm" @if($errors->any() && old('_form') === 'hook-new') open @endif>
            <summary class="px-4 py-3 cursor-pointer text-sm font-semibold text-blue-700"><i class="fas fa-plus mr-1"></i> Tambah Webhook</summary>
            <form method="POST" action="{{ route('partner-api.webhooks.store') }}" class="p-4 pt-0 grid grid-cols-1 md:grid-cols-2 gap-3">
                @csrf
                <input type="hidden" name="_form" value="hook-new">
                @include('features.partner-api._webhook-fields', ['h' => null])
                <div class="md:col-span-2"><button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-plus mr-1"></i> Simpan Webhook</button></div>
            </form>
        </details>
        @endif

        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Webhook</th>
                        <th class="px-4 py-3 text-left">Event</th>
                        <th class="px-4 py-3 text-left">Terakhir Kirim</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        @if($canManage)<th class="px-4 py-3 text-right">Aksi</th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($webhooks as $h)
                    <tr class="align-top">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-800">{{ $h->name }}</p>
                            <p class="font-mono text-xs text-gray-500 break-all">{{ $h->url }}</p>
                        </td>
                        <td class="px-4 py-3 text-xs">
                            @foreach((array) $h->events as $ev)<span class="inline-block bg-gray-100 text-gray-700 rounded px-1.5 py-0.5 mr-1 mb-1 font-mono">{{ $ev }}</span>@endforeach
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">
                            {{ $h->last_delivery_at?->format('d/m/Y H:i') ?? '—' }}
                            @if($h->last_status)<br>HTTP {{ $h->last_status }}@endif
                            @if($h->failure_count > 0)<br><span class="text-red-600">{{ $h->failure_count }}× gagal beruntun</span>@endif
                        </td>
                        <td class="px-4 py-3"><span class="text-xs px-2 py-0.5 rounded-full {{ $h->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600' }}">{{ $h->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        @if($canManage)
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <form method="POST" action="{{ route('partner-api.webhooks.test.store', $h->id) }}" class="inline">
                                @csrf <button class="text-indigo-600 text-xs"><i class="fas fa-vial"></i> Kirim Tes</button>
                            </form>
                            <details class="inline-block text-left ml-2">
                                <summary class="cursor-pointer text-blue-600 text-xs inline">Ubah</summary>
                                <form method="POST" action="{{ route('partner-api.webhooks.update', $h->id) }}" class="mt-2 p-3 bg-gray-50 rounded-lg grid grid-cols-1 gap-2 w-80">
                                    @csrf @method('PUT')
                                    @include('features.partner-api._webhook-fields', ['h' => $h])
                                    <label class="text-xs text-gray-600"><input type="checkbox" name="is_active" value="1" @checked($h->is_active)> Aktif</label>
                                    <button class="px-3 py-1.5 bg-blue-600 text-white text-xs rounded-lg">Simpan</button>
                                </form>
                            </details>
                            <form method="POST" action="{{ route('partner-api.webhooks.secret.update', $h->id) }}" class="inline" onsubmit="return confirm('Ganti secret? Mitra harus memakai secret baru untuk verifikasi.')">
                                @csrf <button class="text-amber-600 text-xs ml-2">Ganti Secret</button>
                            </form>
                            <form method="POST" action="{{ route('partner-api.webhooks.destroy', $h->id) }}" class="inline" onsubmit="return confirm('Hapus webhook ini? Antrian yang belum terkirim dibatalkan.')">
                                @csrf @method('DELETE') <button class="text-red-600 text-xs ml-2">Hapus</button>
                            </form>
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-gray-400">Belum ada webhook.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- ── Log pengiriman ───────────────────────────────────────────────── --}}
    @if($tab === 'deliveries')
        <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
            <input type="hidden" name="tab" value="deliveries">
            <div>
                <label class="text-xs text-gray-500">Status</label>
                <select name="status" class="{{ $inp }}">
                    <option value="">Semua</option>
                    @foreach(WebhookDelivery::STATUSES as $k => $s)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $s['label'] }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="text-xs text-gray-500">Event</label>
                <select name="event" class="{{ $inp }}">
                    <option value="">Semua</option>
                    @foreach(array_merge(PartnerApi::EVENTS, ['ping' => 'Tes (ping)']) as $k => $l)<option value="{{ $k }}" @selected(request('event') === $k)>{{ $k }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="text-xs text-gray-500">Webhook</label>
                <select name="webhook" class="{{ $inp }}">
                    <option value="">Semua</option>
                    @foreach($webhooks as $h)<option value="{{ $h->id }}" @selected((int) request('webhook') === (int) $h->id)>{{ $h->name }}</option>@endforeach
                </select>
            </div>
            <div class="flex gap-2">
                <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter mr-1"></i>Filter</button>
                <a href="{{ route('partner-api.index', ['tab' => 'deliveries']) }}" class="px-3 py-2 border border-gray-200 text-gray-600 text-sm rounded-lg hover:bg-gray-50">Reset</a>
            </div>
        </form>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">#</th>
                        <th class="px-4 py-3 text-left">Waktu</th>
                        <th class="px-4 py-3 text-left">Event</th>
                        <th class="px-4 py-3 text-left">Webhook</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Percobaan</th>
                        <th class="px-4 py-3 text-left">Respons</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($deliveries as $d)
                    @php $st = WebhookDelivery::STATUSES[$d->status] ?? ['label' => $d->status, 'cls' => 'bg-gray-100 text-gray-600']; @endphp
                    <tr>
                        <td class="px-4 py-3 text-xs text-gray-500">{{ $d->id }}</td>
                        <td class="px-4 py-3 text-xs text-gray-600">{{ $d->created_at?->format('d/m H:i:s') }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ $d->event }}</td>
                        <td class="px-4 py-3 text-xs">{{ $d->webhook?->name ?? '(dihapus)' }}</td>
                        <td class="px-4 py-3"><span class="text-xs px-2 py-0.5 rounded-full {{ $st['cls'] }}">{{ $st['label'] }}</span></td>
                        <td class="px-4 py-3 text-xs text-gray-600">{{ $d->attempts }}@if($d->status === 'pending' && $d->next_attempt_at)<br>berikut {{ $d->next_attempt_at->format('d/m H:i') }}@endif</td>
                        <td class="px-4 py-3 text-xs text-gray-600">{{ $d->response_status ? 'HTTP ' . $d->response_status : '—' }}@if($d->duration_ms !== null) · {{ $d->duration_ms }} ms @endif @if($d->error)<br><span class="text-red-600">{{ \Illuminate\Support\Str::limit($d->error, 80) }}</span>@endif</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('partner-api.deliveries.show', $d->id) }}" class="text-blue-600 text-xs">Detail</a>
                            @if($canManage && $d->status !== 'sent')
                            <form method="POST" action="{{ route('partner-api.deliveries.retry.update', $d->id) }}" class="inline">
                                @csrf <button class="text-amber-600 text-xs ml-2">Kirim Ulang</button>
                            </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-8 text-center text-gray-400">Belum ada pengiriman.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $deliveries->links() }}
    @endif

    {{-- ── Log permintaan API ───────────────────────────────────────────── --}}
    @if($tab === 'logs')
        @php $keyNames = $keys->pluck('name', 'id'); @endphp
        <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
            <input type="hidden" name="tab" value="logs">
            <div>
                <label class="text-xs text-gray-500">Kunci</label>
                <select name="key" class="{{ $inp }}">
                    <option value="">Semua</option>
                    @foreach($keys as $k)<option value="{{ $k->id }}" @selected((int) request('key') === (int) $k->id)>{{ $k->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="text-xs text-gray-500">Hasil</label>
                <select name="status" class="{{ $inp }}">
                    <option value="">Semua</option>
                    <option value="ok" @selected(request('status') === 'ok')>Sukses (&lt; 400)</option>
                    <option value="error" @selected(request('status') === 'error')>Galat (≥ 400)</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter mr-1"></i>Filter</button>
                <a href="{{ route('partner-api.index', ['tab' => 'logs']) }}" class="px-3 py-2 border border-gray-200 text-gray-600 text-sm rounded-lg hover:bg-gray-50">Reset</a>
            </div>
        </form>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Waktu</th>
                        <th class="px-4 py-3 text-left">Kunci</th>
                        <th class="px-4 py-3 text-left">Permintaan</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Durasi</th>
                        <th class="px-4 py-3 text-left">IP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($logs as $l)
                    <tr>
                        <td class="px-4 py-2 text-xs text-gray-600">{{ $l->created_at?->format('d/m H:i:s') }}</td>
                        <td class="px-4 py-2 text-xs">{{ $l->key_id ? ($keyNames[$l->key_id] ?? '#' . $l->key_id) : '—' }}</td>
                        <td class="px-4 py-2 font-mono text-xs">{{ $l->method }} {{ $l->path }}</td>
                        <td class="px-4 py-2 text-xs"><span class="{{ $l->status >= 400 ? 'text-red-600' : 'text-green-600' }} font-semibold">{{ $l->status }}</span></td>
                        <td class="px-4 py-2 text-xs text-gray-600">{{ $l->duration_ms }} ms</td>
                        <td class="px-4 py-2 font-mono text-xs text-gray-600">{{ $l->ip }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Belum ada permintaan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $logs->links() }}
        <p class="text-xs text-gray-400">Log disimpan {{ $settings['partner_api_log_days'] }} hari.</p>
    @endif

    {{-- ── Pengaturan ───────────────────────────────────────────────────── --}}
    @if($tab === 'settings')
        <form method="POST" action="{{ route('partner-api.settings.update') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
            @csrf
            <label class="md:col-span-2 flex items-center gap-2 text-sm font-medium text-gray-800">
                <input type="checkbox" name="partner_api_enabled" value="1" @checked($enabled) @disabled(!$canManage)> Aktifkan API &amp; Webhook Mitra
            </label>
            <div>
                <label class="text-xs text-gray-500">Batas default permintaan per menit per kunci</label>
                <input type="number" name="partner_api_rate_limit" min="1" max="6000" value="{{ $settings['partner_api_rate_limit'] }}" class="{{ $inp }}" @disabled(!$canManage)>
            </div>
            <div>
                <label class="text-xs text-gray-500">Retensi log permintaan API (hari)</label>
                <input type="number" name="partner_api_log_days" min="1" max="365" value="{{ $settings['partner_api_log_days'] }}" class="{{ $inp }}" @disabled(!$canManage)>
            </div>
            <div>
                <label class="text-xs text-gray-500">Maks. percobaan kirim webhook</label>
                <input type="number" name="partner_webhook_max_attempts" min="1" max="10" value="{{ $settings['partner_webhook_max_attempts'] }}" class="{{ $inp }}" @disabled(!$canManage)>
                <p class="text-xs text-gray-400 mt-1">Jeda antar percobaan: 1, 5, 15, 60, 180, 360 menit, …</p>
            </div>
            <div>
                <label class="text-xs text-gray-500">Timeout kirim webhook (detik)</label>
                <input type="number" name="partner_webhook_timeout" min="2" max="30" value="{{ $settings['partner_webhook_timeout'] }}" class="{{ $inp }}" @disabled(!$canManage)>
            </div>
            <div>
                <label class="text-xs text-gray-500">Retensi log pengiriman webhook (hari)</label>
                <input type="number" name="partner_webhook_log_days" min="1" max="365" value="{{ $settings['partner_webhook_log_days'] }}" class="{{ $inp }}" @disabled(!$canManage)>
            </div>
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="partner_webhook_allow_private" value="1" class="mt-1" @checked($settings['partner_webhook_allow_private'] === '1') @disabled(!$canManage)>
                <span>Izinkan webhook ke IP privat/lokal (192.168.x, 10.x, 127.0.0.1, …)<br><span class="text-xs text-gray-400">Biarkan mati kecuali server mitra memang berada di jaringan internal — proteksi SSRF.</span></span>
            </label>
            @if($canManage)
            <div class="md:col-span-2"><button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-floppy-disk mr-1"></i> Simpan Pengaturan</button></div>
            @endif
        </form>
        @if($enabled)
        <p class="text-xs text-gray-500">Dokumentasi publik untuk mitra: <a href="{{ route('partner-docs.public') }}" target="_blank" class="text-blue-600 underline">{{ route('partner-docs.public') }}</a></p>
        @endif
    @endif
</div>
@endsection
