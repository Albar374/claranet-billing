@extends('layouts.app')

@section('title', 'Pengaturan Absensi')

@section('content')
<div class="space-y-6 max-w-5xl">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Pengaturan Absensi</h1>
        <p class="text-sm text-gray-500 mt-1">Role wajib absen, verifikasi wajah, GPS, notifikasi, serta backup & restore data</p>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    <div class="p-4 rounded-xl bg-blue-50 border border-blue-100 text-sm text-blue-800 flex gap-3">
        <i class="fas fa-link mt-0.5"></i>
        <div>User dengan role wajib absen mendapat menu <b>Absensi Saya</b> di tampilan yang biasa mereka pakai (login billing biasa).
            Kamera & GPS di browser hanya aktif lewat <b>HTTPS</b> — pastikan aplikasi diakses dengan domain ber-SSL.</div>
    </div>

    <form method="POST" action="{{ route('absensi.settings.update') }}" class="space-y-6">
        @csrf @method('PUT')
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
            <div class="px-5 py-3 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-user-shield text-gray-400 mr-1"></i> Role Wajib Absen</h2></div>
            <div class="p-5">
                <p class="text-xs text-gray-500 mb-3">Centang role yang wajib absen. Admin bisa membebaskan user tertentu lewat halaman Karyawan (nonaktifkan).</p>
                <input type="hidden" name="absensi_roles_present" value="1">
                <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
                    @forelse($availableRoles as $r)
                    <label class="flex items-center gap-2 px-3 py-2 rounded-lg border border-gray-200 text-sm text-gray-700 hover:bg-gray-50 cursor-pointer">
                        <input type="checkbox" name="absensi_roles[]" value="{{ $r }}" @checked(in_array($r, $selectedRoles, true))> {{ $r }}
                    </label>
                    @empty
                    <p class="text-sm text-gray-400">Belum ada role.</p>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
                <div class="px-5 py-3 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-face-smile text-gray-400 mr-1"></i> Verifikasi Wajah</h2></div>
                <div class="p-5 space-y-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Ambang jarak wajah default</label>
                        <input type="number" step="0.01" min="0.3" max="0.9" name="absensi_face_threshold" value="{{ $values['absensi_face_threshold'] }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <p class="text-[11px] text-gray-400 mt-1">Jarak euclidean maksimum descriptor wajah (0.62 = standar). Makin kecil makin ketat.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Skor liveness minimum</label>
                        <input type="number" step="0.05" min="0" max="1" name="absensi_liveness_min" value="{{ $values['absensi_liveness_min'] }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jumlah sampel saat rekam wajah</label>
                        <input type="number" min="1" max="10" name="absensi_enroll_samples" value="{{ $values['absensi_enroll_samples'] }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <label class="flex items-start gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="absensi_self_enroll" value="1" class="mt-0.5" @checked($values['absensi_self_enroll'] === '1')>
                        <span>Karyawan boleh rekam wajah sendiri di portal <span class="block text-[11px] text-gray-400">Hanya sekali; rekam ulang tetap lewat admin.</span></span>
                    </label>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
                <div class="px-5 py-3 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-location-crosshairs text-gray-400 mr-1"></i> Lokasi GPS</h2></div>
                <div class="p-5 space-y-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Umur maksimum data lokasi (detik)</label>
                        <input type="number" min="10" max="3600" name="absensi_gps_max_age" value="{{ $values['absensi_gps_max_age'] }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Toleransi akurasi GPS maksimum (meter)</label>
                        <input type="number" min="0" max="5000" name="absensi_gps_max_accuracy" value="{{ $values['absensi_gps_max_accuracy'] }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <p class="text-[11px] text-gray-400 mt-1">Batas jarak = radius kantor + min(akurasi GPS, nilai ini).</p>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-gray-100 shadow-sm lg:col-span-2">
                <div class="px-5 py-3 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-bell text-gray-400 mr-1"></i> Notifikasi</h2></div>
                <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="space-y-3">
                        <label class="flex items-start gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="absensi_notify_wa" value="1" class="mt-0.5" @checked($values['absensi_notify_wa'] === '1')>
                            <span>WhatsApp <span class="block text-[11px] text-gray-400">Lewat gateway WhatsApp billing yang aktif.</span></span>
                        </label>
                        <label class="flex items-start gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="absensi_notify_email" value="1" class="mt-0.5" @checked($values['absensi_notify_email'] === '1')>
                            <span>Email <span class="block text-[11px] text-gray-400">Butuh konfigurasi MAIL_* di .env.</span></span>
                        </label>
                        <label class="flex items-start gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="absensi_reminder_enabled" value="1" class="mt-0.5" @checked($values['absensi_reminder_enabled'] === '1')>
                            <span>Pengingat check-in & alert terlambat <span class="block text-[11px] text-gray-400">20 & 45 menit setelah jam masuk shift, bila belum check-in.</span></span>
                        </label>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">No. WhatsApp admin HR</label>
                        <input type="text" name="absensi_admin_phone" value="{{ $values['absensi_admin_phone'] }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="08xxxxxxxxxx">
                        <p class="text-[11px] text-gray-400 mt-1">Menerima notifikasi pengajuan izin baru & indikasi fake GPS.</p>
                    </div>
                </div>
            </div>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-5 py-2.5 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8"><i class="fas fa-floppy-disk"></i> Simpan Pengaturan</button>
        </div>
    </form>

    {{-- Backup / restore --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100"><h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-database text-gray-400 mr-1"></i> Backup & Restore Data Absensi</h2></div>
        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <p class="text-sm text-gray-600 mb-3">Unduh seluruh data modul absensi (karyawan, wajah, shift, lokasi, absensi, izin, log) dalam satu file JSON.</p>
                <div class="grid grid-cols-2 gap-x-4 gap-y-1 text-xs text-gray-500 mb-4">
                    @foreach($counts as $table => $n)<span>{{ str_replace(['hr_', '_'], ['', ' '], $table) }}</span><span class="text-right font-medium text-gray-700">{{ number_format($n) }}</span>@endforeach
                </div>
                <a href="{{ route('absensi.settings.backup.edit') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-download"></i> Unduh Backup</a>
            </div>
            <form method="POST" action="{{ route('absensi.settings.restore.store') }}" enctype="multipart/form-data" class="space-y-3 p-4 rounded-xl bg-red-50 border border-red-100">
                @csrf
                <p class="text-sm font-semibold text-red-700"><i class="fas fa-triangle-exclamation"></i> Restore mengganti SEMUA data absensi saat ini.</p>
                <input type="file" name="file" accept=".json,application/json" required class="w-full text-sm text-gray-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-white file:text-red-700">
                <div>
                    <label class="block text-xs font-medium text-red-700 mb-1">Ketik <b>RESTORE</b> untuk konfirmasi</label>
                    <input type="text" name="confirm" required autocomplete="off" class="w-full border border-red-200 rounded-lg px-3 py-2 text-sm">
                </div>
                <button class="px-4 py-2 rounded-lg text-sm text-white bg-red-600 hover:bg-red-700"><i class="fas fa-upload"></i> Restore</button>
            </form>
        </div>
    </div>
</div>
@endsection
