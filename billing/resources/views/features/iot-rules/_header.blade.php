{{-- MODUL PERANGKAT IoT — Aturan & Peringatan: tab modul IoT (bila ada) + pesan flash. --}}
@if(view()->exists('features.iot._tabs'))
    @include('features.iot._tabs')
@else
    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm"><i class="fas fa-check-circle mr-1"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm"><i class="fas fa-circle-exclamation mr-1"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">@foreach($errors->all() as $__e)<div>{{ $__e }}</div>@endforeach</div>
    @endif
@endif
