@extends('layouts.app')

@section('title', 'Shift Kerja')

@section('content')
<div class="space-y-6" x-data="shiftModal()">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Shift Kerja</h1>
            <p class="text-sm text-gray-500 mt-1">Jam masuk/pulang, toleransi terlambat & pulang cepat, hari kerja</p>
        </div>
        <button @click="openCreate()" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
            <i class="fas fa-plus"></i> Tambah Shift
        </button>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Shift</th>
                        <th class="px-4 py-3 text-left">Jam Kerja</th>
                        <th class="px-4 py-3 text-left">Toleransi</th>
                        <th class="px-4 py-3 text-left">Hari Kerja</th>
                        <th class="px-4 py-3 text-right">Karyawan</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($shifts as $s)
                    <tr class="hover:bg-gray-50 {{ $s->is_active ? '' : 'opacity-60' }}">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-800">{{ $s->name }} @unless($s->is_active)<span class="text-[10px] text-gray-400">(nonaktif)</span>@endunless</p>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $s->type === 'NIGHT' ? 'bg-indigo-100 text-indigo-700' : ($s->type === 'FLEX' ? 'bg-gray-100 text-gray-600' : 'bg-amber-100 text-amber-700') }}">{{ $s->type_label }}</span>
                        </td>
                        <td class="px-4 py-3 font-medium text-gray-800 tabular-nums">{{ $s->start_time }} – {{ $s->end_time }} @if($s->isOvernight())<span class="text-[11px] text-indigo-600">(+1 hari)</span>@endif</td>
                        <td class="px-4 py-3 text-xs text-gray-600">Telat &gt; {{ $s->grace_period_minutes }} mnt<br>Pulang cepat &gt; {{ $s->early_leave_tolerance_minutes }} mnt</td>
                        <td class="px-4 py-3 text-gray-600">{{ $s->days_label }}</td>
                        <td class="px-4 py-3 text-right text-gray-800">{{ $s->employees_count }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <button @click='openEdit(@json($s))' class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50"><i class="fas fa-pen text-xs"></i></button>
                            <form method="POST" action="{{ route('absensi.shifts.destroy', $s) }}" class="inline" onsubmit="return confirm('Hapus shift ini?')">
                                @csrf @method('DELETE')
                                <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50"><i class="fas fa-trash text-xs"></i></button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Belum ada shift. Tambahkan minimal satu shift agar karyawan bisa absen.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="open=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                <h3 class="text-lg font-bold text-gray-800" x-text="editing ? 'Edit Shift' : 'Tambah Shift'"></h3>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Nama *</label>
                        <input type="text" name="name" x-model="form.name" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Shift Pagi">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tipe *</label>
                        <select name="type" x-model="form.type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                            @foreach(\App\Models\HrShift::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jam masuk *</label>
                        <input type="time" name="start_time" x-model="form.start_time" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jam pulang *</label>
                        <input type="time" name="end_time" x-model="form.end_time" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Toleransi terlambat (mnt)</label>
                        <input type="number" min="0" name="grace_period_minutes" x-model="form.grace_period_minutes" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Toleransi pulang cepat (mnt)</label>
                        <input type="number" min="0" name="early_leave_tolerance_minutes" x-model="form.early_leave_tolerance_minutes" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                </div>
                <p class="text-[11px] text-gray-400" x-show="form.end_time && form.start_time && form.end_time < form.start_time">Shift malam: jam pulang di hari berikutnya.</p>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-2">Hari kerja</label>
                    <div class="flex flex-wrap gap-2">
                        @foreach(\App\Models\HrShift::DAYS as $num => $day)
                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-sm cursor-pointer" :class="form.working_days.includes({{ $num }}) ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-gray-300 text-gray-600'">
                            <input type="checkbox" name="working_days[]" value="{{ $num }}" x-model.number="form.working_days" class="hidden"> {{ $day }}
                        </label>
                        @endforeach
                    </div>
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_active" value="1" x-model="form.is_active"> Aktif
                </label>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="open=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
function shiftModal() {
    const blank = () => ({ name: '', type: 'MORNING', start_time: '08:00', end_time: '17:00', grace_period_minutes: 10, early_leave_tolerance_minutes: 15, working_days: [1, 2, 3, 4, 5], is_active: true });
    return {
        open: false, editing: false, action: '{{ route('absensi.shifts.store') }}', form: blank(),
        openCreate() { this.editing = false; this.action = '{{ route('absensi.shifts.store') }}'; this.form = blank(); this.open = true; },
        openEdit(s) {
            this.editing = true; this.action = '{{ url('absensi/shift') }}/' + s.id;
            this.form = { ...blank(), ...s, working_days: (s.working_days || []).map(Number), is_active: !!s.is_active };
            this.open = true;
        },
    };
}
</script>
@endpush
@endsection
