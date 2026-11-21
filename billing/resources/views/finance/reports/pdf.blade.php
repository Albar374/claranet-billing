<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
    * { box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #111; margin: 0; }
    h1 { font-size: 17px; margin: 0; }
    .sub { color: #666; font-size: 11px; margin: 2px 0 14px; }
    .heading { font-weight: bold; font-size: 12px; margin: 10px 0 4px; color: #1f2937; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    th, td { border: 1px solid #ddd; padding: 5px 8px; vertical-align: top; }
    th { background: #f3f4f6; text-align: left; font-size: 10px; text-transform: uppercase; color: #374151; }
    td.r, th.r { text-align: right; }
    tr.section td { background: #eef2ff; font-weight: bold; text-transform: uppercase; font-size: 10px; }
    tr.total td { background: #f9fafb; font-weight: bold; }
    tr.grand td { background: #e0e7ff; font-weight: bold; font-size: 12px; }
    .foot { color: #9ca3af; font-size: 9px; margin-top: 12px; }
</style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <div class="sub">{{ $subtitle }}</div>

    @foreach($tables as $t)
        @if(!empty($t['heading']))<div class="heading">{{ $t['heading'] }}</div>@endif
        <table>
            @if(!empty($t['headings']))
            <thead>
                <tr>
                    @foreach($t['headings'] as $i => $h)
                    <th class="{{ ($t['align'][$i] ?? '') === 'r' ? 'r' : '' }}">{{ $h }}</th>
                    @endforeach
                </tr>
            </thead>
            @endif
            <tbody>
                @forelse($t['rows'] as $row)
                <tr class="{{ $row['class'] ?? '' }}">
                    @foreach($row['cells'] as $i => $c)
                    <td class="{{ ($t['align'][$i] ?? '') === 'r' ? 'r' : '' }}">{{ $c }}</td>
                    @endforeach
                </tr>
                @empty
                <tr><td colspan="{{ count($t['headings'] ?? [1]) }}" style="text-align:center;color:#9ca3af">Tidak ada data.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endforeach

    <div class="foot">Dicetak {{ now()->format('d/m/Y H:i') }} · {{ config('app.name') }}</div>
</body>
</html>
