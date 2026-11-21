@extends('layouts.app')
@section('title', 'Permohonan Pengaturan Akun Reseller')
@section('header', 'Permohonan Pengaturan Akun Reseller')
@section('content')
<div class="space-y-4">

    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    {{-- Stats --}}
    <div class="grid grid-cols-3 gap-3">
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-center">
            <div class="text-2xl font-bold text-amber-700">{{ $counts['pending'] }}</div>
            <div class="text-xs text-amber-600 mt-0.5">Menunggu</div>
        </div>
        <div class="bg-green-50 border border-green-200 rounded-xl p-3 text-center">
            <div class="text-2xl font-bold text-green-700">{{ $counts['approved'] }}</div>
            <div class="text-xs text-green-600 mt-0.5">Disetujui</div>
        </div>
        <div class="bg-red-50 border border-red-200 rounded-xl p-3 text-center">
            <div class="text-2xl font-bold text-red-700">{{ $counts['rejected'] }}</div>
            <div class="text-xs text-red-600 mt-0.5">Ditolak</div>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" class="flex flex-wrap gap-2 items-end">
        <select name="reseller_id" class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Reseller</option>
            @foreach($resellers as $rs)
            <option value="{{ $rs->id }}" {{ request('reseller_id') == $rs->id ? 'selected' : '' }}>{{ $rs->name }}</option>
            @endforeach
        </select>
        <select name="status" class="px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <option value="">Semua Status</option>
            <option value="pending"  {{ request('status') === 'pending'  ? 'selected' : '' }}>Menunggu</option>
            <option value="approved" {{ request('status') === 'approved' ? 'selected' : '' }}>Disetujui</option>
            <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>Ditolak</option>
        </select>
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700"><i class="fas fa-search mr-1"></i> Filter</button>
        <a href="{{ route('kemitraan.settings-requests') }}" class="px-4 py-2 border border-gray-300 text-gray-600 text-sm rounded-xl hover:bg-gray-50">Reset</a>
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2.5 text-left">Reseller</th>
                        <th class="px-4 py-2.5 text-left">Perubahan</th>
                        <th class="px-4 py-2.5 text-left">File</th>
                        <th class="px-4 py-2.5 text-left">Status</th>
                        <th class="px-4 py-2.5 text-left">Waktu</th>
                        <th class="px-4 py-2.5 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($items as $item)
                    @php
                        $old = $item->old_data ?? [];
                        $new = $item->new_data ?? [];
                        $changed = array_filter(array_keys($new), fn($k) => ($old[$k] ?? null) !== ($new[$k] ?? null));
                        $labels = ['name'=>'Nama','owner_name'=>'Pemilik','nik'=>'NIK','address'=>'Alamat','whatsapp'=>'WhatsApp','email'=>'Email','bank_name'=>'Nama Bank','bank_account'=>'No. Rek'];
                    @endphp
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <div class="font-semibold text-gray-800">{{ $item->reseller?->name ?? '—' }}</div>
                            <div class="text-xs text-gray-400">{{ $item->reseller?->owner_name }}</div>
                        </td>
                        <td class="px-4 py-3">
                            @if(count($changed))
                            <div class="mb-1.5">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 text-[10px] font-bold uppercase">
                                    <i class="fas fa-pen-to-square text-[9px]"></i> {{ count($changed) }} field berubah
                                </span>
                            </div>
                            <div class="space-y-1">
                                @foreach($changed as $k)
                                <div class="flex items-center gap-1.5 flex-wrap text-xs">
                                    <span class="font-semibold text-gray-700">{{ $labels[$k] ?? $k }}:</span>
                                    <span class="inline-block bg-rose-50 text-rose-700 line-through px-1.5 py-0.5 rounded text-[11px] border border-rose-100">{{ $old[$k] ?: '—' }}</span>
                                    <i class="fas fa-arrow-right text-gray-400 text-[10px]"></i>
                                    <span class="inline-block bg-emerald-50 text-emerald-700 font-semibold px-1.5 py-0.5 rounded text-[11px] border border-emerald-200">{{ $new[$k] ?: '—' }}</span>
                                </div>
                                @endforeach
                            </div>
                            @else
                            <span class="text-xs text-gray-400">Tidak ada perubahan teks</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs space-y-1">
                            @if(!empty($item->pending_files['logo_file']))
                            <div><a href="{{ asset('storage/' . $item->pending_files['logo_file']) }}" target="_blank" class="text-blue-600 hover:underline"><i class="fas fa-image mr-1"></i>Logo baru</a></div>
                            @endif
                            @if(!empty($item->pending_files['pks_file']))
                            <div><a href="{{ asset('storage/' . $item->pending_files['pks_file']) }}" target="_blank" class="text-blue-600 hover:underline"><i class="fas fa-file-pdf mr-1"></i>PKS baru</a></div>
                            @endif
                            @if(empty($item->pending_files))
                            <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if($item->isPending())
                            <span class="px-2 py-0.5 bg-amber-100 text-amber-700 text-xs rounded-full font-semibold"><i class="fas fa-clock mr-1"></i>Menunggu</span>
                            @elseif($item->isApproved())
                            <span class="px-2 py-0.5 bg-green-100 text-green-700 text-xs rounded-full font-semibold"><i class="fas fa-check mr-1"></i>Disetujui</span>
                            @else
                            <span class="px-2 py-0.5 bg-red-100 text-red-700 text-xs rounded-full font-semibold"><i class="fas fa-times mr-1"></i>Ditolak</span>
                            @endif
                            @if($item->admin_notes)
                            <div class="text-[10px] text-gray-500 mt-0.5 italic">{{ Str::limit($item->admin_notes, 40) }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500">
                            <div>{{ $item->created_at->format('d M Y') }}</div>
                            <div class="text-gray-400">{{ $item->created_at->format('H:i') }}</div>
                            @if($item->reviewed_at)
                            <div class="mt-0.5 text-gray-400">Direview: {{ $item->reviewed_at->format('d M Y H:i') }}</div>
                            <div class="text-gray-400">oleh {{ $item->reviewer?->name ?? '—' }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($item->isPending())
                            <div class="flex justify-center gap-1.5" x-data>
                                {{-- Approve --}}
                                <button type="button"
                                    onclick="openApprove({{ $item->id }})"
                                    class="px-3 py-1.5 text-xs bg-green-600 text-white rounded-lg hover:bg-green-700 font-medium">
                                    <i class="fas fa-check mr-1"></i>Setujui
                                </button>
                                {{-- Reject --}}
                                <button type="button"
                                    onclick="openReject({{ $item->id }})"
                                    class="px-3 py-1.5 text-xs bg-red-500 text-white rounded-lg hover:bg-red-600 font-medium">
                                    <i class="fas fa-times mr-1"></i>Tolak
                                </button>
                            </div>
                            @else
                            <span class="text-xs text-gray-400 italic">sudah diproses</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400 text-sm">Belum ada permohonan pengaturan akun.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($items->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $items->links() }}</div>
        @endif
    </div>
</div>

{{-- Modal Approve --}}
<div id="modal-approve" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b">
            <h3 class="font-bold text-gray-800"><i class="fas fa-check-circle mr-2 text-green-500"></i>Setujui Permohonan</h3>
            <button onclick="closeApprove()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-approve" method="POST" class="p-6 space-y-4">
            @csrf
            <p class="text-sm text-gray-600">Perubahan pengaturan akun reseller akan langsung diterapkan setelah disetujui.</p>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Catatan Admin <span class="text-gray-400 font-normal">(opsional)</span></label>
                <textarea name="admin_notes" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500" placeholder="Catatan untuk reseller..."></textarea>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeApprove()" class="px-4 py-2 text-sm border border-gray-200 rounded-xl text-gray-600 hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm bg-green-600 text-white rounded-xl font-semibold hover:bg-green-700"><i class="fas fa-check mr-1"></i>Setujui</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Reject --}}
