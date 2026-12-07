{{-- MULTI CABANG — kartu "Cabang" di halaman Edit User (form terpisah → branches.user-branches.update).
     Tampil hanya bila tabel cabang ada, fitur aktif, dan user login boleh mengelola Cabang. Variabel: $user. --}}
@php
    $ubShow = false;
    try {
        $ubShow = \Illuminate\Support\Facades\Route::has('branches.user-branches.update')
            && \App\Support\Features\Branch\BranchAdmin::ready()
            && \App\Support\Features\Branch\BranchAdmin::enabled()
            && \App\Support\Features\Branch\BranchAdmin::canManage();
        if ($ubShow) {
            $ubOptions = \App\Support\Features\Branch\BranchAdmin::branchOptions();
            $ubSelected = \App\Support\Features\Branch\BranchAdmin::userBranchIds((int) $user->id);
        }
    } catch (\Throwable $e) {
        $ubShow = false;
    }
@endphp
@if($ubShow)
<div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
    <form method="POST" action="{{ route('branches.user-branches.update', $user->id) }}" class="space-y-4">
        @csrf
        <div>
            <p class="text-sm font-medium text-gray-700"><i class="fas fa-code-branch text-gray-400 mr-1"></i> Cabang</p>
            <p class="text-xs text-gray-500 mt-0.5">User hanya melihat data pelanggan cabang yang dicentang. Tidak dicentang sama sekali =
                {{ \App\Support\Features\Branch\BranchAdmin::setting('branch_unassigned_sees_all') ? 'melihat semua cabang' : 'tidak melihat data pelanggan' }}.
                Administrator & Developer selalu melihat semua cabang.</p>
        </div>
        @if($ubOptions)
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            @foreach($ubOptions as $ubId => $ubLabel)
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" name="branch_ids[]" value="{{ $ubId }}" @checked(in_array((int) $ubId, $ubSelected, true)) class="rounded border-gray-300 text-blue-600">
                {{ $ubLabel }}
            </label>
            @endforeach
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-5 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-save mr-1.5"></i> Simpan Cabang
            </button>
        </div>
        @else
        <p class="text-sm text-gray-400">Belum ada cabang. Tambahkan di menu <a href="{{ route('branches.index') }}" class="text-blue-600 hover:underline">Cabang</a>.</p>
        @endif
    </form>
</div>
@endif
