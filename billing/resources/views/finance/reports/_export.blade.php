{{-- Tombol export PDF & Excel; mempertahankan filter periode aktif. --}}
<a href="{{ request()->fullUrlWithQuery(['export' => 'excel']) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-sm border border-green-300 text-green-700 bg-green-50 hover:bg-green-100">
    <i class="fas fa-file-excel"></i> Excel
</a>
<a href="{{ request()->fullUrlWithQuery(['export' => 'pdf']) }}" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-sm border border-red-300 text-red-700 bg-red-50 hover:bg-red-100">
    <i class="fas fa-file-pdf"></i> PDF
</a>
