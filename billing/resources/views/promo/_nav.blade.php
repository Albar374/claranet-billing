{{-- Header + tab navigasi halaman Kode Promo & Referral --}}
<div class="flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Kode Promo &amp; Referral</h1>
        <p class="text-gray-500 text-sm mt-1">Kupon diskon pendaftaran/tagihan dan program ajak teman pelanggan</p>
    </div>
    @if(!empty($showCreate))
    <a href="{{ route('promo.create') }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">
        <i class="fas fa-plus"></i> Buat Kode Promo
    </a>
    @endif
</div>
<div class="flex gap-1 border-b border-gray-200 overflow-x-auto">
    @foreach([
        ['promo.index', 'fa-ticket', 'Kupon'],
        ['promo.usages', 'fa-receipt', 'Pemakaian'],
        ['promo.referrals', 'fa-user-group', 'Referral'],
    ] as [$r, $ic, $lbl])
    <a href="{{ route($r) }}"
       class="px-4 py-2.5 text-sm font-medium whitespace-nowrap border-b-2 -mb-px {{ request()->routeIs($r) ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
        <i class="fas {{ $ic }} mr-1.5"></i>{{ $lbl }}
    </a>
    @endforeach
</div>
@if(session('success'))
<div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
    <i class="fas fa-check-circle"></i> {{ session('success') }}
</div>
@endif
@if(session('error'))
<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
    <i class="fas fa-exclamation-circle"></i> {{ session('error') }}
</div>
@endif
@if($errors->any())
<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
    <ul class="list-disc pl-5 space-y-0.5">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
</div>
@endif
