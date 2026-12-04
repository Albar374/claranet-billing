@extends('layouts.app')
@section('title', 'Kebijakan SLA Tiket')
@section('breadcrumb')
<a href="{{ route('sla.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-stopwatch mr-1"></i> SLA Tiket</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-500">Kebijakan</span>
@endsection

@section('content')
<div class="space-y-5">
    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 text-sm px-4 py-3 rounded-xl"><i class="fas fa-circle-check mr-1"></i> {{ session('success') }}</div>
    @endif

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kebijakan SLA</h1>
            <p class="text-gray-500 text-sm mt-1">Tiket memakai kebijakan aktif yang paling spesifik: jenis + prioritas, lalu jenis saja, lalu prioritas saja, lalu kebijakan umum. Tiket tanpa kebijakan cocok tidak diukur.</p>
        </div>
        @if($canManage)
        <a href="{{ route('sla.policies.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
            <i class="fas fa-plus"></i> Kebijakan Baru
        </a>
        @endif
    </div>

    @include('features.sla._nav', ['current' => 'policies'])

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                <tr>
                    <th class="px-4 py-3 text-left">Nama</th>
                    <th class="px-4 py-3 text-left">Jenis</th>
                    <th class="px-4 py-3 text-left">Prioritas</th>
                    <th class="px-4 py-3 text-right">Respons</th>
                    <th class="px-4 py-3 text-right">Selesai</th>
                    <th class="px-4 py-3 text-left">Waktu</th>
                    <th class="px-4 py-3 text-left">Eskalasi</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    @if($canManage)<th class="px-4 py-3"></th>@endif
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($policies as $p)
                <tr class="hover:bg-gray-50">
                    <td class="px-4 py-3 font-medium text-gray-800">{{ $p->name }}</td>
                    <td class="px-4 py-3 text-gray-700">{{ $p->typeLabel() }}</td>
                    <td class="px-4 py-3 text-gray-700">{{ $p->priorityLabel() }}</td>
                    <td class="px-4 py-3 text-right">{{ rtrim(rtrim(number_format($p->response_hours, 2, ',', '.'), '0'), ',') }} jam</td>
                    <td class="px-4 py-3 text-right">{{ rtrim(rtrim(number_format($p->resolve_hours, 2, ',', '.'), '0'), ',') }} jam</td>
                    <td class="px-4 py-3 text-gray-700">{{ $p->business_hours ? 'Jam kerja' : '24/7' }}</td>
                    <td class="px-4 py-3 text-xs text-gray-600">L1 {{ $p->warnPercent() }}% · L2 lewat target · L3 +{{ rtrim(rtrim(number_format($p->l3_after_hours, 2, ',', '.'), '0'), ',') }} jam{{ $p->l2_role ? ' · L2: ' . $p->l2_role : '' }}</td>
                    <td class="px-4 py-3 text-center">
                        <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold {{ $p->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $p->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </td>
                    @if($canManage)
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        <a href="{{ route('sla.policies.edit', $p->id) }}" class="text-blue-600 hover:underline text-xs mr-2"><i class="fas fa-pen"></i> Ubah</a>
                        <form method="POST" action="{{ route('sla.policies.destroy', $p->id) }}" class="inline" onsubmit="return confirm('Hapus kebijakan {{ addslashes($p->name) }}?')">
                            @csrf @method('DELETE')
                            <button class="text-red-600 hover:underline text-xs"><i class="fas fa-trash"></i> Hapus</button>
                        </form>
                    </td>
                    @endif
                </tr>
                @empty
                <tr><td colspan="9" class="px-4 py-8 text-center text-gray-400">Belum ada kebijakan SLA.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
