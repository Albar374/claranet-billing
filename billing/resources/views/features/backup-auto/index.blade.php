@extends('layouts.app')
@section('title', 'Backup Otomatis')
@section('breadcrumb')
<span class="text-gray-400">Sistem</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Backup Otomatis</span>
@endsection

@section('content')
@php
    $__B = \App\Support\Features\Backup\BackupAuto::class;
    $__st = $__B::STATUSES;
    $__dt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->timezone('Asia/Jakarta')->format('d/m/Y H:i') : '—';
    $__sz = fn ($b) => $__B::humanSize($b !== null ? (int) $b : null);
    $__off = ['ok' => ['Terkirim', 'bg-green-100 text-green-700'], 'partial' => ['Sebagian', 'bg-amber-100 text-amber-700'], 'failed' => ['Gagal', 'bg-red-100 text-red-700'], 'none' => ['—', 'text-gray-400']];
    $s = $settings;
    $inp = 'mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 text-sm';
@endphp
<div class="space-y-5" x-data="{ showSettings: {{ ($enabled || !$canEdit) && !$errors->any() ? 'false' : 'true' }} }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Backup Otomatis</h1>
            <p class="text-gray-500 text-sm mt-1">Backup terjadwal database semua perusahaan (gzip, opsional terenkripsi), salinan offsite ke S3 / SFTP, retensi harian-mingguan-bulanan, dan uji restore.</p>
        </div>
        @if($canEdit)
        <div class="flex items-center gap-2">
            @if($enabled && $ready)
            <form method="POST" action="{{ route('backup-auto.run') }}" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <button type="submit" :disabled="busy || {{ $running ? 'true' : 'false' }}" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 disabled:opacity-60 text-white text-sm font-semibold rounded-xl transition-colors">
                    <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-play'"></i> {{ $running ? 'Sedang berjalan…' : 'Backup sekarang' }}
                </button>
            </form>
            @endif
            <button type="button" @click="showSettings = !showSettings"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
                <i class="fas fa-gear"></i> Pengaturan
            </button>
        </div>
        @endif
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ $errors->first() }}</div>
    @endif

    @if($canEdit)
    <form x-show="showSettings" x-cloak method="POST" action="{{ route('backup-auto.settings.update') }}" autocomplete="off"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-6 text-sm">
        @csrf @method('PUT')

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="space-y-3">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-clock text-blue-500 mr-1"></i> Jadwal</h3>
                <label class="flex items-center gap-2"><input type="checkbox" name="backup_auto_enabled" value="1" class="rounded" @checked($s['backup_auto_enabled'] === '1')> Aktifkan Backup Otomatis (jadwal + tombol backup sekarang)</label>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3" x-data="{ freq: '{{ old('backup_auto_frequency', $s['backup_auto_frequency']) }}' }">
                    <label class="block"><span class="text-gray-600">Frekuensi</span>
                        <select name="backup_auto_frequency" x-model="freq" class="{{ $inp }}">
                            @foreach($__B::FREQUENCIES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </label>
                    <label class="block"><span class="text-gray-600">Jam (WIB)</span>
                        <input type="time" name="backup_auto_time" value="{{ old('backup_auto_time', $s['backup_auto_time']) }}" class="{{ $inp }}">
                    </label>
                    <label class="block" x-show="freq === 'weekly'"><span class="text-gray-600">Hari</span>
                        <select name="backup_auto_weekday" class="{{ $inp }}">
                            @foreach($__B::WEEKDAYS as $i => $d)<option value="{{ $i }}" @selected((string) old('backup_auto_weekday', $s['backup_auto_weekday']) === (string) $i)>{{ $d }}</option>@endforeach
                        </select>
                    </label>
                </div>
                <p class="text-xs text-gray-500">Jadwal yang terlewat (server mati) dikejar bila belum lewat {{ $__B::CATCHUP_HOURS }} jam. Disarankan jam sepi (mis. 02:00).</p>
            </div>
            <div class="space-y-3">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-box-archive text-amber-500 mr-1"></i> Retensi (per perusahaan)</h3>
                <div class="grid grid-cols-3 gap-3">
                    <label class="block"><span class="text-gray-600">Harian</span><input type="number" name="backup_keep_daily" min="0" max="366" value="{{ old('backup_keep_daily', $s['backup_keep_daily']) }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Mingguan</span><input type="number" name="backup_keep_weekly" min="0" max="260" value="{{ old('backup_keep_weekly', $s['backup_keep_weekly']) }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Bulanan</span><input type="number" name="backup_keep_monthly" min="0" max="120" value="{{ old('backup_keep_monthly', $s['backup_keep_monthly']) }}" class="{{ $inp }}"></label>
                </div>
                <label class="flex items-center gap-2"><input type="checkbox" name="backup_offsite_prune" value="1" class="rounded" @checked($s['backup_offsite_prune'] === '1')> Hapus juga salinan offsite saat retensi menghapus backup lama</label>
                <p class="text-xs text-gray-500">Disimpan: backup terbaru di tiap hari, minggu, dan bulan sebanyak angka di atas (backup paling baru selalu disimpan).</p>
            </div>
        </div>

        <div class="border-t border-gray-100 pt-5 grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="space-y-3">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-lock text-green-600 mr-1"></i> Enkripsi</h3>
                <label class="flex items-center gap-2"><input type="checkbox" name="backup_encrypt_enabled" value="1" class="rounded" @checked($s['backup_encrypt_enabled'] === '1')> Enkripsi file backup (AES-256-GCM, passphrase)</label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="block"><span class="text-gray-600">Passphrase baru @if($s['backup_encrypt_passphrase_set'])<span class="text-green-600 text-xs">(tersimpan)</span>@endif</span>
                        <input type="password" name="backup_encrypt_passphrase" autocomplete="new-password" placeholder="{{ $s['backup_encrypt_passphrase_set'] ? 'kosongkan = tidak diubah' : 'minimal 12 karakter' }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Ulangi passphrase</span>
                        <input type="password" name="backup_encrypt_passphrase_confirmation" autocomplete="new-password" class="{{ $inp }}"></label>
                </div>
                @if($s['backup_encrypt_passphrase_set'])
                <label class="flex items-center gap-2 text-xs text-gray-600"><input type="checkbox" name="backup_encrypt_passphrase_clear" value="1" class="rounded"> Hapus passphrase tersimpan</label>
                @endif
                <p class="text-xs text-amber-700 bg-amber-50 rounded-lg px-3 py-2"><i class="fas fa-triangle-exclamation mr-1"></i> Catat passphrase di tempat aman. Tanpa passphrase, backup terenkripsi <b>tidak bisa dipulihkan</b>. Mengganti passphrase tidak mengubah backup lama (masih memakai passphrase lama). Dekripsi manual: <code>php artisan backup:decrypt &lt;file.enc&gt; &lt;keluaran.sql.gz&gt;</code>.</p>
            </div>
            <div class="space-y-3">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-bell text-red-500 mr-1"></i> Notifikasi</h3>
                <label class="block"><span class="text-gray-600">Nomor WA owner (pisahkan koma)</span>
                    <input type="text" name="backup_wa_numbers" value="{{ old('backup_wa_numbers', $s['backup_wa_numbers']) }}" placeholder="kosong = pakai nomor Laporan Owner" class="{{ $inp }}"></label>
                <label class="flex items-center gap-2"><input type="checkbox" name="backup_notify_success" value="1" class="rounded" @checked($s['backup_notify_success'] === '1')> Kirim notifikasi staf juga saat backup berhasil</label>
                <p class="text-xs text-gray-500">Backup / offsite gagal → notifikasi staf (pemegang menu ini & Administrator) + WA ke nomor owner (bila WhatsApp aktif).</p>
            </div>
        </div>

        <div class="border-t border-gray-100 pt-5 grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="space-y-3">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-cloud text-sky-500 mr-1"></i> Offsite: S3-compatible</h3>
                <label class="flex items-center gap-2"><input type="checkbox" name="backup_s3_enabled" value="1" class="rounded" @checked($s['backup_s3_enabled'] === '1')> Kirim salinan ke S3 (AWS S3, Cloudflare R2, Wasabi, MinIO, …)</label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="block sm:col-span-2"><span class="text-gray-600">Endpoint</span><input type="text" name="backup_s3_endpoint" value="{{ old('backup_s3_endpoint', $s['backup_s3_endpoint']) }}" placeholder="https://s3.ap-southeast-1.amazonaws.com" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Region</span><input type="text" name="backup_s3_region" value="{{ old('backup_s3_region', $s['backup_s3_region']) }}" placeholder="us-east-1 / auto" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Bucket</span><input type="text" name="backup_s3_bucket" value="{{ old('backup_s3_bucket', $s['backup_s3_bucket']) }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Access key</span><input type="text" name="backup_s3_key" value="{{ old('backup_s3_key', $s['backup_s3_key']) }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Secret key @if($s['backup_s3_secret_set'])<span class="text-green-600 text-xs">(tersimpan)</span>@endif</span>
                        <input type="password" name="backup_s3_secret" autocomplete="new-password" placeholder="{{ $s['backup_s3_secret_set'] ? 'kosongkan = tidak diubah' : '' }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Prefix folder</span><input type="text" name="backup_s3_prefix" value="{{ old('backup_s3_prefix', $s['backup_s3_prefix']) }}" class="{{ $inp }}"></label>
                    <label class="flex items-center gap-2 mt-6"><input type="checkbox" name="backup_s3_path_style" value="1" class="rounded" @checked($s['backup_s3_path_style'] === '1')> Path-style URL (MinIO / umum)</label>
                </div>
                @if($s['backup_s3_secret_set'])
                <label class="flex items-center gap-2 text-xs text-gray-600"><input type="checkbox" name="backup_s3_secret_clear" value="1" class="rounded"> Hapus secret key tersimpan</label>
                @endif
                <p class="text-xs text-gray-500">Disarankan: kunci akses khusus bucket ini (izin PutObject + DeleteObject saja) dan aktifkan versioning/object-lock di bucket.</p>
            </div>
            <div class="space-y-3">
                <h3 class="font-semibold text-gray-800"><i class="fas fa-server text-purple-500 mr-1"></i> Offsite: SFTP (server lain)</h3>
                <label class="flex items-center gap-2"><input type="checkbox" name="backup_sftp_enabled" value="1" class="rounded" @checked($s['backup_sftp_enabled'] === '1')> Kirim salinan ke server lain via SFTP</label>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <label class="block sm:col-span-2"><span class="text-gray-600">Host</span><input type="text" name="backup_sftp_host" value="{{ old('backup_sftp_host', $s['backup_sftp_host']) }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Port</span><input type="number" name="backup_sftp_port" min="1" max="65535" value="{{ old('backup_sftp_port', $s['backup_sftp_port']) }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Username</span><input type="text" name="backup_sftp_username" value="{{ old('backup_sftp_username', $s['backup_sftp_username']) }}" class="{{ $inp }}"></label>
                    <label class="block sm:col-span-2"><span class="text-gray-600">Password / passphrase kunci @if($s['backup_sftp_password_set'])<span class="text-green-600 text-xs">(tersimpan)</span>@endif</span>
                        <input type="password" name="backup_sftp_password" autocomplete="new-password" placeholder="{{ $s['backup_sftp_password_set'] ? 'kosongkan = tidak diubah' : '' }}" class="{{ $inp }}"></label>
                    <label class="block sm:col-span-3"><span class="text-gray-600">Kunci privat (opsional) @if($s['backup_sftp_private_key_set'])<span class="text-green-600 text-xs">(tersimpan)</span>@endif</span>
                        <textarea name="backup_sftp_private_key" rows="2" placeholder="{{ $s['backup_sftp_private_key_set'] ? 'kosongkan = tidak diubah' : '-----BEGIN OPENSSH PRIVATE KEY-----' }}" class="{{ $inp }} font-mono text-xs"></textarea></label>
                    <label class="block sm:col-span-2"><span class="text-gray-600">Folder tujuan</span><input type="text" name="backup_sftp_path" value="{{ old('backup_sftp_path', $s['backup_sftp_path']) }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Fingerprint host</span><input type="text" name="backup_sftp_fingerprint" value="{{ old('backup_sftp_fingerprint', $s['backup_sftp_fingerprint']) }}" placeholder="SHA256:…" class="{{ $inp }} font-mono text-xs"></label>
                </div>
                <div class="flex flex-wrap gap-4 text-xs text-gray-600">
                    @if($s['backup_sftp_password_set'])<label class="flex items-center gap-2"><input type="checkbox" name="backup_sftp_password_clear" value="1" class="rounded"> Hapus password tersimpan</label>@endif
                    @if($s['backup_sftp_private_key_set'])<label class="flex items-center gap-2"><input type="checkbox" name="backup_sftp_private_key_clear" value="1" class="rounded"> Hapus kunci privat tersimpan</label>@endif
                </div>
                <p class="text-xs text-gray-500">Fingerprint diisi dari hasil "Tes koneksi" agar server palsu ditolak. Google Drive belum didukung (butuh alur OAuth).</p>
            </div>
        </div>

        <div class="flex justify-end border-t border-gray-100 pt-4">
            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">Simpan</button>
        </div>
    </form>
    @endif

    @if(!$ready)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-14 text-center text-gray-500">
        <i class="fas fa-database text-3xl text-gray-300 mb-3"></i>
        <p>Tabel riwayat backup belum tersedia. Jalankan migrasi terlebih dahulu.</p>
    </div>
    @else

    @if(!$enabled)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-power-off mr-1"></i> Backup Otomatis sedang <b>nonaktif</b> — tidak ada backup terjadwal. {{ $canEdit ? 'Aktifkan lewat Pengaturan.' : '' }}
    </div>
    @else
    <div class="bg-blue-50 border border-blue-100 text-blue-800 px-4 py-3 rounded-xl text-sm flex flex-wrap gap-x-6 gap-y-1">
        <span><i class="fas fa-calendar-check mr-1"></i> Jadwal: <b>{{ $__B::FREQUENCIES[$s['backup_auto_frequency']] }}</b>{{ $s['backup_auto_frequency'] === 'weekly' ? ' (' . $__B::WEEKDAYS[(int) $s['backup_auto_weekday']] . ')' : '' }} jam {{ $s['backup_auto_time'] }} WIB</span>
        @if($nextSlot)<span>Berikutnya: <b>{{ $nextSlot->format('d/m/Y H:i') }}</b></span>@endif
        <span>Retensi: {{ $s['backup_keep_daily'] }} harian · {{ $s['backup_keep_weekly'] }} mingguan · {{ $s['backup_keep_monthly'] }} bulanan</span>
        <span>Enkripsi: <b>{{ $s['backup_encrypt_enabled'] === '1' ? 'aktif' : 'tidak' }}</b></span>
        <span>WA owner: {{ $waNumbers ? $waNumbers . ' nomor' : 'tidak ada' }}</span>
    </div>
    @endif
    @if($running)
    <div class="bg-blue-50 border border-blue-200 text-blue-700 px-4 py-3 rounded-xl text-sm"><i class="fas fa-spinner fa-spin mr-1"></i> Backup sedang berjalan… muat ulang halaman untuk melihat hasilnya.</div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
        @foreach($connections as $c => $label)
        @php $l = $latest[$c] ?? null; @endphp
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Backup terakhir · {{ $label }}</div>
            @if($l)
            <div class="text-lg font-bold text-gray-800">{{ $__dt($l->started_at) }}</div>
            <div class="text-xs text-gray-500">{{ $__sz($l->size_bytes) }} · {{ number_format((int) $l->tables_count) }} tabel · offsite <span class="{{ $__off[$l->offsite_status][1] ?? '' }} px-1 rounded">{{ $__off[$l->offsite_status][0] ?? $l->offsite_status }}</span></div>
            @else
            <div class="text-lg font-bold text-gray-400">Belum ada</div>
            @endif
        </div>
        @endforeach
        @foreach($targets as $k => $t)
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <div class="text-xs text-gray-500">Offsite · {{ $t['label'] }}</div>
            <div class="text-lg font-bold {{ $t['enabled'] ? ($t['configured'] ? 'text-green-600' : 'text-amber-600') : 'text-gray-400' }}">
                {{ $t['enabled'] ? ($t['configured'] ? 'Aktif' : 'Belum lengkap') : 'Nonaktif' }}
            </div>
            @if($canEdit && $t['configured'])
            <form method="POST" action="{{ route('backup-auto.test-target') }}" x-data="{ busy: false }" @submit="busy = true" class="mt-1">
                @csrf <input type="hidden" name="target" value="{{ $k }}">
                <button type="submit" :disabled="busy" class="text-xs text-blue-600 hover:underline disabled:opacity-60"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-plug'"></i> Tes koneksi</button>
            </form>
            @endif
        </div>
        @endforeach
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800"><i class="fas fa-clock-rotate-left text-gray-500 mr-1"></i> Riwayat backup</h3>
            @if(count($connections) > 1)
            <form method="GET" class="flex items-center gap-2 text-sm">
                <select name="conn" onchange="this.form.submit()" class="border border-gray-200 rounded-lg px-3 py-1.5 text-sm">
                    <option value="">Semua perusahaan</option>
                    @foreach($connections as $c => $label)<option value="{{ $c }}" @selected($conn === $c)>{{ $label }}</option>@endforeach
                </select>
            </form>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-5 py-2">Waktu</th>
                        <th class="text-left px-3 py-2">Perusahaan</th>
                        <th class="text-left px-3 py-2">Status</th>
                        <th class="text-right px-3 py-2">Ukuran</th>
                        <th class="text-right px-3 py-2">Durasi</th>
                        <th class="text-left px-3 py-2">Isi / SHA-256</th>
                        <th class="text-left px-3 py-2">Offsite</th>
                        <th class="text-left px-3 py-2">Uji restore</th>
                        <th class="text-right px-5 py-2">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($runs ?? [] as $r)
                    <tr class="{{ $r->pruned_at ? 'opacity-60' : '' }} align-top">
                        <td class="px-5 py-2.5 whitespace-nowrap text-gray-700">{{ $__dt($r->started_at) }}
                            <div class="text-xs text-gray-400">{{ $r->source === 'manual' ? 'manual' : 'terjadwal' }}@if($r->retention_tag) · {{ $r->retention_tag }}@endif</div></td>
                        <td class="px-3 py-2.5">{{ $connections[$r->connection] ?? $r->connection }}<div class="text-xs text-gray-400">{{ $r->database_name }}</div></td>
                        <td class="px-3 py-2.5">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $__st[$r->status]['class'] ?? '' }}">{{ $__st[$r->status]['label'] ?? $r->status }}</span>
                            @if($r->encrypted)<span class="ml-1 text-xs text-green-700" title="Terenkripsi"><i class="fas fa-lock"></i></span>@endif
                            @if($r->error)<div class="text-xs text-red-600 mt-1 max-w-xs break-words">{{ \Illuminate\Support\Str::limit($r->error, 200) }}</div>@endif
                            @if($r->note)<div class="text-xs text-gray-400 mt-1">{{ $r->note }}</div>@endif
                        </td>
                        <td class="px-3 py-2.5 text-right whitespace-nowrap">{{ $r->size_bytes !== null ? $__sz($r->size_bytes) : '—' }}</td>
                        <td class="px-3 py-2.5 text-right whitespace-nowrap text-gray-500">{{ $r->duration_ms !== null ? number_format($r->duration_ms / 1000, 1, ',', '.') . ' dtk' : '—' }}</td>
                        <td class="px-3 py-2.5 text-xs text-gray-500">
                            @if($r->tables_count !== null){{ number_format((int) $r->tables_count) }} tabel · {{ number_format((int) $r->rows_count, 0, ',', '.') }} baris @endif
                            @if($r->checksum_sha256)<div class="font-mono" title="{{ $r->checksum_sha256 }}">{{ substr($r->checksum_sha256, 0, 16) }}…</div>@endif
                        </td>
                        <td class="px-3 py-2.5 text-xs">
                            <span class="inline-flex px-2 py-0.5 rounded-full font-medium {{ $__off[$r->offsite_status][1] ?? '' }}">{{ $__off[$r->offsite_status][0] ?? $r->offsite_status }}</span>
                            @foreach((array) json_decode((string) $r->offsite, true) as $k => $o)
                            <div class="mt-1 {{ !empty($o['ok']) ? 'text-gray-500' : 'text-red-600' }}" title="{{ $o['message'] ?? '' }}">{{ strtoupper($k) }}: {{ !empty($o['ok']) ? 'OK' : \Illuminate\Support\Str::limit($o['message'] ?? 'gagal', 80) }}</div>
                            @endforeach
                        </td>
                        <td class="px-3 py-2.5 text-xs">
                            @if($r->restore_status === 'running')
                            <span class="text-blue-600"><i class="fas fa-spinner fa-spin"></i> berjalan…</span>
                            @elseif($r->restore_status)
                            <span class="inline-flex px-2 py-0.5 rounded-full font-medium {{ $r->restore_status === 'ok' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">{{ $r->restore_status === 'ok' ? 'Lolos' : 'Gagal' }}</span>
                            <span class="text-gray-400">{{ $__dt($r->restore_tested_at) }}</span>
                            <div class="text-gray-500 mt-1 max-w-xs break-words">{{ \Illuminate\Support\Str::limit($r->restore_message, 220) }}</div>
                            @else
                            <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-5 py-2.5 text-right whitespace-nowrap">
                            @if($r->status === 'success' && $r->file_path)
                                @if($canDownload)
                                <a href="{{ route('backup-auto.download', $r->id) }}" class="text-blue-600 hover:underline text-xs"><i class="fas fa-download"></i> Unduh</a>
                                @endif
                                @if($canEdit)
                                <form method="POST" action="{{ route('backup-auto.restore-test', $r->id) }}" class="inline ml-2" onsubmit="return confirm('Uji restore ke database sementara lalu dihapus? Proses berjalan di latar belakang.')">
                                    @csrf
                                    <button type="submit" class="text-emerald-700 hover:underline text-xs"><i class="fas fa-vial"></i> Uji restore</button>
                                </form>
                                <form method="POST" action="{{ route('backup-auto.destroy', $r->id) }}" class="inline ml-2" onsubmit="return confirm('Hapus file backup ini (lokal + salinan offsite)?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-red-600 hover:underline text-xs"><i class="fas fa-trash"></i> Hapus</button>
                                </form>
                                @endif
                            @elseif($r->pruned_at)
                                <span class="text-xs text-gray-400">file dihapus</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="px-5 py-10 text-center text-gray-400">Belum ada backup. {{ $canEdit && $enabled ? 'Klik "Backup sekarang".' : '' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($runs && $runs->hasPages())<div class="px-5 py-3 border-t border-gray-100">{{ $runs->links() }}</div>@endif
    </div>

    <div class="bg-gray-50 border border-gray-200 rounded-xl px-4 py-3 text-xs text-gray-600 space-y-1">
        <div><i class="fas fa-circle-info mr-1"></i> File disimpan di <code>storage/app/private/backups/&lt;koneksi&gt;/</code> (volume privat, tidak bisa diakses lewat web) dan hanya bisa diunduh lewat halaman ini oleh pemegang izin <b>Unduh Backup Otomatis</b>.</div>
        <div>Isi backup: seluruh tabel & view database (tanpa trigger/routine). File unggahan (KTP, foto, dsb.) tidak termasuk. Uji restore memakai database sementara <code>&lt;nama_db&gt;_restoretest</code> bila user database boleh membuat database; bila tidak, isi dump diverifikasi tanpa dijalankan.</div>
    </div>

    @endif
</div>
@endsection
