@extends('layouts.reseller-portal')
@section('title', 'Notifikasi Grup')
@section('header', 'Notifikasi Grup')

@section('content')
@php
    // Data saluran untuk form edit — token bot TIDAK pernah dikirim ke browser.
    $channelsJs = $channels->map(function ($c) {
        $cfg = ['bot_token' => $c->configValue('bot_token'), 'chat_id' => $c->configValue('chat_id'), 'thread_id' => $c->configValue('thread_id'),
                'group_jid' => $c->configValue('group_jid'), 'group_name' => $c->configValue('group_name')];
        $f   = (array) ($c->filters ?? []);
        $o   = (array) ($c->options ?? []);
        return [
            'id'            => $c->id,
            'name'          => $c->name,
            'type'          => $c->type,
            'has_token'     => !empty($cfg['bot_token']),
            'chat_id'       => $cfg['chat_id'] ?? '',
            'thread_id'     => $cfg['thread_id'] ?? '',
            'group_jid'     => $cfg['group_jid'] ?? '',
            'group_name'    => $cfg['group_name'] ?? '',
            'events'        => array_values((array) ($c->events ?? [])),
            'ticket_types'  => array_values((array) ($f['ticket_types'] ?? [])),
            'priorities'    => array_values((array) ($f['priorities'] ?? [])),
            'overdue_hours' => (int) ($o['overdue_hours'] ?? 24),
            'include_link'  => (bool) ($o['include_link'] ?? true),
            'is_active'     => (bool) $c->is_active,
            'templates'     => (object) ((array) ($c->templates ?? [])),
            'update_url'    => route('reseller.notif-groups.update', $c),
        ];
    })->values();
    $defaultTpl = [];
    try { $defaultTpl = (array) \App\Services\GroupNotifier::defaultTemplates(); } catch (\Throwable) {}
    $defaultTpl = array_intersect_key($defaultTpl, $catalog);
    $channelNames = $channels->pluck('name', 'id');
@endphp

