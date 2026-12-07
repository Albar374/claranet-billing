{{-- MULTI CABANG — pemilih cabang aktif di header admin (layouts.app). Tampil hanya bila fitur aktif
     dan user punya > 1 cabang yang bisa dipilih. Gagal apa pun → tidak tampil (tak memecah layout). --}}
@php
    $bsOptions = null;
    $bsActive = null;
    try {
        if (class_exists(\App\Support\Features\Branch\BranchAccess::class)
            && \Illuminate\Support\Facades\Route::has('branch.switch')
            && \App\Support\Features\Branch\BranchAccess::enabled()) {
            $bsOptions = \App\Support\Features\Branch\BranchAccess::options();
            if ($bsOptions->count() > 1) {
                $bsActive = \App\Support\Features\Branch\BranchAccess::activeId();
            } else {
                $bsOptions = null;
            }
        }
    } catch (\Throwable $e) {
        $bsOptions = null;
    }
@endphp
@if($bsOptions)
<form method="POST" action="{{ route('branch.switch') }}" class="hidden md:flex items-center gap-1 rounded-xl border border-gray-200 bg-gray-50 px-2 py-1"
      title="Cabang aktif — data yang tampil dibatasi ke cabang ini">
    @csrf
    <i class="fas fa-code-branch text-gray-400 text-xs"></i>
    <select name="branch_id" data-no-search onchange="this.form.submit()"
            class="bg-transparent border-0 text-xs font-semibold text-gray-700 focus:ring-0 py-0.5 pr-6 pl-1 max-w-[11rem]">
        <option value="">Semua cabang</option>
        @foreach($bsOptions as $bsBranch)
        <option value="{{ $bsBranch->id }}" @selected((int) $bsActive === (int) $bsBranch->id)>{{ $bsBranch->name }}</option>
        @endforeach
    </select>
</form>
@endif
