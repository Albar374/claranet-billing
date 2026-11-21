<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { font-size: 9px; color: #1f2937; margin: 0; }
    h1 { font-size: 15px; margin: 0 0 2px; }
    .sub { font-size: 9px; color: #6b7280; margin-bottom: 10px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #cbd5e1; padding: 3px 5px; }
    th { background: #4338CA; color: #fff; font-size: 8px; text-align: left; }
    td { font-size: 8px; }
    .c { text-align: center; }
    .r { text-align: right; }
    .mono { font-family: DejaVu Sans Mono, monospace; }
    .muted { color: #9ca3af; }
    .good { color: #059669; }
    .fair { color: #0d9488; }
    .poor { color: #d97706; font-weight: bold; }
    .critical { color: #dc2626; font-weight: bold; }
    .off { color: #9ca3af; }
</style>
</head>
<body>
    <h1>Monitoring ONU / ONT</h1>
    <div class="sub">
        Filter: {{ $label ?: 'Semua ONU' }} &nbsp;·&nbsp; Total: {{ number_format($onus->count(), 0, ',', '.') }} ONU
        &nbsp;·&nbsp; Dicetak: {{ $generatedAt->format('d M Y H:i') }}
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:3%">No</th>
                <th style="width:11%">OLT</th>
                <th style="width:8%">Port</th>
                <th style="width:13%">Serial</th>
                <th style="width:14%">Nama ONU</th>
                <th style="width:10%">MAC</th>
                <th class="c" style="width:5%">Jenis</th>
                <th class="r" style="width:6%">TX PON</th>
                <th class="c" style="width:6%">Status</th>
                <th class="r" style="width:5%">RX</th>
                <th class="r" style="width:6%">LOSS dB</th>
                <th class="c" style="width:6%">Sinyal</th>
                <th style="width:12%">Pelanggan</th>
                <th style="width:8%">Zona</th>
                <th style="width:7%">Sync</th>
            </tr>
        </thead>
        <tbody>
            @php
                $qLabel = ['good'=>'Baik','fair'=>'Cukup','poor'=>'Kurang','critical'=>'Kritis','unknown'=>'-'];
            @endphp
            @forelse($onus as $i => $onu)
                @php
                    $isGpon = strcasecmp($onu->olt_brand ?? '', 'hsgq') !== 0; $rxq = $onu->rx_quality;
                    $lossDb = ($onu->tx_pon !== null && $onu->rx_power !== null) ? ($onu->tx_pon - $onu->rx_power) : null;
                    $lossCls = $lossDb === null ? 'muted' : ($lossDb <= 25 ? 'good' : ($lossDb <= 28 ? 'fair' : ($lossDb <= 30 ? 'poor' : 'critical')));
                @endphp
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ $onu->olt_name ?: 'OLT tidak ada' }}</td>
                    <td class="mono">{{ $onu->port }}:{{ $onu->onu_id }}</td>
                    <td class="mono">{{ $onu->serial_number ?: '—' }}</td>
                    <td>{{ $onu->onu_name ?: ($onu->clean_description ?: '—') }}</td>
                    <td class="mono">{{ $onu->mac_address ?: '—' }}</td>
                    <td class="c">{{ $isGpon ? 'GPON' : 'HSGQ' }}</td>
                    <td class="r">{{ $onu->tx_pon !== null ? number_format($onu->tx_pon, 3) : '—' }}</td>
                    <td class="c {{ $onu->status === 'offline' ? 'off' : '' }}">{{ ucfirst($onu->status ?: '—') }}</td>
                    <td class="r">{{ $onu->rx_power !== null ? number_format($onu->rx_power, 2) : '—' }}</td>
                    <td class="r {{ $lossCls }}">{{ $lossDb !== null ? number_format($lossDb, 2) : '—' }}</td>
                    <td class="c {{ $rxq }}">{{ $qLabel[$rxq] ?? '—' }}</td>
                    <td>{{ ($onu->relationLoaded('customer') ? $onu->customer?->name : null) ?? '—' }}</td>
                    <td>{{ ($onu->relationLoaded('customer') ? $onu->customer?->zone?->name : null) ?? '—' }}</td>
                    <td>{{ $onu->last_synced_at ? \Carbon\Carbon::parse($onu->last_synced_at)->format('d/m/y H:i') : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="15" class="c muted" style="padding:16px">Tidak ada data ONU untuk filter ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