<div class="max-w-5xl space-y-4" x-data="notifGroups()">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Notifikasi Grup</h1>
            <p class="text-gray-500 text-sm mt-1">Kirim notifikasi tiket milik <strong>{{ $r->name }}</strong> otomatis ke grup Telegram atau grup WhatsApp tim Anda.</p>
        </div>
        <button type="button" @click="openCreate()"
                class="inline-flex items-center gap-2 px-4 py-2 bg-purple-600 text-white text-sm font-medium rounded-lg hover:bg-purple-700">
            <i class="fas fa-plus"></i> Tambah Saluran
        </button>
    </div>

    @if ($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl p-3 text-sm">
        <p class="font-semibold mb-1"><i class="fas fa-circle-exclamation mr-1"></i>Form belum bisa disimpan:</p>
        <ul class="list-disc ml-5 text-xs">
            @foreach ($errors->all() as $err) <li>{{ $err }}</li> @endforeach
        </ul>
    </div>
    @endif

    @unless ($wa['ok'])
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-800 flex items-start gap-2">
        <i class="fab fa-whatsapp text-amber-500 mt-0.5"></i>
        <div>
            <p class="font-semibold mb-0.5">Grup WhatsApp belum tersedia</p>
            <p class="leading-relaxed">{{ $wa['reason'] }} Saat ini Anda tetap bisa memakai <strong>grup Telegram</strong>.</p>
        </div>
    </div>
    @endunless

    @if (empty($catalog))
    <div class="bg-red-50 border border-red-200 rounded-xl p-3 text-xs text-red-700">
        <i class="fas fa-circle-exclamation mr-1"></i>Daftar event notifikasi belum tersedia. Hubungi admin ISP.
    </div>
    @endif

    {{-- Daftar saluran --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center gap-2">
            <i class="fas fa-bullhorn text-purple-500"></i>
            <h3 class="font-semibold text-gray-800 text-sm">Saluran Notifikasi</h3>
            <span class="text-xs text-gray-400">({{ $channels->count() }})</span>
        </div>
        @forelse ($channels as $c)
        @php $cfg = ['chat_id' => $c->configValue('chat_id'), 'thread_id' => $c->configValue('thread_id'), 'group_jid' => $c->configValue('group_jid'), 'group_name' => $c->configValue('group_name')]; $ev = (array) ($c->events ?? []); @endphp
        <div class="px-5 py-4 border-b border-gray-100 last:border-0 flex flex-wrap items-start gap-3">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0 {{ $c->type === 'telegram' ? 'bg-sky-100 text-sky-600' : 'bg-green-100 text-green-600' }}">
                <i class="fab {{ $c->type === 'telegram' ? 'fa-telegram' : 'fa-whatsapp' }} text-lg"></i>
            </div>
            <div class="flex-1 min-w-[200px]">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="font-semibold text-gray-800 text-sm">{{ $c->name }}</p>
                    @if ($c->is_active)
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-green-100 text-green-700">Aktif</span>
                    @else
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 text-gray-500">Nonaktif</span>
                    @endif
                </div>
                <p class="text-xs text-gray-500 mt-0.5 font-mono">
                    @if ($c->type === 'telegram')
                        Telegram · {{ $cfg['chat_id'] ?? '-' }}@if (!empty($cfg['thread_id'])) · topik #{{ $cfg['thread_id'] }}@endif
                    @else
                        WhatsApp · {{ $cfg['group_name'] ?? '' }} {{ $cfg['group_jid'] ?? '-' }}
                    @endif
                </p>
                <div class="flex flex-wrap gap-1 mt-2">
                    @foreach ($ev as $e)
                        <span class="px-2 py-0.5 rounded bg-purple-50 text-purple-700 text-[10px]">{{ $catalog[$e]['label'] ?? $e }}</span>
                    @endforeach
                </div>
                <p class="text-[11px] text-gray-400 mt-2">
                    Terakhir kirim: {{ $c->last_sent_at ? \Illuminate\Support\Carbon::parse($c->last_sent_at)->format('d/m/Y H:i') : 'belum pernah' }}
                    @if ($c->last_error)
                        · <span class="text-red-500" title="{{ $c->last_error }}"><i class="fas fa-triangle-exclamation"></i> {{ \Illuminate\Support\Str::limit($c->last_error, 80) }}</span>
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" @click="sendTest({{ $c->id }}, @js(route('reseller.notif-groups.test', $c)))"
                        :disabled="testing === {{ $c->id }}"
                        class="px-3 py-1.5 text-xs bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 disabled:opacity-50">
                    <i class="fas" :class="testing === {{ $c->id }} ? 'fa-spinner animate-spin' : 'fa-paper-plane'"></i> Tes Kirim
                </button>
                <button type="button" @click="openEdit({{ $c->id }})"
                        class="px-3 py-1.5 text-xs bg-purple-50 text-purple-700 rounded-lg hover:bg-purple-100">
                    <i class="fas fa-pen"></i> Edit
                </button>
                <form method="POST" action="{{ route('reseller.notif-groups.destroy', $c) }}"
                      onsubmit="return confirm('Hapus saluran {{ addslashes($c->name) }}?')">
                    @csrf @method('DELETE')
                    <button class="px-3 py-1.5 text-xs bg-red-50 text-red-600 rounded-lg hover:bg-red-100"><i class="fas fa-trash"></i></button>
                </form>
            </div>
        </div>
        @empty
        <div class="px-5 py-10 text-center text-sm text-gray-400">
            <i class="fas fa-bullhorn text-3xl text-gray-300 mb-2"></i>
            <p>Belum ada saluran. Klik <strong>Tambah Saluran</strong> untuk mulai.</p>
        </div>
        @endforelse
    </div>

    <div x-show="toast" x-cloak x-transition
         :class="toastOk ? 'bg-green-50 border-green-200 text-green-700' : 'bg-red-50 border-red-200 text-red-700'"
         class="border rounded-xl p-3 text-sm flex items-start gap-2">
        <i class="fas mt-0.5" :class="toastOk ? 'fa-check-circle' : 'fa-circle-exclamation'"></i><span x-text="toast"></span>
    </div>

    {{-- Log pengiriman --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center gap-2">
            <i class="fas fa-clock-rotate-left text-gray-400"></i>
            <h3 class="font-semibold text-gray-800 text-sm">Riwayat Pengiriman Terakhir</h3>
        </div>
        @if ($logs->isEmpty())
            <p class="px-5 py-6 text-center text-xs text-gray-400">Belum ada pengiriman.</p>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead class="bg-gray-50 text-gray-500">
                    <tr>
                        <th class="px-4 py-2 text-left font-medium">Waktu</th>
                        <th class="px-4 py-2 text-left font-medium">Saluran</th>
                        <th class="px-4 py-2 text-left font-medium">Event</th>
                        <th class="px-4 py-2 text-left font-medium">Status</th>
                        <th class="px-4 py-2 text-left font-medium">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @foreach ($logs as $l)
                    <tr>
                        <td class="px-4 py-2 whitespace-nowrap text-gray-500">{{ $l->created_at ? \Illuminate\Support\Carbon::parse($l->created_at)->format('d/m H:i') : '-' }}</td>
                        <td class="px-4 py-2">{{ $channelNames[$l->channel_id] ?? '-' }}</td>
                        <td class="px-4 py-2">{{ $catalog[$l->event]['label'] ?? $l->event }}</td>
                        <td class="px-4 py-2">
                            @php $st = $l->status; @endphp
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $st === 'sent' ? 'bg-green-100 text-green-700' : ($st === 'failed' ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-500') }}">
                                {{ $st === 'sent' ? 'Terkirim' : ($st === 'failed' ? 'Gagal' : 'Dilewati') }}
                            </span>
                        </td>
                        <td class="px-4 py-2 text-gray-500 max-w-xs truncate" title="{{ $l->error ?: $l->message }}">{{ \Illuminate\Support\Str::limit($l->error ?: $l->message, 90) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

    {{-- Modal tambah / edit --}}
    <div x-show="modal" x-cloak class="fixed inset-0 z-50 bg-black/60 flex items-start sm:items-center justify-center p-4 overflow-y-auto" @keydown.escape.window="modal=false">
        <div class="bg-white rounded-2xl w-full max-w-2xl shadow-2xl my-6" @click.outside="modal=false">
            <form method="POST" :action="form.id ? form.update_url : @js(route('reseller.notif-groups.store'))" novalidate>
                @csrf
                <template x-if="form.id"><input type="hidden" name="_method" value="PUT"></template>

                <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100 bg-purple-50 rounded-t-2xl">
                    <h3 class="font-semibold text-sm text-gray-800" x-text="form.id ? 'Edit Saluran' : 'Tambah Saluran'"></h3>
                    <button type="button" @click="modal=false" class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
                </div>

                <div class="p-5 space-y-4 max-h-[70vh] overflow-y-auto">
                    <div class="grid sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Nama Saluran <span class="text-red-500">*</span></label>
                            <input type="text" name="name" x-model="form.name" required maxlength="100" placeholder="Grup Teknisi Area A"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Jenis</label>
                            <select name="type" x-model="form.type" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                                <option value="telegram">Grup Telegram</option>
                                <option value="whatsapp_group" x-bind:disabled="!waOk && form.type !== 'whatsapp_group'">Grup WhatsApp{{ $wa['ok'] ? '' : ' (tidak tersedia)' }}</option>
                            </select>
                        </div>
                    </div>

                    {{-- Telegram --}}
                    <div x-show="form.type === 'telegram'" class="space-y-3 border border-sky-100 bg-sky-50/40 rounded-xl p-4">
                        <div class="text-[11px] text-sky-800 leading-relaxed">
                            <i class="fas fa-circle-info mr-1"></i>Buat bot lewat <strong>@BotFather</strong>, salin token-nya, tambahkan bot ke grup, kirim satu pesan apa saja di grup, lalu klik <strong>Deteksi Chat ID</strong>.
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Bot Token <span class="text-red-500" x-show="!form.has_token">*</span></label>
                            <input type="password" name="bot_token" x-model="form.bot_token" autocomplete="off"
                                   :placeholder="form.has_token ? 'Tersimpan — kosongkan bila tidak diganti' : '123456789:AA...'"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                        </div>
                        <div class="grid sm:grid-cols-3 gap-3 items-end">
                            <div class="sm:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Chat ID Grup <span class="text-red-500">*</span></label>
                                <input type="text" name="chat_id" x-model="form.chat_id" placeholder="-1001234567890"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                            </div>
                            <button type="button" @click="detect()" :disabled="detecting"
                                    class="px-3 py-2 text-xs bg-sky-600 text-white rounded-lg hover:bg-sky-700 disabled:opacity-50">
                                <i class="fas" :class="detecting ? 'fa-spinner animate-spin' : 'fa-magnifying-glass'"></i> Deteksi Chat ID
                            </button>
                        </div>
                        <template x-if="chats.length">
                            <div class="space-y-1">
                                <p class="text-[11px] text-gray-500">Pilih chat yang terdeteksi<span x-show="botName" x-text="' (bot @' + botName + ')'"></span>:</p>
                                <template x-for="ch in chats" :key="ch.id">
                                    <button type="button" @click="form.chat_id = String(ch.id)"
                                            class="w-full text-left px-3 py-2 text-xs rounded-lg border hover:bg-white"
                                            :class="String(form.chat_id) === String(ch.id) ? 'border-sky-500 bg-white' : 'border-gray-200'">
                                        <span class="font-semibold" x-text="ch.title || '(tanpa nama)'"></span>
                                        <span class="text-gray-400" x-text="' · ' + (ch.type || '') + ' · ' + ch.id"></span>
                                    </button>
                                </template>
                            </div>
                        </template>
                        <p x-show="detectMsg" x-text="detectMsg" class="text-[11px] text-amber-700"></p>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">ID Topik <span class="text-gray-400 font-normal">(opsional, grup forum)</span></label>
                            <input type="number" name="thread_id" x-model="form.thread_id" min="1"
                                   class="w-full sm:w-48 px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                        </div>
                    </div>

                    {{-- WhatsApp --}}
                    <div x-show="form.type === 'whatsapp_group'" x-cloak class="space-y-3 border border-green-100 bg-green-50/40 rounded-xl p-4">
                        @if ($wa['ok'])
                        <div class="text-[11px] text-green-800 leading-relaxed">
                            <i class="fas fa-circle-info mr-1"></i>Dikirim lewat gateway WhatsApp Anda sendiri ({{ $wa['provider'] }}). Nomor gateway harus sudah menjadi anggota grup.
                        </div>
                        @else
                        <div class="text-[11px] text-amber-700"><i class="fas fa-triangle-exclamation mr-1"></i>{{ $wa['reason'] }}</div>
                        @endif
                        <div class="grid sm:grid-cols-3 gap-3 items-end">
                            <div class="sm:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">ID Grup WhatsApp <span class="text-red-500">*</span></label>
                                <input type="text" name="group_jid" x-model="form.group_jid" placeholder="1203630xxxxxxxx@g.us"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                            </div>
                            <button type="button" @click="loadGroups()" :disabled="loadingGroups || !waOk"
                                    class="px-3 py-2 text-xs bg-green-600 text-white rounded-lg hover:bg-green-700 disabled:opacity-50">
                                <i class="fas" :class="loadingGroups ? 'fa-spinner animate-spin' : 'fa-list'"></i> Ambil Daftar Grup
                            </button>
                        </div>
                        <input type="hidden" name="group_name" :value="form.group_name">
                        <template x-if="groups.length">
                            <div class="space-y-1 max-h-48 overflow-y-auto">
                                <template x-for="g in groups" :key="g.id">
                                    <button type="button" @click="form.group_jid = g.id; form.group_name = g.name || ''"
                                            class="w-full text-left px-3 py-2 text-xs rounded-lg border hover:bg-white"
                                            :class="form.group_jid === g.id ? 'border-green-500 bg-white' : 'border-gray-200'">
                                        <span class="font-semibold" x-text="g.name || '(tanpa nama)'"></span>
                                        <span class="text-gray-400" x-text="(g.participants ? ' · ' + g.participants + ' anggota' : '') + ' · ' + g.id"></span>
                                    </button>
                                </template>
                            </div>
                        </template>
                        <p x-show="groupMsg" x-text="groupMsg" class="text-[11px] text-amber-700"></p>
                    </div>

                    {{-- Event --}}
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Event yang Dikirim <span class="text-red-500">*</span></label>
                        <div class="grid sm:grid-cols-2 gap-1.5">
                            @foreach ($catalog as $key => $meta)
                            <label class="flex items-center gap-2 px-3 py-2 border border-gray-200 rounded-lg text-xs cursor-pointer hover:bg-gray-50">
                                <input type="checkbox" name="events[]" value="{{ $key }}" x-model="form.events" class="rounded text-purple-600">
                                <span>{{ $meta['label'] ?? $key }}</span>
                            </label>
                            @endforeach
                        </div>
                        <p class="text-[11px] text-gray-400 mt-1">Hanya tiket milik Anda yang dikirim ke saluran ini.</p>
                    </div>

                    {{-- Filter --}}
                    <div class="grid sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Jenis Tiket <span class="text-gray-400 font-normal">(kosong = semua)</span></label>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($ticketTypes as $k => $lbl)
                                <label class="inline-flex items-center gap-1.5 px-2.5 py-1.5 border border-gray-200 rounded-lg text-xs cursor-pointer">
                                    <input type="checkbox" name="ticket_types[]" value="{{ $k }}" x-model="form.ticket_types" class="rounded text-purple-600"> {{ $lbl }}
                                </label>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Prioritas <span class="text-gray-400 font-normal">(kosong = semua)</span></label>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($priorities as $k => $lbl)
                                <label class="inline-flex items-center gap-1.5 px-2.5 py-1.5 border border-gray-200 rounded-lg text-xs cursor-pointer">
                                    <input type="checkbox" name="priorities[]" value="{{ $k }}" x-model="form.priorities" class="rounded text-purple-600"> {{ $lbl }}
                                </label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="grid sm:grid-cols-3 gap-3">
                        <div x-show="form.events.includes('ticket.overdue')">
                            <label class="block text-sm font-medium text-gray-700 mb-1">Batas Overdue (jam)</label>
                            <input type="number" name="overdue_hours" x-model="form.overdue_hours" min="1" max="720"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                        </div>
                        <label class="flex items-center gap-2 text-sm text-gray-700 sm:pt-6">
                            <input type="hidden" name="include_link" value="0">
                            <input type="checkbox" name="include_link" value="1" x-model="form.include_link" class="rounded text-purple-600"> Sertakan link tiket
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700 sm:pt-6">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="rounded text-purple-600"> Aktif
                        </label>
                    </div>

                    {{-- Template kustom --}}
                    <div class="border border-gray-200 rounded-xl" x-data="{ openTpl: false }">
                        <button type="button" @click="openTpl = !openTpl" class="w-full flex items-center justify-between px-4 py-2.5 text-sm font-medium text-gray-700">
                            <span><i class="fas fa-file-lines mr-1 text-gray-400"></i> Template Pesan Kustom <span class="text-gray-400 font-normal text-xs">(opsional)</span></span>
                            <i class="fas fa-chevron-down text-xs text-gray-400" :class="openTpl && 'rotate-180'"></i>
                        </button>
                        <div x-show="openTpl" x-cloak class="px-4 pb-4 space-y-3">
                            <p class="text-[11px] text-gray-500">Kosongkan untuk memakai template bawaan. Variabel ditulis seperti <code>{nomor_tiket}</code>.</p>
                            @foreach ($catalog as $key => $meta)
                            <div x-show="form.events.includes(@js($key))">
                                <label class="block text-xs font-semibold text-gray-700 mb-1">{{ $meta['label'] ?? $key }}</label>
                                <textarea name="templates[{{ $key }}]" x-model="form.templates[@js($key)]" rows="3"
                                          placeholder="{{ $defaultTpl[$key] ?? '' }}"
                                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs font-mono"></textarea>
                                @if (!empty($meta['vars']))
                                <p class="text-[10px] text-gray-400 mt-0.5">Variabel: @foreach ((array) $meta['vars'] as $v)<code>{{ '{' . $v . '}' }}</code>@if (!$loop->last), @endif @endforeach</p>
                                @endif
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 px-5 py-3 border-t border-gray-100">
                    <button type="button" @click="modal=false" class="px-4 py-2 text-sm text-gray-600 bg-gray-100 rounded-lg hover:bg-gray-200">Batal</button>
                    <button class="px-4 py-2 bg-purple-600 text-white text-sm font-medium rounded-lg hover:bg-purple-700">
                        <i class="fas fa-save mr-1"></i> Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function notifGroups() {
    const channels = @js($channelsJs);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const blank = () => ({
        id: null, name: '', type: 'telegram', has_token: false, bot_token: '', chat_id: '', thread_id: '',
        group_jid: '', group_name: '', events: ['ticket.created', 'ticket.assigned', 'ticket.resolved'].filter(e => @js(array_keys($catalog)).includes(e)),
        ticket_types: [], priorities: [], overdue_hours: 24, include_link: true, is_active: true, templates: {}, update_url: ''
    });
    return {
        modal: false, form: blank(), waOk: @js((bool) $wa['ok']),
        chats: [], botName: '', detecting: false, detectMsg: '',
        groups: [], loadingGroups: false, groupMsg: '',
        testing: null, toast: '', toastOk: true,
        init() {
            @if ($errors->any())
            const old = @js(\Illuminate\Support\Arr::except((array) old(), ['bot_token', '_token', '_method']));
            const oldId = @js(session('notif_edit_id'));
            const base = oldId ? (channels.find(x => x.id === oldId) || {}) : {};
            this.form = Object.assign(blank(), JSON.parse(JSON.stringify(base)), {
                name: old.name ?? base.name ?? '', type: old.type || base.type || 'telegram', bot_token: '',
                chat_id: old.chat_id ?? base.chat_id ?? '', thread_id: old.thread_id ?? '', group_jid: old.group_jid ?? '',
                group_name: old.group_name ?? '', events: old.events || [], ticket_types: old.ticket_types || [],
                priorities: old.priorities || [], overdue_hours: old.overdue_hours || 24,
                include_link: old.include_link !== '0', is_active: old.is_active !== '0',
                templates: (old.templates && !Array.isArray(old.templates)) ? old.templates : {},
            });
            this.modal = true;
            @endif
        },
        resetHelpers() { this.chats = []; this.botName = ''; this.detectMsg = ''; this.groups = []; this.groupMsg = ''; },
        openCreate() { this.form = blank(); this.resetHelpers(); this.modal = true; },
        openEdit(id) {
            const c = channels.find(x => x.id === id); if (!c) return;
            this.form = Object.assign(blank(), JSON.parse(JSON.stringify(c)), { bot_token: '' });
            if (!this.form.templates || Array.isArray(this.form.templates)) this.form.templates = {};
            this.resetHelpers(); this.modal = true;
        },
        async detect() {
            this.detecting = true; this.detectMsg = ''; this.chats = [];
            try {
                const res = await fetch(@js(route('reseller.notif-groups.telegram-detect')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ bot_token: this.form.bot_token || null, channel_id: this.form.bot_token ? null : this.form.id }),
                });
                const j = await res.json();
                if (!j.ok) { this.detectMsg = j.error || j.message || 'Gagal mendeteksi chat.'; return; }
                this.botName = j.bot || '';
                this.chats = (j.chats || []).filter(c => c.type !== 'private');
                if (!this.chats.length) this.detectMsg = 'Belum ada grup terdeteksi. Pastikan bot sudah ditambahkan ke grup lalu kirim satu pesan di grup, kemudian coba lagi.';
                else if (this.chats.length === 1) this.form.chat_id = String(this.chats[0].id);
            } catch (e) { this.detectMsg = 'Gagal menghubungi server.'; }
            finally { this.detecting = false; }
        },
        async loadGroups() {
            this.loadingGroups = true; this.groupMsg = ''; this.groups = [];
            try {
                const res = await fetch(@js(route('reseller.notif-groups.wa-groups')), { headers: { 'Accept': 'application/json' } });
                const j = await res.json();
                if (!j.ok) { this.groupMsg = j.error || 'Gagal mengambil daftar grup.'; return; }
                this.groups = j.groups || [];
                if (!this.groups.length) this.groupMsg = 'Tidak ada grup. Pastikan nomor gateway sudah masuk ke grup.';
            } catch (e) { this.groupMsg = 'Gagal menghubungi server.'; }
            finally { this.loadingGroups = false; }
        },
        async sendTest(id, url) {
            this.testing = id; this.toast = '';
            try {
                const res = await fetch(url, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
                const j = await res.json();
                this.toastOk = !!j.ok; this.toast = j.message || (j.ok ? 'Terkirim.' : 'Gagal.');
            } catch (e) { this.toastOk = false; this.toast = 'Gagal menghubungi server.'; }
            finally { this.testing = null; setTimeout(() => this.toast = '', 8000); }
        },
    };
}
</script>
@endsection
