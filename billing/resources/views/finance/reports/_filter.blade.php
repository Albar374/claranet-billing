{{-- Filter rentang tanggal untuk laporan finance. Submit GET ke route yang sama. --}}
<form method="GET" action="{{ url()->current() }}" class="flex items-center gap-2">
    <input type="date" name="from" value="{{ $from->toDateString() }}" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
    <span class="text-gray-400 text-sm">s/d</span>
    <input type="date" name="to" value="{{ $to->toDateString() }}" class="border border-gray-300 rounded-lg px-2 py-2 text-sm">
    <button class="px-3 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i></button>
</form>
