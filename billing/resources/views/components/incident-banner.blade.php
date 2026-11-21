<div class="space-y-2">
    @foreach($incidents as $inc)
    @php
        $last = $inc->updates->first();
        $tone = match ($inc->severity) {
            'critical'    => ['bg-red-50 border-red-200', 'text-red-700', 'bg-red-100 text-red-600', 'fa-triangle-exclamation'],
            'maintenance' => ['bg-blue-50 border-blue-200', 'text-blue-700', 'bg-blue-100 text-blue-600', 'fa-screwdriver-wrench'],
            'minor'       => ['bg-yellow-50 border-yellow-200', 'text-yellow-800', 'bg-yellow-100 text-yellow-600', 'fa-circle-exclamation'],
            default       => ['bg-orange-50 border-orange-200', 'text-orange-700', 'bg-orange-100 text-orange-600', 'fa-triangle-exclamation'],
        };
    @endphp
    <div class="rounded-2xl border {{ $tone[0] }} p-4">
        <div class="flex items-start gap-3">
            <div class="w-9 h-9 rounded-xl {{ $tone[2] }} flex items-center justify-center shrink-0">
                <i class="fas {{ $tone[3] }}"></i>
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="font-semibold text-sm {{ $tone[1] }}">
                        {{ $inc->severity === 'maintenance' ? 'Pemeliharaan Jaringan' : 'Gangguan di Area Anda' }}
                    </p>
                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full {{ $inc->statusBadge() }}">{{ $inc->statusLabel() }}</span>
                </div>
                <p class="text-sm text-gray-800 mt-0.5">{{ $inc->title }}</p>
                @if($last?->message)
                    <p class="text-xs text-gray-600 mt-1">{{ \Illuminate\Support\Str::limit($last->message, 180) }}</p>
                @endif
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 mt-2 text-[11px] text-gray-500">
                    <span><i class="far fa-clock mr-1"></i>Sejak {{ ($inc->started_at ?? $inc->created_at)?->isoFormat('D MMM, HH:mm') }}</span>
                    @if($inc->eta_at)
                        <span><i class="fas fa-hourglass-half mr-1"></i>Estimasi selesai {{ $inc->eta_at->isoFormat('D MMM, HH:mm') }}</span>
                    @endif
                    @if(\Illuminate\Support\Facades\Route::has('status.incident'))
                        <a href="{{ route('status.incident', $inc) }}" class="font-semibold {{ $tone[1] }} hover:underline">Lihat detail <i class="fas fa-arrow-right text-[10px]"></i></a>
                    @endif
                </div>
                <p class="text-[11px] text-gray-500 mt-1">Tim kami sedang menangani. Anda tidak perlu membuat tiket baru untuk gangguan ini.</p>
            </div>
        </div>
    </div>
    @endforeach
</div>
