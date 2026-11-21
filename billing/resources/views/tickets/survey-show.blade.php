@extends('layouts.app')
@section('title', 'Detail Tiket Survei')
@section('breadcrumb')
<span class="text-gray-400"><a href="{{ route('survey-tickets.index') }}" class="hover:text-gray-600"><i class="fas fa-clipboard-list mr-1"></i> Tiket Survei</a></span>
<span class="text-gray-300 mx-2">/</span>
<span class="text-gray-600">{{ $ticket->ticket_number }}</span>
@endsection

@section('content')
@php $p = $ticket->prospect; @endphp
<div class="space-y-4 max-w-5xl">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-xl font-bold text-gray-800">Detail Tiket Survei</h1>
            <p class="text-xs text-gray-400 mt-0.5">{{ $ticket->ticket_number }}</p>
        </div>
        <div class="flex items-center gap-2">
            @if($ticket->surveyed_at && !$isTechnician)
                @if($p && in_array($p->status, ['pending', 'on_hold']))
                <form method="POST" action="{{ route('survey-tickets.to-queue', $ticket) }}">
                    @csrf
                    <button type="button"
                            onclick="confirmDialog('Lokasi layak dipasang? {{ addslashes($p->name) }} akan di-approve & masuk Antrian Pelanggan Baru, dan tiket survei ditutup.', function(){ this.closest('form')?.submit(); }.bind(this), 'Ya, Masukkan Antrian')"
                            class="inline-flex items-center gap-1.5 px-3 py-2 bg-indigo-600 text-white text-xs font-medium rounded-lg hover:bg-indigo-700">
                        <i class="fas fa-user-check"></i> Layak Pasang → Antrian Pelanggan Baru
                    </button>
                </form>
                @endif
                <form method="POST" action="{{ route('survey-tickets.complete', $ticket) }}">
                    @csrf
                    <button type="button"
                            onclick="confirmDialog('Tandai tiket survei {{ $ticket->ticket_number }} selesai? Tiket akan keluar dari daftar aktif.', function(){ this.closest('form')?.submit(); }.bind(this), 'Ya, Selesai')"
                            class="inline-flex items-center gap-1.5 px-3 py-2 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700">
                        <i class="fas fa-check-circle"></i> Tandai Selesai
                    </button>
                </form>
            @endif
            <a href="{{ route('survey-tickets.index') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 bg-white border border-gray-200 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-50">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
        @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
    </div>
    @endif

    {{-- Status --}}
    <div class="flex items-center gap-2 flex-wrap">
        @if($ticket->surveyed_at)
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700"><i class="fas fa-check-circle"></i> Selesai Survei · {{ $ticket->surveyed_at->format('d M Y H:i') }}</span>
        @elseif($ticket->technicians->isNotEmpty())
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-700"><i class="fas fa-user-clock"></i> Dijadwalkan</span>
        @else
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-700"><i class="fas fa-clock"></i> Belum Dijadwalkan</span>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">

        {{-- ============ KIRI: Data Calon Pelanggan ============ --}}
        <div class="space-y-4">
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-user mr-2 text-indigo-500"></i>Data Calon Pelanggan</h3>
                    @if($p)
                    <a href="{{ route('prospects.show', $p) }}" class="text-xs text-indigo-600 hover:underline"><i class="fas fa-external-link-alt mr-1"></i>Detail Lengkap</a>
                    @endif
                </div>
                @if($p)
                <dl class="text-sm divide-y divide-gray-100">
                    <div class="flex justify-between py-1.5"><dt class="text-gray-500">Nama</dt><dd class="text-gray-800 font-medium text-right">{{ $p->name }}</dd></div>
                    <div class="flex justify-between py-1.5"><dt class="text-gray-500">WhatsApp</dt><dd class="text-gray-800 text-right">{{ $p->whatsapp ?? '—' }}</dd></div>
                    <div class="flex justify-between py-1.5"><dt class="text-gray-500">Paket</dt><dd class="text-gray-800 text-right">{{ $p->package->name ?? '—' }}</dd></div>
                    <div class="flex justify-between py-1.5"><dt class="text-gray-500">Zona</dt><dd class="text-gray-800 text-right">{{ $p->zone->name ?? '—' }}</dd></div>
                    <div class="flex justify-between py-1.5"><dt class="text-gray-500">ODP</dt><dd class="text-gray-800 text-right">{{ $p->odp->name ?? '—' }}</dd></div>
                    <div class="py-1.5"><dt class="text-gray-500 mb-1">Alamat</dt><dd class="text-gray-800">{{ $p->address ?? '—' }}</dd></div>
                    @if($p->latitude && $p->longitude)
                    <div class="flex justify-between py-1.5">
                        <dt class="text-gray-500">Lokasi</dt>
                        <dd class="text-right">
                            <a href="{{ $p->google_maps_link }}" target="_blank" class="text-indigo-600 hover:underline">
                                <i class="fas fa-map-pin mr-1"></i>{{ number_format($p->latitude, 5) }}, {{ number_format($p->longitude, 5) }}
                            </a>
                        </dd>
                    </div>
                    @endif
                    @if($p->notes)
                    <div class="py-1.5"><dt class="text-gray-500 mb-1">Catatan</dt><dd class="text-gray-700 text-xs whitespace-pre-line">{{ $p->notes }}</dd></div>
                    @endif
                </dl>
                @else
                <p class="text-sm text-gray-400 italic">Data calon pelanggan tidak tersedia.</p>
                @endif
            </div>

            {{-- Jadwalkan Teknisi (admin) --}}
            @unless($isTechnician)
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
                <h3 class="text-sm font-semibold text-gray-800 mb-3"><i class="fas fa-user-cog mr-2 text-purple-500"></i>Jadwalkan Teknisi</h3>
                <form method="POST" action="{{ route('survey-tickets.technicians', $ticket) }}">
                    @csrf @method('PUT')
                    @php $assigned = $ticket->technicians->pluck('id')->all(); @endphp
                    <div class="space-y-1.5 max-h-52 overflow-y-auto mb-3">
                        @forelse($technicians as $tech)
                        <label class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg hover:bg-gray-50 cursor-pointer text-sm">
                            <input type="checkbox" name="technician_ids[]" value="{{ $tech->id }}"
                                   @checked(in_array($tech->id, $assigned))
                                   class="w-4 h-4 text-purple-600 rounded border-gray-300">
                            <span class="text-gray-700">{{ $tech->name }}</span>
                        </label>
                        @empty
                        <p class="text-xs text-gray-400 italic px-2">Tidak ada teknisi tersedia.</p>
                        @endforelse
                    </div>
                    <button type="submit" class="w-full px-4 py-2 bg-purple-600 text-white text-xs font-semibold rounded-lg hover:bg-purple-700">
                        <i class="fas fa-save mr-1"></i> Simpan Jadwal Teknisi
                    </button>
                </form>
            </div>
            @else
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
                <h3 class="text-sm font-semibold text-gray-800 mb-2"><i class="fas fa-user-cog mr-2 text-purple-500"></i>Teknisi Ditugaskan</h3>
                @forelse($ticket->technicians as $tech)
                    <span class="inline-block px-2 py-0.5 bg-purple-50 text-purple-700 border border-purple-200 rounded-full text-xs mr-1 mb-1">{{ $tech->name }}</span>
                @empty
                    <p class="text-xs text-gray-400 italic">Belum ada teknisi.</p>
                @endforelse
            </div>
            @endunless
        </div>

        {{-- ============ KANAN: Hasil Survei ============ --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <h3 class="text-sm font-semibold text-gray-800 mb-3"><i class="fas fa-clipboard-check mr-2 text-green-500"></i>Hasil Survei Lapangan</h3>
            <form method="POST" action="{{ route('survey-tickets.result', $ticket) }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                @php
                $surveyFields = [
                    ['name' => 'survey_photo_odp',        'label' => 'Foto ODP',        'icon' => 'fa-code-branch'],
                    ['name' => 'survey_photo_jalur',      'label' => 'Foto Jalur',      'icon' => 'fa-route'],
                    ['name' => 'survey_photo_rumah',      'label' => 'Foto Rumah',      'icon' => 'fa-house'],
                    ['name' => 'survey_photo_output_odp', 'label' => 'Foto Output ODP', 'icon' => 'fa-bolt'],
                ];
                @endphp
                <div class="grid grid-cols-2 gap-3">
                    @foreach($surveyFields as $f)
                    <div class="border border-gray-200 rounded-lg p-2.5">
                        <div class="text-xs font-medium text-gray-600 mb-1.5"><i class="fas {{ $f['icon'] }} mr-1 text-gray-400"></i>{{ $f['label'] }}</div>
                        @if($ticket->{$f['name']})
                        <a href="{{ \Storage::disk('public')->url($ticket->{$f['name']}) }}" target="_blank" class="block mb-2">
                            <img src="{{ \Storage::disk('public')->url($ticket->{$f['name']}) }}" alt="{{ $f['label'] }}"
                                 class="w-full h-28 object-cover rounded-lg border border-gray-100">
                        </a>
                        @else
                        <div class="w-full h-28 rounded-lg border border-dashed border-gray-200 flex items-center justify-center text-gray-300 mb-2">
                            <i class="fas fa-image text-2xl"></i>
                        </div>
                        @endif
                        <input type="file" name="{{ $f['name'] }}" accept="image/*"
                               class="block w-full text-xs text-gray-500 file:mr-2 file:py-1 file:px-2 file:rounded file:border-0 file:text-xs file:bg-indigo-50 file:text-indigo-600 hover:file:bg-indigo-100">
                    </div>
                    @endforeach
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1"><i class="fas fa-triangle-exclamation mr-1 text-amber-400"></i>Kendala di Lapangan</label>
                    <textarea name="survey_notes" rows="4" placeholder="Tuliskan kendala / temuan saat survei…"
                              class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">{{ old('survey_notes', $ticket->survey_notes) }}</textarea>
                </div>

                <button type="submit" class="w-full px-4 py-2.5 bg-indigo-600 text-white text-sm font-semibold rounded-lg hover:bg-indigo-700">
                    <i class="fas fa-save mr-1.5"></i> Simpan Hasil Survei
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
