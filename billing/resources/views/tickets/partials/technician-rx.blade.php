{{--
    Redaman teknisi (dBm) pada tiket pemasangan — diisi teknisi dari portalnya, bisa
    dilengkapi/dikoreksi admin di sini. Dipakai Laporan Pelanggan Baru (kolom
    "Redaman Teknisi"). Param: $ticket
--}}
@if($ticket->type === 'pemasangan')
@php
    $tRx = $ticket->technician_rx;
    $tRxCls = $tRx === null ? 'bg-gray-100 text-gray-500'
        : ($tRx >= -24 ? 'bg-green-100 text-green-700' : ($tRx >= -26 ? 'bg-amber-100 text-amber-700'
        : ($tRx >= -28 ? 'bg-orange-100 text-orange-700' : 'bg-red-100 text-red-700')));
    $tRxBy = $ticket->technician_rx_by ? \App\Models\User::find($ticket->technician_rx_by)?->name : null;
@endphp
<div class="bg-white rounded-xl border border-gray-100 shadow-sm">
    <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between gap-2">
        <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-signal mr-2 text-amber-500"></i>Redaman Teknisi</h3>
        @if($tRx !== null)
            <span class="px-2 py-0.5 rounded text-xs font-mono font-semibold {{ $tRxCls }}">{{ number_format($tRx, 2) }} dBm</span>
        @endif
    </div>
    <div class="px-5 py-4">
        <form method="POST" action="{{ route('installation-tickets.rx', $ticket) }}" class="flex items-center gap-2">
            @csrf
            @method('PUT')
            <input type="text" name="technician_rx" inputmode="decimal" autocomplete="off" pattern="-?\d+([.,]\d+)?"
                   oninput="let v=this.value.replace(/,/g,'.').replace(/[^0-9.]/g,'');const i=v.indexOf('.');if(i>-1)v=v.slice(0,i+1)+v.slice(i+1).replace(/\./g,'');this.value=v?'-'+v:''"
                   value="{{ old('technician_rx', $tRx) }}" placeholder="cth: 19.50 (minus otomatis)"
                   class="flex-1 min-w-0 px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-amber-400">
            <button type="submit" class="shrink-0 px-3 py-2 bg-amber-500 text-white text-sm font-medium rounded-lg hover:bg-amber-600">
                <i class="fas fa-floppy-disk mr-1"></i>Simpan
            </button>
        </form>
        @error('technician_rx')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        <p class="text-[11px] text-gray-400 mt-1.5">
            @if($tRx !== null)
                Diisi {{ $tRxBy ?: 'pengguna' }} · {{ $ticket->technician_rx_at?->locale('id')->isoFormat('D MMM YYYY, HH:mm') }}.
                Kosongkan lalu simpan untuk menghapus.
            @else
                Belum diisi teknisi. Nilai negatif dari power meter / ONT saat pemasangan.
            @endif
        </p>
    </div>
</div>
@endif
