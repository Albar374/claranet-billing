@php $navCur = $current ?? ''; @endphp
<div class="flex flex-wrap gap-2">
    @foreach([
        ['sla.index', 'board', 'fa-gauge-high', 'Papan SLA'],
        ['sla.policies', 'policies', 'fa-list-check', 'Kebijakan'],
        ['sla.report', 'report', 'fa-chart-column', 'Laporan Kepatuhan'],
    ] as [$r, $k, $icon, $label])
    <a href="{{ route($r) }}"
       class="inline-flex items-center gap-2 px-3 py-2 text-sm rounded-xl border {{ $navCur === $k ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50' }}">
        <i class="fas {{ $icon }}"></i> {{ $label }}
    </a>
    @endforeach
</div>
