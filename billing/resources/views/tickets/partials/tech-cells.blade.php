{{--
    Dua sel tabel untuk mode "Technical" di daftar tiket pemasangan:
    username PPPoE + redaman (rx_power) ONU, keduanya dari database.

    Dipakai oleh tickets/installation.blade.php (tiket aktif) dan
    reports/installation.blade.php (tiket selesai).

    Variabel:
      $techData  array{pppoe:?string, rx:?float, olt:?string, port:?string}|null
                 — satu baris dari TicketController::ticketTechInfo()
      $pad       string kelas padding sel, supaya cocok dengan tabel pemanggil
      $ticketRx  ?float redaman input teknisi (tickets.technician_rx), opsional

    Ambang warna redaman disamakan dengan kolom Signal di customers/index.blade.php
    agar pembacaan teknisi konsisten antar halaman.
--}}
@php
    $pad = $pad ?? 'px-4 py-1.5';
    $rx  = $techData['rx'] ?? null;

    if ($rx === null)   { $sigCls = 'bg-gray-100 text-gray-400';   $sigTxt = '—'; }
    elseif ($rx >= -24) { $sigCls = 'bg-green-100 text-green-700'; $sigTxt = number_format($rx, 1) . ' dBm'; }
    elseif ($rx >= -26) { $sigCls = 'bg-amber-100 text-amber-700'; $sigTxt = number_format($rx, 1) . ' dBm'; }
    elseif ($rx >= -28) { $sigCls = 'bg-orange-100 text-orange-700'; $sigTxt = number_format($rx, 1) . ' dBm'; }
    else                { $sigCls = 'bg-red-100 text-red-700';     $sigTxt = number_format($rx, 1) . ' dBm'; }
@endphp
<td x-show="$store.display.appMode === 'technical'" x-cloak class="{{ $pad }}">
    @if($techData && $techData['pppoe'])
        <div class="text-[11px] font-mono font-semibold text-gray-700">{{ $techData['pppoe'] }}</div>
    @else
        <span class="text-xs text-gray-300">—</span>
    @endif
</td>
<td x-show="$store.display.appMode === 'technical'" x-cloak class="{{ $pad }}">
    <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-semibold rounded-full font-mono {{ $sigCls }}">{{ $sigTxt }}</span>
    @if($techData && $techData['olt'])
        <div class="text-[10px] text-gray-400 mt-0.5">{{ $techData['olt'] }} · Port {{ $techData['port'] }}</div>
    @endif
    @if(($ticketRx ?? null) !== null)
        <div class="text-[10px] text-amber-700 mt-0.5" title="Redaman yang diinput teknisi saat pemasangan">
            <i class="fas fa-user-gear text-[9px]"></i> Teknisi: {{ number_format($ticketRx, 2) }} dBm
        </div>
    @endif
</td>
