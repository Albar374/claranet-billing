@extends('layouts.reseller-portal')
@section('title', 'Pengaturan')
@section('header', 'Pengaturan')

@section('content')
<div class="space-y-5 max-w-2xl">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Pengaturan Akun</h1>
        <p class="text-gray-500 text-sm mt-1">Informasi reseller untuk keperluan surat dan kwitansi pencairan.</p>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">
        <ul class="list-disc list-inside space-y-0.5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    {{-- Banner status permohonan --}}
    @if($pendingRequest)
    <div class="flex items-start gap-3 px-4 py-3 bg-amber-50 border border-amber-200 rounded-xl">
        <i class="fas fa-clock text-amber-500 mt-0.5"></i>
        <div class="flex-1">
            <p class="text-sm font-semibold text-amber-800">Permohonan sedang menunggu persetujuan admin</p>
            <p class="text-xs text-amber-700 mt-0.5">Dikirim {{ $pendingRequest->created_at->diffForHumans() }}. Anda tidak dapat mengubah pengaturan hingga permohonan ini diproses.</p>
        </div>
    </div>
    @elseif($lastRequest && $lastRequest->isRejected())
    <div class="flex items-start gap-3 px-4 py-3 bg-red-50 border border-red-200 rounded-xl">
        <i class="fas fa-times-circle text-red-500 mt-0.5"></i>
        <div class="flex-1">
            <p class="text-sm font-semibold text-red-800">Permohonan sebelumnya ditolak</p>
            @if($lastRequest->admin_notes)
            <p class="text-xs text-red-700 mt-0.5">Alasan: {{ $lastRequest->admin_notes }}</p>
            @endif
            <p class="text-xs text-red-600 mt-0.5">Anda dapat mengajukan permohonan baru di bawah.</p>
        </div>
    </div>
    @elseif($lastRequest && $lastRequest->isApproved())
    <div class="flex items-start gap-3 px-4 py-3 bg-green-50 border border-green-200 rounded-xl">
        <i class="fas fa-check-circle text-green-500 mt-0.5"></i>
        <div class="flex-1">
            <p class="text-sm font-semibold text-green-800">Permohonan terakhir telah disetujui</p>
            <p class="text-xs text-green-700 mt-0.5">{{ $lastRequest->reviewed_at?->format('d M Y H:i') }} oleh admin.</p>
        </div>
    </div>
    @endif

    <div class="px-4 py-2.5 bg-blue-50 border border-blue-200 rounded-xl text-xs text-blue-800 flex items-start gap-2">
        <i class="fas fa-info-circle mt-0.5"></i>
        <span>Perubahan pengaturan akun memerlukan <b>persetujuan admin</b> sebelum diterapkan.</span>
    </div>

    <form method="POST" action="{{ route('reseller.settings.save') }}" enctype="multipart/form-data"
          class="bg-white rounded-xl border border-gray-200 shadow-sm divide-y divide-gray-100 {{ $pendingRequest ? 'opacity-60 pointer-events-none' : '' }}"
          {{ $pendingRequest ? 'inert' : '' }}>
        @csrf

        {{-- Identitas --}}
        <div class="px-5 py-4">
            <h3 class="font-semibold text-gray-700 mb-3 text-sm uppercase tracking-wide">Identitas</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Nama Reseller / Badan Usaha</label>
                    <input type="text" name="name" value="{{ old('name', $r->name) }}" required maxlength="255"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Nama Pemilik / Penanggung Jawab</label>
                    <input type="text" name="owner_name" value="{{ old('owner_name', $r->owner_name) }}" maxlength="255"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">NIK</label>
                    <input type="text" name="nik" value="{{ old('nik', $r->nik) }}" maxlength="20"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                           placeholder="16 digit">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Email</label>
                    <input type="email" name="email" value="{{ old('email', $r->email) }}" maxlength="255"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            <div class="mt-4">
                <label class="block text-xs font-medium text-gray-500 mb-1">Alamat</label>
                <textarea name="address" rows="2" maxlength="500"
                          class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('address', $r->address) }}</textarea>
            </div>
        </div>

        {{-- Kontak --}}
        <div class="px-5 py-4">
            <h3 class="font-semibold text-gray-700 mb-3 text-sm uppercase tracking-wide">Kontak</h3>
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">Nomor WhatsApp</label>
                <input type="text" name="whatsapp" value="{{ old('whatsapp', $r->whatsapp) }}" maxlength="30"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                       placeholder="08xxxxxxxxxx">
            </div>
        </div>

        {{-- Data Rekening --}}
        <div class="px-5 py-4">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-semibold text-gray-700 text-sm uppercase tracking-wide">
                    <i class="fas fa-wallet text-emerald-500 mr-1.5"></i> Data Rekening
                </h3>
                <span class="text-[10px] text-gray-400">Dipakai pada kwitansi & surat pencairan</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Nama Bank</label>
                    <input type="text" name="bank_name" value="{{ old('bank_name', $r->bank_name) }}" maxlength="100"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500"
                           placeholder="contoh: BCA, BRI, Mandiri">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Nomor Rekening</label>
                    <input type="text" name="bank_account" value="{{ old('bank_account', $r->bank_account) }}" maxlength="255"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-emerald-500"
                           placeholder="contoh: 1234567890">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-gray-500 mb-1">Atas Nama <span class="text-gray-400">(nama pemilik rekening)</span></label>
                    <input type="text" name="bank_account_name"
                           value="{{ old('bank_account_name', $r->bank_account_name ?: ($r->owner_name ?: $r->name)) }}"
                           maxlength="255"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-emerald-500"
                           placeholder="Nama pemilik rekening">
                    <p class="text-[11px] text-gray-400 mt-1"><i class="fas fa-info-circle"></i> Kosongkan untuk mengikuti otomatis dari <b>Nama Pemilik</b>.</p>
                </div>
            </div>

            {{-- Preview kartu rekening --}}
            @if($r->bank_name || $r->bank_account)
            <div class="mt-4 p-4 rounded-xl border border-emerald-200 bg-gradient-to-br from-emerald-50 to-teal-50">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-[10px] font-semibold uppercase tracking-wider text-emerald-700">Preview Kartu Rekening</span>
                    <i class="fas fa-credit-card text-emerald-400"></i>
                </div>
                <div class="space-y-1">
                    <p class="text-lg font-bold text-gray-800">{{ $r->bank_name ?: '—' }}</p>
                    <p class="text-xl font-mono font-semibold text-emerald-700 tracking-wider">{{ $r->bank_account ?: '—' }}</p>
                    <p class="text-sm text-gray-600">a.n. <span class="font-medium">{{ $r->bank_account_name ?: ($r->owner_name ?: $r->name) }}</span></p>
                </div>
            </div>
            @else
            <div class="mt-4 p-3 rounded-lg border border-dashed border-amber-300 bg-amber-50 text-amber-700 text-xs flex items-start gap-2">
                <i class="fas fa-triangle-exclamation mt-0.5"></i>
                <span>Data rekening belum diisi. Lengkapi agar surat & kwitansi pencairan dapat dicetak.</span>
            </div>
            @endif
        </div>

        {{-- Logo --}}
        <div class="px-5 py-4">
            <h3 class="font-semibold text-gray-700 mb-3 text-sm uppercase tracking-wide">Logo</h3>
            @if($r->logo)
            <div class="flex items-center gap-4 mb-3">
                <img src="{{ asset('storage/' . $r->logo) }}" alt="Logo" class="h-14 w-auto object-contain rounded-lg border border-gray-200 p-1 bg-white">
                <div class="text-sm text-gray-600">Logo saat ini</div>
            </div>
            @endif
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">{{ $r->logo ? 'Ganti Logo' : 'Upload Logo' }} <span class="text-gray-400">(JPG/PNG/WebP/SVG, maks. 2MB)</span></label>
                <input type="file" name="logo_file" accept=".jpg,.jpeg,.png,.webp,.svg"
                       class="w-full text-sm text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-purple-50 file:text-purple-700 hover:file:bg-purple-100">
            </div>
        </div>

        {{-- PKS --}}
        <div class="px-5 py-4">
            <h3 class="font-semibold text-gray-700 mb-3 text-sm uppercase tracking-wide">Perjanjian Kerjasama (PKS)</h3>
            @if($r->pks_file)
            <div class="flex items-center gap-3 mb-3 p-3 bg-gray-50 rounded-lg border border-gray-200">
                <i class="fas fa-file-pdf text-red-500 text-xl"></i>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-gray-700 truncate">PKS sudah diunggah</p>
                    <p class="text-xs text-gray-400 truncate">{{ basename($r->pks_file) }}</p>
                </div>
                <a href="{{ asset('storage/' . $r->pks_file) }}" target="_blank"
                   class="shrink-0 px-3 py-1 text-xs font-medium bg-blue-50 text-blue-600 rounded-lg hover:bg-blue-100">
                    <i class="fas fa-eye mr-1"></i>Lihat
                </a>
            </div>
            @endif
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-1">{{ $r->pks_file ? 'Ganti File PKS' : 'Upload File PKS' }} <span class="text-gray-400">(PDF, maks. 5MB)</span></label>
                <input type="file" name="pks_file" accept=".pdf"
                       class="w-full text-sm text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
            </div>
        </div>

        <div class="px-5 py-4 flex justify-end">
            <button type="submit"
                    class="px-5 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                <i class="fas fa-paper-plane mr-1.5"></i> Ajukan Permohonan
            </button>
        </div>
    </form>

</div>
@endsection
