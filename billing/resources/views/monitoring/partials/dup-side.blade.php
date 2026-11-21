{{-- Info pembayaran + aksi untuk satu sisi invoice double (A atau B).
     Var: $side (Invoice|null), $company ('a'|'b'), $payInfo (array|null: source/txn/paid_at). --}}
@if($side)
@php
    $__src = $payInfo['source'] ?? '-';
    $__map = [
        'webhook' => ['Webhook', 'bg-green-100 text-green-700', 'fa-bolt',        'Didorong & terverifikasi tanda tangan DOKU (paling valid)'],
        'polling' => ['Polling', 'bg-amber-100 text-amber-700', 'fa-rotate',      'Ditarik via checkStatus/callback/sync (status asli DOKU)'],
        'manual'  => ['Manual',  'bg-gray-100 text-gray-600',   'fa-hand',        'Bukan pembayaran DOKU (input manual)'],
        '-'       => ['Belum bayar', 'bg-gray-50 text-gray-400','fa-clock',       'Belum ada pembayaran'],
    ];
    [$__lbl, $__cls, $__ic, $__ttl] = $__map[$__src] ?? $__map['-'];
    $recheck = $recheck ?? null;
@endphp
<div class="mt-1 flex flex-col items-end gap-0.5">
    {{-- Hasil "Cek DOKU" (dari bulk-recheck / recheck) --}}
    @if($recheck)
    @php
        $__rc = [
            'paid'     => ($recheck['match'] ?? false)
                            ? ['DOKU: PAID ✓', 'bg-green-600 text-white', 'fa-circle-check', 'DOKU konfirmasi LUNAS & amount cocok = VALID']
                            : ['DOKU: PAID (amount beda)', 'bg-orange-500 text-white', 'fa-triangle-exclamation', 'DOKU lunas tapi amount beda dari total invoice — cek order/target'],
            'cash'     => ['Lunas (Cash/Transfer)', 'bg-green-100 text-green-700', 'fa-money-bill-wave', 'Dibayar via cash/transfer (non-DOKU) — sah, tidak dicek ke DOKU'],
            'unpaid'   => ['BELUM LUNAS',   'bg-red-600 text-white',     'fa-circle-xmark', 'Tidak ada / belum terbayar di DOKU perusahaan ini → belum lunas'],
            'error'    => ['DOKU: error',   'bg-red-100 text-red-700',   'fa-xmark',        'Gagal menghubungi DOKU'],
            'noconfig' => ['DOKU nonaktif', 'bg-red-100 text-red-700',   'fa-plug-circle-xmark', 'Kredensial DOKU perusahaan ini belum diatur/aktif'],
        ];
        // paid_diff (dari tabel) = PAID amount beda → pakai badge 'paid' dgn match=false.
        $__rstat = $recheck['status'] ?? 'unpaid';
        if ($__rstat === 'paid_diff') { $__rstat = 'paid'; $recheck['match'] = false; }
        $__row = $__rc[$__rstat] ?? $__rc['unpaid'];
        if ($__rstat === 'paid') {
            $__row = ($recheck['match'] ?? false) ? $__rc['paid'] : ['DOKU: PAID (amount beda)', 'bg-orange-500 text-white', 'fa-triangle-exclamation', 'DOKU lunas tapi amount beda dari total invoice'];
        }
        [$__rl, $__rcls, $__ric, $__rtt] = $__row;
    @endphp
    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-semibold {{ $__rcls }}" title="{{ $__rtt }}">
        <i class="fas {{ $__ric }} text-[9px]"></i> {{ $__rl }}
    </span>
    @if(!empty($recheck['applied']))
    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] bg-emerald-600 text-white" title="Pembayaran DOKU dicatat & status invoice diupdate menjadi lunas">
        <i class="fas fa-check-double text-[9px]"></i> Status diupdate LUNAS
    </span>
    @endif
    @if(!empty($recheck['checked_at']))
    <span class="text-[9px] text-gray-400" title="Waktu cek DOKU">dicek {{ \Carbon\Carbon::parse($recheck['checked_at'])->format('d M H:i') }}</span>
    @endif
    @endif
    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] {{ $__cls }}" title="{{ $__ttl }}">
        <i class="fas {{ $__ic }} text-[9px]"></i> {{ $__lbl }}
    </span>
    {{-- Metode pembayaran (kalau sudah lunas): Transfer / Cash / Titip Bayar / DOKU --}}
    @if(!empty($payInfo['method']))
    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] bg-slate-100 text-slate-700" title="Metode pembayaran">
        <i class="fas fa-money-check-dollar text-[9px]"></i> {{ $payInfo['method'] }}
    </span>
    @endif
    @if(!empty($payInfo['txn']))
    <span class="text-[10px] text-gray-400 font-mono truncate max-w-[150px]" title="TXN DOKU: {{ $payInfo['txn'] }}">#{{ $payInfo['txn'] }}</span>
    @endif
    @if(!empty($payInfo['paid_at']))
    <span class="text-[10px] text-gray-500" title="Tanggal & jam pembayaran">
        <i class="far fa-clock text-[9px] text-gray-400"></i> {{ \Carbon\Carbon::parse($payInfo['paid_at'])->format('d M Y H:i:s') }}
    </span>
    @endif
    {{-- Amount cocok? (nominal bayar vs total invoice) --}}
    @if(!empty($payInfo['amount']))
    @php $__amtMatch = abs(((float) $payInfo['amount']) - (float) $side->total_amount) < 1; @endphp
    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] {{ $__amtMatch ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}"
          title="Dibayar Rp {{ number_format((float) $payInfo['amount'], 0, ',', '.') }} vs total invoice Rp {{ number_format((float) $side->total_amount, 0, ',', '.') }}">
        <i class="fas {{ $__amtMatch ? 'fa-circle-check' : 'fa-triangle-exclamation' }} text-[9px]"></i> {{ $__amtMatch ? 'Amount cocok' : 'Amount beda' }}
    </span>
    @endif

    {{-- Aksi (fixed-position, anti-terpotong overflow tabel) --}}
    <div class="relative inline-block mt-1" x-data="{ open:false, top:0, right:0 }">
        <button type="button" title="Aksi invoice ini"
                @click.stop="const r=$el.getBoundingClientRect();top=r.bottom+4;right=window.innerWidth-r.right;open=!open"
                class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-[11px] bg-gray-100 text-gray-600 hover:bg-gray-200">
            <i class="fas fa-ellipsis-v"></i> Aksi
        </button>
        <div x-show="open" @click.outside="open=false" x-transition x-cloak
             :style="`position:fixed;top:${top}px;right:${right}px;z-index:9999;width:240px`"
             class="bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden text-left">
            <div class="px-3 py-2 bg-gray-50 border-b border-gray-100 text-[11px] text-gray-500">
                Perusahaan {{ strtoupper($company) }} · {{ $side->invoice_number }}
            </div>
            <button type="button"
                    @click="open=false; dupRecheck({{ $side->id }}, '{{ $company }}', '{{ $side->invoice_number }}')"
                    class="w-full flex items-center gap-2 px-3 py-2.5 text-sm text-gray-700 hover:bg-indigo-50">
                <i class="fas fa-magnifying-glass-dollar w-4 text-indigo-500"></i> Cek ulang ke DOKU
            </button>
            <div class="border-t border-gray-100"></div>
            <button type="button"
                    @click="open=false; dupRegen({{ $side->id }}, '{{ $company }}', 0, '{{ $side->invoice_number }}')"
                    class="w-full flex items-center gap-2 px-3 py-2.5 text-sm text-gray-700 hover:bg-blue-50">
                <i class="fas fa-rotate w-4 text-blue-500"></i> Buat Ulang (Simpan saja)
            </button>
            <button type="button"
                    @click="open=false; dupRegen({{ $side->id }}, '{{ $company }}', 1, '{{ $side->invoice_number }}')"
                    class="w-full flex items-center gap-2 px-3 py-2.5 text-sm text-gray-700 hover:bg-green-50">
                <i class="fab fa-whatsapp w-4 text-green-500"></i> Buat Ulang &amp; Kirim WA
            </button>
            <div class="border-t border-gray-100"></div>
            <button type="button"
                    @click="open=false; dupDelete({{ $side->id }}, '{{ $company }}', '{{ $side->invoice_number }}')"
                    class="w-full flex items-center gap-2 px-3 py-2.5 text-sm hover:bg-red-50" style="color:#dc2626">
                <i class="fas fa-trash w-4"></i> Hapus Invoice
            </button>
        </div>
    </div>
</div>
@endif
