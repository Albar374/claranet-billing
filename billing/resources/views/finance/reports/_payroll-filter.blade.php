{{-- Filter laporan gaji turunan (PPh 21 / BPJS): rentang bulan, departemen, status periode. --}}
<form method="GET" action="{{ url()->current() }}" class="flex flex-wrap items-center gap-2 print:hidden">
    <label class="text-sm text-gray-500">Periode</label>
    <input type="month" name="from" value="{{ $from }}" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
    <span class="text-gray-400 text-sm">s/d</span>
    <input type="month" name="to" value="{{ $to }}" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
    <select name="department_id" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
        <option value="">Semua Departemen</option>
        @foreach($departments as $dep)
        <option value="{{ $dep->id }}" @selected((int) $deptId === (int) $dep->id)>{{ $dep->name }}</option>
        @endforeach
    </select>
    <select name="status" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
        <option value="">Disetujui &amp; Dibayar</option>
        <option value="PAID" @selected($status === 'PAID')>Dibayar saja</option>
        <option value="APPROVED" @selected($status === 'APPROVED')>Disetujui (belum dibayar)</option>
    </select>
    <button class="px-3 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i></button>
    @if(request()->hasAny(['from', 'to', 'department_id', 'status']))
    <a href="{{ url()->current() }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Reset</a>
    @endif
</form>
