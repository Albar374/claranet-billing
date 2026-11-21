@extends('layouts.app')
@section('title', 'Edit Tiket Project')
@section('breadcrumb')
<a href="{{ route('project-tickets.index') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-diagram-project mr-1"></i> Tiket Project</a>
<span class="text-gray-300 mx-1">/</span>
<a href="{{ route('project-tickets.show', $project) }}" class="text-gray-400 hover:text-gray-600">{{ $project->project_number }}</a>
<span class="text-gray-300 mx-1">/</span>
<span class="text-gray-500">Edit</span>
@endsection

@section('content')
<div class="max-w-4xl">
    <div class="mb-4">
        <h1 class="text-xl font-bold text-gray-800">Edit Tiket Project</h1>
        <p class="text-sm text-gray-500 font-mono">{{ $project->project_number }}</p>
    </div>

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded-xl mb-4">
        <ul class="list-disc list-inside">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <form method="POST" action="{{ route('project-tickets.update', $project) }}">
        @csrf @method('PUT')
        @include('project-tickets._form', ['project' => $project])
        <div class="flex justify-end gap-2 mt-5">
            <a href="{{ route('project-tickets.show', $project) }}" class="px-4 py-2 rounded-lg border border-gray-300 text-sm">Batal</a>
            <button type="submit" class="px-5 py-2 rounded-lg bg-blue-600 text-white text-sm font-medium hover:bg-blue-700">Simpan Perubahan</button>
        </div>
    </form>
</div>
@endsection
