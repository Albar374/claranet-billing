@extends('layouts.app')
@section('title', 'Request Update Infrastruktur')
@section('breadcrumb')
<span class="text-gray-600">Infrastruktur</span>
<i class="fas fa-chevron-right text-gray-400 text-xs"></i>
<span class="text-gray-800 font-medium">Request Update</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Request Update Infrastruktur</h1>
            <p class="text-gray-500 text-sm mt-1">Permintaan perubahan data ODP/ODC dari teknisi</p>
        </div>
        @if($pendingCount > 0)
        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-yellow-100 text-yellow-700 text-sm font-medium rounded-lg">
            <i class="fas fa-clock text-xs"></i> {{ $pendingCount }} menunggu review
        </span>
        @endif
    </div>

    {{-- Filter --}}
    <form method="GET" class="flex flex-wrap gap-2">
        <select name="status" class="border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="">Semua Status</option>
            <option value="pending"  @selected(request('status') === 'pending')>Menunggu</option>
            <option value="approved" @selected(request('status') === 'approved')>Disetujui</option>
            <option value="rejected" @selected(request('status') === 'rejected')>Ditolak</option>
        </select>
        <select name="type" class="border border-gray-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="">Semua Tipe</option>
            <option value="odp" @selected(request('type') === 'odp')>ODP</option>
            <option value="odc" @selected(request('type') === 'odc')>ODC</option>
        </select>
        <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-sm rounded-lg hover:bg-gray-700">Filter</button>
        @if(request('status') || request('type'))
        <a href="{{ route('infra-requests.index') }}" class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-100">
                <tr>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Tipe</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Aksi</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Nama (Baru)</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Teknisi</th>
                    <th class="text-left px-4 py-3 font-semibold text-gray-600">Dikirim</th>
                    <th class="text-center px-4 py-3 font-semibold text-gray-600">Status</th>
                    <th class="text-center px-4 py-3 font-semibold text-gray-600">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                @forelse($requests as $req)
                <tr class="hover:bg-gray-50 transition-colors">
                    <td class="px-4 py-3">
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-mono font-semibold
                            {{ $req->type === 'odp' ? 'bg-blue-100 text-blue-700' : 'bg-purple-100 text-purple-700' }}">
                            {{ strtoupper($req->type) }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-gray-600">{{ $req->action_label }}</td>
                    <td class="px-4 py-3 font-medium text-gray-800">{{ $req->new_data['name'] ?? '—' }}</td>
                    <td class="px-4 py-3 text-gray-600">{{ $req->requester?->name ?? '—' }}</td>
                    <td class="px-4 py-3 text-gray-500 text-xs">{{ $req->created_at->format('d M Y H:i') }}</td>
                    <td class="px-4 py-3 text-center">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs {{ $req->status_color }}">
                            {{ $req->status_label }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-center">
                        <div class="flex items-center justify-center gap-1">
                            <a href="{{ route('infra-requests.show', $req) }}"
                               class="p-1.5 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" title="Detail">
                                <i class="fas fa-eye text-xs"></i>
                            </a>
                            @if($req->status === 'pending')
                            <form method="POST" action="{{ route('infra-requests.approve', $req) }}" class="inline"
                                  onsubmit="return confirm('Setujui request ini?')">
                                @csrf
                                <button type="submit" class="p-1.5 text-green-600 hover:bg-green-50 rounded-lg transition-colors" title="Setujui">
                                    <i class="fas fa-check text-xs"></i>
                                </button>
                            </form>
                            <form method="POST" action="{{ route('infra-requests.reject', $req) }}" class="inline"
                                  onsubmit="return confirm('Tolak request ini?')">
                                @csrf
                                <button type="submit" class="p-1.5 text-orange-500 hover:bg-orange-50 rounded-lg transition-colors" title="Tolak">
                                    <i class="fas fa-times text-xs"></i>
                                </button>
                            </form>
                            @endif
                            <form method="POST" action="{{ route('infra-requests.destroy', $req) }}" class="inline"
                                  onsubmit="return confirm('Hapus request ini?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="p-1.5 text-red-500 hover:bg-red-50 rounded-lg transition-colors" title="Hapus">
                                    <i class="fas fa-trash text-xs"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Belum ada request</td></tr>
                @endforelse
            </tbody>
        </table>

        @if($requests->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">
            {{ $requests->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