<div id="modal-reject" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md">
        <div class="flex items-center justify-between px-6 py-4 border-b">
            <h3 class="font-bold text-gray-800"><i class="fas fa-times-circle mr-2 text-red-500"></i>Tolak Permohonan</h3>
            <button onclick="closeReject()" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <form id="form-reject" method="POST" class="p-6 space-y-4">
            @csrf
            <p class="text-sm text-gray-600">Permohonan akan ditolak dan file yang diunggah akan dihapus.</p>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Alasan Penolakan <span class="text-gray-400 font-normal">(opsional)</span></label>
                <textarea name="admin_notes" rows="2" class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-red-500" placeholder="Alasan penolakan..."></textarea>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeReject()" class="px-4 py-2 text-sm border border-gray-200 rounded-xl text-gray-600 hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-5 py-2 text-sm bg-red-500 text-white rounded-xl font-semibold hover:bg-red-600"><i class="fas fa-times mr-1"></i>Tolak</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
const ROUTES = {
    @foreach($items as $item)
    {{ $item->id }}: {
        approve: '{{ route('kemitraan.settings-requests.approve', $item) }}',
        reject:  '{{ route('kemitraan.settings-requests.reject', $item) }}',
    },
    @endforeach
};
function openApprove(id) {
    document.getElementById('form-approve').action = ROUTES[id].approve;
    document.getElementById('modal-approve').classList.remove('hidden');
}
function closeApprove() { document.getElementById('modal-approve').classList.add('hidden'); }
function openReject(id) {
    document.getElementById('form-reject').action = ROUTES[id].reject;
    document.getElementById('modal-reject').classList.remove('hidden');
}
function closeReject() { document.getElementById('modal-reject').classList.add('hidden'); }
</script>
@endpush
@endsection
