@extends('layouts.app')
@section('title', 'MyAsistant')

@section('content')
@php
    $dis = $canEdit ? '' : 'disabled';
    $input = 'w-full px-3 py-2 text-sm border border-gray-200 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 disabled:bg-gray-50 disabled:text-gray-500';
    $newKey = session('integrasi_new_key');
@endphp
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex items-center justify-between gap-3 flex-wrap">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-indigo-600">
                <i class="fas fa-robot text-white"></i>
            </div>
            <div>
                <h1 class="text-2xl font-bold text-gray-800">MyAsistant</h1>
                <p class="text-sm text-gray-500 mt-0.5">Integrasi bot CS WhatsApp — endpoint <code>/api/integrasi</code>, hanya untuk pelanggan terdaftar/terverifikasi</p>
            </div>
        </div>
        @if(!$status['configured'])
            <span class="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-600"><i class="fas fa-circle-minus"></i> Kunci belum dibuat</span>
        @elseif($settings['enabled'] === '1')
            <span class="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-700"><i class="fas fa-circle-check"></i> Aktif</span>
        @else
            <span class="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-700"><i class="fas fa-circle-pause"></i> Dinonaktifkan</span>
        @endif
    </div>

    @if(session('success'))
        <div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm flex items-center gap-2">
            <i class="fas fa-check-circle"></i> {{ session('success') }}
        </div>
    @endif
    @if($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">
            <ul class="list-disc pl-5 space-y-0.5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    {{-- Statistik --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Terakhir dipakai</p>
            <p class="text-sm font-semibold text-gray-800 mt-1">{{ $status['last_used_at'] ? \Carbon\Carbon::parse($status['last_used_at'])->format('d M Y H:i') : '—' }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Panggilan berhasil 24 jam</p>
            <p class="text-xl font-bold text-gray-800 mt-1">{{ number_format($status['calls_24h']) }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Ditolak 24 jam</p>
            <p class="text-xl font-bold mt-1 {{ $status['failed_24h'] > 0 ? 'text-red-600' : 'text-gray-800' }}">{{ number_format($status['failed_24h']) }}</p>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500">Nomor terverifikasi manual</p>
            <p class="text-xl font-bold text-gray-800 mt-1">{{ number_format(count($verified)) }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- ── Kunci layanan ───────────────────────────────────── --}}
        <div class="space-y-6">
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-key text-indigo-500"></i> Kunci Layanan</h3>
                <p class="text-xs text-gray-500">Dikirim MyAsistant di header <code>X-Service-Key</code>. Kunci lama tidak pernah ditampilkan.</p>

                @if($newKey)
                    <div class="rounded-lg border border-amber-200 bg-amber-50 p-3">
                        <p class="text-xs font-semibold text-amber-800 mb-1">Kunci baru — salin sekarang, tidak akan ditampilkan lagi:</p>
                        <code id="intg-new-key" class="block break-all text-xs bg-white border border-amber-200 rounded px-2 py-1.5 font-mono">{{ $newKey }}</code>
                        <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('intg-new-key').textContent.trim()).then(()=>showToast('success','Kunci disalin.'))"
                                class="mt-2 px-3 py-1.5 text-xs rounded-lg bg-amber-600 text-white hover:bg-amber-700"><i class="fas fa-copy"></i> Salin</button>
                    </div>
                @endif

                <dl class="text-sm space-y-1">
                    <div class="flex justify-between gap-2"><dt class="text-gray-500">Status</dt><dd class="font-medium text-gray-800">{{ $status['configured'] ? 'Sudah dibuat' : 'Belum dibuat' }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-gray-500">Terakhir dirotasi</dt><dd class="font-medium text-gray-800">{{ $status['rotated_at'] ? \Carbon\Carbon::parse($status['rotated_at'])->format('d M Y H:i') : '—' }}</dd></div>
                </dl>

                @if($canRotate)
                    <form method="POST" action="{{ route('integrasi-myasistant.rotate') }}">
                        @csrf
                        <button type="submit"
                                data-confirm="{{ $status['configured'] ? 'Rotasi kunci integrasi? Kunci lama langsung tidak berlaku dan MyAsistant harus diperbarui dengan kunci baru.' : 'Buat kunci integrasi MyAsistant?' }}"
                                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-medium rounded-lg bg-indigo-600 text-white hover:bg-indigo-700">
                            <i class="fas fa-rotate"></i> {{ $status['configured'] ? 'Rotasi Kunci' : 'Buat Kunci' }}
                        </button>
                    </form>
                    <p class="text-xs text-gray-400">Atau lewat server: <code>php artisan integrasi:service-key --rotate</code></p>
                @else
                    <p class="text-xs text-gray-400">Rotasi kunci hanya untuk Developer/Administrator.</p>
                @endif
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <h3 class="font-semibold text-gray-800 flex items-center gap-2 mb-3"><i class="fas fa-toolbox text-indigo-500"></i> Alat yang Diizinkan</h3>
                <div class="flex flex-wrap gap-2">
                    @foreach($tools as $t)
                        <span class="px-2 py-1 text-xs rounded-md bg-indigo-50 text-indigo-700 font-mono">{{ $t }}</span>
                    @endforeach
                </div>
                <p class="text-xs text-gray-500 mt-3">Selalu dibatasi ke data pelanggan milik nomor pengirim. Alat yang membaca data seluruh perusahaan tidak diizinkan.</p>
            </div>
        </div>

        {{-- ── Konfigurasi ─────────────────────────────────────── --}}
        <div class="lg:col-span-2">
            <form method="POST" action="{{ route('integrasi-myasistant.update') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-5">
                @csrf @method('PUT')
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-sliders text-indigo-500"></i> Konfigurasi</h3>
                    @unless($canEdit)<span class="text-xs text-gray-400"><i class="fas fa-lock"></i> Hanya lihat</span>@endunless
                </div>

                <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-100 bg-gray-50">
                    <input type="checkbox" name="enabled" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600" {{ $settings['enabled'] === '1' ? 'checked' : '' }} {{ $dis }}>
                    <span>
                        <span class="block text-sm font-medium text-gray-800">Integrasi aktif</span>
                        <span class="block text-xs text-gray-500">Bila dimatikan, semua permintaan MyAsistant ditolak (503) tanpa perlu merotasi kunci.</span>
                    </span>
                </label>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Batas permintaan bot (per menit)</label>
                        <input type="number" name="rate_limit" min="10" max="5000" value="{{ old('rate_limit', $settings['rate_limit']) }}" class="{{ $input }}" {{ $dis }}>
                        <p class="text-xs text-gray-400 mt-1">Untuk seluruh bot (bukan per pelanggan). Permintaan tanpa kunci valid dibatasi terpisah: 20/menit per IP, 60/menit total.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Syarat verifikasi nomor tidak terdaftar</label>
                        <select name="verif_mode" class="{{ $input }}" {{ $dis }}>
                            <option value="salah_satu" @selected(old('verif_mode', $settings['verif_mode']) !== 'id_kode')>Salah satu: ID pelanggan ATAU nomor HP terdaftar</option>
                            <option value="id_kode" @selected(old('verif_mode', $settings['verif_mode']) === 'id_kode')>Ketat: ID pelanggan + 4 digit terakhir nomor terdaftar</option>
                        </select>
                        <p class="text-xs text-gray-400 mt-1">Nomor yang sudah terdaftar sebagai pelanggan tidak perlu verifikasi. "Salah satu" lebih mudah, tapi siapa pun yang tahu ID atau nomor pelanggan bisa melihat tagihannya.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Lama verifikasi berlaku (jam)</label>
                        <input type="number" name="verifikasi_jam" min="1" max="720" placeholder="1" value="{{ old('verifikasi_jam', $settings['verifikasi_jam']) }}" class="{{ $input }}" {{ $dis }}>
                        <p class="text-xs text-gray-400 mt-1">Default 1 jam; boleh dinaikkan. Berlaku untuk verifikasi berikutnya — sesi yang sedang berjalan memakai angka saat diverifikasi. Nomor yang terdaftar tidak perlu verifikasi dan tidak pernah kedaluwarsa.</p>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Maks. salah / nomor</label>
                            <input type="number" name="verif_max_wa" min="1" max="50" value="{{ old('verif_max_wa', $settings['verif_max_wa']) }}" class="{{ $input }}" {{ $dis }}>
                            <p class="text-xs text-gray-400 mt-1">per 30 menit</p>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Maks. salah / ID</label>
                            <input type="number" name="verif_max_id" min="1" max="100" value="{{ old('verif_max_id', $settings['verif_max_id']) }}" class="{{ $input }}" {{ $dis }}>
                            <p class="text-xs text-gray-400 mt-1">per 60 menit</p>
                        </div>
                    </div>

                    <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-100 bg-gray-50">
                        <input type="checkbox" name="supervisor" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600" {{ $settings['supervisor'] === '1' ? 'checked' : '' }} {{ $dis }}>
                        <span>
                            <span class="block text-sm font-medium text-gray-800">Izinkan peran supervisor (alat jaringan)</span>
                            <span class="block text-xs text-gray-500">Nomor supervisor di MyAsistant boleh menanyakan status perangkat MikroTik, OLT, dan jumlah tiket — hanya baca, untuk kedua perusahaan sekaligus. Tidak ada perintah ke perangkat, tidak ada data keuangan, tidak ada data pelanggan lain. Bila dimatikan, peran supervisor ditolak 403 seolah fiturnya tidak ada.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-100 bg-gray-50">
                        <input type="checkbox" name="tiket_supervisor" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600" {{ ($settings['tiket_supervisor'] ?? '0') === '1' ? 'checked' : '' }} {{ $dis }}>
                        <span>
                            <span class="block text-sm font-medium text-gray-800">Izinkan supervisor MEMBUAT tiket gangguan lewat chat</span>
                            <span class="block text-xs text-gray-500">Satu-satunya alat peran supervisor yang MENULIS ke billing. Supervisor bisa membalas di WhatsApp, mis. &ldquo;buatkan tiket, jadwalkan kunjungan besok pagi&rdquo;, dan tiket gangguan dibuat dengan status open, tanpa penugasan teknisi — penugasan tetap dari dashboard. Pelanggan wajib disebut lewat ID pelanggan atau nomor terdaftar; nomor yang cocok ke beberapa pelanggan tidak dibuatkan tiket sampai supervisor menyebut yang mana. Setiap tiket mencatat supervisor yang memintanya. Saklar peran supervisor di atas juga harus hidup.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-100 bg-gray-50">
                        <input type="checkbox" name="teknisi" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600" {{ ($settings['teknisi'] ?? '0') === '1' ? 'checked' : '' }} {{ $dis }}>
                        <span>
                            <span class="block text-sm font-medium text-gray-800">Izinkan peran teknisi (data satu pelanggan yang disebut)</span>
                            <span class="block text-xs text-gray-500">Nomor teknisi di MyAsistant boleh menanyakan data teknis, status koneksi dan redaman, lokasi, foto lapangan, dan jangkauan ODP — hanya baca, dan hanya untuk pelanggan yang disebut lewat ID pelanggan atau nomor HP terdaftar. Tidak ada pencarian bebas, tidak ada data keuangan, tidak ada foto KTP. Bila dimatikan, peran teknisi ditolak 403.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-100 bg-gray-50">
                        <input type="checkbox" name="helpdesk" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600" {{ ($settings['helpdesk'] ?? '0') === '1' ? 'checked' : '' }} {{ $dis }}>
                        <span>
                            <span class="block text-sm font-medium text-gray-800">Izinkan peran helpdesk</span>
                            <span class="block text-xs text-gray-500">Sama dengan teknisi, dikurangi foto lapangan pelanggan: helpdesk tidak berada di lokasi, jadi foto rumah dan foto pemasangan tidak punya kegunaan di percakapannya. Tetap hanya untuk pelanggan yang disebut lewat ID pelanggan atau nomor HP terdaftar. Bila dimatikan, peran helpdesk ditolak 403.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-100 bg-gray-50">
                        <input type="checkbox" name="sales" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600" {{ ($settings['sales'] ?? '0') === '1' ? 'checked' : '' }} {{ $dis }}>
                        <span>
                            <span class="block text-sm font-medium text-gray-800">Izinkan peran sales</span>
                            <span class="block text-xs text-gray-500">Hanya jangkauan ODP di satu titik, katalog paket, dan tiket yang ditugaskan ke nomornya sendiri. Data pelanggan yang sudah berlangganan tidak terbuka untuk peran ini sama sekali: tidak ada status koneksi, tidak ada lokasi pemasangan, tidak ada foto. Bila dimatikan, peran sales ditolak 403.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-100 bg-gray-50">
                        <input type="checkbox" name="admin_staf" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600" {{ ($settings['admin_staf'] ?? '0') === '1' ? 'checked' : '' }} {{ $dis }}>
                        <span>
                            <span class="block text-sm font-medium text-gray-800">Izinkan peran admin kantor</span>
                            <span class="block text-xs text-gray-500">Semua yang bisa dibaca teknisi, ditambah rekap jumlah tiket serta status perangkat MikroTik dan OLT. Keuangan perusahaan, pencarian pelanggan bebas, dan perintah yang MENULIS ke perangkat tetap tidak termasuk. Bila dimatikan, peran admin ditolak 403.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-100 bg-gray-50">
                        <input type="checkbox" name="owner" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600" {{ ($settings['owner'] ?? '0') === '1' ? 'checked' : '' }} {{ $dis }}>
                        <span>
                            <span class="block text-sm font-medium text-gray-800">Izinkan peran owner (ringkasan bisnis &amp; analitik)</span>
                            <span class="block text-xs text-gray-500">Nomor owner di MyAsistant boleh menanyakan pemasukan, tagihan terbit, tunggakan dan pelanggan dengan tunggakan terbesar, jumlah pelanggan aktif/isolir/baru/berhenti, kondisi jaringan dan tiket, serta risiko churn dan proyeksi pendapatan — untuk semua perusahaan sekaligus (per perusahaan + total). Hanya baca, tidak ada alat yang mengubah data. Ini membuka angka keuangan perusahaan ke WhatsApp, jadi daftarkan hanya nomor pemilik. Bila dimatikan, peran owner ditolak 403.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-100 bg-gray-50">
                        <input type="checkbox" name="putus_sesi" value="1" class="mt-0.5 rounded border-gray-300 text-indigo-600" {{ ($settings['putus_sesi'] ?? '1') === '1' ? 'checked' : '' }} {{ $dis }}>
                        <span>
                            <span class="block text-sm font-medium text-gray-800">Izinkan bot memutus sesi PPPoE (segarkan sesi)</span>
                            <span class="block text-xs text-gray-500">Bila sistem melihat sesi online dan ONU normal tetapi pelanggan tetap tidak bisa internet, bot boleh memutus sesi PPPoE pelanggan itu lewat API NAS/MikroTik (sama dengan tombol Reconnect di detail pelanggan) supaya modem tersambung ulang. Hanya untuk pelanggan terverifikasi atas layanannya sendiri, atau teknisi untuk pelanggan yang disebut; selalu dengan persetujuan dan jeda minimal {{ \App\Services\IntegrasiGateway::SESSION_RESTART_COOLDOWN_MINUTES }} menit per pelanggan.</span>
                        </span>
                    </label>
                </div>

                @if($canEdit)
                    <div class="flex justify-end">
                        <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-lg bg-indigo-600 text-white hover:bg-indigo-700">
                            <i class="fas fa-save"></i> Simpan
                        </button>
                    </div>
                @endif
            </form>
        </div>
    </div>

    {{-- ── Nomor terverifikasi lewat ID ─────────────────────── --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-user-check text-indigo-500"></i> Nomor Terverifikasi (ID / Nomor HP)</h3>
            <p class="text-xs text-gray-500 mt-0.5">Nomor yang tidak terdaftar tetapi sudah lolos verifikasi lewat ID pelanggan atau nomor HP terdaftar. Nomor yang terdaftar di data pelanggan tidak tampil di sini.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">Nomor Pengirim</th>
                        <th class="px-4 py-2 text-left">Pelanggan</th>
                        <th class="px-4 py-2 text-left">Berlaku Sampai</th>
                        <th class="px-4 py-2 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($verified as $v)
                        <tr>
                            <td class="px-4 py-2 font-mono text-gray-800">{{ $v['whatsapp'] }}</td>
                            <td class="px-4 py-2">
                                @foreach($v['pelanggan'] as $p)
                                    <div class="text-gray-800">{{ $p['name'] }} <span class="text-xs text-gray-500">· {{ $p['customer_id'] }} · {{ strtoupper($p['company']) }} · terdaftar {{ $p['whatsapp'] }} · via {{ ($p['verifikasi'] ?? '') === 'nomor_hp' ? 'nomor HP' : 'ID pelanggan' }}</span></div>
                                @endforeach
                            </td>
                            <td class="px-4 py-2 text-gray-600">{{ \Carbon\Carbon::parse($v['berlaku_sampai'])->format('d M Y H:i') }}</td>
                            <td class="px-4 py-2 text-right">
                                @if($canEdit)
                                    <form method="POST" action="{{ route('integrasi-myasistant.verifikasi.destroy') }}" class="inline">
                                        @csrf @method('DELETE')
                                        <input type="hidden" name="whatsapp" value="{{ $v['whatsapp'] }}">
                                        <button type="submit" data-confirm="Cabut verifikasi nomor {{ $v['whatsapp'] }}? Pengirim harus verifikasi ulang."
                                                class="px-3 py-1 text-xs rounded-lg border border-red-200 text-red-600 hover:bg-red-50"><i class="fas fa-ban"></i> Cabut</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400 text-sm">Belum ada nomor yang terverifikasi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ── Panggilan terakhir ───────────────────────────────── --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between gap-3 flex-wrap">
            <h3 class="font-semibold text-gray-800 flex items-center gap-2"><i class="fas fa-clock-rotate-left text-indigo-500"></i> Aktivitas Terakhir</h3>
            @if(Route::has('logs.index') && auth()->user()?->isDeveloper())
                <a href="{{ route('logs.index', ['type' => 'integrasi']) }}" class="text-xs text-indigo-600 hover:underline">Lihat semua di Log Sistem →</a>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">Waktu</th>
                        <th class="px-4 py-2 text-left">Aktivitas</th>
                        <th class="px-4 py-2 text-left">Pengirim</th>
                        <th class="px-4 py-2 text-left">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($logs as $l)
                        @php $code = $l->meta['status'] ?? null; @endphp
                        <tr>
                            <td class="px-4 py-2 text-gray-600 whitespace-nowrap">{{ \Carbon\Carbon::parse($l->created_at)->format('d M H:i:s') }}</td>
                            <td class="px-4 py-2 text-gray-800">{{ $l->description }}</td>
                            <td class="px-4 py-2 font-mono text-xs text-gray-600">{{ $l->meta['pengirim'] ?? ($l->user_name !== \App\Services\IntegrasiGateway::CALLER_NAME ? $l->user_name : '—') }}</td>
                            <td class="px-4 py-2">
                                @if($code)
                                    <span class="px-2 py-0.5 text-xs rounded-full {{ $code < 400 ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">{{ $code }}</span>
                                @else
                                    <span class="px-2 py-0.5 text-xs rounded-full bg-gray-100 text-gray-600">{{ $l->level }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400 text-sm">Belum ada aktivitas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
