@extends('layouts.app')
@section('title', 'Notifikasi Grup')
@section('breadcrumb')
<span class="text-gray-400">Pengaturan</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-400">Notifikasi</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Notifikasi Grup</span>
@endsection

@php
    $groupedCatalog = collect($catalog)->groupBy(fn ($m) => $m['group'] ?? 'Lainnya', true)->map(fn ($g) => $g->all())->all();
    $editing = old('_channel_id');
    $oldForm = ($errors->any() && old('_form')) ? [
        'id'        => old('_channel_id') ? (int) old('_channel_id') : null,
        'name'      => old('name', ''),
        'type'      => old('type', 'telegram'),
        'chat_id'   => old('chat_id', ''),
        'thread_id' => old('thread_id', ''),
        'gateway'   => old('gateway', ''),
        'group_jid' => old('group_jid', ''),
        'group_name'=> old('group_name', ''),
        'events'    => array_values((array) old('events', [])),
        'filters'   => [
            'ticket_types'   => array_values((array) old('filters.ticket_types', [])),
            'priorities'     => array_values((array) old('filters.priorities', [])),
            'zone_ids'       => array_map('strval', array_values((array) old('filters.zone_ids', []))),
            'reseller_scope' => old('filters.reseller_scope', 'isp'),
            'reseller_ids'   => array_map('strval', array_values((array) old('filters.reseller_ids', []))),
        ],
        'templates' => (object) ((array) old('templates', [])),
        'options'   => ['overdue_hours' => old('options.overdue_hours', 24), 'include_link' => (bool) old('options.include_link', false)],
        'is_active' => (bool) old('is_active', true),
    ] : null;
    $tgTypeLabel = ['group' => 'Grup', 'supergroup' => 'Supergrup', 'channel' => 'Channel', 'private' => 'Chat pribadi'];
@endphp

