@extends('layouts.app')

@section('title', 'Karyawan Absensi')

@section('content')
<div class="space-y-6" x-data="empModal()">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Karyawan</h1>
            <p class="text-sm text-gray-500 mt-1">User billing dengan role wajib absen — atur shift, lokasi kantor & data wajah</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if(Route::has('users.index'))
            <a href="{{ route('users.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-user-plus"></i> Tambah lewat Manajemen User
            </a>
            @endif
            <a href="{{ route('absensi.settings.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
                <i class="fas fa-user-shield"></i> Role Wajib Absen
            </a>
        </div>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="p-4 bg-blue-50 border border-blue-100 rounded-xl text-sm text-blue-800">
        <i class="fas fa-circle-info mr-1"></i>
        Role wajib absen: <strong>{{ $roles ? implode(', ', $roles) : 'belum ada' }}</strong>.
        User dengan role tersebut otomatis masuk daftar ini dan mendapat menu <strong>Absensi Saya</strong> di tampilan yang biasa mereka pakai.
        Nama, email & password dikelola di Manajemen User.
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach([['Total Karyawan', $stats['total'], 'fa-users', 'bg-indigo-50 text-indigo-600'], ['Wajib Absen', $stats['active'], 'fa-user-check', 'bg-green-50 text-green-600'], ['Wajah Terdaftar', $stats['enrolled'], 'fa-face-smile', 'bg-blue-50 text-blue-600'], ['Online (10 mnt)', $stats['online'], 'fa-signal', 'bg-amber-50 text-amber-600']] as [$label, $val, $icon, $color])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">{{ $label }}</p>
                <span class="w-9 h-9 rounded-lg {{ $color }} flex items-center justify-center"><i class="fas {{ $icon }}"></i></span>
            </div>
            <p class="text-2xl font-bold text-gray-800 mt-2">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    @if(request('today') === 'absent')
    <div class="flex flex-wrap items-center gap-2 text-sm">
        <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-red-50 text-red-700 border border-red-100"><i class="fas fa-user-xmark"></i> Belum check-in hari ini ({{ now()->translatedFormat('d F Y') }}), tidak sedang izin</span>
        <a href="{{ route('absensi.employees.index', request()->except(['today', 'page'])) }}" class="text-xs text-blue-600 hover:underline">Hapus filter</a>
    </div>
    @endif

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-4 xl:grid-cols-7 gap-3 items-end">
        @if(request('today') === 'absent')<input type="hidden" name="today" value="absent">@endif
        <div class="col-span-2">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama / kode / username / email / HP" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Role</label>
            <select name="role" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                @foreach($roles as $r)<option value="{{ $r }}" @selected(request('role') === $r)>{{ $r }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Shift</label>
            <select name="shift_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                <option value="none" @selected(request('shift_id') === 'none')>Belum diatur</option>
                @foreach($shifts as $s)<option value="{{ $s->id }}" @selected(request('shift_id') == $s->id)>{{ $s->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                <option value="active" @selected(request('status') === 'active')>Wajib absen</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Dibebaskan admin</option>
                <option value="ineligible" @selected(request('status') === 'ineligible')>Role/akun tidak wajib</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Wajah</label>
            <select name="face" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                <option value="enrolled" @selected(request('face') === 'enrolled')>Terdaftar</option>
                <option value="missing" @selected(request('face') === 'missing')>Belum</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i></button>
            <a href="{{ route('absensi.employees.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    {{-- Aksi massal --}}
    <form x-show="selected.length" x-cloak method="POST" action="{{ route('absensi.employees.bulk.update') }}"
          class="bg-white rounded-xl border border-blue-200 shadow-sm p-4 flex flex-wrap items-end gap-3">
        @csrf
        <template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
        <p class="text-sm font-medium text-gray-700 self-center"><span x-text="selected.length"></span> dipilih</p>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Shift</label>
            <select name="shift_id" class="border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                <option value="">— Tidak diubah —</option>
                <option value="none">Bebas pilih saat absen</option>
                @foreach($shifts as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Lokasi kantor</label>
            <select name="office_location_id" class="border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                <option value="">— Tidak diubah —</option>
                <option value="none">Kantor aktif terdekat</option>
                @foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
            <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                <option value="">— Tidak diubah —</option>
                <option value="active">Wajib absen</option>
                <option value="inactive">Dibebaskan</option>
            </select>
        </div>
        <button class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Terapkan</button>
        <button type="button" @click="selected=[]" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 w-8"><input type="checkbox" @change="toggleAll($event.target.checked)" :checked="selected.length && selected.length === pageIds.length"></th>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-4 py-3 text-left">Role / Jabatan</th>
                        <th class="px-4 py-3 text-left">Shift</th>
                        <th class="px-4 py-3 text-left">Lokasi</th>
                        <th class="px-4 py-3 text-left">Wajah</th>
                        <th class="px-4 py-3 text-left">Aktivitas</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($employees as $e)
                    @php $eligible = \App\Services\AbsensiService::isEligible($e->user); @endphp
                    <tr class="hover:bg-gray-50 {{ $e->is_active && $eligible ? '' : 'opacity-60' }}">
                        <td class="px-4 py-3"><input type="checkbox" value="{{ $e->id }}" x-model.number="selected"></td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center text-xs font-bold shrink-0">{{ $e->initials }}</div>
                                <div class="min-w-0">
                                    <p class="font-medium text-gray-800">{{ $e->full_name }} @if(!$e->is_active)<span class="text-[10px] text-gray-400">(dibebaskan)</span>@elseif(!$eligible)<span class="text-[10px] text-gray-400">(role/akun tidak wajib)</span>@endif</p>
                                    <p class="text-xs text-gray-400">{{ $e->employee_code ?: '-' }} · {{ $e->user?->username }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3"><p class="text-gray-700">{{ $e->role_label }}</p><p class="text-xs text-gray-400">{{ $e->title ?: '-' }}</p></td>
                        <td class="px-4 py-3 text-gray-600">{{ $e->shift?->name ?? 'Bebas pilih' }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $e->officeLocation?->name ?? 'Terdekat' }}</td>
                        <td class="px-4 py-3">
                            @if($e->faceProfile)
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-green-100 text-green-700">{{ $e->faceProfile->sample_count }} sampel</span>
                                <p class="text-[11px] text-gray-400 mt-0.5">ambang {{ rtrim(rtrim(number_format($e->faceProfile->confidence_threshold, 3), '0'), '.') }}</p>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-red-100 text-red-700">Belum</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500">
                            {{ $e->last_active_at ? 'Buka absensi ' . $e->last_active_at->diffForHumans() : 'Belum pernah' }}
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                @php $editData = $e->only(['id', 'full_name', 'employee_code', 'phone', 'title', 'shift_id', 'office_location_id', 'is_active', 'department_id', 'position_id', 'manager_id', 'hr_group', 'coordinator_level', 'employment_status', 'leave_balance']) + ['joined_at' => $e->joined_at?->toDateString(), 'contract_end_date' => $e->contract_end_date?->toDateString()]; @endphp
                                <a href="{{ route('absensi.employees.profile', $e) }}" class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 rounded-lg" title="Profil karyawan"><i class="fas fa-id-card text-[11px]"></i> Profil</a>
                                <button @click='openEdit(@json($editData))' class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Edit"><i class="fas fa-pen text-xs"></i></button>
                                <a href="{{ route('absensi.employees.face.edit', $e) }}" class="p-1.5 text-gray-400 hover:text-indigo-600 rounded-lg hover:bg-indigo-50" title="Rekam wajah"><i class="fas fa-camera text-xs"></i></a>
                                @if($e->faceProfile)
                                <form method="POST" action="{{ route('absensi.employees.face.destroy', $e) }}" onsubmit="return confirm('Reset data wajah {{ addslashes($e->full_name) }}? Karyawan harus rekam wajah ulang.')">
                                    @csrf @method('DELETE')
                                    <button class="p-1.5 text-gray-400 hover:text-amber-600 rounded-lg hover:bg-amber-50" title="Reset wajah"><i class="fas fa-face-meh-blank text-xs"></i></button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-gray-400">Belum ada karyawan. Pilih role wajib absen di Pengaturan Absensi, lalu pastikan user dengan role tersebut aktif.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($employees->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $employees->links() }}</div>@endif
    </div>

    {{-- Modal edit --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="open=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[92vh] overflow-y-auto">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf @method('PUT')
                <div>
                    <h3 class="text-lg font-bold text-gray-800">Data Absensi Karyawan</h3>
                    <p class="text-sm text-gray-500" x-text="form.full_name"></p>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Kode karyawan</label>
                        <input type="text" name="employee_code" x-model="form.employee_code" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="PGT001">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">No. HP / WhatsApp (notifikasi)</label>
                        <input type="text" name="phone" x-model="form.phone" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="08xxxxxxxxxx">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jabatan</label>
                        <input type="text" name="title" x-model="form.title" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Shift</label>
                        <select name="shift_id" x-model="form.shift_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                            <option value="">— Bebas pilih saat absen —</option>
                            @foreach($shifts as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ $s->start_time }}–{{ $s->end_time }})</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Lokasi kantor</label>
                        <select name="office_location_id" x-model="form.office_location_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                            <option value="">— Kantor aktif terdekat —</option>
                            @foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->name }} ({{ $l->branch_code }} · {{ $l->radius_meters }} m)</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="pt-2 border-t border-gray-100">
                    <h4 class="text-sm font-semibold text-gray-700">Organisasi & persetujuan</h4>
                    <p class="text-xs text-gray-400">Koordinator menyetujui tahap 1 pengajuan (reimbursement, dll) anggota kelompoknya. Kelompok kosong = role billing pertama.</p>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Departemen</label>
                        <select name="department_id" x-model="form.department_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                            <option value="">—</option>
                            @foreach($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jabatan (master)</label>
                        <select name="position_id" x-model="form.position_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                            <option value="">—</option>
                            @foreach($positions as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Atasan langsung</label>
                        <select name="manager_id" x-model="form.manager_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <option value="">—</option>
                            @foreach($allEmployees as $m)<option value="{{ $m->id }}">{{ $m->full_name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Kelompok persetujuan</label>
                        <select name="hr_group" x-model="form.hr_group" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                            <option value="">— Ikuti role billing —</option>
                            @foreach($groups as $g)<option value="{{ $g }}">{{ $g }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Koordinator</label>
                        <select name="coordinator_level" x-model="form.coordinator_level" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                            <option value="">Bukan koordinator</option>
                            @foreach(\App\Models\HrEmployee::COORDINATOR_LEVELS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Status kerja</label>
                        <select name="employment_status" x-model="form.employment_status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" data-no-search>
                            @foreach(\App\Models\HrEmployee::EMPLOYMENT_STATUSES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tanggal masuk</label>
                        <input type="date" name="joined_at" x-model="form.joined_at" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Akhir kontrak</label>
                        <input type="date" name="contract_end_date" x-model="form.contract_end_date" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jatah Cuti / Tahun</label>
                        <input type="number" name="leave_balance" min="0" max="365" x-model="form.leave_balance" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_active" value="1" x-model="form.is_active"> Wajib absen (nonaktifkan untuk membebaskan user ini)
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
function empModal() {
    return {
        open: false, action: '', form: {}, selected: [],
        pageIds: {{ Js::from($employees->pluck('id')) }},
        toggleAll(on) { this.selected = on ? [...this.pageIds] : []; },
        openEdit(e) {
            this.action = '{{ url('absensi/karyawan') }}/' + e.id;
            this.form = { ...e, employee_code: e.employee_code || '', phone: e.phone || '', title: e.title || '', shift_id: e.shift_id ? String(e.shift_id) : '', office_location_id: e.office_location_id ? String(e.office_location_id) : '', is_active: !!e.is_active,
                department_id: e.department_id ? String(e.department_id) : '', position_id: e.position_id ? String(e.position_id) : '',
                manager_id: e.manager_id ? String(e.manager_id) : '', hr_group: e.hr_group || '', coordinator_level: e.coordinator_level || '',
                employment_status: e.employment_status || 'TETAP', joined_at: e.joined_at || '', contract_end_date: e.contract_end_date || '', leave_balance: e.leave_balance ?? 12 };
            this.open = true;
        },
    };
}
</script>
@endpush
@endsection
