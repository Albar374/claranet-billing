@extends('layouts.app')
@section('title', 'Buat Tiket Project')
@section('breadcrumb')
<a href="{{ route('project-tickets.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-diagram-project mr-1"></i> Tiket Project</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-500">Buat</span>
@endsection

@section('content')
<div class="max-w-4xl">
    <div class="mb-4">
        <h1 class="text-xl font-bold text-gray-800">Buat Tiket Project</h1>
    </div>

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl mb-4">
        <ul class="list-disc list-inside">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="POST" action="{{ route('project-tickets.store') }}">
        @csrf
        @include('project-tickets._form', ['project' => null])
        <div class="flex flex-wrap justify-end gap-2 mt-5">
            <a href="{{ route('project-tickets.index') }}" class="px-4 py-2 rounded-lg border border-gray-300 text-sm">Batal</a>
            <button type="submit" class="px-5 py-2 rounded-lg border border-blue-600 text-blue-600 text-sm font-medium hover:bg-blue-50">Simpan Project</button>
            <button type="submit" name="send_notification" value="1"
                    class="inline-flex items-center gap-2 px-5 py-2 rounded-lg bg-green-600 text-white text-sm font-medium hover:bg-green-700">
                <i class="fab fa-whatsapp"></i> Simpan &amp; Kirim WA Teknisi
            </button>
        </div>
    </form>
</div>
@endsection
