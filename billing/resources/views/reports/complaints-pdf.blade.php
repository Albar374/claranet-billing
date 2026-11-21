<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Laporan Gangguan</title>
<style>
    @page { size: A4 landscape; margin: 1cm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #333; }
    h1 { font-size: 16px; margin: 0 0 4px; color: #1f2937; }
    .subtitle { font-size: 10px; color: #6b7280; margin: 0 0 12px; }
    .meta { font-size: 9px; color: #9ca3af; margin-bottom: 10px; }
    .grid { width: 100%; }
    .grid td { vertical-align: top; padding: 0 5px; }
    table.data { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    table.data th, table.data td { padding: 4px 6px; border: 1px solid #e5e7eb; }
    table.data th { background: #f3f4f6; text-align: left; font-weight: 600; color: #374151; font-size: 9px; }
    table.data td.num { text-align: right; font-family: monospace; }
    .section-title { font-size: 11px; font-weight: bold; margin: 12px 0 6px; color: #1f2937;
        padding-bottom: 3px; border-bottom: 2px solid #3b82f6; }
    .kpi { display: inline-block; width: 23%; padding: 8px; border: 1px solid #e5e7eb;
        border-radius: 6px; margin-right: 1%; box-sizing: border-box; }
    .kpi-label { font-size: 8px; color: #6b7280; text-transform: uppercase; }
    .kpi-val { font-size: 14px; font-weight: bold; color: #1f2937; margin-top: 2px; }
    .footer { font-size: 8px; color: #9ca3af; text-align: center; margin-top: 12px; border-top: 1px solid #e5e7eb; padding-top: 5px; }
    .color-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; vertical-align: middle; margin-right: 4px; }
</style>
</head>
<body>

<h1>Laporan Gangguan</h1>
<p class="subtitle">Periode: {{ \Carbon\Carbon::parse($dateFrom)->locale('id')->isoFormat('D MMM YYYY') }} &mdash; {{ \Carbon\Carbon::parse($dateTo)->locale('id')->isoFormat('D MMM YYYY') }}</p>
<p class="meta">Dicetak: {{ $generatedAt->locale('id')->isoFormat('D MMMM YYYY HH:mm') }}</p>

{{-- KPI --}}
<div style="margin-bottom: 14px;">
    <div class="kpi">
        <div class="kpi-label">Total Tiket</div>
        <div class="kpi-val">{{ number_format($totalTickets) }}</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Selesai / Ditutup</div>
        <div class="kpi-val" style="color: #059669;">{{ number_format($resolvedTickets) }}</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Belum Selesai</div>
        <div class="kpi-val" style="color: #d97706;">{{ number_format($openTickets) }}</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">Rata-rata Penyelesaian</div>
        <div class="kpi-val" style="color: #7c3aed;">{{ $avgResolutionHours }} jam</div>
    </div>
</div>

{{-- Per Jenis Gangguan --}}
<p class="section-title">Per Jenis Gangguan</p>
<table class="data">
    <thead>
        <tr>
            <th>Jenis Gangguan</th>
            <th class="num">Total</th>
            <th class="num">Selesai</th>
            <th class="num">Belum</th>
            <th class="num">% Selesai</th>
            <th class="num">Avg Penyelesaian (jam)</th>
        </tr>
    </thead>
    <tbody>
        @forelse($byComplaintType as $row)
        <tr>
            <td><span class="color-dot" style="background:{{ $row['color'] }}"></span>{{ $row['name'] }}</td>
            <td class="num">{{ number_format($row['total']) }}</td>
            <td class="num">{{ number_format($row['resolved']) }}</td>
            <td class="num">{{ number_format($row['open']) }}</td>
            <td class="num">{{ $row['total'] > 0 ? round($row['resolved'] / $row['total'] * 100, 1) : 0 }}%</td>
            <td class="num">{{ $row['avg_hours'] !== null ? $row['avg_hours'] : '—' }}</td>
        </tr>
        @empty
        <tr><td colspan="6" style="text-align:center;color:#9ca3af">Tidak ada data.</td></tr>
        @endforelse
    </tbody>
</table>

{{-- Per Zona --}}
<p class="section-title">Per Zona</p>
<table class="data">
    <thead>
        <tr>
            <th>Zona</th>
            <th class="num">Total</th>
            <th class="num">Selesai</th>
            <th class="num">Belum</th>
            <th class="num">% Selesai</th>
        </tr>
    </thead>
    <tbody>
        @forelse($byZone as $row)
        <tr>
            <td>{{ $row->name }}</td>
            <td class="num">{{ number_format($row->total) }}</td>
            <td class="num">{{ number_format($row->resolved) }}</td>
            <td class="num">{{ number_format($row->open) }}</td>
            <td class="num">{{ $row->total > 0 ? round($row->resolved / $row->total * 100, 1) : 0 }}%</td>
        </tr>
        @empty
        <tr><td colspan="5" style="text-align:center;color:#9ca3af">Tidak ada data.</td></tr>
        @endforelse
    </tbody>
</table>

<table class="grid">
    <tr>
        {{-- Per Status --}}
        <td style="width: 33%;">
            <p class="section-title">Per Status</p>
            <table class="data">
                <thead><tr><th>Status</th><th class="num">Total</th></tr></thead>
                <tbody>
                    @php $statusLabels = ['open' => 'Open', 'in_progress' => 'Dikerjakan', 'resolved' => 'Selesai', 'closed' => 'Ditutup', 'cancelled' => 'Dibatalkan']; @endphp
                    @forelse($byStatus as $row)
                    <tr>
                        <td>{{ $statusLabels[$row->status] ?? ucfirst($row->status) }}</td>
                        <td class="num">{{ number_format($row->total) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="2" style="text-align:center;color:#9ca3af">—</td></tr>
                    @endforelse
                </tbody>
            </table>
        </td>
        {{-- Per Prioritas --}}
        <td style="width: 33%;">
            <p class="section-title">Per Prioritas</p>
            <table class="data">
                <thead><tr><th>Prioritas</th><th class="num">Total</th></tr></thead>
                <tbody>
                    @php $priorityLabels = ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi', 'critical' => 'Kritis']; @endphp
                    @forelse($byPriority as $row)
                    <tr>
                        <td>{{ $priorityLabels[$row->priority] ?? ucfirst($row->priority ?? '-') }}</td>
                        <td class="num">{{ number_format($row->total) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="2" style="text-align:center;color:#9ca3af">—</td></tr>
                    @endforelse
                </tbody>
            </table>
        </td>
        {{-- Top Teknisi --}}
        <td style="width: 34%;">
            <p class="section-title">Top 10 Teknisi</p>
            <table class="data">
                <thead><tr><th>Teknisi</th><th class="num">Total</th><th class="num">Selesai</th></tr></thead>
                <tbody>
                    @forelse($byTechnician as $row)
                    <tr>
                        <td>{{ $row->name }}</td>
                        <td class="num">{{ number_format($row->total) }}</td>
                        <td class="num">{{ number_format($row->resolved) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="3" style="text-align:center;color:#9ca3af">—</td></tr>
                    @endforelse
                </tbody>
            </table>
        </td>
    </tr>
</table>

<p class="footer">Laporan ini di-generate otomatis oleh sistem billing.</p>
</body>
</html>
