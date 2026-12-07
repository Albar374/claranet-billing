{{-- MULTI CABANG — pilihan cabang di form tambah/ubah pelanggan (field `branch_id`).
     Tampil hanya bila fitur aktif dan user tidak dibatasi (atau punya > 1 cabang).
     Kosong = otomatis dari pemetaan zona → regional (observer saat simpan).
     User yang dibatasi ke TEPAT 1 cabang: hidden input ke cabangnya (hanya bila pelanggan belum bercabang).
     Variabel: $customer (null di form tambah), $wrap (true = bungkus sebagai baris grid sendiri). --}}
@php
    $bcCustomer = $customer ?? null;
    $bcWrap = $wrap ?? false;
    $bcOptions = null;
    $bcHidden = null;
    try {
        if (class_exists(\App\Support\Features\Branch\BranchAccess::class) && \App\Support\Features\Branch\BranchAccess::enabled()) {
            $bcAllowed = \App\Support\Features\Branch\BranchAccess::allowedIds();
            $bcOpts = \App\Support\Features\Branch\BranchAccess::options();
            if ($bcAllowed === null || count($bcAllowed) > 1) {
                $bcOptions = $bcOpts;
            } elseif (count($bcAllowed) === 1 && !($bcCustomer?->branch_id)) {
                $bcHidden = (int) reset($bcAllowed);
            }
        }
    } catch (\Throwable $e) {
        $bcOptions = null;
        $bcHidden = null;
    }
    $bcValue = old('branch_id', $bcCustomer?->branch_id);
@endphp
@if($bcHidden)
<input type="hidden" name="branch_id" value="{{ $bcHidden }}">
@elseif($bcOptions !== null)
@if($bcWrap)<div class="grid grid-cols-1 md:grid-cols-2 gap-5 mt-5">@endif
<div>
    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Cabang</label>
    <select name="branch_id" data-no-search class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white @error('branch_id') border-red-500 @enderror">
        <option value="">— Otomatis dari zona / regional —</option>
        @foreach($bcOptions as $bcBranch)
        <option value="{{ $bcBranch->id }}" @selected((string) $bcValue === (string) $bcBranch->id)>{{ $bcBranch->name }}</option>
        @endforeach
        @if($bcValue && !$bcOptions->firstWhere('id', (int) $bcValue))
        <option value="{{ $bcValue }}" selected>Cabang #{{ $bcValue }} (nonaktif)</option>
        @endif
    </select>
    <p class="text-[11px] text-gray-400 mt-1">Kosongkan agar mengikuti cabang zona/regional.</p>
    @error('branch_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
</div>
@if($bcWrap)</div>@endif
@endif
