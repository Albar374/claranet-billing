@php
    $wsCfg   = \App\Support\Features\WaSafe\WaSafe::config();
    $wsReady = \App\Support\Features\WaSafe\WaSafe::ready();
    $wsToday = $wsReady ? \App\Support\Features\WaSafe\WaSafeBroadcast::sentToday() : 0;
    $wsActive = $wsReady
        ? \App\Models\WaBroadcast::whereIn('status', ['queued', 'running', 'paused'])->orderBy('id')->first()
        : null;
    $wsState = $wsActive ? \App\Support\Features\WaSafe\WaSafeBroadcast::stateText($wsActive, $wsCfg, $wsToday) : null;
    $wsFields = [
        'wa_safe_delay_min' => ['Jeda min (detik)', $wsCfg['delay_min']],
        'wa_safe_delay_max' => ['Jeda maks (detik)', $wsCfg['delay_max']],
        'wa_safe_batch_size' => ['Pesan per batch', $wsCfg['batch_size']],
        'wa_safe_min_replies' => ['Minimal balasan per batch', $wsCfg['min_replies']],
        'wa_safe_reply_timeout_min' => ['Batas tunggu balasan (menit, 0 = tanpa batas)', $wsCfg['reply_timeout_min']],
        'wa_safe_daily_cap' => ['Maks pesan per hari', $wsCfg['daily_cap']],
    ];
    $wsPct   = $wsCfg['daily_cap'] > 0 ? min(100, round($wsToday / $wsCfg['daily_cap'] * 100)) : 0;
