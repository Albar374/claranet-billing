@extends('layouts.reseller-portal')
@section('title', 'Tautan Telegram')
@section('header', 'Tautan Telegram Pelanggan & Teknisi')

@section('content')
@php
    $botUser  = (string) ($cfg['username'] ?? '');
    $hasToken = trim((string) ($cfg['token'] ?? '')) !== '';
    $custOpts = $customers->map(fn ($c) => ['id' => $c->id, 'label' => trim(($c->customer_id ? $c->customer_id . ' — ' : '') . $c->name)])->values();
    $tekOpts  = $teknisi->map(fn ($u) => ['id' => $u->id, 'label' => $u->name])->values();
@endphp
<div class="max-w-4xl space-y-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Tautan Telegram</h1>
        <p class="text-gray-500 text-sm mt-1">Bagikan link tautan ke pelanggan atau teknisi. Setelah mereka membuka link dan menekan <strong>Start</strong> di bot{{ $botUser !== '' ? ' @' . $botUser : '' }}, notifikasi akan dikirim ke Telegram mereka.</p>
    </div>

    {{-- Navigasi halaman Telegram --}}
    <div class="flex flex-wrap gap-2 text-sm">
        <a href="{{ route('reseller.telegram') }}" class="px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-50"><i class="fas fa-gear mr-1"></i>Konfigurasi</a>
        <a href="{{ route('reseller.telegram.templates') }}" class="px-3 py-1.5 rounded-lg bg-white border border-gray-200 text-gray-700 hover:bg-gray-50"><i class="fas fa-message mr-1"></i>Template Pesan</a>
        <a href="{{ route('reseller.telegram.links') }}" class="px-3 py-1.5 rounded-lg bg-sky-600 text-white"><i class="fas fa-link mr-1"></i>Tautan Pelanggan &amp; Teknisi</a>
    </div>

    @if (!$hasToken || $botUser === '')
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-sm text-amber-800 flex items-start gap-2">
        <i class="fas fa-triangle-exclamation text-amber-500 mt-0.5"></i>
        <div>Bot Telegram belum dipasang. <a href="{{ route('reseller.telegram') }}" class="underline font-medium">Isi token bot</a> terlebih dahulu agar link tautan bisa dibuat.</div>
    </div>
    @elseif (empty($cfg['enabled']))
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-800 flex items-start gap-2">
        <i class="fas fa-circle-info text-amber-500 mt-0.5"></i>
        <div>Telegram bot sedang <strong>nonaktif</strong>. Tautan tetap bisa dibuat, tetapi notifikasi baru dikirim setelah bot diaktifkan di halaman Konfigurasi.</div>
    </div>
    @endif

    {{-- Generator link --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5"
         x-data="{
            type: @js($gen['type'] ?? 'customer'),
            q: '',
            id: @js(isset($gen['id']) ? (string) $gen['id'] : ''),
            opts: { customer: @js($custOpts), teknisi: @js($tekOpts) },
            get filtered() {
                const q = this.q.trim().toLowerCase();
                const list = this.opts[this.type] || [];
                return (q ? list.filter(o => o.label.toLowerCase().includes(q)) : list).slice(0, 300);
            }
         }">
        <div class="flex items-center gap-3 mb-3">
            <div class="w-10 h-10 rounded-xl bg-sky-100 text-sky-600 flex items-center justify-center"><i class="fas fa-qrcode"></i></div>
            <div>
                <h3 class="font-semibold text-gray-800">Buat Link Tautan</h3>
                <p class="text-xs text-gray-500">Pilih pelanggan atau teknisi, lalu bagikan link / QR-nya.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('reseller.telegram.links') }}" class="grid grid-cols-1 sm:grid-cols-[10rem_1fr_auto] gap-2 items-end">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Untuk</label>
                <select name="type" x-model="type" @change="id = ''" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="customer">Pelanggan</option>
                    <option value="teknisi">Teknisi</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Cari &amp; pilih</label>
                <input type="text" x-model="q" placeholder="Ketik nama / ID pelanggan..." class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm mb-1">
                <select name="id" x-model="id" required class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white">
                    <option value="">— Pilih —</option>
                    <template x-for="o in filtered" :key="type + o.id">
                        <option :value="String(o.id)" x-text="o.label" :selected="String(o.id) === id"></option>
                    </template>
                </select>
            </div>
            <button class="px-4 py-2 bg-sky-600 text-white text-sm font-medium rounded-lg hover:bg-sky-700 disabled:opacity-50" :disabled="!id">
                <i class="fas fa-link mr-1"></i> Buat Link
            </button>
        </form>

        @if ($gen)
        <div class="mt-4 pt-4 border-t border-gray-100">
            <div class="flex flex-wrap items-center gap-2 mb-2">
                <span class="text-sm font-semibold text-gray-800">{{ $gen['name'] }}</span>
                @if ($gen['code']) <span class="text-xs text-gray-500 font-mono">{{ $gen['code'] }}</span> @endif
                <span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-gray-100 text-gray-600">{{ $gen['type'] === 'teknisi' ? 'Teknisi' : 'Pelanggan' }}</span>
                @if ($gen['linked'])
                <span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-green-100 text-green-700"><i class="fas fa-check mr-0.5"></i>Sudah tertaut{{ $gen['linked']->username ? ' (@' . $gen['linked']->username . ')' : '' }}</span>
                @else
                <span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-amber-100 text-amber-700">Belum tertaut</span>
                @endif
            </div>

            @if ($gen['url'])
            @php
                $shareText = "Halo {$gen['name']}, aktifkan notifikasi Telegram dari {$r->name} dengan membuka link berikut lalu tekan Start:\n{$gen['url']}";
            @endphp
            <div class="flex flex-col sm:flex-row gap-4" x-data="{ copied: false }">
                <div id="tg-link-qr" class="shrink-0 w-[168px] h-[168px] bg-white border border-gray-200 rounded-lg p-1 flex items-center justify-center"></div>
                <div class="flex-1 min-w-0 space-y-2">
                    <div class="flex gap-2">
                        <input type="text" readonly value="{{ $gen['url'] }}" id="tg-link-url"
                               class="flex-1 min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono bg-gray-50">
                        <button type="button" class="px-3 py-2 text-sm bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200"
                                @click="navigator.clipboard.writeText(@js($gen['url'])).then(() => { copied = true; setTimeout(() => copied = false, 2000) }).catch(() => { const el = document.getElementById('tg-link-url'); el.select(); document.execCommand('copy'); copied = true; setTimeout(() => copied = false, 2000) })">
                            <i class="fas" :class="copied ? 'fa-check text-green-600' : 'fa-copy'"></i>
                            <span x-text="copied ? 'Tersalin' : 'Salin'"></span>
                        </button>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ $gen['url'] }}" target="_blank" rel="noopener" class="px-3 py-2 text-sm bg-sky-600 text-white rounded-lg hover:bg-sky-700"><i class="fab fa-telegram mr-1"></i>Buka di Telegram</a>
                        @if ($gen['phone'])
                        <a href="https://wa.me/{{ $gen['phone'] }}?text={{ rawurlencode($shareText) }}" target="_blank" rel="noopener" class="px-3 py-2 text-sm bg-green-600 text-white rounded-lg hover:bg-green-700"><i class="fab fa-whatsapp mr-1"></i>Kirim via WhatsApp</a>
                        @endif
                    </div>
                    <p class="text-[11px] text-gray-500 leading-relaxed">Penerima membuka link (atau memindai QR) lalu menekan <strong>Start</strong>. Status berubah menjadi tertaut setelah sinkronisasi (otomatis tiap menit, atau klik Sinkronkan di bawah). Link ini khusus untuk {{ $gen['name'] }} — jangan dibagikan ke orang lain.</p>
                </div>
            </div>
            <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
            <script>
                (function () {
                    try {
                        new QRCode(document.getElementById('tg-link-qr'), {
                            text: @js($gen['url']), width: 156, height: 156, correctLevel: QRCode.CorrectLevel.M,
                        });
                    } catch (e) { /* QR opsional — link tetap bisa disalin */ }
                })();
            </script>
            @else
            <p class="text-sm text-amber-700">Link belum bisa dibuat karena bot belum terpasang.</p>
            @endif
        </div>
        @endif
    </div>

    {{-- Daftar tertaut --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 bg-gray-50 flex items-center justify-between gap-2">
            <h3 class="font-semibold text-sm text-gray-800"><i class="fas fa-users mr-2 text-sky-500"></i>Telegram Tertaut ({{ $links->count() }})</h3>
            @if ($hasToken)
            <form method="POST" action="{{ route('reseller.telegram.sync') }}">
                @csrf
                <button class="px-3 py-1.5 text-xs bg-white border border-gray-200 text-gray-700 rounded-lg hover:bg-gray-100">
                    <i class="fas fa-rotate mr-1"></i> Sinkronkan
                </button>
            </form>
            @endif
        </div>
        @if ($links->isEmpty())
        <p class="p-5 text-sm text-gray-500">Belum ada pelanggan atau teknisi yang menautkan Telegram.</p>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-xs text-gray-500 bg-gray-50">
                    <tr>
                        <th class="text-left px-4 py-2 font-medium">Nama</th>
                        <th class="text-left px-4 py-2 font-medium">Jenis</th>
                        <th class="text-left px-4 py-2 font-medium">Akun Telegram</th>
                        <th class="text-left px-4 py-2 font-medium">Ditautkan</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($links as $l)
                    @php $nm = $names[$l->id] ?? ['name' => '-', 'sub' => null, 'missing' => true]; @endphp
                    <tr>
                        <td class="px-4 py-2">
                            <p class="font-medium text-gray-800">{{ $nm['name'] }}</p>
                            @if ($nm['sub']) <p class="text-[11px] text-gray-500">{{ $nm['sub'] }}</p> @endif
                            @if ($nm['missing']) <p class="text-[11px] text-red-500">Data tidak ditemukan</p> @endif
                        </td>
                        <td class="px-4 py-2 text-xs">{{ $l->linkable_type === 'teknisi' ? 'Teknisi' : 'Pelanggan' }}</td>
                        <td class="px-4 py-2 text-xs">
                            {{ $l->first_name ?: '-' }}
                            @if ($l->username) <span class="text-sky-600">{{ '@' . $l->username }}</span> @endif
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-500">{{ $l->linked_at ? \Illuminate\Support\Carbon::parse($l->linked_at)->format('d/m/Y H:i') : '-' }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap">
                            <form method="POST" action="{{ route('reseller.telegram.test') }}" class="inline">
                                @csrf
                                <input type="hidden" name="link_id" value="{{ $l->id }}">
                                <button class="px-2 py-1 text-xs text-sky-700 hover:bg-sky-50 rounded" title="Kirim pesan tes"><i class="fas fa-paper-plane"></i></button>
                            </form>
                            <form method="POST" action="{{ route('reseller.telegram.unlink', $l->id) }}" class="inline"
                                  onsubmit="return confirm('Hapus tautan Telegram {{ e(addslashes($nm['name'])) }}? Notifikasi Telegram tidak akan dikirim lagi.')">
                                @csrf
                                <button class="px-2 py-1 text-xs text-red-600 hover:bg-red-50 rounded" title="Hapus tautan"><i class="fas fa-link-slash"></i></button>
                            </form>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
</div>
@endsection
