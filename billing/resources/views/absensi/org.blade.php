@extends('layouts.app')

@section('title', 'Departemen & Jabatan')

@section('content')
<div class="space-y-6" x-data="orgPage()">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Departemen & Jabatan</h1>
        <p class="text-sm text-gray-500 mt-1">Master organisasi karyawan. Pasang ke karyawan di menu Absensi → Karyawan.</p>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Departemen --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                <h2 class="font-semibold text-gray-800">Departemen</h2>
                <button @click="openDept()" class="px-3 py-1.5 rounded-lg text-xs text-white" style="background:#1d4ed8"><i class="fas fa-plus"></i> Tambah</button>
            </div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr><th class="px-4 py-2 text-left">Nama</th><th class="px-4 py-2 text-left">Kode</th><th class="px-4 py-2 text-right">Karyawan</th><th class="px-4 py-2 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($departments as $d)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 font-medium text-gray-800">{{ $d->name }}</td>
                        <td class="px-4 py-2">@if($d->code)<span class="px-2 py-0.5 rounded bg-gray-100 text-gray-700 text-xs font-mono">{{ $d->code }}</span>@else - @endif</td>
                        <td class="px-4 py-2 text-right">{{ $d->employees_count }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap">
                            <button @click='openDept(@json($d))' class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50"><i class="fas fa-pen text-xs"></i></button>
                            <form method="POST" action="{{ route('absensi.org.departments.destroy', $d) }}" class="inline" onsubmit="return confirm('Hapus departemen ini?')">@csrf @method('DELETE')
                                <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50"><i class="fas fa-trash text-xs"></i></button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-4 py-8 text-center text-gray-400">Belum ada departemen.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Jabatan --}}
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                <h2 class="font-semibold text-gray-800">Jabatan</h2>
                <button @click="openPos()" class="px-3 py-1.5 rounded-lg text-xs text-white" style="background:#1d4ed8"><i class="fas fa-plus"></i> Tambah</button>
            </div>
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr><th class="px-4 py-2 text-left">Nama</th><th class="px-4 py-2 text-left">Departemen</th><th class="px-4 py-2 text-right">Level</th><th class="px-4 py-2 text-right">Karyawan</th><th class="px-4 py-2 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($positions as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 font-medium text-gray-800">{{ $p->name }}</td>
                        <td class="px-4 py-2 text-gray-600">{{ $p->department?->name ?? '-' }}</td>
                        <td class="px-4 py-2 text-right">{{ $p->level }}</td>
                        <td class="px-4 py-2 text-right">{{ $p->employees_count }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap">
                            <button @click='openPos(@json($p))' class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50"><i class="fas fa-pen text-xs"></i></button>
                            <form method="POST" action="{{ route('absensi.org.positions.destroy', $p) }}" class="inline" onsubmit="return confirm('Hapus jabatan ini?')">@csrf @method('DELETE')
                                <button class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50"><i class="fas fa-trash text-xs"></i></button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-gray-400">Belum ada jabatan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="open=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <template x-if="editing"><input type="hidden" name="_method" value="PUT"></template>
                <h3 class="text-lg font-bold text-gray-800" x-text="(editing ? 'Edit ' : 'Tambah ') + (kind === 'dept' ? 'Departemen' : 'Jabatan')"></h3>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama *</label>
                    <input type="text" name="name" x-model="form.name" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div x-show="kind === 'dept'">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Kode</label>
                    <input type="text" name="code" x-model="form.code" :disabled="kind !== 'dept'" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="NOC">
                </div>
                <template x-if="kind === 'pos'">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Departemen</label>
                            <select name="department_id" x-model="form.department_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                                <option value="">-</option>
                                @foreach($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Level (1–10)</label>
                            <input type="number" name="level" min="1" max="10" x-model="form.level" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        </div>
                    </div>
                </template>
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
function orgPage() {
    return {
        open: false, editing: false, kind: 'dept', action: '', form: {},
        openDept(d) {
            this.kind = 'dept'; this.editing = !!d; this.form = { name: d?.name || '', code: d?.code || '' };
            this.action = d ? '{{ url('absensi/organisasi/departemen') }}/' + d.id : '{{ route('absensi.org.departments.store') }}'; this.open = true;
        },
        openPos(p) {
            this.kind = 'pos'; this.editing = !!p; this.form = { name: p?.name || '', department_id: p?.department_id || '', level: p?.level || 1 };
            this.action = p ? '{{ url('absensi/organisasi/jabatan') }}/' + p.id : '{{ route('absensi.org.positions.store') }}'; this.open = true;
        },
    };
}
</script>
@endpush
@endsection