@endphp
<div class="bg-white rounded-2xl border {{ $wsCfg['enabled'] ? 'border-green-300' : 'border-gray-200' }} shadow-sm overflow-hidden" x-data="{detail:false}" id="wa-safe-mode">
    <div class="px-6 py-4 flex items-start justify-between gap-4 flex-wrap">
        <div class="flex items-start gap-3 min-w-0">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center {{ $wsCfg['enabled'] ? 'bg-green-100' : 'bg-gray-100' }}">
                <i class="fas fa-shield-alt {{ $wsCfg['enabled'] ? 'text-green-600' : 'text-gray-400' }}"></i>
            </div>
            <div class="min-w-0">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2 flex-wrap">
                    Mode Aman Broadcast
                    @if($wsCfg['enabled'])
                        <span class="text-xs px-2 py-0.5 rounded-full bg-green-100 text-green-700 font-medium">AKTIF</span>
                    @else
                        <span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-500 font-medium">NONAKTIF</span>
                    @endif
                </h3>
                <p class="text-xs text-gray-500 mt-0.5">
                    Anti-blokir untuk broadcast massal via gateway tidak resmi (WA Lokal/Baileys, Fonnte, Wablas, dll.):
                    simpan kontak, jeda acak {{ $wsCfg['delay_min'] }}–{{ $wsCfg['delay_max'] }} detik, teks acak,
                    tiap {{ $wsCfg['batch_size'] }} pesan menunggu {{ $wsCfg['min_replies'] }} balasan, maks {{ $wsCfg['daily_cap'] }} pesan/hari.
                    Notifikasi transaksional (OTP, invoice, pembayaran, tiket) &amp; Qiscus/WhatsApp Business tidak terpengaruh.
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('whatsapp.safe.queue') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white text-gray-700 text-sm font-medium rounded-xl border border-gray-200 hover:bg-gray-50">
                <i class="fas fa-stream"></i> Antrian Broadcast
            </a>
            @if($wsCfg['enabled'])
                <form method="POST" action="{{ route('whatsapp.safe.disable') }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-600 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
                        <i class="fas fa-power-off"></i> Matikan Mode Aman
                    </button>
                </form>
            @else
                <form method="POST" action="{{ route('whatsapp.safe.enable') }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700">
                        <i class="fas fa-shield-alt"></i> Aktifkan Mode Aman
                    </button>
                </form>
            @endif
        </div>
    </div>

    <div class="px-6 pb-4 grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="p-3 rounded-xl border border-gray-100 bg-gray-50">
            <p class="text-xs text-gray-500">Terkirim hari ini</p>
            <p class="text-lg font-bold text-gray-800">{{ $wsToday }} <span class="text-sm font-normal text-gray-400">/ {{ $wsCfg['daily_cap'] }}</span></p>
            <div class="h-1.5 bg-gray-200 rounded-full mt-1 overflow-hidden"><div class="h-full {{ $wsPct >= 100 ? 'bg-red-500' : 'bg-green-500' }}" style="width: {{ $wsPct }}%"></div></div>
        </div>
        <div class="p-3 rounded-xl border border-gray-100 bg-gray-50 sm:col-span-2">
            <p class="text-xs text-gray-500">Antrian aktif</p>
            @if($wsActive)
                <p class="text-sm font-semibold text-gray-800 truncate">
                    <a href="{{ route('whatsapp.safe.show', $wsActive->id) }}" class="hover:underline">{{ $wsActive->title ?: 'Broadcast #' . $wsActive->id }}</a>
                    <span class="font-normal text-gray-500">— {{ $wsActive->sent }}/{{ $wsActive->total }} terkirim, {{ $wsActive->replied }} balasan</span>
                </p>
                <p class="text-xs text-gray-600 mt-0.5">{{ $wsState }}</p>
            @elseif(!$wsReady)
                <p class="text-sm text-amber-600">Tabel antrian belum tersedia (migrasi belum dijalankan).</p>
            @else
                <p class="text-sm text-gray-400">Tidak ada broadcast dalam antrian.</p>
            @endif
        </div>
    </div>

    <div class="border-t border-gray-100">
        <button type="button" @click="detail=!detail" class="w-full px-6 py-2.5 flex items-center justify-between text-sm text-gray-600 hover:bg-gray-50">
            <span><i class="fas fa-sliders-h mr-1.5"></i> Atur detail</span>
            <i class="fas fa-chevron-down text-gray-400 text-xs transition-transform" :class="detail ? 'rotate-180' : ''"></i>
        </button>
        <div x-show="detail" x-cloak x-transition class="px-6 pb-5">
            <form method="POST" action="{{ route('whatsapp.safe.settings') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    @foreach($wsFields as $wsKey => $wsMeta)
                    <label class="block">
                        <span class="text-xs font-medium text-gray-600">{{ $wsMeta[0] }}</span>
                        <input type="number" name="{{ $wsKey }}" value="{{ old($wsKey, $wsMeta[1]) }}" min="0" required
                               class="mt-1 w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                    </label>
                    @endforeach
                </div>
                <label class="block">
                    <span class="text-xs font-medium text-gray-600">Ajakan membalas (ditambahkan di akhir setiap pesan broadcast; kosongkan untuk tidak menambah)</span>
                    <input type="text" name="wa_safe_reply_cta" value="{{ old('wa_safe_reply_cta', $wsCfg['reply_cta']) }}" maxlength="300"
                           class="mt-1 w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                </label>
                <label class="flex items-start gap-2">
                    <input type="hidden" name="wa_safe_save_contact" value="0">
                    <input type="checkbox" name="wa_safe_save_contact" value="1" {{ $wsCfg['save_contact'] ? 'checked' : '' }}
                           class="mt-0.5 w-4 h-4 text-green-600 rounded border-gray-300 focus:ring-green-500">
                    <span class="text-sm text-gray-700">Simpan nomor penerima sebagai kontak di WA pengirim sebelum tiap batch
                        <span class="block text-xs text-gray-500">Otomatis bila gateway lokal mendukung; cadangan andal: <a href="{{ route('whatsapp.safe.vcf') }}" class="text-green-700 underline">Unduh Kontak (.vcf)</a> lalu impor di HP pengirim.</span>
                    </span>
                </label>
                <div class="text-xs text-gray-500 bg-gray-50 border border-gray-100 rounded-lg p-3 leading-relaxed">
                    <b>Teks acak (spintax):</b> tulis pilihan kata dalam kurung kurawal dipisah garis tegak, mis.
                    <code>{Halo|Hai|Selamat siang} {nama}, {jaringan|layanan} kami sedang {perbaikan|pemeliharaan}.</code>
                    Setiap penerima mendapat kombinasi acak; boleh bersarang (<code>{Halo|{Hai|Hi}}</code>).
                    <code>{nama}</code> diganti nama pelanggan. Di akhir pesan otomatis ditambah ajakan membalas &amp; karakter tak terlihat sehingga tidak ada dua pesan yang identik.
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="inline-flex items-center gap-2 px-5 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700">
                        <i class="fas fa-save"></i> Simpan Detail
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
