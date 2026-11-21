@extends('layouts.reseller-portal')
@section('title', 'Mikrotik Router')
@section('header', 'Konfigurasi Mikrotik Router')

@section('content')
<div class="space-y-4" x-data="{ open: false, edit: null, form: { id:'', name:'', host:'', port:8728, username:'', password:'', description:'', is_active:true } }">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Mikrotik Router</h1>
            <p class="text-gray-500 text-sm mt-1">Daftar router milik reseller {{ $r->name }}.</p>
        </div>
        <button @click="open = true; edit = null; form = { id:'', name:'', host:'', port:8728, username:'', password:'', description:'', is_active:true }"
                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Tambah Router
        </button>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Host</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Port</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Username</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-1.5 text-center text-xs font-semibold text-gray-500 uppercase w-32">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($devices as $d)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1.5">
                            <div class="text-sm font-medium text-gray-800">{{ $d->name }}</div>
                            @if ($d->description)<div class="text-[11px] text-gray-400">{{ $d->description }}</div>@endif
                        </td>
                        <td class="px-4 py-1.5 font-mono text-xs text-gray-700">{{ $d->host }}</td>
                        <td class="px-4 py-1.5 font-mono text-xs text-gray-500">{{ $d->port }}</td>
                        <td class="px-4 py-1.5 font-mono text-xs text-gray-700">{{ $d->username }}</td>
                        <td class="px-4 py-1.5 text-center">
                            @if ($d->is_active)
                                <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-green-100 text-green-700">Aktif</span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 text-xs rounded-full bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-1.5 text-right">
                            <div class="inline-flex items-center gap-1">
                                <button type="button"
                                        @click='open = true; edit = @json($d->id); form = { id: @json($d->id), name: @json($d->name), host: @json($d->host), port: @json($d->port), username: @json($d->username), password: "", description: @json($d->description ?? ""), is_active: @json((bool) $d->is_active) }'
                                        class="px-2 py-1 text-xs rounded-lg bg-gray-100 text-gray-700 hover:bg-amber-50 hover:text-amber-600" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <form method="POST" action="{{ route('reseller.mikrotik.destroy', $d) }}" onsubmit="return confirm('Hapus router {{ addslashes($d->name) }}?')">
                                    @csrf @method('DELETE')
                                    <button class="px-2 py-1 text-xs rounded-lg bg-red-50 text-red-500 hover:bg-red-100"><i class="fas fa-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="text-center py-12 text-gray-400">
                        <i class="fas fa-server text-4xl mb-2 block"></i>Belum ada router. Klik <strong>Tambah Router</strong>.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal Tambah/Edit --}}
    <div x-show="open" x-cloak class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4" @click.self="open = false">
        <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl overflow-hidden max-h-[90vh] flex flex-col">
            <div class="flex items-center justify-between px-5 py-3 border-b border-gray-100">
                <h3 class="font-semibold text-sm text-gray-800">
                    <i class="fas fa-server mr-2 text-blue-600"></i><span x-text="edit ? 'Edit Router' : 'Tambah Router'"></span>
                </h3>
                <button @click="open = false" class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
            </div>
            <form :method="edit ? 'POST' : 'POST'"
                  :action="edit ? '{{ url('reseller/mikrotik') }}/' + form.id : '{{ route('reseller.mikrotik.store') }}'"
                  class="px-5 py-4 space-y-3 overflow-y-auto">
                @csrf
                <template x-if="edit">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Router <span class="text-red-500">*</span></label>
                    <input type="text" name="name" x-model="form.name" required maxlength="100"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <div class="col-span-2">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Host / IP <span class="text-red-500">*</span></label>
                        <input type="text" name="host" x-model="form.host" required maxlength="100"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Port API</label>
                        <input type="number" name="port" x-model="form.port" min="1" max="65535"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Username <span class="text-red-500">*</span></label>
                    <input type="text" name="username" x-model="form.username" required maxlength="100"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Password <span x-show="!edit" class="text-red-500">*</span></label>
                    <input type="password" name="password" x-model="form.password" :required="!edit" maxlength="200"
                           :placeholder="edit ? 'Kosongkan untuk tidak mengubah' : 'Password API'"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi</label>
                    <textarea name="description" x-model="form.description" rows="2" maxlength="500"
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm"></textarea>
                </div>
                <label class="inline-flex items-center gap-2">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="rounded">
                    <span class="text-sm text-gray-700">Aktif</span>
                </label>

                <div class="flex gap-2 pt-2 border-t border-gray-100">
                    <button type="button" @click="open = false"
                            class="flex-1 px-3 py-2 border border-gray-300 text-gray-700 text-sm rounded-lg hover:bg-gray-50">Batal</button>
                    <button type="submit" class="flex-1 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
                        <i class="fas fa-save mr-1"></i> Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
