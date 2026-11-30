@if(session('success'))
<div class="rounded-xl bg-green-50 border border-green-200 text-green-700 px-4 py-3 text-sm"><i class="fas fa-circle-check mr-1"></i> {{ session('success') }}</div>
@endif
@if(session('error'))
<div class="rounded-xl bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><i class="fas fa-exclamation-circle mr-1"></i> {{ session('error') }}</div>
@endif
@if($errors->any())
<div class="rounded-xl bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm"><i class="fas fa-exclamation-circle mr-1"></i> {{ $errors->first() }}</div>
@endif
