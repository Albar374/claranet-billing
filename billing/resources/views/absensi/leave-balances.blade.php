@extends('layouts.app')

@section('title', 'Saldo Cuti')

@section('content')
@php $input = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm'; @endphp
<div class="space-y-6" x-data="leaveBalance()">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Saldo Cuti {{ $year }}</h1>
            <p class="text-sm text-gray-500 mt-1">Hak = jatah + sisa tahun lalu + penyesuaian. Terpakai dihitung dari cuti tahunan disetujui (hari kerja terjadwal saja).</p>
        </div>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-5 gap-3 items-end">
        <div class="col-span-2">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama / kode" class="{{ $input }}">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Tahun</label>
            <select name="year" class="{{ $input }}" data-no-search>
                @foreach($years as $y)<option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Departemen</label>
            <select name="department_id" class="{{ $input }}" data-no-search>
                <option value="">Semua</option>
                @foreach($departments as $dep)<option value="{{ $dep->id }}" @selected(request('department_id') == $dep->id)>{{ $dep->name }}</option>@endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i></button>
            <a href="{{ route('absensi.leave-balances.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-4 py-3 text-right">Jatah</th>
                        <th class="px-4 py-3 text-right">Sisa thn lalu</th>
                        <th class="px-4 py-3 text-right">Penyesuaian</th>
                        <th class="px-4 py-3 text-right">Hak</th>
                        <th class="px-4 py-3 text-right">Terpakai</th>
                        <th class="px-4 py-3 text-right">Menunggu</th>
                        <th class="px-4 py-3 text-right">Sisa</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($employees as $e)
                    @php $s = $rows[$e->id]['summary']; @endphp
                    <tr class="hover:bg-gray-50 {{ $e->is_active ? '' : 'opacity-60' }}">
                        <td class="px-4 py-3"><p class="font-medium text-gray-800">{{ $e->full_name }}</p><p class="text-xs text-gray-400">{{ $e->employee_code ?: '-' }} · {{ $e->department?->name ?? '-' }}</p></td>
                        <td class="px-4 py-3 text-right">{{ $s['quota'] }}</td>
                        <td class="px-4 py-3 text-right">{{ $s['carried_over'] }}</td>
                        <td class="px-4 py-3 text-right {{ $s['adjustment'] < 0 ? 'text-red-600' : '' }}">{{ $s['adjustment'] }}</td>
                        <td class="px-4 py-3 text-right font-semibold">{{ $s['entitlement'] }}</td>
                        <td class="px-4 py-3 text-right">{{ $s['used'] }}</td>
                        <td class="px-4 py-3 text-right text-amber-600">{{ $s['pending'] ?: '-' }}</td>
                        <td class="px-4 py-3 text-right font-bold {{ $s['remaining'] <= 0 ? 'text-red-600' : ($s['remaining'] <= 3 ? 'text-amber-600' : 'text-green-700') }}">{{ $s['remaining'] }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                @if($canEdit)
                                <button type="button" @click="edit({{ Js::from(['id' => $e->id, 'name' => $e->full_name, 'quota' => $s['quota'], 'carried_over' => $s['carried_over'], 'adjustment' => $s['adjustment'], 'notes' => $rows[$e->id]['notes']]) }})"
                                        class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Atur saldo"><i class="fas fa-pen text-xs"></i></button>
                                @endif
                                <a href="{{ route('absensi.employees.profile', ['employee' => $e->id, 'tab' => 'cuti', 'year' => $year]) }}" class="p-1.5 text-gray-400 hover:text-indigo-600 rounded-lg hover:bg-indigo-50" title="Profil"><i class="fas fa-id-card text-xs"></i></a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="px-4 py-10 text-center text-gray-400">Belum ada karyawan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($employees->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $employees->links() }}</div>@endif
    </div>

    @if($canEdit)
    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="open=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf @method('PUT')
                <input type="hidden" name="year" value="{{ $year }}">
                <div>
                    <h3 class="text-lg font-bold text-gray-800">Saldo Cuti {{ $year }}</h3>
                    <p class="text-sm text-gray-500" x-text="form.name"></p>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jatah</label>
                        <input type="number" name="quota" min="0" max="365" required x-model="form.quota" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Sisa thn lalu</label>
                        <input type="number" name="carried_over" min="0" max="365" x-model="form.carried_over" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Penyesuaian</label>
                        <input type="number" name="adjustment" min="-365" max="365" x-model="form.adjustment" class="{{ $input }}">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan</label>
                    <input type="text" name="notes" maxlength="255" x-model="form.notes" class="{{ $input }}" placeholder="mis. potong cuti bersama">
                </div>
                <p class="text-xs text-gray-400">Jatah default tahun baru diambil dari "Jatah Cuti / Tahun" di data karyawan.</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="open=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>

@push('scripts')
<script>
function leaveBalance() {
    return {
        open: false, action: '', form: {},
        edit(e) {
            this.form = { ...e, notes: e.notes || '' };
            this.action = '{{ url('absensi/saldo-cuti') }}/' + e.id;
            this.open = true;
        },
    };
}
</script>
@endpush
@endsection