@section('content')
<div class="space-y-5" x-data="notifGroupPage()" x-init="init()">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Notifikasi Grup</h1>
            <p class="text-gray-500 text-sm mt-1">Kirim notifikasi tiket &amp; pemberitahuan otomatis ke grup Telegram atau grup WhatsApp tim Anda</p>
        </div>
        @if($canEdit)
        <button type="button" @click="openCreate()"
                class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl transition-colors">
            <i class="fas fa-plus"></i> Tambah Saluran
        </button>
        @endif
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-exclamation-circle"></i> {{ session('error') }}
    </div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
        <div class="font-semibold mb-1"><i class="fas fa-exclamation-circle mr-1"></i> Saluran belum tersimpan:</div>
        <ul class="list-disc pl-5 space-y-0.5">
            @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
        </ul>
    </div>
    @endif

    <div class="bg-blue-50 border border-blue-200 rounded-xl px-4 py-3 text-sm text-blue-700 flex items-start gap-2">
        <i class="fas fa-info-circle mt-0.5 flex-shrink-0"></i>
        <span>Setiap <strong>saluran</strong> adalah satu grup tujuan. Pilih event yang ingin dikirim (tiket baru, teknisi ditugaskan, tiket selesai, pengumuman, dll.) serta filter jenis tiket / prioritas / zona.
            Notifikasi dikirim otomatis di latar belakang dan tidak memperlambat pekerjaan. Riwayat kirim bisa dilihat di tombol <strong>Log</strong>.</span>
    </div>

    {{-- Daftar saluran --}}
    @if($channels->isEmpty())
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-14 text-center">
        <div class="w-14 h-14 mx-auto rounded-full bg-gray-100 flex items-center justify-center mb-3">
            <i class="fas fa-people-group text-gray-400 text-xl"></i>
        </div>
        <p class="text-gray-700 font-semibold">Belum ada saluran notifikasi grup</p>
        <p class="text-gray-500 text-sm mt-1">Tambahkan grup Telegram atau grup WhatsApp untuk menerima notifikasi tiket secara otomatis.</p>
        @if($canEdit)
        <button type="button" @click="openCreate()" class="mt-4 inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">
            <i class="fas fa-plus"></i> Tambah Saluran
        </button>
        @endif
    </div>
    @else
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach($channels as $c)
        @php
            $isTg   = $c->type === 'telegram';
            $evs    = array_values((array) ($c->events ?? []));
            $evLbl  = collect($evs)->map(fn ($e) => $e === '*' ? 'Semua event' : ($catalog[$e]['label'] ?? $e));
            $isMitra = ($c->owner_type ?? 'isp') === 'reseller';
            try { $target = $c->targetLabel(); } catch (\Throwable $e) { $target = '-'; }
        @endphp
        <div class="bg-white rounded-xl shadow-sm border {{ $c->is_active ? 'border-gray-100' : 'border-gray-200 opacity-75' }} flex flex-col">
            <div class="px-4 pt-4 pb-3 flex items-start gap-3">
                <div class="w-11 h-11 rounded-xl flex items-center justify-center flex-shrink-0 {{ $isTg ? 'bg-sky-100 text-sky-600' : 'bg-green-100 text-green-600' }}">
                    <i class="fab {{ $isTg ? 'fa-telegram' : 'fa-whatsapp' }} text-xl"></i>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <h3 class="font-semibold text-gray-800 truncate">{{ $c->name }}</h3>
                        @if($isMitra)
                        <span class="text-[10px] px-1.5 py-0.5 rounded bg-purple-100 text-purple-700 font-semibold flex-shrink-0">MITRA</span>
                        @endif
                    </div>
                    <p class="text-xs text-gray-500 truncate">{{ $isTg ? 'Grup Telegram' : 'Grup WhatsApp' }} · {{ $target }}</p>
                    @if($isMitra)
                    <p class="text-xs text-purple-600 truncate"><i class="fas fa-handshake mr-1"></i>{{ $resellerNames[$c->reseller_id] ?? ('Mitra #' . $c->reseller_id) }}</p>
                    @endif
                </div>
                @if($canEdit)
                <form method="POST" action="{{ route('notification-channels.toggle', $c->id) }}">
                    @csrf
                    <button type="submit" title="{{ $c->is_active ? 'Nonaktifkan' : 'Aktifkan' }}"
                            class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors {{ $c->is_active ? 'bg-green-500' : 'bg-gray-300' }}">
                        <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition-transform {{ $c->is_active ? 'translate-x-5' : 'translate-x-0.5' }}"></span>
                    </button>
                </form>
                @else
                <span class="text-xs px-2 py-0.5 rounded-full {{ $c->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $c->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                @endif
            </div>

            <div class="px-4 pb-3 flex flex-wrap gap-1">
                @foreach($evLbl->take(4) as $lbl)
                <span class="text-[11px] px-2 py-0.5 rounded-full bg-blue-50 text-blue-700">{{ $lbl }}</span>
                @endforeach
                @if($evLbl->count() > 4)
                <span class="text-[11px] px-2 py-0.5 rounded-full bg-gray-100 text-gray-600" title="{{ $evLbl->slice(4)->implode(', ') }}">+{{ $evLbl->count() - 4 }} lainnya</span>
                @endif
            </div>

            <div class="px-4 pb-3 text-xs space-y-1 mt-auto">
                <div class="text-gray-500">
                    <i class="far fa-clock mr-1"></i> Terakhir terkirim:
                    <span class="text-gray-700">{{ $c->last_sent_at ? $c->last_sent_at->diffForHumans() : 'belum pernah' }}</span>
                </div>
                @if($c->last_error)
                <div class="text-red-600 line-clamp-2" title="{{ $c->last_error }}"><i class="fas fa-triangle-exclamation mr-1"></i>{{ \Illuminate\Support\Str::limit($c->last_error, 140) }}</div>
                @endif
            </div>

            <div class="border-t border-gray-100 px-3 py-2 flex items-center gap-1 text-sm">
                @if($canEdit)
                <button type="button" @click="testSend({{ $c->id }})" :disabled="testing === {{ $c->id }}"
                        class="px-2.5 py-1.5 rounded-lg text-emerald-700 hover:bg-emerald-50 disabled:opacity-50">
                    <i class="fas" :class="testing === {{ $c->id }} ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i> Tes
                </button>
                @if(!$isMitra)
                <button type="button" @click="openEdit({{ $c->id }})" class="px-2.5 py-1.5 rounded-lg text-blue-700 hover:bg-blue-50">
                    <i class="fas fa-pen"></i> Edit
                </button>
                @endif
                @endif
                <a href="{{ route('notification-channels.logs', $c->id) }}" class="px-2.5 py-1.5 rounded-lg text-gray-700 hover:bg-gray-100">
                    <i class="fas fa-list"></i> Log
                </a>
                @if($canEdit)
                <form method="POST" action="{{ route('notification-channels.destroy', $c->id) }}" class="ml-auto"
                      onsubmit="return confirm('Hapus saluran {{ addslashes($c->name) }}? Log pengiriman juga ikut terhapus.')">
                    @csrf @method('DELETE')
                    <button type="submit" class="px-2.5 py-1.5 rounded-lg text-red-600 hover:bg-red-50"><i class="fas fa-trash"></i> Hapus</button>
                </form>
                @endif
            </div>
        </div>
        @endforeach
    </div>
    @endif

    {{-- Toast hasil tes --}}
    <div x-show="toast.show" x-cloak x-transition
         class="fixed bottom-5 right-5 z-[60] max-w-sm px-4 py-3 rounded-xl shadow-lg text-sm flex items-start gap-2"
         :class="toast.ok ? 'bg-green-600 text-white' : 'bg-red-600 text-white'">
        <i class="fas mt-0.5" :class="toast.ok ? 'fa-check-circle' : 'fa-exclamation-circle'"></i>
        <span x-text="toast.text"></span>
        <button type="button" class="ml-2 opacity-80 hover:opacity-100" @click="toast.show=false"><i class="fas fa-times"></i></button>
    </div>

    @if($canEdit)
    {{-- ───────────────────────── Modal tambah / edit ───────────────────────── --}}
    <div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-start justify-center bg-black/40 p-3 sm:p-6 overflow-y-auto" @keydown.escape.window="modal=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl my-auto" @click.outside="modal=false">
            <form method="POST" :action="form.id ? updateUrl(form.id) : '{{ route('notification-channels.store') }}'">
                @csrf
                <template x-if="form.id"><input type="hidden" name="_method" value="PUT"></template>
                <input type="hidden" name="_form" value="1">
                <input type="hidden" name="_channel_id" :value="form.id || ''">

                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                    <h2 class="font-semibold text-gray-800" x-text="form.id ? 'Edit Saluran' : 'Tambah Saluran'"></h2>
                    <button type="button" @click="modal=false" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
                </div>

                <div class="px-5 py-4 space-y-5 max-h-[75vh] overflow-y-auto">

                    {{-- Jenis + nama --}}
                    <div class="grid grid-cols-2 gap-3">
                        <button type="button" @click="form.type='telegram'"
                                class="flex items-center gap-3 p-3 rounded-xl border-2 text-left transition-colors"
                                :class="form.type==='telegram' ? 'border-sky-500 bg-sky-50' : 'border-gray-200 hover:border-gray-300'">
                            <i class="fab fa-telegram text-2xl text-sky-500"></i>
                            <div><div class="font-semibold text-sm text-gray-800">Telegram</div><div class="text-xs text-gray-500">Grup / channel via bot</div></div>
                        </button>
                        <button type="button" @click="form.type='whatsapp_group'"
                                class="flex items-center gap-3 p-3 rounded-xl border-2 text-left transition-colors"
                                :class="form.type==='whatsapp_group' ? 'border-green-500 bg-green-50' : 'border-gray-200 hover:border-gray-300'">
                            <i class="fab fa-whatsapp text-2xl text-green-500"></i>
                            <div><div class="font-semibold text-sm text-gray-800">WhatsApp Grup</div><div class="text-xs text-gray-500">Lewat gateway WhatsApp</div></div>
                        </button>
                    </div>
                    <input type="hidden" name="type" :value="form.type">

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Nama saluran <span class="text-red-500">*</span></label>
                            <input type="text" name="name" x-model="form.name" required maxlength="100" placeholder="mis. Grup NOC / Teknisi Zona Utara"
                                   class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        </div>
                        <div class="flex items-end">
                            <label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer pb-2">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="w-4 h-4 rounded text-blue-600 border-gray-300">
                                Aktif
                            </label>
                        </div>
                    </div>

                    {{-- Telegram --}}
                    <div x-show="form.type==='telegram'" class="space-y-3">
                        <details class="bg-sky-50 border border-sky-200 rounded-xl px-4 py-3 text-sm text-sky-800" :open="!form.id">
                            <summary class="cursor-pointer font-semibold"><i class="fas fa-circle-question mr-1"></i> Cara menghubungkan grup Telegram</summary>
                            <ol class="list-decimal pl-5 mt-2 space-y-1">
                                <li>Buka <a href="https://t.me/BotFather" target="_blank" rel="noopener" class="underline font-medium">@BotFather</a> di Telegram, kirim <code>/newbot</code>, ikuti langkahnya, lalu salin <strong>Bot Token</strong>.</li>
                                <li>Tambahkan bot tersebut ke grup tujuan (untuk channel: jadikan bot sebagai admin).</li>
                                <li>Kirim pesan apa saja di grup itu (mis. <code>/start</code>). Bila privasi bot aktif, sebut bot-nya: <code>/start@namabot</code>.</li>
                                <li>Tempel Bot Token di bawah, lalu klik <strong>Deteksi Chat ID</strong> dan pilih grupnya.</li>
                            </ol>
                        </details>

                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Bot Token <span class="text-red-500" x-show="!form.has_token">*</span></label>
                            <input type="password" name="bot_token" x-model="form.bot_token" autocomplete="new-password" maxlength="120"
                                   :placeholder="form.has_token ? ('Tersimpan ' + form.token_hint + ' — kosongkan bila tidak diubah') : '123456789:AAH...'"
                                   class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm font-mono focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-medium text-gray-600 mb-1">Chat ID <span class="text-red-500">*</span></label>
                                <div class="flex gap-2">
                                    <input type="text" name="chat_id" x-model="form.chat_id" maxlength="64" placeholder="-1001234567890"
                                           class="flex-1 min-w-0 px-3 py-2 border border-gray-200 rounded-lg text-sm font-mono focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                    <button type="button" @click="detectTelegram()" :disabled="tg.loading"
                                            class="px-3 py-2 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-sm font-medium whitespace-nowrap disabled:opacity-60">
                                        <i class="fas" :class="tg.loading ? 'fa-spinner fa-spin' : 'fa-magnifying-glass'"></i> Deteksi Chat ID
                                    </button>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Thread / Topik ID <span class="text-gray-400">(opsional)</span></label>
                                <input type="number" min="1" name="thread_id" x-model="form.thread_id" placeholder="untuk grup forum"
                                       class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm font-mono focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                        </div>

                        <div x-show="tg.error" class="text-sm text-red-600"><i class="fas fa-exclamation-circle mr-1"></i><span x-text="tg.error"></span></div>
                        <div x-show="tg.done && !tg.error" class="border border-gray-200 rounded-xl overflow-hidden">
                            <div class="px-3 py-2 bg-gray-50 text-xs text-gray-600">
                                <span x-show="tg.bot">Bot <strong x-text="'@' + tg.bot"></strong> · </span>
                                <span x-text="tg.chats.length ? 'Pilih chat tujuan:' : 'Belum ada chat terdeteksi. Pastikan bot sudah di grup dan kirim pesan baru di grup, lalu deteksi ulang.'"></span>
                            </div>
                            <template x-for="ch in tg.chats" :key="ch.id + '-' + (ch.thread_id || '')">
                                <button type="button" @click="pickChat(ch)"
                                        class="w-full flex items-center justify-between gap-3 px-3 py-2 text-sm border-t border-gray-100 hover:bg-sky-50 text-left"
                                        :class="form.chat_id === ch.id ? 'bg-sky-50' : ''">
                                    <span class="min-w-0">
                                        <span class="font-medium text-gray-800" x-text="ch.title"></span>
                                        <span class="text-xs text-gray-500 ml-1" x-text="(tgTypes[ch.type] || ch.type) + (ch.thread_id ? ' · topik ' + ch.thread_id : '')"></span>
                                    </span>
                                    <span class="font-mono text-xs text-gray-500" x-text="ch.id"></span>
                                </button>
                            </template>
                        </div>
                    </div>

                    {{-- WhatsApp grup --}}
                    <div x-show="form.type==='whatsapp_group'" class="space-y-3">
                        <div class="bg-green-50 border border-green-200 rounded-xl px-4 py-3 text-sm text-green-800">
                            <i class="fas fa-circle-info mr-1"></i> Nomor WhatsApp gateway harus sudah menjadi <strong>anggota grup</strong> tujuan.
                            Gateway yang mendukung grup: <strong>Lokal</strong>, <strong>PGTWA</strong>, dan <strong>Fonnte</strong>.
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Gateway WhatsApp <span class="text-red-500">*</span></label>
                            <select name="gateway" x-model="form.gateway" @change="wa.groups=[]; wa.error=''; wa.done=false"
                                    class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                <option value="">— Pilih gateway —</option>
                                <template x-for="g in gateways" :key="g.value">
                                    <option :value="g.value" x-text="g.label + (g.supported ? '' : ' — tidak mendukung grup')" :selected="g.value === form.gateway"></option>
                                </template>
                            </select>
                            <p x-show="form.gateway && !gatewaySupported()" class="text-xs text-amber-600 mt-1">
                                <i class="fas fa-triangle-exclamation mr-1"></i> Gateway ini tidak mendukung pengiriman ke grup. Pilih gateway Lokal, PGTWA, atau Fonnte.
                            </p>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-medium text-gray-600 mb-1">ID Grup (JID) <span class="text-red-500">*</span></label>
                                <div class="flex gap-2">
                                    <input type="text" name="group_jid" x-model="form.group_jid" maxlength="120" placeholder="120363xxxxxxxxxx@g.us"
                                           class="flex-1 min-w-0 px-3 py-2 border border-gray-200 rounded-lg text-sm font-mono focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                    <button type="button" @click="loadWaGroups()" :disabled="wa.loading || !form.gateway || !gatewaySupported()"
                                            class="px-3 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white text-sm font-medium whitespace-nowrap disabled:opacity-50">
                                        <i class="fas" :class="wa.loading ? 'fa-spinner fa-spin' : 'fa-users'"></i> Ambil daftar grup
                                    </button>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Nama grup <span class="text-gray-400">(opsional)</span></label>
                                <input type="text" name="group_name" x-model="form.group_name" maxlength="150"
                                       class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                        </div>
                        <div x-show="wa.error" class="text-sm text-red-600"><i class="fas fa-exclamation-circle mr-1"></i><span x-text="wa.error"></span></div>
                        <div x-show="wa.done && !wa.error" class="border border-gray-200 rounded-xl overflow-hidden">
                            <div class="px-3 py-2 bg-gray-50 flex items-center gap-2">
                                <input type="text" x-model="wa.q" placeholder="Cari grup..." class="flex-1 px-2 py-1 border border-gray-200 rounded text-xs">
                                <span class="text-xs text-gray-500" x-text="wa.groups.length + ' grup'"></span>
                            </div>
                            <div class="max-h-56 overflow-y-auto">
                                <template x-for="g in filteredGroups()" :key="g.id">
                                    <button type="button" @click="form.group_jid = g.id; form.group_name = g.name"
                                            class="w-full flex items-center justify-between gap-3 px-3 py-2 text-sm border-t border-gray-100 hover:bg-green-50 text-left"
                                            :class="form.group_jid === g.id ? 'bg-green-50' : ''">
                                        <span class="min-w-0 truncate">
                                            <span class="font-medium text-gray-800" x-text="g.name || g.id"></span>
                                            <span class="text-xs text-gray-500 ml-1" x-show="g.participants" x-text="g.participants + ' anggota'"></span>
                                        </span>
                                        <span class="font-mono text-[11px] text-gray-400 truncate" x-text="g.id"></span>
                                    </button>
                                </template>
                                <div x-show="!wa.groups.length" class="px-3 py-3 text-xs text-gray-500 border-t border-gray-100">Tidak ada grup. Pastikan nomor gateway sudah bergabung ke grup.</div>
                            </div>
                        </div>
                    </div>

                    {{-- Event --}}
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-sm font-semibold text-gray-700">Event yang dikirim <span class="text-red-500">*</span></label>
                            <div class="text-xs space-x-2">
                                <button type="button" class="text-blue-600 hover:underline" @click="form.events = Object.keys(catalog)">Pilih semua</button>
                                <button type="button" class="text-gray-500 hover:underline" @click="form.events = []">Kosongkan</button>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach($groupedCatalog as $groupName => $items)
                            <div class="border border-gray-100 rounded-xl">
                                <div class="px-3 py-2 bg-gray-50 border-b border-gray-100 text-xs font-semibold uppercase tracking-wide text-gray-600 rounded-t-xl">
                                    <i class="fas {{ $groupName === 'Tiket' ? 'fa-ticket text-blue-500' : 'fa-bullhorn text-amber-500' }} mr-1"></i> {{ $groupName }}
                                </div>
                                <div class="p-2 space-y-0.5">
                                    @foreach($items as $key => $meta)
                                    <label class="flex items-start gap-2 px-2 py-1.5 rounded-lg hover:bg-gray-50 cursor-pointer text-sm text-gray-700">
                                        <input type="checkbox" name="events[]" value="{{ $key }}" x-model="form.events" class="mt-0.5 w-4 h-4 rounded text-blue-600 border-gray-300">
                                        <span>{{ $meta['label'] ?? $key }}
                                            @if(!empty($meta['isp_only']))<span class="text-[10px] text-gray-400">(ISP)</span>@endif
                                        </span>
                                    </label>
                                    @endforeach
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- Filter --}}
                    <details class="border border-gray-100 rounded-xl" open>
                        <summary class="px-4 py-2.5 cursor-pointer text-sm font-semibold text-gray-700 bg-gray-50 rounded-xl">
                            <i class="fas fa-filter mr-1 text-gray-400"></i> Filter tiket <span class="font-normal text-xs text-gray-500">(kosong = semua)</span>
                        </summary>
                        <div class="p-4 space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <div class="text-xs font-medium text-gray-600 mb-1">Jenis tiket</div>
                                    <div class="flex flex-wrap gap-x-4 gap-y-1">
                                        @foreach($ticketTypes as $k => $lbl)
                                        <label class="inline-flex items-center gap-1.5 text-sm text-gray-700 cursor-pointer">
                                            <input type="checkbox" name="filters[ticket_types][]" value="{{ $k }}" x-model="form.filters.ticket_types" class="w-4 h-4 rounded text-blue-600 border-gray-300"> {{ $lbl }}
                                        </label>
                                        @endforeach
                                    </div>
                                </div>
                                <div>
                                    <div class="text-xs font-medium text-gray-600 mb-1">Prioritas</div>
                                    <div class="flex flex-wrap gap-x-4 gap-y-1">
                                        @foreach($priorities as $k => $lbl)
                                        <label class="inline-flex items-center gap-1.5 text-sm text-gray-700 cursor-pointer">
                                            <input type="checkbox" name="filters[priorities][]" value="{{ $k }}" x-model="form.filters.priorities" class="w-4 h-4 rounded text-blue-600 border-gray-300"> {{ $lbl }}
                                        </label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>

                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-medium text-gray-600">Zona <span class="text-gray-400" x-text="form.filters.zone_ids.length ? '(' + form.filters.zone_ids.length + ' dipilih)' : '(semua zona)'"></span></span>
                                    <input type="text" x-model="zoneQ" placeholder="Cari zona..." class="px-2 py-1 border border-gray-200 rounded text-xs w-40">
                                </div>
                                <div class="max-h-36 overflow-y-auto border border-gray-100 rounded-lg p-2 grid grid-cols-1 sm:grid-cols-2 gap-x-3">
                                    @forelse($zones as $z)
                                    <label class="flex items-center gap-1.5 text-sm text-gray-700 py-0.5 cursor-pointer"
                                           x-show="!zoneQ || '{{ strtolower(addslashes($z->name)) }}'.includes(zoneQ.toLowerCase())">
                                        <input type="checkbox" name="filters[zone_ids][]" value="{{ $z->id }}" x-model="form.filters.zone_ids" class="w-4 h-4 rounded text-blue-600 border-gray-300">
                                        <span class="truncate">{{ $z->name }}</span>
                                        @if($z->reseller_id)<span class="text-[10px] text-purple-500">mitra</span>@endif
                                    </label>
                                    @empty
                                    <div class="text-xs text-gray-400">Belum ada zona.</div>
                                    @endforelse
                                </div>
                            </div>

                            <div>
                                <div class="text-xs font-medium text-gray-600 mb-1">Cakupan tiket</div>
                                <div class="flex flex-wrap gap-x-5 gap-y-1">
                                    <label class="inline-flex items-center gap-1.5 text-sm text-gray-700 cursor-pointer">
                                        <input type="radio" name="filters[reseller_scope]" value="isp" x-model="form.filters.reseller_scope" class="text-blue-600 border-gray-300"> ISP saja
                                    </label>
                                    <label class="inline-flex items-center gap-1.5 text-sm text-gray-700 cursor-pointer">
                                        <input type="radio" name="filters[reseller_scope]" value="all" x-model="form.filters.reseller_scope" class="text-blue-600 border-gray-300"> Semua (termasuk mitra)
                                    </label>
                                    <label class="inline-flex items-center gap-1.5 text-sm text-gray-700 cursor-pointer">
                                        <input type="radio" name="filters[reseller_scope]" value="reseller" x-model="form.filters.reseller_scope" class="text-blue-600 border-gray-300"> Mitra tertentu
                                    </label>
                                </div>
                                <div x-show="form.filters.reseller_scope==='reseller'" class="mt-2 max-h-36 overflow-y-auto border border-gray-100 rounded-lg p-2 grid grid-cols-1 sm:grid-cols-2 gap-x-3">
                                    @forelse($resellers as $r)
                                    <label class="flex items-center gap-1.5 text-sm text-gray-700 py-0.5 cursor-pointer">
                                        <input type="checkbox" name="filters[reseller_ids][]" value="{{ $r->id }}" x-model="form.filters.reseller_ids" class="w-4 h-4 rounded text-blue-600 border-gray-300">
                                        <span class="truncate">{{ $r->name }}</span>
                                    </label>
                                    @empty
                                    <div class="text-xs text-gray-400">Belum ada mitra.</div>
                                    @endforelse
                                </div>
                                <p class="text-xs text-gray-400 mt-1">Ringkasan pembayaran harian hanya berisi data ISP (bukan pendapatan mitra).</p>
                            </div>
                        </div>
                    </details>

                    {{-- Opsi --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div x-show="form.events.includes('ticket.overdue')">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Batas tiket terlambat (jam)</label>
                            <input type="number" min="1" max="720" name="options[overdue_hours]" x-model="form.options.overdue_hours"
                                   class="w-32 px-3 py-2 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            <p class="text-xs text-gray-400 mt-1">Tiket open / dikerjakan lebih lama dari ini dikirim 1x per hari.</p>
                        </div>
                        <template x-if="!form.events.includes('ticket.overdue')">
                            <input type="hidden" name="options[overdue_hours]" :value="form.options.overdue_hours">
                        </template>
                        <div class="flex items-start">
                            <label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer mt-5">
                                <input type="hidden" name="options[include_link]" value="0">
                                <input type="checkbox" name="options[include_link]" value="1" x-model="form.options.include_link" class="w-4 h-4 rounded text-blue-600 border-gray-300">
                                Sertakan link ke aplikasi
                            </label>
                        </div>
                    </div>

                    {{-- Template per event --}}
                    <div x-show="form.events.length">
                        <div class="text-sm font-semibold text-gray-700 mb-2">Template pesan <span class="font-normal text-xs text-gray-500">(opsional — kosong / sama dengan default = pakai default)</span></div>
                        <div class="space-y-2">
                            <template x-for="key in form.events" :key="key">
                                <div class="border border-gray-100 rounded-xl" x-data="{ open: false }">
                                    <button type="button" @click="open=!open" class="w-full flex items-center justify-between px-3 py-2 text-sm text-left">
                                        <span>
                                            <span class="font-medium text-gray-700" x-text="catalog[key] ? catalog[key].label : key"></span>
                                            <span class="ml-1 text-[11px] px-1.5 py-0.5 rounded"
                                                  :class="isCustom(key) ? 'bg-amber-100 text-amber-700' : 'bg-gray-100 text-gray-500'"
                                                  x-text="isCustom(key) ? 'kustom' : 'default'"></span>
                                        </span>
                                        <i class="fas fa-chevron-down text-gray-400 text-xs transition-transform" :class="open ? 'rotate-180' : ''"></i>
                                    </button>
                                    <div x-show="open" class="px-3 pb-3 space-y-2">
                                        <textarea :name="'templates[' + key + ']'" x-model="form.templates[key]" rows="6"
                                                  :placeholder="defaults[key] || 'Tulis template...'" :id="'tpl-' + key.replace('.', '-')"
                                                  class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm font-mono focus:ring-2 focus:ring-blue-500 focus:border-blue-500"></textarea>
                                        <div class="flex flex-wrap items-center gap-1">
                                            <span class="text-xs text-gray-500 mr-1">Variabel:</span>
                                            <template x-for="v in (catalog[key] && catalog[key].vars ? catalog[key].vars : [])" :key="v">
                                                <button type="button" @click="insertVar(key, v)" class="text-[11px] font-mono px-1.5 py-0.5 rounded bg-gray-100 hover:bg-blue-100 text-gray-700" x-text="'{' + v + '}'"></button>
                                            </template>
                                            <button type="button" @click="form.templates[key] = defaults[key] || ''" class="ml-auto text-xs text-blue-600 hover:underline">
                                                <i class="fas fa-rotate-left"></i> Reset ke default
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="px-5 py-3 border-t border-gray-100 flex justify-end gap-2">
                    <button type="button" @click="modal=false" class="px-4 py-2 rounded-xl border border-gray-200 text-sm text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" class="inline-flex items-center gap-2 px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">
                        <i class="fas fa-save"></i> Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
window.__NOTIF_GROUP = {
    payloads: @json($payloads),
    catalog:  @json((object) $catalog),
    defaults: @json((object) $defaults),
    gateways: @json($gateways),
    oldForm:  @json($oldForm),
    tgTypes:  @json($tgTypeLabel),
    urls: {
        update:   @json(route('notification-channels.update', ['channel' => '__ID__'])),
        test:     @json(route('notification-channels.test', ['channel' => '__ID__'])),
        detect:   @json(route('notification-channels.telegram-detect')),
        waGroups: @json(route('notification-channels.wa-groups')),
    },
};

function notifGroupPage() {
    const D = window.__NOTIF_GROUP;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const blank = () => ({
        id: null, name: '', type: 'telegram', is_active: true,
        bot_token: '', has_token: false, token_hint: '', chat_id: '', thread_id: '',
        gateway: '', group_jid: '', group_name: '',
        events: ['ticket.created', 'ticket.assigned', 'ticket.resolved'].filter(k => k in D.catalog),
        filters: { ticket_types: [], priorities: [], zone_ids: [], reseller_scope: 'isp', reseller_ids: [] },
        templates: {}, options: { overdue_hours: 24, include_link: true },
    });

    return {
        modal: false, testing: null, zoneQ: '',
        catalog: D.catalog, defaults: D.defaults, gateways: D.gateways, tgTypes: D.tgTypes,
        form: blank(),
        tg: { loading: false, error: '', done: false, chats: [], bot: '' },
        wa: { loading: false, error: '', done: false, groups: [], q: '' },
        toast: { show: false, ok: true, text: '' },

        init() {
            if (D.oldForm) {
                const base = D.oldForm.id && D.payloads[D.oldForm.id] ? D.payloads[D.oldForm.id] : {};
                this.fill(Object.assign({}, base, D.oldForm, { has_token: !!base.has_token, token_hint: base.token_hint || '' }));
                this.modal = true;
            }
        },
        fill(p) {
            const f = blank();
            Object.assign(f, JSON.parse(JSON.stringify(p)));
            f.bot_token = '';
            f.filters = Object.assign(blank().filters, p.filters || {});
            f.filters.zone_ids = (f.filters.zone_ids || []).map(String);
            f.filters.reseller_ids = (f.filters.reseller_ids || []).map(String);
            f.options = Object.assign(blank().options, p.options || {});
            f.options.include_link = !!f.options.include_link && f.options.include_link !== '0';
            f.templates = Object.assign({}, p.templates || {});
            f.chat_id = f.chat_id == null ? '' : String(f.chat_id);
            f.thread_id = f.thread_id == null ? '' : f.thread_id;
            f.gateway = f.gateway || '';
            this.form = f;
            this.tg = { loading: false, error: '', done: false, chats: [], bot: '' };
            this.wa = { loading: false, error: '', done: false, groups: [], q: '' };
            this.zoneQ = '';
        },
        openCreate() { this.fill(blank()); this.modal = true; },
        openEdit(id) { if (D.payloads[id]) { this.fill(D.payloads[id]); this.modal = true; } },
        pickChat(ch) { this.form.chat_id = ch.id; if (ch.thread_id) this.form.thread_id = ch.thread_id; },
        updateUrl(id) { return D.urls.update.replace('__ID__', id); },

        isCustom(key) {
            const t = (this.form.templates[key] || '').trim();
            return t !== '' && t !== (this.defaults[key] || '').trim();
        },
        insertVar(key, v) {
            const el = document.getElementById('tpl-' + key.replace('.', '-'));
            const token = '{' + v + '}';
            let cur = this.form.templates[key];
            if (cur === undefined || cur === null || cur === '') cur = this.defaults[key] || '';
            if (el && typeof el.selectionStart === 'number' && el.value === cur) {
                const s = el.selectionStart, e = el.selectionEnd;
                this.form.templates[key] = cur.slice(0, s) + token + cur.slice(e);
                this.$nextTick(() => { el.focus(); el.selectionStart = el.selectionEnd = s + token.length; });
            } else {
                this.form.templates[key] = cur + token;
            }
        },

        gatewaySupported() {
            const g = this.gateways.find(x => x.value === this.form.gateway);
            return g ? !!g.supported : false;
        },
        filteredGroups() {
            const q = (this.wa.q || '').toLowerCase();
            return q ? this.wa.groups.filter(g => (g.name || '').toLowerCase().includes(q) || g.id.includes(q)) : this.wa.groups;
        },

        async postJson(url, body) {
            const r = await fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify(body || {}),
            });
            let data = {};
            try { data = await r.json(); } catch (e) { data = { ok: false, error: 'Respon server tidak valid (' + r.status + ').' }; }
            if (!r.ok && data.ok === undefined) data.ok = false;
            if (!data.ok && !data.error) data.error = data.message || ('Gagal (' + r.status + ').');
            return data;
        },
        notify(ok, text) {
            this.toast = { show: true, ok, text };
            clearTimeout(this._tt);
            this._tt = setTimeout(() => this.toast.show = false, ok ? 4000 : 8000);
        },

        async testSend(id) {
            this.testing = id;
            try {
                const d = await this.postJson(D.urls.test.replace('__ID__', id));
                this.notify(!!d.ok, d.ok ? (d.message || 'Pesan tes terkirim.') : d.error);
            } catch (e) {
                this.notify(false, 'Gagal menghubungi server: ' + e.message);
            } finally {
                this.testing = null;
            }
        },
        async detectTelegram() {
            if (!this.form.bot_token && !(this.form.id && this.form.has_token)) {
                this.tg = { loading: false, error: 'Isi Bot Token terlebih dahulu.', done: true, chats: [], bot: '' };
                return;
            }
            this.tg.loading = true; this.tg.error = '';
            try {
                const d = await this.postJson(D.urls.detect, { bot_token: this.form.bot_token || null, channel_id: this.form.id || null });
                this.tg = { loading: false, error: d.ok ? '' : d.error, done: true, chats: d.chats || [], bot: d.bot && d.bot.username ? d.bot.username : '' };
                if (d.ok && d.chats && d.chats.length === 1 && !this.form.chat_id) {
                    this.form.chat_id = d.chats[0].id;
                    if (d.chats[0].thread_id) this.form.thread_id = d.chats[0].thread_id;
                }
            } catch (e) {
                this.tg = { loading: false, error: 'Gagal menghubungi server: ' + e.message, done: true, chats: [], bot: '' };
            }
        },
        async loadWaGroups() {
            this.wa.loading = true; this.wa.error = '';
            try {
                const r = await fetch(D.urls.waGroups + '?gateway=' + encodeURIComponent(this.form.gateway), { headers: { 'Accept': 'application/json' } });
                let d = {};
                try { d = await r.json(); } catch (e) { d = { ok: false, error: 'Respon server tidak valid (' + r.status + ').' }; }
                this.wa = { loading: false, error: d.ok ? '' : (d.error || d.message || 'Gagal mengambil daftar grup.'), done: true, groups: d.groups || [], q: '' };
            } catch (e) {
                this.wa = { loading: false, error: 'Gagal menghubungi server: ' + e.message, done: true, groups: [], q: '' };
            }
        },
    };
}
</script>
@endpush
