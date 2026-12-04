@php $navCur = $current ?? ''; @endphp
<div class="flex flex-wrap gap-2">
    @foreach([
        ['device-retrieval.index', 'tasks', 'fa-truck-ramp-box', 'Tugas Tarik', []],
        ['device-retrieval.report', 'outstanding', 'fa-hourglass-half', 'Belum Kembali', ['tab' => 'outstanding']],
        ['device-retrieval.report', 'lost', 'fa-circle-exclamation', 'Hilang', ['tab' => 'lost']],
        ['device-retrieval.report', 'refused', 'fa-hand', 'Pelanggan Menolak', ['tab' => 'refused']],
    ] as [$r, $k, $icon, $label, $params])
    <a href="{{ route($r, $params) }}"
       class="inline-flex items-center gap-2 px-3 py-2 text-sm rounded-xl border {{ $navCur === $k ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50' }}">
        <i class="fas {{ $icon }}"></i> {{ $label }}
    </a>
    @endforeach
    <a href="{{ route('device-retrieval.export') }}" class="inline-flex items-center gap-2 px-3 py-2 text-sm rounded-xl border bg-white text-green-700 border-green-200 hover:bg-green-50">
        <i class="fas fa-file-excel"></i> Ekspor Excel
    </a>
</div>
