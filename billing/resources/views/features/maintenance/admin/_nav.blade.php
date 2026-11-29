@php $navCur = $current ?? ''; @endphp
<div class="flex flex-wrap gap-2">
    @foreach([
        ['maintenance.index', 'dashboard', 'fa-gauge-high', 'Ringkasan', []],
        ['maintenance.plans', 'plans', 'fa-list-check', 'Rencana', []],
        ['maintenance.tasks', 'tasks', 'fa-clipboard-list', 'Tugas', []],
        ['maintenance.tasks', 'calendar', 'fa-calendar-days', 'Kalender', ['view' => 'calendar']],
    ] as [$r, $k, $icon, $label, $params])
    <a href="{{ route($r, $params) }}"
       class="inline-flex items-center gap-2 px-3 py-2 text-sm rounded-xl border {{ $navCur === $k ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50' }}">
        <i class="fas {{ $icon }}"></i> {{ $label }}
    </a>
    @endforeach
</div>
