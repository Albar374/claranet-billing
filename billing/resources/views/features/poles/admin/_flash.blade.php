@if($errors->any())
<div class="px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
    <ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
</div>
@endif
