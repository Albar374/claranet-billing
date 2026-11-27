{{-- AKUN INDUK: tagihan gabungan (cetak admin & tampilan publik bertanda tangan). Butuh $group, $statement, $banks, $public. --}}
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $t = $statement['totals'];
    $company = setting('company_name', config('app.name'));
    $statusLabel = ['paid' => 'Lunas', 'partial' => 'Sebagian', 'unpaid' => 'Belum bayar', 'overdue' => 'Terlambat', 'temporarily_off' => 'Cuti'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Tagihan Gabungan {{ $group->name }} — {{ $statement['period_label'] }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #1f2937; margin: 0; background: #f3f4f6; font-size: 13px; }
        .page { max-width: 820px; margin: 24px auto; background: #fff; padding: 32px; border-radius: 8px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        .muted { color: #6b7280; }
        .row { display: flex; justify-content: space-between; gap: 24px; flex-wrap: wrap; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { padding: 8px 6px; border-bottom: 1px solid #e5e7eb; text-align: left; vertical-align: top; }
        th { background: #f9fafb; font-size: 11px; text-transform: uppercase; color: #6b7280; }
        .r { text-align: right; white-space: nowrap; }
        .tot td { font-weight: bold; border-bottom: none; }
        .badge { display: inline-block; padding: 1px 8px; border-radius: 9999px; font-size: 11px; background: #fee2e2; color: #b91c1c; }
        .badge.paid { background: #dcfce7; color: #15803d; }
        .box { margin-top: 20px; padding: 12px 14px; background: #f9fafb; border-radius: 6px; }
        .btn { display: inline-block; padding: 8px 14px; background: #2563eb; color: #fff; border-radius: 6px; text-decoration: none; border: 0; cursor: pointer; font-size: 13px; }
        @media print { body { background: #fff; } .page { margin: 0; padding: 0; max-width: none; } .noprint { display: none; } }
    </style>
</head>
<body>
<div class="page">
    <div class="noprint" style="text-align:right;margin-bottom:12px">
        <button class="btn" onclick="window.print()">Cetak</button>
    </div>
    <div class="row">
        <div>
            <h1>{{ $company }}</h1>
            <div class="muted">{{ setting('company_address', '') }}</div>
            <div class="muted">{{ setting('company_phone', '') }}</div>
        </div>
        <div style="text-align:right">
            <h1>TAGIHAN GABUNGAN</h1>
            <div>Periode <b>{{ $statement['period_label'] }}</b></div>
            <div class="muted">Dicetak {{ now()->format('d/m/Y H:i') }}</div>
        </div>
    </div>

    <div class="box">
        <b>Kepada:</b> {{ $group->name }}<br>
        @if($group->pic_name) PIC: {{ $group->pic_name }}<br>@endif
        @if($group->address) {{ $group->address }}<br>@endif
        @if($group->npwp) NPWP: {{ $group->npwp }}@endif
    </div>

    <table>
        <thead>
            <tr><th>#</th><th>Layanan</th><th>No. Invoice</th><th>Periode</th><th class="r">Tagihan</th><th class="r">Sisa</th><th>Status</th></tr>
        </thead>
        <tbody>
            @php $no = 0; @endphp
            @foreach($statement['rows'] as $r)
                @continue(!$r['invoice'])
                @php $no++; @endphp
                <tr>
                    <td>{{ $no }}</td>
                    <td>{{ $r['customer']->name }}<br><span class="muted">{{ $r['customer']->customer_id }}</span></td>
                    <td>{{ $r['invoice']->invoice_number }}</td>
                    <td>{{ $r['invoice']->periodLabel() }}</td>
                    <td class="r">{{ $rp($r['total']) }}</td>
                    <td class="r">{{ $rp($r['remaining']) }}</td>
                    <td><span class="badge {{ $r['is_paid'] ? 'paid' : '' }}">{{ $statusLabel[$r['invoice']->status] ?? $r['invoice']->status }}</span></td>
                </tr>
            @endforeach
            @if($no === 0)
                <tr><td colspan="7" class="muted" style="text-align:center;padding:24px">Belum ada invoice untuk periode ini.</td></tr>
            @endif
            <tr class="tot"><td colspan="4" class="r">Total tagihan</td><td class="r">{{ $rp($t['total']) }}</td><td></td><td></td></tr>
            <tr class="tot"><td colspan="4" class="r">Sudah dibayar</td><td class="r">{{ $rp($t['paid']) }}</td><td></td><td></td></tr>
            <tr class="tot"><td colspan="4" class="r">TOTAL YANG HARUS DIBAYAR</td><td class="r" style="font-size:15px">{{ $rp($t['remaining']) }}</td><td></td><td></td></tr>
        </tbody>
    </table>

    @if($t['remaining'] > 0)
    <div class="box">
        <b>Pembayaran</b> — bayar sekaligus (satu kali transfer) untuk semua layanan di atas:
        @if(count($banks))
            <ul style="margin:6px 0 0 18px;padding:0">
                @foreach($banks as $b)<li>{{ $b }}</li>@endforeach
            </ul>
        @else
            <div class="muted">Hubungi kami untuk informasi pembayaran.</div>
        @endif
        <div class="muted" style="margin-top:6px">Mohon cantumkan nama akun induk <b>{{ $group->name }}</b> pada keterangan transfer dan kirim bukti pembayaran ke kami.</div>
    </div>
    @endif
</div>
</body>
</html>
