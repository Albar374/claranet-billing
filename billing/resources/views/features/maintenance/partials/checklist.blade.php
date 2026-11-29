{{-- Checklist tugas perawatan: $t (MaintenanceTask + items), $canFill, $ticketEnabled, $itemRoute, $completeRoute (nama route). --}}
@php
    $ckInp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $filled = $t->items->whereNotNull('result')->count();
    $total = $t->items->count();
@endphp
<div class="bg-white rounded-xl shadow-sm border border-gray-100">
    <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
        <h2 class="font-semibold text-gray-800"><i class="fas fa-list-check text-blue-500 mr-1"></i> Checklist</h2>
        <span class="text-xs text-gray-500">{{ $filled }}/{{ $total }} terisi</span>
    </div>
    <div class="divide-y divide-gray-100">
        @foreach($t->items as $it)
        <div class="px-5 py-4" x-data="{ open: {{ $canFill && !$it->result ? 'true' : 'false' }}, result: @js(old('result') && (int) old('_item') === $it->id ? old('result') : ($it->result ?? '')) }">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="font-medium text-gray-800">{{ $it->position }}. {{ $it->label }}</p>
                    <p class="text-xs text-gray-400">
                        @if($it->require_photo)<i class="fas fa-camera mr-0.5"></i> wajib foto @endif
                        @if($it->require_value)<span class="ml-2"><i class="fas fa-gauge mr-0.5"></i> wajib angka{{ $it->value_unit ? ' (' . $it->value_unit . ')' : '' }}</span>@endif
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    @if($it->result === 'ok')
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-green-50 text-green-700"><i class="fas fa-check"></i> OK</span>
                    @elseif($it->result === 'not_ok')
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-red-50 text-red-700"><i class="fas fa-xmark"></i> Tidak OK</span>
                    @else
                    <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-500">Belum diisi</span>
                    @endif
                    @if($canFill)
                    <button type="button" @click="open = !open" class="px-2 py-1 text-xs text-blue-600 hover:bg-blue-50 rounded"><i class="fas fa-pen"></i> <span x-text="open ? 'Tutup' : 'Isi'"></span></button>
                    @endif
                </div>
            </div>

            @if($it->result)
            <div class="mt-2 flex flex-wrap items-start gap-4 text-sm text-gray-600">
                @if($it->valueDisplay())<p><span class="text-gray-400">Nilai:</span> <b>{{ $it->valueDisplay() }}</b></p>@endif
                @if($it->note)<p><span class="text-gray-400">Catatan:</span> {{ $it->note }}</p>@endif
                @if($it->ticket_id)<p><span class="text-gray-400">Tiket:</span> {{ $it->ticket?->ticket_number ?? '#' . $it->ticket_id }} <span class="text-xs">({{ $it->ticket?->status ?? '-' }})</span></p>@endif
                <p class="text-xs text-gray-400">{{ $it->checker?->name ?? '-' }} · {{ $it->checked_at?->format('d/m/Y H:i') }}</p>
                @if($it->photoUrl())
                <a href="{{ $it->photoUrl() }}" target="_blank" rel="noopener"><img src="{{ $it->photoUrl() }}" alt="Foto {{ $it->label }}" class="h-20 w-20 object-cover rounded-lg border border-gray-200"></a>
                @endif
            </div>
            @endif

            @if($canFill)
            <form method="POST" action="{{ route($itemRoute, $it->id) }}" enctype="multipart/form-data" x-show="open" x-cloak class="mt-3 grid grid-cols-1 md:grid-cols-2 gap-3 p-3 bg-gray-50 rounded-xl">
                @csrf
                <input type="hidden" name="_item" value="{{ $it->id }}">
                <div class="md:col-span-2 flex gap-4 text-sm">
                    <label class="flex items-center gap-2"><input type="radio" name="result" value="ok" x-model="result" required> <span class="text-green-700 font-medium">OK</span></label>
                    <label class="flex items-center gap-2"><input type="radio" name="result" value="not_ok" x-model="result"> <span class="text-red-600 font-medium">Tidak OK</span></label>
                </div>
                @if($it->require_value || $it->value !== null)
                <div>
                    <label class="block text-xs text-gray-500 mb-1">Nilai{{ $it->value_unit ? ' (' . $it->value_unit . ')' : '' }}{{ $it->require_value ? ' *' : '' }}</label>
                    <input type="number" step="any" name="value" value="{{ $it->value }}" @if($it->require_value) required @endif class="{{ $ckInp }}">
                </div>
                @endif
                <div>
                    <label class="block text-xs text-gray-500 mb-1">Foto{{ $it->require_photo && !$it->photo ? ' *' : '' }} <span class="text-gray-400">(maks 5 MB)</span></label>
                    <input type="file" name="photo" accept="image/*" capture="environment" @if($it->require_photo && !$it->photo) required @endif class="block w-full text-sm text-gray-600">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs text-gray-500 mb-1">Catatan</label>
                    <input type="text" name="note" maxlength="255" value="{{ $it->note }}" class="{{ $ckInp }}" placeholder="Opsional">
                </div>
                @if($ticketEnabled && !$it->ticket_id)
                <label class="md:col-span-2 flex items-center gap-2 text-sm text-gray-700" x-show="result === 'not_ok'">
                    <input type="checkbox" name="create_ticket" value="1" class="rounded"> Buat tiket perbaikan (Tiket Gangguan) untuk temuan ini
                </label>
                @endif
                <div class="md:col-span-2">
                    <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-floppy-disk"></i> Simpan</button>
                </div>
            </form>
            @endif
        </div>
        @endforeach
    </div>

    @if($canFill)
    <form method="POST" action="{{ route($completeRoute, $t->id) }}" class="px-5 py-4 border-t border-gray-100 bg-gray-50 rounded-b-xl space-y-3">
        @csrf
        <label class="block text-sm font-medium text-gray-700">Catatan penyelesaian</label>
        <textarea name="notes" rows="2" maxlength="2000" class="{{ $ckInp }}" placeholder="Opsional">{{ old('notes') }}</textarea>
        <button type="submit" @if($filled < $total) disabled title="Isi semua butir checklist dulu" @endif
                data-confirm="Selesaikan tugas perawatan ini? Jadwal berikutnya akan dibuat otomatis."
                class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed">
            <i class="fas fa-circle-check"></i> Selesaikan Tugas
        </button>
        @if($filled < $total)<p class="text-xs text-gray-500">Masih {{ $total - $filled }} butir belum diisi.</p>@endif
    </form>
    @endif
</div>
