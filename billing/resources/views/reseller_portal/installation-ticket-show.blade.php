@extends('layouts.reseller-portal')
@section('title', 'Tiket #' . $ticket->ticket_number)
@section('header', 'Detail Tiket Pemasangan')

@section('content')
@php
    $prospect = $ticket->prospect;
    $isClosed = $ticket->status === 'closed';
    $stCls = match($ticket->status) { 'open'=>'bg-blue-100 text-blue-700','in_progress'=>'bg-amber-100 text-amber-700','resolved'=>'bg-green-100 text-green-700','closed'=>'bg-gray-100 text-gray-600',default=>'bg-gray-100 text-gray-600' };
    $stLabel = match($ticket->status) { 'open'=>'Open','in_progress'=>'In Progress','resolved'=>'Selesai','closed'=>'Ditutup',default=>ucfirst($ticket->status) };
@endphp
<div class="space-y-5">

    <div class="flex items-start justify-between flex-wrap gap-3">
        <div>
            <a href="{{ route('reseller.installation.index') }}" class="inline-flex items-center gap-2 px-3 py-1.5 bg-white text-gray-600 text-sm rounded-xl border border-gray-200 hover:bg-gray-50 mb-3 transition-colors">
                <i class="fas fa-arrow-left text-xs"></i> Kembali
            </a>
            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-xl font-bold text-gray-800 font-mono">{{ $ticket->ticket_number }}</h1>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $stCls }}">{{ $stLabel }}</span>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ match($ticket->priority){ 'high','critical'=>'bg-red-100 text-red-700','medium'=>'bg-amber-100 text-amber-700',default=>'bg-gray-100 text-gray-500' } }}">{{ ucfirst($ticket->priority) }}</span>
            </div>
            <p class="text-gray-600 mt-1">{{ $ticket->title }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            @if($isClosed || ($prospect && $prospect->status === 'activated'))
            <a href="{{ route('reseller.installation.berita-acara-pdf', $ticket) }}"
               target="_blank"
               class="inline-flex items-center gap-2 px-4 py-2 bg-purple-600 text-white text-sm font-medium rounded-xl hover:bg-purple-700 transition-colors">
                <i class="fas fa-file-pdf"></i> Berita Acara (PDF)
            </a>
            @endif
            @if(!$isClosed)
            <button onclick="document.getElementById('modal-progress').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50 transition-colors">
                <i class="fas fa-plus"></i> Tambah Progress
            </button>
            @if(!$ticket->activated_at)
            <button onclick="document.getElementById('modal-activate').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-xl hover:bg-indigo-700 transition-colors">
                <i class="fas fa-bolt"></i> Aktivasi Layanan
            </button>
            @elseif($prospect && $prospect->status !== 'activated')
            <button onclick="document.getElementById('modal-convert').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700 transition-colors">
                <i class="fas fa-user-check"></i> Aktifkan Pelanggan
            </button>
            @endif
            @endif
        </div>
    </div>

    @if(session('success'))<div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>@endif
    @if(session('warning'))<div class="px-4 py-2.5 bg-amber-50 border border-amber-200 text-amber-800 text-sm rounded-xl">{{ session('warning') }}</div>@endif
    @if(session('error'))<div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>@endif

    @if($ticket->resolved_at && !$isClosed)
    <div class="px-4 py-3 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm rounded-xl flex items-start gap-3">
        <i class="fas fa-circle-check text-emerald-600 mt-0.5"></i>
        <div>
            <p class="font-semibold">Teknisi {{ $ticket->resolvedBy?->name ? '(' . $ticket->resolvedBy->name . ') ' : '' }}sudah menyelesaikan pemasangan — {{ $ticket->resolved_at->format('d M Y H:i') }}</p>
            <p class="text-xs mt-0.5">
                Langkah berikutnya:
                @if(!$ticket->activated_at)
                    klik <strong>Aktivasi Layanan</strong>, lalu <strong>Aktifkan Pelanggan</strong>, kemudian <strong>Tutup Tiket</strong>.
                @elseif($prospect && $prospect->status !== 'activated')
                    klik <strong>Aktifkan Pelanggan</strong> untuk membuat akun pelanggan &amp; invoice, kemudian <strong>Tutup Tiket</strong>.
                @else
                    pelanggan sudah aktif — klik <strong>Tutup Tiket</strong>.
                @endif
            </p>
        </div>
    </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

        {{-- Kiri: Info Calon Pelanggan --}}
        <div class="lg:col-span-2 space-y-5">

            {{-- Info Calon Pelanggan --}}
            @if($prospect)
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-user text-blue-500"></i> Calon Pelanggan</h3>
                    <a href="{{ route('reseller.prospects.show', $prospect) }}" class="text-xs text-blue-600 hover:underline">Lihat detail →</a>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-4 text-sm">
                    @foreach([['Nama',$prospect->name],['WhatsApp',$prospect->whatsapp],['Paket',$prospect->package?->name],['Zona',$prospect->zone?->name],['Tgl Tagihan','Tanggal '.$prospect->billing_date],['Alamat',$prospect->address]] as [$lbl,$val])
                    <div><p class="text-xs text-gray-400 mb-0.5">{{ $lbl }}</p><p class="font-medium text-gray-800 text-xs">{{ $val ?? '-' }}</p></div>
                    @endforeach
                </div>

                {{-- Foto Pendaftaran — tombol, klik untuk lihat --}}
                @if($prospect->id_card_photo || $prospect->house_photo)
                <div class="mt-4 pt-4 border-t border-gray-100">
                    <p class="text-xs text-gray-400 mb-2 flex items-center gap-1.5"><i class="fas fa-images text-blue-400"></i> Foto Pendaftaran</p>
                    <div class="flex flex-wrap gap-2">
                        @if($prospect->id_card_photo)
                        <button type="button" onclick="window.openPhotoModal('{{ $prospect->id_card_photo_url }}', 'Foto KTP')"
                                class="inline-flex items-center gap-1.5 px-3 py-2 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg border border-blue-200 hover:bg-blue-100 transition-colors">
                            <i class="fas fa-id-card text-[11px]"></i> Foto KTP
                        </button>
                        @endif
                        @if($prospect->house_photo)
                        <button type="button" onclick="window.openPhotoModal('{{ $prospect->house_photo_url }}', 'Foto Rumah')"
                                class="inline-flex items-center gap-1.5 px-3 py-2 bg-orange-50 text-orange-700 text-xs font-medium rounded-lg border border-orange-200 hover:bg-orange-100 transition-colors">
                            <i class="fas fa-house text-[11px]"></i> Foto Rumah
                        </button>
                        @endif
                    </div>
                </div>
                @endif
            </div>
            @endif

            {{-- Data Teknis --}}
            @if($prospect && !$isClosed)
            @php
                $pConn      = $prospect->connection_type;
                $pIsStatic  = $pConn === 'static' || (empty($prospect->pppoe_username) && !empty($prospect->ip_address));
                $pIsPppoe   = !$pIsStatic && ($pConn === 'pppoe' || !empty($prospect->pppoe_username));
            @endphp
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
                    <div class="flex items-center gap-2">
                        <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-network-wired text-purple-500"></i> Data Teknis</h3>
                        @if ($pIsStatic)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-purple-100 text-purple-700">
                            <i class="fas fa-fingerprint text-[9px]"></i> Static IP
                        </span>
                        @elseif ($pIsPppoe)
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-blue-100 text-blue-700">
                            <i class="fas fa-key text-[9px]"></i> PPPoE
                        </span>
                        @endif
                    </div>
                    <button onclick="document.getElementById('modal-teknis').classList.remove('hidden')"
                            class="px-3 py-1.5 text-xs bg-purple-50 text-purple-700 rounded-lg hover:bg-purple-100 transition-colors">
                        <i class="fas fa-pen mr-1"></i> Edit
                    </button>
                </div>

                {{-- Block Static IP --}}
                @if ($pIsStatic)
                <div class="bg-purple-50/40 border border-purple-100 rounded-lg p-3 mb-3 grid grid-cols-2 gap-3 text-sm">
                    <div class="col-span-2 text-[11px] font-semibold text-purple-600 uppercase tracking-wide mb-0.5"><i class="fas fa-fingerprint mr-1"></i> Konfigurasi Static IP</div>
                    <div><p class="text-xs text-gray-400 mb-0.5">IP Address</p><p class="text-purple-700 text-xs font-mono font-semibold">{{ $prospect->ip_address ?? '—' }}</p></div>
                    <div><p class="text-xs text-gray-400 mb-0.5">Netmask</p><p class="text-gray-800 text-xs font-mono">{{ $prospect->netmask ?? '—' }}</p></div>
                    <div><p class="text-xs text-gray-400 mb-0.5">Gateway</p><p class="text-gray-800 text-xs font-mono">{{ $prospect->gateway ?? '—' }}</p></div>
                    <div><p class="text-xs text-gray-400 mb-0.5">DNS</p><p class="text-gray-800 text-xs font-mono break-all">{{ $prospect->dns ?? '—' }}</p></div>
                </div>
                @endif

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-4 text-sm">
                    @php
                        $rsFields = [['ODP', $prospect->odp?->name]];
                        if ($pIsPppoe) {
                            $rsFields[] = ['PPPoE User', $prospect->pppoe_username];
                            $rsFields[] = ['PPPoE Pass', $prospect->pppoe_password];
                        }
                        $rsFields[] = ['OLT Port', $prospect->olt_port];
                        $rsFields[] = ['ONT ID',   $prospect->olt_ont_id];
                        $rsFields[] = ['Modem SN', $prospect->modem_sn];
                    @endphp
                    @foreach($rsFields as [$lbl,$val])
                    <div><p class="text-xs text-gray-400 mb-0.5">{{ $lbl }}</p><p class="font-medium text-gray-800 text-xs font-mono">{{ $val ?? '-' }}</p></div>
                    @endforeach
                </div>
            </div>
            @endif

            {{-- Laporan Teknisi (hasil kerja lapangan) --}}
            @if($ticket->resolved_at || $ticket->technician_rx !== null || $ticket->technician_notes || $ticket->photo_progress_1 || $ticket->photo_progress_2)
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                    <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-clipboard-check text-emerald-500"></i> Laporan Teknisi</h3>
                    @if($ticket->resolved_at)
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-green-100 text-green-700">
                        <i class="fas fa-circle-check mr-0.5"></i> Selesai {{ $ticket->resolved_at->format('d M Y H:i') }}
                    </span>
                    @else
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-700">Sedang dikerjakan</span>
                    @endif
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-sm">
                    <div><p class="text-xs text-gray-400 mb-0.5">Diselesaikan oleh</p><p class="font-medium text-gray-800">{{ $ticket->resolvedBy?->name ?? '-' }}</p></div>
                    <div><p class="text-xs text-gray-400 mb-0.5">Redaman (dBm)</p><p class="font-medium text-gray-800 font-mono">{{ $ticket->technician_rx !== null ? number_format($ticket->technician_rx, 2) : '-' }}</p></div>
                    <div><p class="text-xs text-gray-400 mb-0.5">ODP</p><p class="font-medium text-gray-800">{{ $ticket->odp?->name ?? $prospect?->odp?->name ?? '-' }}</p></div>
                </div>
                @if($ticket->technician_notes)
                <div class="mt-3 pt-3 border-t border-gray-100">
                    <p class="text-xs text-gray-400 mb-1">Catatan teknisi</p>
                    <p class="text-sm text-gray-700 whitespace-pre-line">{{ $ticket->technician_notes }}</p>
                </div>
                @endif
                @if($ticket->photo_progress_1 || $ticket->photo_progress_2)
                <div class="mt-3 pt-3 border-t border-gray-100 flex flex-wrap gap-3">
                    @foreach([['photo_progress_1', 'Jalur FO'], ['photo_progress_2', 'Progress Tambahan']] as [$pf, $pl])
                    @if($ticket->$pf)
                    <button type="button" onclick="window.openPhotoModal('{{ asset('storage/'.$ticket->$pf) }}', '{{ $pl }}')" class="w-24 text-left">
                        <img src="{{ asset('storage/'.$ticket->$pf) }}" class="w-24 h-20 object-cover rounded-lg border border-gray-100" alt="{{ $pl }}">
                        <span class="block text-[11px] text-gray-500 mt-1">{{ $pl }}</span>
                    </button>
                    @endif
                    @endforeach
                </div>
                @endif
                @if($ticket->resolved_at && !$isClosed)
                <p class="mt-3 text-xs text-emerald-700 bg-emerald-50 rounded-lg px-3 py-2"><i class="fas fa-circle-info mr-1"></i> Teknisi sudah menyelesaikan pekerjaan. Lanjutkan aktivasi pelanggan / tutup tiket.</p>
                @endif
            </div>
            @endif

            {{-- Foto Lapangan (one-by-one upload per slot) --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-camera text-teal-500"></i> Foto Lapangan</h3>
                    <span class="text-[10px] text-gray-400">Klik tiap slot untuk upload</span>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @foreach([['photo_modem','Modem','fa-wifi','blue'],['photo_odp','ODP','fa-code-branch','green'],['photo_fo_power','Power FO','fa-bolt','yellow'],['photo_speedtest','Speedtest','fa-gauge-high','purple']] as [$field,$label,$icon,$color])
                    @php $colorMap = ['blue'=>'bg-blue-100 text-blue-600','green'=>'bg-green-100 text-green-600','yellow'=>'bg-yellow-100 text-yellow-600','purple'=>'bg-purple-100 text-purple-600']; $c = $colorMap[$color]; @endphp
                    <div class="rounded-xl border border-gray-100 overflow-hidden">
                        @if($ticket->$field)
                        <div class="h-24 bg-gray-50 flex items-center justify-center">
                            <img src="{{ asset('storage/'.$ticket->$field) }}" class="w-full h-full object-cover cursor-pointer"
                                 onclick="window.openPhotoModal('{{ asset('storage/'.$ticket->$field) }}', '{{ $label }}')">
                        </div>
                        <div class="px-2 py-1.5 flex items-center justify-between gap-1">
                            <p class="text-xs text-gray-700 font-medium">{{ $label }}</p>
                            @if(!$isClosed)
                            <form method="POST" action="{{ route('reseller.installation.photos', $ticket) }}" enctype="multipart/form-data" class="inline">
                                @csrf
                                <input type="file" name="{{ $field }}" accept="image/*" id="fp-{{ $field }}" class="hidden" onchange="this.form.submit()">
                                <label for="fp-{{ $field }}" class="cursor-pointer text-[10px] px-2 py-0.5 bg-amber-50 text-amber-700 rounded hover:bg-amber-100"><i class="fas fa-repeat"></i> Ganti</label>
                            </form>
                            @endif
                        </div>
                        @else
                        @if(!$isClosed)
                        <form method="POST" action="{{ route('reseller.installation.photos', $ticket) }}" enctype="multipart/form-data">
                            @csrf
                            <input type="file" name="{{ $field }}" accept="image/*" id="fp-{{ $field }}" class="hidden" onchange="this.form.submit()">
                            <label for="fp-{{ $field }}" class="block cursor-pointer h-24 bg-gray-50 hover:bg-teal-50 flex items-center justify-center transition-colors">
                                <div class="text-center">
                                    <i class="fas {{ $icon }} {{ $c }} text-lg p-3 rounded-xl block mb-1"></i>
                                    <p class="text-[10px] text-teal-600 font-semibold"><i class="fas fa-upload"></i> Upload</p>
                                </div>
                            </label>
                        </form>
                        <p class="text-xs text-center text-gray-500 py-1.5">{{ $label }}</p>
                        @else
                        <div class="h-24 bg-gray-50 flex items-center justify-center">
                            <i class="fas {{ $icon }} {{ $c }} text-lg p-3 rounded-xl"></i>
                        </div>
                        <p class="text-xs text-center text-gray-500 py-1.5">{{ $label }}</p>
                        @endif
                        @endif
                    </div>
                    @endforeach
                </div>
            </div>

            {{-- Progress --}}
            @if($ticket->progresses->isNotEmpty())
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 mb-4 flex items-center gap-2"><i class="fas fa-timeline text-gray-400"></i> Riwayat Progress</h3>
                <div class="space-y-3">
                    @foreach($ticket->progresses->sortByDesc('created_at') as $prog)
                    <div class="flex gap-3">
                        <div class="w-7 h-7 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 shrink-0 text-xs font-bold mt-0.5">
                            {{ strtoupper(substr($prog->actor_name, 0, 1)) }}
                        </div>
                        <div class="flex-1">
                            <div class="flex items-center gap-2 mb-0.5">
                                <span class="text-xs font-semibold text-gray-700">{{ $prog->actor_name }}</span>
                                <span class="text-xs text-gray-400">{{ $prog->created_at->diffForHumans() }}</span>
                            </div>
                            <p class="text-sm text-gray-700 whitespace-pre-line">{{ $prog->message }}</p>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif

        </div>

        {{-- Kanan: Teknisi + Info Tiket --}}
        <div class="space-y-5">

            {{-- Info Tiket --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-info-circle text-gray-400"></i> Info Tiket</h3>
                @foreach([['Dibuat',  $ticket->created_at->format('d M Y H:i')],['Diperbarui', $ticket->updated_at->format('d M Y H:i')]] as [$lbl,$val])
                <div class="flex justify-between text-sm"><span class="text-gray-500">{{ $lbl }}</span><span class="text-gray-800">{{ $val }}</span></div>
                @endforeach
                @if($ticket->activated_at)
                <div class="flex justify-between text-sm"><span class="text-gray-500">Diaktifkan</span><span class="text-green-700 font-medium">{{ $ticket->activated_at->format('d M Y') }}</span></div>
                @endif
                @if($ticket->description)
                <div class="pt-2 border-t border-gray-100">
                    <p class="text-xs text-gray-400 mb-1">Deskripsi</p>
                    <p class="text-sm text-gray-700 whitespace-pre-line">{{ $ticket->description }}</p>
                </div>
                @endif
            </div>

            {{-- Status Aktivasi --}}
            @if($ticket->activated_at)
            <div class="bg-indigo-50 border border-indigo-200 rounded-xl p-4 space-y-2">
                <div class="flex items-center gap-2 text-indigo-700 font-semibold text-sm">
                    <i class="fas fa-bolt"></i> Layanan Diaktifkan
                </div>
                <p class="text-xs text-indigo-600">{{ $ticket->activated_at->format('d M Y, H:i') }}</p>
                @if($prospect && $prospect->status === 'activated')
                <div class="flex items-center gap-1.5 text-green-700 text-xs font-semibold mt-1 pt-2 border-t border-indigo-200">
                    <i class="fas fa-user-check"></i> Pelanggan sudah aktif
                </div>
                @else
                <p class="text-xs text-indigo-500 mt-1">Langkah berikutnya: klik <strong>Aktifkan Pelanggan</strong> untuk buat akun pelanggan &amp; invoice.</p>
                @endif
            </div>
            @endif

            {{-- Teknisi --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-hard-hat text-amber-500"></i> Teknisi</h3>
                    @if(!$isClosed)
                    <button onclick="document.getElementById('modal-teknisi').classList.remove('hidden')"
                            class="text-xs text-blue-600 hover:underline">Ubah</button>
                    @endif
                </div>
                @forelse($ticket->technicians as $tek)
                <div class="flex items-center gap-2 py-1.5">
                    <div class="w-7 h-7 rounded-lg bg-amber-100 flex items-center justify-center text-amber-600 font-bold text-xs">{{ strtoupper(substr($tek->name,0,1)) }}</div>
                    <span class="text-sm text-gray-800">{{ $tek->name }}</span>
                </div>
                @empty
                <p class="text-sm text-gray-400">Belum ada teknisi ditugaskan.</p>
                @endforelse
            </div>

            @if(!$isClosed)
            @php
                $missingPhotos = [];
                if (!$ticket->photo_modem)     $missingPhotos[] = 'Modem';
                if (!$ticket->photo_odp)       $missingPhotos[] = 'ODP';
                if (!$ticket->photo_fo_power)  $missingPhotos[] = 'Power FO';
                if (!$ticket->photo_speedtest) $missingPhotos[] = 'Speedtest';
                $photosComplete = empty($missingPhotos);
            @endphp
            {{-- Tutup Tiket --}}
            @if($photosComplete)
            <form method="POST" action="{{ route('reseller.installation.close', $ticket) }}"
                  onsubmit="return confirm('Tutup tiket ini tanpa aktivasi pelanggan?')">
                @csrf
                <button type="submit" class="w-full px-4 py-2.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    <i class="fas fa-times-circle mr-1.5"></i> Tutup Tiket
                </button>
            </form>
            @else
            <div class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 text-gray-400 text-sm font-medium rounded-xl text-center cursor-not-allowed"
                 title="Foto data lapangan belum lengkap">
                <i class="fas fa-times-circle mr-1.5"></i> Tutup Tiket
                <div class="text-[11px] text-amber-600 mt-1 flex items-center justify-center gap-1">
                    <i class="fas fa-camera"></i> Foto belum lengkap: {{ implode(', ', $missingPhotos) }}
                </div>
            </div>
            @endif
            @endif

        </div>
    </div>
</div>

{{-- Modal: Tambah Progress --}}
<div id="modal-progress" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-black/40"
     onclick="if(event.target===this)this.classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <p class="text-sm font-semibold text-gray-800">Tambah Progress</p>
            <button onclick="document.getElementById('modal-progress').classList.add('hidden')" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100"><i class="fas fa-times text-sm"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.installation.progress', $ticket) }}">
            @csrf
            <div class="px-6 py-5">
                <textarea name="message" required rows="4" maxlength="1000" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-400 resize-none" placeholder="Catatan progress..."></textarea>
            </div>
            <div class="flex gap-3 px-6 pb-6">
                <button type="button" onclick="document.getElementById('modal-progress').classList.add('hidden')" class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl">Batal</button>
                <button type="submit" class="flex-[2] px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-xl hover:bg-blue-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal: Assign Teknisi --}}
<div id="modal-teknisi" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-black/40"
     onclick="if(event.target===this)this.classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <p class="text-sm font-semibold text-gray-800">Assign Teknisi</p>
            <button onclick="document.getElementById('modal-teknisi').classList.add('hidden')" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100"><i class="fas fa-times text-sm"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.installation.technicians', $ticket) }}">
            @csrf @method('PUT')
            <div class="px-6 py-5 space-y-2">
                @forelse($teknisi as $tek)
                <label class="flex items-center gap-3 p-3 border border-gray-200 rounded-xl cursor-pointer hover:bg-amber-50 transition-colors">
                    <input type="checkbox" name="teknisi_ids[]" value="{{ $tek->id }}"
                           @checked($ticket->technicians->contains($tek->id))
                           class="w-4 h-4 rounded accent-amber-500">
                    <div class="flex items-center gap-2">
                        <div class="w-7 h-7 rounded-lg bg-amber-100 flex items-center justify-center text-amber-600 font-bold text-xs">{{ strtoupper(substr($tek->name,0,1)) }}</div>
                        <span class="text-sm font-medium text-gray-800">{{ $tek->name }}</span>
                    </div>
                </label>
                @empty
                <p class="text-sm text-gray-400 text-center py-4">Belum ada teknisi terdaftar.</p>
                @endforelse
            </div>
            <div class="flex gap-3 px-6 pb-6">
                <button type="button" onclick="document.getElementById('modal-teknisi').classList.add('hidden')" class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl">Batal</button>
                <button type="submit" class="flex-[2] px-4 py-2.5 bg-amber-600 text-white text-sm font-semibold rounded-xl hover:bg-amber-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal: Upload Foto --}}
<div id="modal-foto" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-black/40"
     onclick="if(event.target===this)this.classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <p class="text-sm font-semibold text-gray-800">Upload Foto Lapangan</p>
            <button onclick="document.getElementById('modal-foto').classList.add('hidden')" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100"><i class="fas fa-times text-sm"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.installation.photos', $ticket) }}" enctype="multipart/form-data">
            @csrf
            <div class="px-6 py-5 space-y-3">
                @foreach([['photo_modem','Foto Modem'],['photo_odp','Foto ODP'],['photo_fo_power','Foto Power FO'],['photo_speedtest','Foto Speedtest']] as [$field,$label])
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">{{ $label }}</label>
                    <input type="file" name="{{ $field }}" accept="image/*" class="w-full text-sm text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-gray-100 file:text-gray-700 hover:file:bg-gray-200">
                </div>
                @endforeach
            </div>
            <div class="flex gap-3 px-6 pb-6">
                <button type="button" onclick="document.getElementById('modal-foto').classList.add('hidden')" class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl">Batal</button>
                <button type="submit" class="flex-[2] px-4 py-2.5 bg-teal-600 text-white text-sm font-semibold rounded-xl hover:bg-teal-700">Upload</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal: Edit Data Teknis --}}
@if($prospect && !$isClosed)
<div id="modal-teknis" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-black/40"
     onclick="if(event.target===this)this.classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <p class="text-sm font-semibold text-gray-800">Edit Data Teknis</p>
            <button onclick="document.getElementById('modal-teknis').classList.add('hidden')" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100"><i class="fas fa-times text-sm"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.installation.technical', $ticket) }}">
            @csrf @method('PUT')
            <div class="px-6 py-5 space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">ODP</label>
                    <select name="odp_id" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-400 bg-white">
                        <option value="">— Tidak ada —</option>
                        @foreach($odps as $odp)
                        <option value="{{ $odp->id }}" @selected($prospect->odp_id == $odp->id)>{{ $odp->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">PPPoE Username</label>
                        <input type="text" name="pppoe_username" value="{{ $prospect->pppoe_username }}" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">PPPoE Password</label>
                        <input type="text" name="pppoe_password" value="{{ $prospect->pppoe_password }}" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">OLT Port</label>
                        <input type="text" name="olt_port" value="{{ $prospect->olt_port }}" placeholder="0/1/1" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5">ONT ID</label>
                        <input type="text" name="olt_ont_id" value="{{ $prospect->olt_ont_id }}" placeholder="1" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Modem SN</label>
                    <input type="text" name="modem_sn" value="{{ $prospect->modem_sn }}" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                </div>
            </div>
            <div class="flex gap-3 px-6 pb-6">
                <button type="button" onclick="document.getElementById('modal-teknis').classList.add('hidden')" class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl">Batal</button>
                <button type="submit" class="flex-[2] px-4 py-2.5 bg-purple-600 text-white text-sm font-semibold rounded-xl hover:bg-purple-700">Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal: Aktivasi Pelanggan --}}
<div id="modal-activate" class="hidden fixed inset-0 z-[9999] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-black/50"
     onclick="if(event.target===this)this.classList.add('hidden')">
    <div class="bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl w-full sm:max-w-2xl flex flex-col" style="max-height:92vh" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 shrink-0">
            <p class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-bolt text-indigo-500"></i> Aktivasi Layanan (Langkah 1)</p>
            <button onclick="document.getElementById('modal-activate').classList.add('hidden')" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100"><i class="fas fa-times text-sm"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.installation.activate-service', $ticket) }}" class="flex-1 flex flex-col min-h-0">
            @csrf @method('PUT')
            <div class="flex-1 overflow-y-auto px-5 py-4 space-y-5">

                {{-- Info --}}
                <div class="px-4 py-3 bg-indigo-50 border border-indigo-200 rounded-xl text-xs text-indigo-800">
                    <i class="fas fa-info-circle mr-1"></i>
                    <strong>Langkah 1/2:</strong> ONU didaftarkan ke OLT dan user PPPoE ke MikroTik.
                    Akun pelanggan &amp; invoice dibuat di langkah berikutnya (<em>Aktifkan Pelanggan</em>).
                </div>

                {{-- Static IP block — hanya muncul kalau prospect berkoneksi static --}}
                @php
                    $rsActHasPppoe = !empty($prospect->pppoe_username) || !empty($prospect->pppoe_password);
                    $rsActProspectOlt = $oltDevices->firstWhere('id', $prospect->olt_device_id);
                    $rsActIsGpon = $rsActProspectOlt && $rsActProspectOlt->device_type === 'olt';
                    $rsActIsStatic = ($prospect->connection_type ?? '') === 'static';
                @endphp
                @if($rsActIsStatic)
                <div class="border border-purple-100 bg-purple-50/30 rounded-xl p-3.5">
                    <div class="flex items-center gap-2 mb-2">
                        <i class="fas fa-fingerprint text-purple-600 text-xs"></i>
                        <p class="text-xs font-bold text-purple-700 uppercase tracking-wide">Konfigurasi Static IP</p>
                    </div>
                    <p class="text-[11px] text-purple-600/80 mb-3">Pelanggan menggunakan IP statis. Konfigurasi jaringan akan dipush ke MikroTik sebagai Simple Queue otomatis (limit menyesuaikan paket).</p>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">IP Address <span class="text-red-500">*</span></label>
                            <input type="text" name="ip_address" required value="{{ $prospect->ip_address }}"
                                   class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400 bg-white"
                                   placeholder="192.168.1.10">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Netmask <span class="text-red-500">*</span></label>
                            <input type="text" name="netmask" required value="{{ $prospect->netmask }}"
                                   class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400 bg-white"
                                   placeholder="255.255.255.0">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Gateway <span class="text-red-500">*</span></label>
                            <input type="text" name="gateway" required value="{{ $prospect->gateway }}"
                                   class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400 bg-white"
                                   placeholder="192.168.1.1">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">DNS <span class="text-red-500">*</span></label>
                            <input type="text" name="dns" required value="{{ $prospect->dns }}"
                                   class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400 bg-white"
                                   placeholder="8.8.8.8, 1.1.1.1">
                        </div>
                    </div>
                </div>
                @endif

                {{-- WAN PPPoE — opsional via checkbox; hanya muncul untuk OLT GPON & non-static --}}
                <div id="rs_act_pppoe_wrap" class="{{ ($rsActIsGpon && !$rsActIsStatic) ? '' : 'hidden' }} border border-blue-100 bg-blue-50/30 rounded-xl p-3.5"
                     x-data="{
                         usePppoe: {{ ($rsActHasPppoe && $rsActIsGpon) ? 'true' : 'false' }},
                         user:     @js($prospect->pppoe_username ?? ''),
                         pass:     @js($prospect->pppoe_password ?? ''),
                         resetWhenNonGpon() { this.usePppoe = false; }
                     }"
                     @set-pppoe-gpon.window="if (!$event.detail) resetWhenNonGpon()">
                    {{-- Flag eksplisit ke backend: '1' = dial PPPoE di sisi OLT, '0' = OLT tanpa PPPoE.
                         MikroTik tetap dipush apapun nilainya, selama prospect punya PPPoE creds. --}}
                    <input type="hidden" name="use_pppoe_olt" :value="usePppoe ? '1' : '0'">
                    <label class="flex items-start gap-2 cursor-pointer mb-1">
                        <input type="checkbox" x-model="usePppoe"
                               class="w-4 h-4 mt-0.5 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                        <div>
                            <div class="flex items-center gap-2">
                                <i class="fas fa-wifi text-blue-600 text-xs"></i>
                                <p class="text-xs font-bold text-blue-700 uppercase tracking-wide">Aktifkan WAN PPPoE di ONU</p>
                            </div>
                            <p class="text-[11px] text-blue-600/80 mt-0.5">
                                Centang agar ONU otomatis dial PPPoE setelah register.
                                <strong>PPPoE Secret di MikroTik akan ditambahkan secara otomatis</strong> (terlepas dari centang ini, selama pelanggan punya kredensial PPPoE).
                            </p>
                        </div>
                    </label>
                    <div class="grid grid-cols-2 gap-3 mt-3 pt-3 border-t border-blue-100">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">PPPoE Username</label>
                            <input type="text" name="pppoe_username" x-model="user"
                                   class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-400 bg-white"
                                   placeholder="user@isp">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">PPPoE Password</label>
                            <input type="text" name="pppoe_password" x-model="pass"
                                   class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-400 bg-white"
                                   placeholder="password">
                        </div>
                    </div>
                </div>

                {{-- MikroTik --}}
                <div>
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                        <i class="fas fa-router text-blue-500"></i> MikroTik <span class="text-red-500 font-normal normal-case">*</span>
                    </p>
                    @if($mikrotikDevices->isNotEmpty())
                    <select name="mikrotik_device_id" id="act_mikrotik" required
                            class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-400 bg-white">
                        <option value="">— Pilih perangkat MikroTik —</option>
                        @foreach($mikrotikDevices as $mk)
                        <option value="{{ $mk->id }}" @selected($prospect->mikrotik_device_id == $mk->id)>{{ $mk->name }}</option>
                        @endforeach
                    </select>
                    @else
                    <p class="text-xs text-red-500 bg-red-50 border border-red-200 rounded-xl px-3 py-2">
                        <i class="fas fa-exclamation-triangle mr-1"></i> Belum ada perangkat MikroTik terdaftar. Tambahkan dulu di pengaturan.
                    </p>
                    @endif
                </div>

                {{-- OLT --}}
                @if($oltDevices->isNotEmpty() && !$rsActIsStatic)
                <div class="space-y-3">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide flex items-center gap-1.5">
                        <i class="fas fa-network-wired text-purple-500"></i> OLT / ONU
                    </p>

                    {{-- OLT Device --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Perangkat OLT</label>
                        <div class="flex gap-2">
                            <select name="olt_device_id" id="act_olt_device" onchange="actOltChanged()"
                                    class="flex-1 px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-400 bg-white">
                                <option value="" data-device-type="">— Tanpa sinkronisasi OLT —</option>
                                @foreach($oltDevices as $olt)
                                <option value="{{ $olt->id }}" data-device-type="{{ $olt->device_type }}" @selected($prospect->olt_device_id == $olt->id)>{{ $olt->name }}</option>
                                @endforeach
                            </select>
                            <button type="button" id="act_unconfig_btn" onclick="actFetchUnconfig()" style="display:none"
                                    class="shrink-0 px-3 py-2 text-xs font-medium bg-indigo-600 text-white rounded-xl hover:bg-indigo-700 whitespace-nowrap">
                                <i class="fas fa-satellite-dish mr-1"></i> ONU Unconfig
                            </button>
                        </div>
                    </div>

                    {{-- Bungkus field OLT: disembunyikan saat memilih "Tanpa sinkronisasi OLT" --}}
                    <div id="rs_act_olt_fields" class="space-y-3 {{ $prospect->olt_device_id ? '' : 'hidden' }}">

                    {{-- Panel ONU Unconfig --}}
                    <div id="act_unconfig_panel" class="hidden border border-indigo-200 rounded-xl overflow-hidden">
                        <div class="bg-indigo-50 px-3 py-2 flex items-center justify-between">
                            <span class="text-xs font-semibold text-indigo-800"><i class="fas fa-list-ul mr-1"></i> ONU Belum Terdaftar</span>
                            <button type="button" onclick="actFetchUnconfig(true)"
                                    class="text-xs text-indigo-500 hover:text-indigo-700"><i class="fas fa-sync-alt"></i> Refresh</button>
                        </div>
                        <div id="act_unconfig_body" class="px-3 py-2 max-h-44 overflow-y-auto bg-white text-xs text-gray-400 text-center">
                            Memuat data...
                        </div>
                    </div>

                    {{-- Port + ONT ID --}}
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Port OLT</label>
                            <div class="relative">
                                <input type="text" name="olt_port" id="act_olt_port" value="{{ $prospect->olt_port }}"
                                       placeholder="0/1/1" oninput="actPortChanged()"
                                       class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                                <div id="act_port_status" class="absolute right-2 top-1/2 -translate-y-1/2 text-xs hidden"></div>
                            </div>
                            <div id="act_used_ports" class="mt-1 text-[10px] text-gray-400 leading-tight hidden"></div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1 flex items-center justify-between">
                                <span>ONT ID</span>
                                <button type="button" onclick="actDetectOntId()" id="act_detect_btn"
                                        class="text-[10px] text-purple-600 hover:underline font-normal">auto-detect</button>
                            </label>
                            <div class="flex gap-1.5">
                                <input type="text" name="olt_ont_id" id="act_olt_ont_id" value="{{ $prospect->olt_ont_id }}"
                                       placeholder="1"
                                       class="flex-1 px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                                <div id="act_detect_spin" class="hidden w-8 h-9 flex items-center justify-center">
                                    <i class="fas fa-circle-notch fa-spin text-purple-500 text-sm"></i>
                                </div>
                            </div>
                            <div id="act_free_ids" class="mt-1 text-[10px] text-green-600 hidden"></div>
                        </div>
                    </div>

                    {{-- ONU Type + SN + Name --}}
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Tipe ONU</label>
                            <input type="text" name="onu_type" id="act_onu_type"
                                   placeholder="ZTE-F660"
                                   class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Modem SN</label>
                            <input type="text" name="modem_sn" value="{{ $prospect->modem_sn }}"
                                   placeholder="ZTEG12345678"
                                   class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Nama ONU</label>
                            @php
                                // ONU Name = Nama + Alamat pelanggan, spasi/koma → "-" (default; bisa diedit).
                                $onuNameDefault = trim(preg_replace('/-+/', '-',
                                    preg_replace('/[\s,]+/', '-', trim($prospect->name . ' ' . $prospect->address))), '-');
                            @endphp
                            <input type="text" name="onu_name" value="{{ $onuNameDefault }}"
                                   class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-400">
                        </div>
                    </div>

                    {{-- VLAN --}}
                    @if($vlans->isNotEmpty())
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">VLAN</label>
                            <select name="vlan" id="act_vlan" onchange="actSyncVlan('act_vlan','act_user_vlan')"
                                    class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-400 bg-white">
                                <option value="">— Pilih VLAN —</option>
                                @foreach($vlans as $vl)
                                <option value="{{ $vl->vlan_id }}" @selected(($prospect->vlan ?? '') == $vl->vlan_id)>{{ $vl->vlan_id }}{{ $vl->name ? ' — '.$vl->name : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">User VLAN</label>
                            <select name="user_vlan" id="act_user_vlan" onchange="actSyncVlan('act_user_vlan','act_vlan')"
                                    class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-400 bg-white">
                                <option value="">— Pilih User VLAN —</option>
                                @foreach($vlans as $vl)
                                <option value="{{ $vl->vlan_id }}" @selected(($prospect->user_vlan ?? '') == $vl->vlan_id)>{{ $vl->vlan_id }}{{ $vl->name ? ' — '.$vl->name : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    @endif

                    {{-- Profile --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Profile</label>
                        <input type="text" name="olt_profile" value="{{ $prospect->package?->mikrotik_profile ?? '' }}"
                               placeholder="INTERNET"
                               class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                    </div>

                    {{-- Advanced params toggle --}}
                    <div>
                        <button type="button" onclick="actToggleAdv()"
                                class="text-xs text-gray-500 hover:text-gray-700 flex items-center gap-1">
                            <i id="act_adv_icon" class="fas fa-chevron-right text-[10px]"></i>
                            Parameter lanjutan (gemport, tcont, service-port, vport, service)
                        </button>
                        <div id="act_adv" class="hidden mt-3 grid grid-cols-3 gap-3">
                            @foreach([['gemport','Gemport','1'],['tcont','T-CONT','1'],['service_port','Service Port','1'],['vport','Vport','1'],['service','Service','1']] as [$n,$l,$p])
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">{{ $l }}</label>
                                <input type="number" name="{{ $n }}" value="{{ $p }}" min="0"
                                       class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                            </div>
                            @endforeach
                        </div>
                    </div>

                    </div>{{-- /rs_act_olt_fields --}}

                    {{-- Hint saat "Tanpa sinkronisasi OLT" dipilih --}}
                    <div id="rs_act_olt_skip_hint" class="{{ $prospect->olt_device_id ? 'hidden' : '' }} px-3 py-2 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-800">
                        <i class="fas fa-info-circle mr-1"></i>
                        ONU tidak akan didaftarkan ke OLT. PPPoE tetap akan dipush ke MikroTik (jika dicentang).
                    </div>
                </div>
                @endif

                {{-- ODP --}}
                @if($odps->isNotEmpty())
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">ODP</label>
                    <select name="odp_id" class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-400 bg-white">
                        <option value="">— Pilih ODP —</option>
                        @foreach($odps as $odp)
                        <option value="{{ $odp->id }}" @selected($prospect->odp_id == $odp->id)>{{ $odp->name }}</option>
                        @endforeach
                    </select>
                </div>
                @endif

            </div>{{-- end scroll --}}

            <div class="flex gap-3 px-5 py-4 border-t border-gray-100 shrink-0">
                <button type="button" onclick="document.getElementById('modal-activate').classList.add('hidden')"
                        class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl">Batal</button>
                <button type="submit" class="flex-[2] px-4 py-2.5 bg-indigo-600 text-white text-sm font-semibold rounded-xl hover:bg-indigo-700">
                    <i class="fas fa-bolt mr-1.5"></i> Aktifkan Layanan
                </button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Modal: Aktifkan Pelanggan (Langkah 2) --}}
@if($prospect && !$isClosed && $ticket->activated_at && $prospect->status !== 'activated')
<div id="modal-convert" class="hidden fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-black/50"
     onclick="if(event.target===this)this.classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <p class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-user-check text-green-500"></i> Aktifkan Pelanggan (Langkah 2)</p>
            <button onclick="document.getElementById('modal-convert').classList.add('hidden')" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100"><i class="fas fa-times text-sm"></i></button>
        </div>
        <form method="POST" action="{{ route('reseller.installation.convert-customer', $ticket) }}">
            @csrf
            <div class="px-6 py-5 space-y-4">
                @php $globalBillingDate = (int) \App\Models\Setting::get('default_billing_date', 1); @endphp
                <div class="px-4 py-3 bg-green-50 border border-green-200 rounded-xl text-xs text-green-800">
                    <i class="fas fa-info-circle mr-1"></i>
                    Akun pelanggan <strong>{{ $prospect->name }}</strong> akan dibuat dan tiket ditutup.
                </div>
                <div class="px-4 py-3 bg-blue-50 border border-blue-200 rounded-xl text-xs text-blue-800">
                    <i class="fas fa-calendar-check mr-1"></i>
                    Invoice pertama <strong>tidak</strong> dibuat sekarang. Akan otomatis ter-generate tanggal <strong>{{ $globalBillingDate }}</strong> bulan berikutnya (sesuai pengaturan admin).
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Tanggal Aktif <span class="text-red-500">*</span></label>
                    <input type="date" name="join_date" required value="{{ now()->format('Y-m-d') }}"
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                </div>
            </div>
            <div class="flex gap-3 px-6 pb-6">
                <button type="button" onclick="document.getElementById('modal-convert').classList.add('hidden')"
                        class="flex-1 px-4 py-2.5 bg-gray-100 text-gray-700 text-sm font-medium rounded-xl">Batal</button>
                <button type="submit" class="flex-[2] px-4 py-2.5 bg-green-600 text-white text-sm font-semibold rounded-xl hover:bg-green-700">
                    <i class="fas fa-user-check mr-1.5"></i> Aktifkan Pelanggan
                </button>
            </div>
        </form>
    </div>
</div>
@endif

@push('scripts')
<script>
(function() {
    // Port checker state
    var actUsedPorts  = [];
    var actPortOnts   = {};
    var actLoadingPorts = false;

    var ACT_OLT_PORTS_URL     = '{{ route('reseller.installation.olt-ports') }}';
    var ACT_OLT_PORT_ONTS_URL = '{{ route('reseller.installation.olt-port-onts') }}';
    var ACT_OLT_UNCONFIG_URL  = '{{ route('reseller.installation.olt-unconfig') }}';
    var CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';

    window.actOltChanged = function() {
        actUsedPorts = [];
        actPortOnts  = {};
        var oltSel = document.getElementById('act_olt_device');
        var oltId = oltSel.value;
        var usedDiv = document.getElementById('act_used_ports');
        var statusDiv = document.getElementById('act_port_status');
        var unconfigBtn = document.getElementById('act_unconfig_btn');
        var unconfigPanel = document.getElementById('act_unconfig_panel');
        var oltFields = document.getElementById('rs_act_olt_fields');
        var skipHint  = document.getElementById('rs_act_olt_skip_hint');
        usedDiv.classList.add('hidden');
        statusDiv.classList.add('hidden');
        unconfigPanel.classList.add('hidden');

        // Toggle blok field OLT: hilangkan kalau "Tanpa sinkronisasi OLT" dipilih.
        if (oltFields) oltFields.classList.toggle('hidden', !oltId);
        if (skipHint)  skipHint.classList.toggle('hidden', !!oltId);

        // Toggle WAN PPPoE wrap berdasarkan tipe OLT (hanya GPON / device_type='olt').
        // Saat tanpa sinkronisasi OLT, biarkan WAN PPPoE tetap bisa dipilih (untuk push ke MikroTik).
        var deviceType = oltSel.selectedOptions[0]?.dataset.deviceType ?? '';
        var isGpon = deviceType === 'olt';
        var pppoeWrap = document.getElementById('rs_act_pppoe_wrap');
        if (pppoeWrap) {
            // Tanpa OLT: tampilkan agar reseller bisa centang PPPoE; selain GPON & ada OLT: sembunyikan.
            pppoeWrap.classList.toggle('hidden', !!oltId && !isGpon);
        }
        // Reset state Alpine saat tidak GPON agar checkbox tidak ikut submit.
        // Saat tanpa OLT, biarkan apa adanya (jangan auto-reset) supaya user bisa centang manual.
        if (oltId) {
            window.dispatchEvent(new CustomEvent('set-pppoe-gpon', { detail: isGpon }));
        }

        if (!oltId) { unconfigBtn.style.display = 'none'; return; }

        unconfigBtn.style.display = 'inline-flex';
        actLoadingPorts = true;
        fetch(ACT_OLT_PORTS_URL + '?olt_device_id=' + oltId, { headers: { 'X-CSRF-TOKEN': CSRF } })
            .then(r => r.json())
            .then(d => {
                actUsedPorts = d.used_ports || [];
                actLoadingPorts = false;
                actPortChanged();
            }).catch(() => { actLoadingPorts = false; });
    };

    window.actFetchUnconfig = function(refresh) {
        var oltId = document.getElementById('act_olt_device').value;
        if (!oltId) return;
        var panel = document.getElementById('act_unconfig_panel');
        var body  = document.getElementById('act_unconfig_body');
        panel.classList.remove('hidden');
        body.innerHTML = '<i class="fas fa-circle-notch fa-spin mr-1"></i> Memuat data ONU...';
        var url = ACT_OLT_UNCONFIG_URL + '?olt_device_id=' + oltId + (refresh ? '&refresh=1' : '');
        fetch(url, { headers: { 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json())
            .then(function(d) {
                if (!d.success || !d.onts || !d.onts.length) {
                    body.innerHTML = '<p class="py-2">Tidak ada ONU unconfig ditemukan.</p>';
                    return;
                }
                var html = '<table class="w-full text-[11px]"><thead><tr class="bg-indigo-50 text-indigo-700 font-semibold">'
                    + '<th class="px-2 py-1.5 text-left">SN / ID</th>'
                    + '<th class="px-2 py-1.5 text-left">Port</th>'
                    + '<th class="px-2 py-1.5 text-left">Type</th>'
                    + '<th class="px-2 py-1.5"></th>'
                    + '</tr></thead><tbody>';
                d.onts.forEach(function(ont) {
                    html += '<tr class="border-t border-indigo-100">'
                        + '<td class="px-2 py-1.5 font-mono text-gray-800">' + (ont.sn || ont.id || '—') + '</td>'
                        + '<td class="px-2 py-1.5 text-gray-600">' + (ont.port || '—') + '</td>'
                        + '<td class="px-2 py-1.5 text-gray-600">' + (ont.type || '—') + '</td>'
                        + '<td class="px-2 py-1.5 text-right"><button type="button" onclick="actSelectUnconfig(\'' + (ont.port||'') + '\',\'' + (ont.id||'') + '\',\'' + (ont.sn||'') + '\')" class="px-2 py-0.5 bg-indigo-600 text-white rounded text-[10px] font-medium hover:bg-indigo-700">Pilih</button></td>'
                        + '</tr>';
                });
                html += '</tbody></table>';
                if (d.cached) html += '<p class="text-[10px] text-gray-400 mt-1 text-right px-2">Cache: ' + (d.cached_at || '') + '</p>';
                body.innerHTML = html;
            })
            .catch(function() { body.innerHTML = '<p class="py-2 text-red-500">Gagal mengambil data ONU.</p>'; });
    };

    window.actSelectUnconfig = function(port, ontId, sn) {
        if (port) document.getElementById('act_olt_port').value = port;
        if (ontId) document.getElementById('act_olt_ont_id').value = ontId;
        if (sn) {
            var snEl = document.querySelector('[name="modem_sn"]');
            if (snEl) snEl.value = sn;
        }
        document.getElementById('act_unconfig_panel').classList.add('hidden');
        if (port) actPortChanged();
    };

    window.actPortChanged = function() {
        var port = (document.getElementById('act_olt_port').value || '').trim();
        var usedDiv = document.getElementById('act_used_ports');
        var statusDiv = document.getElementById('act_port_status');
        if (!port) { usedDiv.classList.add('hidden'); statusDiv.classList.add('hidden'); return; }

        if (actUsedPorts.length) {
            usedDiv.textContent = 'Port sudah terpakai: ' + actUsedPorts.join(', ');
            usedDiv.classList.remove('hidden');
        } else {
            usedDiv.classList.add('hidden');
        }

        var isUsed = actUsedPorts.includes(port);
        if (isUsed) {
            statusDiv.textContent = '⚠ Terpakai';
            statusDiv.className = 'absolute right-2 top-1/2 -translate-y-1/2 text-[10px] text-amber-600 font-semibold';
            statusDiv.classList.remove('hidden');
        } else if (actUsedPorts.length) {
            statusDiv.textContent = '✓ Bebas';
            statusDiv.className = 'absolute right-2 top-1/2 -translate-y-1/2 text-[10px] text-green-600 font-semibold';
            statusDiv.classList.remove('hidden');
        } else {
            statusDiv.classList.add('hidden');
        }
    };

    window.actDetectOntId = function() {
        var oltId = document.getElementById('act_olt_device').value;
        var port  = (document.getElementById('act_olt_port').value || '').trim();
        if (!oltId || !port) { alert('Pilih OLT dan isi Port terlebih dahulu.'); return; }

        if (actPortOnts[port] !== undefined) {
            actSetFreeIds(port);
            return;
        }

        document.getElementById('act_detect_spin').classList.remove('hidden');
        document.getElementById('act_detect_btn').disabled = true;
        fetch(ACT_OLT_PORT_ONTS_URL + '?olt_device_id=' + oltId + '&port=' + encodeURIComponent(port), { headers: { 'X-CSRF-TOKEN': CSRF } })
            .then(r => r.json())
            .then(d => {
                if (d.success && d.onts) {
                    var usedIds = (d.onts || []).map(o => parseInt(o.id)).filter(n => !isNaN(n));
                    actPortOnts[port] = usedIds;
                    actSetFreeIds(port);
                } else {
                    alert('Gagal query OLT: ' + (d.message || 'Error'));
                }
            })
            .catch(() => alert('Error koneksi saat query OLT.'))
            .finally(() => {
                document.getElementById('act_detect_spin').classList.add('hidden');
                document.getElementById('act_detect_btn').disabled = false;
            });
    };

    function actSetFreeIds(port) {
        var used = actPortOnts[port] || [];
        var free = [];
        for (var i = 1; i <= 128 && free.length < 10; i++) {
            if (!used.includes(i)) free.push(i);
        }
        var freeDiv = document.getElementById('act_free_ids');
        if (free.length) {
            document.getElementById('act_olt_ont_id').value = String(free[0]);
            freeDiv.textContent = 'ID bebas: ' + free.slice(0, 8).join(', ') + (free.length > 8 ? ', ...' : '');
            freeDiv.classList.remove('hidden');
        } else {
            freeDiv.textContent = 'Tidak ada ID bebas pada port ini.';
            freeDiv.classList.remove('hidden');
        }
    }

    window.actSyncVlan = function(srcId, tgtId) {
        var val = document.getElementById(srcId).value;
        var tgt = document.getElementById(tgtId);
        if (val && tgt && tgt.value !== val) tgt.value = val;
    };

    window.actToggleAdv = function() {
        var adv  = document.getElementById('act_adv');
        var icon = document.getElementById('act_adv_icon');
        if (adv.classList.contains('hidden')) {
            adv.classList.remove('hidden');
            adv.classList.add('grid');
            icon.classList.replace('fa-chevron-right', 'fa-chevron-down');
        } else {
            adv.classList.add('hidden');
            adv.classList.remove('grid');
            icon.classList.replace('fa-chevron-down', 'fa-chevron-right');
        }
    };

    // Auto-load port info when modal opens if OLT is pre-selected
    document.getElementById('modal-activate')?.addEventListener('click', function(e) {
        if (e.target === this) return;
    });
    // Trigger on open button — selalu sinkronkan state field OLT (termasuk hide saat tanpa OLT)
    var openBtn = document.querySelector('[onclick*="modal-activate"]');
    if (openBtn) {
        openBtn.addEventListener('click', function() {
            if (document.getElementById('act_olt_device')) actOltChanged();
        });
    }
})();
</script>
@endpush

@endsection
