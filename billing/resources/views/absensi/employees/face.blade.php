@extends('layouts.app')

@section('title', 'Rekam Wajah Karyawan')

@section('content')
<div class="space-y-6 max-w-3xl" x-data="faceEnroll()">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Rekam Wajah</h1>
            <p class="text-sm text-gray-500 mt-1">{{ $employee->full_name }} · {{ $employee->employee_code }}</p>
        </div>
        <a href="{{ route('absensi.employees.index') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Kembali
        </a>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-6 space-y-5">
        <div class="flex items-start gap-4">
            <span class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0 {{ $employee->faceProfile ? 'bg-green-100 text-green-600' : 'bg-amber-100 text-amber-600' }}">
                <i class="fas {{ $employee->faceProfile ? 'fa-face-smile' : 'fa-face-meh-blank' }} text-xl"></i>
            </span>
            <div class="text-sm">
                @if($employee->faceProfile)
                    <p class="font-semibold text-gray-800">Wajah sudah terdaftar ({{ $employee->faceProfile->sample_count }} sampel)</p>
                    <p class="text-gray-500">Diperbarui {{ $employee->faceProfile->updated_at->translatedFormat('d M Y H:i') }} oleh {{ $employee->faceProfile->updated_by ?? '-' }}. Merekam ulang akan mengganti sampel lama.</p>
                @else
                    <p class="font-semibold text-gray-800">Wajah belum terdaftar</p>
                    <p class="text-gray-500">Karyawan belum bisa absensi sampai wajahnya direkam.</p>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Ambang jarak wajah</label>
                <input type="number" step="0.01" min="0.3" max="0.9" x-model="threshold" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <p class="text-[11px] text-gray-400 mt-1">Makin kecil makin ketat. Default {{ \App\Services\AbsensiService::setting('absensi_face_threshold') }}.</p>
            </div>
            <div class="flex items-end">
                <button type="button" @click="start()" :disabled="busy" class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold text-white disabled:opacity-50" style="background:#1d4ed8">
                    <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-camera'"></i>
                    <span x-text="busy ? 'Memproses...' : '{{ $employee->faceProfile ? 'Rekam Ulang' : 'Mulai Rekam' }} ({{ $sampleCount }} sampel)'"></span>
                </button>
            </div>
        </div>

        <template x-if="error"><div class="p-3 rounded-lg bg-red-50 border border-red-200 text-sm text-red-700" x-text="error"></div></template>

        @if($employee->faceProfile)
        <form method="POST" action="{{ route('absensi.employees.face.update', $employee) }}" class="flex flex-wrap items-end gap-3 pt-4 border-t border-gray-100">
            @csrf @method('PUT')
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Ubah ambang tanpa rekam ulang</label>
                <input type="number" step="0.01" min="0.3" max="0.9" name="confidence_threshold" value="{{ $employee->faceProfile->confidence_threshold }}" class="border border-gray-300 rounded-lg px-3 py-2 text-sm w-32">
            </div>
            <button class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-700 hover:bg-gray-50">Simpan Ambang</button>
        </form>
        @endif

        <div class="p-3 rounded-xl bg-blue-50 border border-blue-100 text-xs text-blue-800 leading-relaxed">
            <i class="fas fa-circle-info mr-1"></i> Gunakan perangkat berkamera (HTTPS). Minta karyawan menghadap kamera, kedip sekali, lalu gerakkan kepala sedikit untuk setiap sampel.
        </div>
    </div>
</div>

@push('scripts')
<script src="{{ asset('lib/face-api/face-api.min.js') }}"></script>
<script src="{{ asset('js/absen-face.js') }}"></script>
<script>
function faceEnroll() {
    return {
        busy: false, error: '',
        threshold: '{{ $employee->faceProfile->confidence_threshold ?? \App\Services\AbsensiService::setting('absensi_face_threshold') }}',
        async start() {
            this.error = ''; this.busy = true;
            try {
                const face = await AbsenFace.capture({ mode: 'enroll', sampleCount: {{ $sampleCount }}, modelUrl: '{{ asset('lib/face-api/models') }}' });
                const res = await fetch('{{ route('absensi.employees.face.store', $employee) }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ samples: face.samples, confidence_threshold: Number(this.threshold) }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || 'Gagal menyimpan data wajah.');
                window.location = data.redirect;
            } catch (e) {
                this.error = e.message || String(e);
            } finally {
                this.busy = false;
            }
        },
    };
}
</script>
@endpush
@endsection
