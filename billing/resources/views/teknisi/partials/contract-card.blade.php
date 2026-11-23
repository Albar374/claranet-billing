{{--
    Kartu "Kontrak Berlangganan" di detail tiket pemasangan portal teknisi (INTEGRASI LAPANGAN).
    Tampil hanya bila fitur kontrak aktif (Contract::enabled) dan pelanggan sudah dibuat (aktivasi).
    Variabel: $ticket, $companyQuery (opsional, "?c=b" untuk tiket DB B).
--}}
@php
    $kCard = ($ticket->type === 'pemasangan'
        && class_exists(\App\Support\Features\FieldIntegration::class)
        && \Illuminate\Support\Facades\Route::has('teknisi.tickets.contract.send'))
        ? \App\Support\Features\FieldIntegration::contractCard($ticket->customer)
        : null;
    $kTone = [
        'success' => 'bg-green-100 text-green-700',
        'warning' => 'bg-amber-100 text-amber-700',
        'danger'  => 'bg-red-100 text-red-700',
        'neutral' => 'bg-gray-100 text-gray-600',
    ];
@endphp
@if ($kCard)
<div class="bg-white rounded-xl border border-gray-100 shadow-sm" id="kontrak-berlangganan">
    <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between gap-2 flex-wrap">
        <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-file-signature mr-2 text-indigo-500"></i>Kontrak Berlangganan</h3>
        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium {{ $kTone[$kCard['tone']] ?? $kTone['neutral'] }}">{{ $kCard['label'] }}</span>
    </div>
    <div class="px-5 py-4 space-y-3">
        <div class="text-xs text-gray-500 space-y-0.5">
            @if ($kCard['number'])
            <div>No. Kontrak: <span class="font-mono font-semibold text-gray-700">{{ $kCard['number'] }}</span></div>
            @endif
            @if ($kCard['signed'])
            <div>Ditandatangani {{ $kCard['signed_at'] ? \Illuminate\Support\Carbon::parse($kCard['signed_at'])->format('d M Y, H:i') : '' }}</div>
            @elseif (!$kCard['contract'] || $kCard['status'] === 'void')
            <div>Belum ada kontrak aktif. Minta pelanggan menandatangani langsung di HP Anda, atau kirim link via WhatsApp.</div>
            @else
            <div>Kontrak menunggu tanda tangan pelanggan.</div>
            @endif
        </div>

        @if ($kCard['signed'])
            @if ($kCard['pdf_url'])
            <a href="{{ $kCard['pdf_url'] }}" target="_blank" rel="noopener"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-gray-100 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-200 transition-colors">
                <i class="fas fa-file-pdf text-red-500"></i> Lihat PDF Kontrak
            </a>
            @endif
        @else
        <div class="flex items-center gap-2 flex-wrap">
            @if ($kCard['sign_url'])
            <a href="{{ $kCard['sign_url'] }}" target="_blank" rel="noopener"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-indigo-600 text-white text-xs font-medium rounded-lg hover:bg-indigo-700 transition-colors">
                <i class="fas fa-pen-nib"></i> Tanda tangan sekarang
            </a>
            @else
            {{-- Belum ada kontrak terbuka: buat dulu (tanpa WA) lalu buka halaman tanda tangan di tab baru. --}}
            <form method="POST" action="{{ route('teknisi.tickets.contract.open', $ticket->id) . ($companyQuery ?? '') }}" target="_blank">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-1.5 px-3 py-2 bg-indigo-600 text-white text-xs font-medium rounded-lg hover:bg-indigo-700 transition-colors">
                    <i class="fas fa-pen-nib"></i> Tanda tangan sekarang
                </button>
            </form>
            @endif
            <form method="POST" action="{{ route('teknisi.tickets.contract.send', $ticket->id) . ($companyQuery ?? '') }}"
                  onsubmit="return confirm('Kirim link tanda tangan kontrak ke WhatsApp pelanggan?')">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-1.5 px-3 py-2 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700 transition-colors">
                    <i class="fab fa-whatsapp"></i> Kirim link via WA
                </button>
            </form>
        </div>
        @endif
    </div>
</div>
@endif
