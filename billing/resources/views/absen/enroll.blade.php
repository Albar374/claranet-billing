@extends($layout)

@section('title', 'Rekam Wajah')

@section('content')
<div class="space-y-4 max-w-5xl">
@include('absen._nav')

<div x-data="absenEnroll()" class="space-y-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Rekam Wajah</h1>
        <p class="text-sm text-gray-500 mt-1">Data wajah dipakai untuk memverifikasi setiap absensi Anda.</p>
    </div>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-6">
        @if($employee->faceProfile)
            <div class="flex items-start gap-4">
                <span class="w-12 h-12 rounded-xl bg-green-100 text-green-600 flex items-center justify-center shrink-0"><i class="fas fa-face-smile text-xl"></i></span>
                <div>
                    <h2 class="font-bold text-gray-800">Wajah sudah terdaftar</h2>
                    <p class="text-sm text-gray-500 mt-1">{{ $employee->faceProfile->sample_count }} sampel · diperbarui {{ $employee->faceProfile->updated_at->translatedFormat('d M Y H:i') }}</p>
                    <p class="text-sm text-gray-500 mt-2">Untuk merekam ulang (mis. wajah gagal dikenali), minta admin HR mereset data wajah Anda.</p>
                    <a href="{{ route('absen.scan') }}" class="inline-flex items-center gap-2 mt-4 px-4 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8"><i class="fas fa-face-smile"></i> Absen Sekarang</a>
                </div>
            </div>
        @elseif(!$canEnroll)
            <div class="flex items-start gap-4">
                <span class="w-12 h-12 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center shrink-0"><i class="fas fa-user-lock text-xl"></i></span>
                <div>
                    <h2 class="font-bold text-gray-800">Rekam wajah dilakukan oleh admin</h2>
                    <p class="text-sm text-gray-500 mt-1">Hubungi admin HR untuk merekam wajah Anda sebelum bisa absensi.</p>
                </div>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-center">
                <div class="space-y-3 text-sm text-gray-600">
                    <h2 class="font-bold text-gray-800 text-base">Cara rekam wajah</h2>
                    <ol class="space-y-2">
                        @foreach([
                            'Cari tempat dengan cahaya terang dari depan.',
                            'Lepas masker, topi, atau kacamata gelap.',
                            'Posisikan wajah di dalam bingkai oval.',
                            'Kedip sekali dan gerakkan kepala sedikit, lalu ambil sampel.',
                            "Ulangi sampai {$sampleCount} sampel terkumpul.",
                        ] as $i => $step)
                        <li class="flex gap-3"><span class="w-6 h-6 rounded-full bg-blue-100 text-blue-700 text-xs font-bold flex items-center justify-center shrink-0">{{ $i + 1 }}</span><span>{{ $step }}</span></li>
                        @endforeach
                    </ol>
                </div>
                <div class="text-center p-6 rounded-xl bg-gray-50 border border-dashed border-gray-300">
                    <div class="w-20 h-20 mx-auto rounded-full bg-blue-100 text-blue-600 flex items-center justify-center mb-3"><i class="fas fa-camera text-3xl"></i></div>
                    <template x-if="error"><p class="mb-3 text-sm text-red-600" x-text="error"></p></template>
                    <button type="button" @click="start()" :disabled="busy" class="inline-flex items-center gap-2 px-5 py-3 rounded-xl text-sm font-semibold text-white disabled:opacity-50" style="background:#1d4ed8">
                        <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-video'"></i> <span x-text="busy ? 'Memproses...' : 'Mulai Rekam Wajah'"></span>
                    </button>
                </div>
            </div>
        @endif
    </div>
</div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('lib/face-api/face-api.min.js') }}"></script>
<script src="{{ asset('js/absen-face.js') }}"></script>
<script>
function absenEnroll() {
    return {
        busy: false, error: '',
        async start() {
            this.error = ''; this.busy = true;
            try {
                const face = await AbsenFace.capture({ mode: 'enroll', sampleCount: {{ $sampleCount }} });
                const res = await fetch('{{ route('absen.enroll.store') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ samples: face.samples }),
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
