@extends('layouts.app')
@section('title', 'Testimonial')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-globe mr-1"></i> Landing Page</span>
<i class="fas fa-chevron-right text-xs mx-1 text-gray-400"></i>
<span class="text-gray-600">Testimonial</span>
@endsection

@section('content')
<div class="space-y-4">
    <div>
        <h1 class="text-xl font-bold text-gray-800">Manajemen Testimonial</h1>
        <p class="text-xs text-gray-500 mt-0.5">Ulasan pelanggan yang ditampilkan di landing page</p>
    </div>

    @if(session('success'))
    <div class="flex items-center gap-3 px-4 py-3 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    {{-- Add form --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <h3 class="font-semibold text-gray-800 text-sm mb-4 flex items-center gap-2">
            <i class="fas fa-plus-circle text-blue-500"></i> Tambah Testimonial
        </h3>
        <form method="POST" action="{{ route('lp.testimonials.store') }}" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama <span class="text-red-500">*</span></label>
                    <input type="text" name="name" required
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Jabatan</label>
                    <input type="text" name="position" placeholder="Manager, Pemilik Usaha, dll."
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Perusahaan / Lokasi</label>
                    <input type="text" name="company"
                           class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Ulasan <span class="text-red-500">*</span></label>
                <textarea name="content" rows="3" required
                          placeholder="Tulis ulasan pelanggan di sini..."
                          class="w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"></textarea>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Foto Profil</label>
                    <input type="file" name="avatar" accept="image/*"
                           class="w-full text-xs text-gray-500 file:mr-2 file:py-1.5 file:px-2 file:rounded-lg file:border-0 file:text-xs file:bg-blue-50 file:text-blue-700">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Logo Perusahaan</label>
                    <input type="file" name="company_logo" accept="image/*"
                           class="w-full text-xs text-gray-500 file:mr-2 file:py-1.5 file:px-2 file:rounded-lg file:border-0 file:text-xs file:bg-blue-50 file:text-blue-700">
                </div>
                <div>
                    <button type="submit" class="w-full py-2 bg-blue-600 text-white text-sm font-semibold rounded-lg hover:bg-blue-700 transition-colors">
                        <i class="fas fa-plus mr-1"></i> Tambah Testimonial
                    </button>
                </div>
            </div>
        </form>
    </div>

    {{-- List --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse($testimonials as $t)
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-start justify-between gap-2 mb-3">
                <div class="flex items-center gap-3">
                    @if($t->avatar)
                    <img src="{{ storage_url($t->avatar) }}" class="w-10 h-10 rounded-full object-cover shrink-0">
                    @else
                    <div class="w-10 h-10 rounded-full flex items-center justify-center text-white text-sm font-bold shrink-0" style="background:#2563eb">
                        {{ strtoupper(substr($t->name,0,1)) }}
                    </div>
                    @endif
                    <div>
                        <p class="font-semibold text-gray-800 text-sm">{{ $t->name }}</p>
                        @if($t->position || $t->company)
                        <p class="text-xs text-gray-400">{{ implode(' · ', array_filter([$t->position, $t->company])) }}</p>
                        @endif
                    </div>
                </div>
                @if($t->is_active)
                <span class="inline-flex items-center px-2 py-0.5 bg-green-100 text-green-700 text-xs rounded-full shrink-0">Aktif</span>
                @else
                <span class="inline-flex items-center px-2 py-0.5 bg-gray-100 text-gray-500 text-xs rounded-full shrink-0">Nonaktif</span>
                @endif
            </div>
            <p class="text-gray-600 text-sm leading-relaxed mb-4">"{{ $t->content }}"</p>
            <div class="flex items-center justify-between pt-3 border-t border-gray-50">
                <div class="flex gap-1 text-yellow-400 text-xs">
                    @for($i=0;$i<5;$i++)<i class="fas fa-star"></i>@endfor
                </div>
                <div class="flex gap-1">
                    <button onclick="openTestimonialEdit({{ $t->id }}, '{{ addslashes($t->name) }}', '{{ addslashes($t->position) }}', '{{ addslashes($t->company) }}', {{ $t->sort_order }}, {{ $t->is_active ? 1 : 0 }}, '{{ addslashes($t->content) }}')"
                            class="p-1.5 text-blue-500 hover:bg-blue-50 rounded-lg text-xs" title="Edit">
                        <i class="fas fa-pen"></i>
                    </button>
                    <form method="POST" action="{{ route('lp.testimonials.destroy', $t) }}" onsubmit="return confirm('Hapus testimonial ini?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="p-1.5 text-red-500 hover:bg-red-50 rounded-lg text-xs" title="Hapus">
                            <i class="fas fa-trash"></i>
                        </button>
                    </form>
                </div>
            </div>
        </div>
        @empty
        <div class="col-span-3 py-12 text-center text-gray-400">
            <i class="fas fa-star text-3xl mb-2 block"></i>
            <p>Belum ada testimonial</p>
        </div>
        @endforelse
    </div>
</div>

{{-- Edit Modal --}}
<div id="modal-testimonial-edit" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) this.classList.add('hidden')">
    <div style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:460px;overflow:hidden;max-height:90vh;overflow-y:auto">
        <div style="padding:20px 24px 0">
            <p style="font-size:15px;font-weight:700;color:#111827;margin:0 0 16px">Edit Testimonial</p>
        </div>
        <form id="form-testimonial-edit" method="POST" enctype="multipart/form-data">
            @csrf @method('PUT')
            <div style="padding:0 24px 24px;display:flex;flex-direction:column;gap:12px">
                <div class="grid" style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                    <div>
                        <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px">Nama</label>
                        <input type="text" id="edit-t-name" name="name" required
                               style="width:100%;padding:8px 12px;border:1.5px solid #d1d5db;border-radius:8px;font-size:13px;box-sizing:border-box">
                    </div>
                    <div>
                        <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px">Jabatan</label>
                        <input type="text" id="edit-t-pos" name="position"
                               style="width:100%;padding:8px 12px;border:1.5px solid #d1d5db;border-radius:8px;font-size:13px;box-sizing:border-box">
                    </div>
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px">Perusahaan</label>
                    <input type="text" id="edit-t-company" name="company"
                           style="width:100%;padding:8px 12px;border:1.5px solid #d1d5db;border-radius:8px;font-size:13px;box-sizing:border-box">
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px">Ulasan</label>
                    <textarea id="edit-t-content" name="content" rows="4" required
                              style="width:100%;padding:8px 12px;border:1.5px solid #d1d5db;border-radius:8px;font-size:13px;box-sizing:border-box;resize:none"></textarea>
                </div>
                <div style="display:flex;gap:10px;align-items:flex-end">
                    <div style="flex:1">
                        <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px">Urutan</label>
                        <input type="number" id="edit-t-order" name="sort_order" min="0"
                               style="width:100%;padding:8px 12px;border:1.5px solid #d1d5db;border-radius:8px;font-size:13px;box-sizing:border-box">
                    </div>
                    <div style="flex:1;padding-bottom:4px">
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer">
                            <input type="checkbox" id="edit-t-active" name="is_active" value="1" style="width:16px;height:16px">
                            <span style="font-size:13px;font-weight:500;color:#374151">Aktif</span>
                        </label>
                    </div>
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:4px">Foto baru (opsional)</label>
                    <input type="file" name="avatar" accept="image/*" style="font-size:12px">
                </div>
                <div style="display:flex;gap:10px;margin-top:4px">
                    <button type="button" onclick="document.getElementById('modal-testimonial-edit').classList.add('hidden')"
                            style="flex:1;background:#f3f4f6;color:#374151;padding:10px;border-radius:10px;border:none;cursor:pointer;font-size:13px">Batal</button>
                    <button type="submit"
                            style="flex:1;background:#2563eb;color:#fff;padding:10px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600">Simpan</button>
                </div>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
function openTestimonialEdit(id, name, pos, company, order, active, content) {
    document.getElementById('edit-t-name').value = name;
    document.getElementById('edit-t-pos').value = pos || '';
    document.getElementById('edit-t-company').value = company || '';
    document.getElementById('edit-t-content').value = content;
    document.getElementById('edit-t-order').value = order;
    document.getElementById('edit-t-active').checked = !!active;
    document.getElementById('form-testimonial-edit').action = '/lp/testimonials/' + id;
    document.getElementById('modal-testimonial-edit').classList.remove('hidden');
}
</script>
@endpush
@endsection
