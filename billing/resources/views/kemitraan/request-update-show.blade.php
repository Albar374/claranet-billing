@extends('layouts.app')
@section('title', 'Detail Request — #' . $req->id)
@section('breadcrumb')
<a href="#" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Kemitraan</a>
<span class="mx-1 text-gray-300">/</span>
<a href="{{ route('kemitraan.request-update') }}" class="text-gray-400 hover:text-gray-600">Request Update</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">#{{ $req->id }}</span>
@endsection

@section('content')
<div class="mb-4">
    <a href="{{ route('kemitraan.request-update') }}" class="text-sm text-blue-600 hover:underline"><i class="fas fa-arrow-left mr-1"></i> Kembali</a>
    <h1 class="text-2xl font-bold text-gray-800 mt-2">Detail Permintaan #{{ $req->id }}</h1>
</div>

@if(session('error'))<div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm mb-4">{{ session('error') }}</div>@endif

@include('kemitraan._request-update-detail')

@push('scripts')
<script>
// Fungsi dipakai oleh partial detail (inline onclick/onchange di partial).
function prepareSubmit(form) {
    const notesEl = document.getElementById('adminNotes');
    const hidden  = form.querySelector('.admin-notes-hidden');
    if (notesEl && hidden) hidden.value = notesEl.value;
    return confirm('Apakah Anda yakin?');
}
function toggleChangedOnly(cb) {
    const table = cb.closest('.bg-white')?.querySelector('.diff-table');
    if (!table) return;
    table.querySelectorAll('tbody tr').forEach(r => {
        r.style.display = cb.checked && r.dataset.changed !== '1' ? 'none' : '';
    });
}
</script>
@endpush
@endsection
