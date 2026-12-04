@extends('layouts.app')
@section('title', 'Kontrak Digital')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-file-signature mr-1"></i> Kontrak Digital</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $badge = [
        'draft'  => 'bg-gray-100 text-gray-600',
        'sent'   => 'bg-yellow-100 text-yellow-700',
        'signed' => 'bg-green-100 text-green-700',
        'void'   => 'bg-red-100 text-red-700',
    ];
@endphp
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Kontrak Digital</h1>
        <p class="text-gray-500 text-sm mt-1">Perjanjian berlangganan yang ditandatangani pelanggan secara elektronik lewat link (WhatsApp atau HP teknisi saat pemasangan).</p>
    </div>

    @include('features.contract.admin._tabs')

    @unless($settings['contract_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Kontrak Digital sedang <b>nonaktif</b> — kontrak tidak dibuat otomatis untuk pelanggan baru. Kontrak tetap bisa dibuat manual dari halaman ini.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Total Kontrak', number_format($summary['total']), 'text-gray-800'],
            ['Menunggu Tanda Tangan', number_format($summary['sent']), 'text-yellow-600'],
            ['Sudah Ditandatangani', number_format($summary['signed']) . ' (' . number_format($summary['signed_month']) . ' bulan ini)', 'text-green-600'],
            ['Dibatalkan', number_format($summary['void']), 'text-red-600'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    @if($canManage)
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Buat & kirim kontrak --}}
        <form method="POST" action="{{ route('contracts.store') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3"
              x-data="{ q: '', items: [], open: false, picked: '',
                async find() { if (this.q.length < 2) { this.items = []; return; }
                    const r = await fetch('{{ route('contracts.search') }}?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                    this.items = await r.json(); this.open = true; } }">
            @csrf
            <h2 class="font-semibold text-gray-800"><i class="fas fa-paper-plane text-blue-500 mr-1"></i> Buat & Kirim Kontrak</h2>
            <div class="relative">
                <label class="block text-sm font-medium text-gray-700 mb-1">Pelanggan</label>
                <input type="hidden" name="customer_id" :value="picked">
                <input type="text" x-model="q" @input.debounce.300ms="picked = ''; find()" @focus="open = true" @click.outside="open = false"
                       placeholder="Cari nama / ID / WA..." class="{{ $inp }}" autocomplete="off">
                <div x-show="open && items.length" x-cloak class="absolute z-30 mt-1 w-full bg-white border border-gray-200 rounded-xl shadow-lg max-h-64 overflow-y-auto">
                    <template x-for="it in items" :key="it.id">
                        <button type="button" @click="picked = it.id; q = it.label; open = false"
                                class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-blue-50" x-text="it.label"></button>
                    </template>
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Template</label>
                <select name="template_id" class="{{ $inp }} bg-white">
                    @foreach($templates as $t)
                    <option value="{{ $t->id }}" @selected($t->is_default)>{{ $t->name }}{{ $t->is_default ? ' (default)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <input type="hidden" name="send_wa" value="0">
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="send_wa" value="1" checked class="rounded mt-0.5"> Kirim link tanda tangan via WhatsApp
            </label>
            <p class="text-xs text-gray-400">Bila pelanggan sudah punya kontrak yang belum ditandatangani, link yang sama dikirim ulang.</p>
            <button type="submit" :disabled="!picked" @if($templates->isEmpty()) disabled @endif
                    class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 disabled:opacity-50">
                <i class="fas fa-file-signature"></i> Buat Kontrak
            </button>
        </form>

        {{-- Pengaturan --}}
        <form method="POST" action="{{ route('contracts.settings.update') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
            @csrf
            <h2 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan</h2>
            @foreach([
                'contract_enabled'   => 'Aktifkan Kontrak Digital',
                'contract_auto_send' => 'Buat & kirim kontrak otomatis saat pelanggan baru dibuat (pemasangan selesai / input manual / mitra)',
            ] as $key => $label)
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="{{ $key }}" value="1" @checked($settings[$key]) class="rounded mt-0.5"> {{ $label }}
            </label>
            @endforeach
            <details class="text-sm">
                <summary class="cursor-pointer text-blue-600 text-xs">Ubah pesan WhatsApp</summary>
                <div class="space-y-2 mt-2">
                    <label class="block text-xs font-medium text-gray-600">Permintaan tanda tangan <span class="text-gray-400">(kosong = default)</span></label>
                    <textarea name="contract_wa_sign_message" rows="4" class="{{ $inp }}" placeholder="{{ \App\Support\Features\Contract::DEFAULT_WA_SIGN }}">{{ $settings['contract_wa_sign_message'] }}</textarea>
                    <label class="block text-xs font-medium text-gray-600">Konfirmasi sudah ditandatangani <span class="text-gray-400">(kosong = default)</span></label>
                    <textarea name="contract_wa_signed_message" rows="4" class="{{ $inp }}" placeholder="{{ \App\Support\Features\Contract::DEFAULT_WA_SIGNED }}">{{ $settings['contract_wa_signed_message'] }}</textarea>
                    <p class="text-xs text-gray-400">Variabel: <code>{nama_pelanggan} {id_pelanggan} {nomor_kontrak} {link_kontrak} {link_pdf} {nama_isp} {tanggal_tanda_tangan}</code>. Saluran notifikasi: <code>contract_sign_request</code>, <code>contract_signed</code>.</p>
                </div>
            </details>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
                <i class="fas fa-save"></i> Simpan
            </button>
        </form>
    </div>
    @endif

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <form method="GET" class="flex flex-wrap gap-3">
            <div class="flex-1 min-w-[200px]">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nomor kontrak / nama / ID pelanggan / WA..."
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <select name="status" class="w-full sm:w-auto px-4 py-2.5 border border-gray-300 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="all" @selected($status === 'all')>Semua status</option>
                @foreach(\App\Models\CustomerContract::STATUSES as $k => $v)
                <option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>
                @endforeach
            </select>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
                <i class="fas fa-search"></i> Filter
            </button>
            <a href="{{ route('contracts.export', array_filter(['status' => $status, 'search' => request('search')], fn ($v) => $v !== null && $v !== '')) }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-300 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50" title="Ekspor daftar kontrak sesuai filter">
                <i class="fas fa-file-excel text-green-600"></i> Ekspor Excel
            </a>
        </form>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 text-sm text-gray-500">{{ $contracts->total() }} kontrak</div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Nomor</th>
                        <th class="px-5 py-3 text-left">Pelanggan</th>
                        <th class="px-5 py-3 text-center">Status</th>
                        <th class="px-5 py-3 text-left">Waktu</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($contracts as $k)
                    @php $link = \App\Support\Features\Contract::signUrl($k); @endphp
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-5 py-3">
                            <p class="font-mono text-xs font-semibold text-gray-800">{{ $k->number }}</p>
                            <p class="text-xs text-gray-400">{{ $k->creator?->name ? 'oleh ' . $k->creator->name : 'otomatis' }}</p>
                        </td>
                        <td class="px-5 py-3">
                            @if($k->customer)
                            <a href="{{ route('customers.show', $k->customer_id) }}" class="font-medium text-gray-800 hover:text-blue-600">{{ $k->customer->name }}</a>
                            <p class="text-xs text-gray-400">{{ $k->customer->customer_id }} · {{ $k->customer->whatsapp ?: '-' }}</p>
                            @else
                            <span class="text-gray-600">{{ $k->customer_name ?: '-' }}</span>
                            <p class="text-xs text-gray-400">{{ $k->customer_code ?: '-' }} · pelanggan terhapus</p>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-center">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $badge[$k->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $k->statusLabel() }}</span>
                            @if($k->isVoid() && $k->voided_reason)
                            <p class="text-[11px] text-gray-400 mt-1 max-w-[200px] mx-auto break-words">{{ $k->voided_reason }}</p>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-xs text-gray-600 whitespace-nowrap">
                            Dibuat {{ $k->created_at?->format('d/m/Y H:i') }}
                            @if($k->sent_at)<br>Dikirim {{ $k->sent_at->format('d/m/Y H:i') }}@endif
                            @if($k->signed_at)<br><span class="text-green-600 font-medium">TTD {{ $k->signed_at->format('d/m/Y H:i') }}</span> · {{ $k->signer_name }}@endif
                        </td>
                        <td class="px-5 py-3 text-right whitespace-nowrap" x-data="{ copied: false }">
                            <div class="inline-flex flex-wrap justify-end gap-1.5">
                                @if($k->isSignable())
                                <button type="button" title="Salin link tanda tangan"
                                        @click="navigator.clipboard.writeText(@js($link)); copied = true; setTimeout(() => copied = false, 1500)"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-gray-100 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-200">
                                    <i class="fas fa-copy"></i> <span x-text="copied ? 'Tersalin' : 'Link'"></span>
                                </button>
                                <a href="{{ $link }}" target="_blank" rel="noopener" title="Buka halaman tanda tangan"
                                   class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-gray-100 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-200">
                                    <i class="fas fa-arrow-up-right-from-square"></i>
                                </a>
                                @if($canManage)
                                <form method="POST" action="{{ route('contracts.resend', $k) }}">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-green-50 text-green-700 text-xs font-medium rounded-lg hover:bg-green-100">
                                        <i class="fab fa-whatsapp"></i> Kirim Ulang
                                    </button>
                                </form>
                                @endif
                                @endif
                                @if($k->isSigned())
                                <a href="{{ route('contracts.pdf', $k) }}" target="_blank"
                                   class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100">
                                    <i class="fas fa-file-pdf"></i> PDF
                                </a>
                                @endif
                                @if($canManage && !$k->isVoid())
                                <details class="relative inline-block text-left">
                                    <summary class="list-none cursor-pointer inline-flex items-center gap-1 px-2.5 py-1.5 bg-red-50 text-red-600 text-xs font-medium rounded-lg hover:bg-red-100">
                                        <i class="fas fa-ban"></i> Batalkan
                                    </summary>
                                    <form method="POST" action="{{ route('contracts.void', $k) }}"
                                          class="absolute right-0 z-20 mt-1 w-64 bg-white border border-gray-200 rounded-xl shadow-lg p-3 space-y-2 text-left whitespace-normal"
                                          onsubmit="return confirm('Batalkan kontrak ini? Link tanda tangan tidak akan bisa dipakai lagi.')">
                                        @csrf
                                        <textarea name="reason" rows="2" required maxlength="490" placeholder="Alasan pembatalan..."
                                                  class="w-full px-2 py-1.5 border border-gray-300 rounded-lg text-xs"></textarea>
                                        <button type="submit" class="w-full px-3 py-1.5 bg-red-600 text-white text-xs font-medium rounded-lg hover:bg-red-700">Batalkan Kontrak</button>
                                    </form>
                                </details>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-5 py-10 text-center text-gray-400">Belum ada kontrak{{ $status !== 'all' ? ' dengan status ini' : '' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($contracts->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $contracts->links() }}</div>
        @endif
    </div>
</div>
@endsection
