@extends('layouts.app')
@section('title', $reseller ? 'Edit Reseller' : 'Tambah Reseller')
@section('breadcrumb')
<a href="{{ route('kemitraan.resellers') }}" class="text-gray-400 hover:text-gray-600"><i class="fas fa-handshake mr-1"></i> Reseller</a>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">{{ $reseller ? 'Edit' : 'Tambah' }}</span>
@endsection

@section('content')
@php $assigned = $assigned ?? []; @endphp
<form method="POST" action="{{ $reseller ? route('kemitraan.reseller.update', $reseller) : route('kemitraan.reseller.store') }}"
      enctype="multipart/form-data"
      class="bg-white rounded-xl border border-gray-200 p-5 max-w-3xl space-y-5">
    @csrf
    @if($reseller) @method('PUT') @endif

    <div>
        <h2 class="text-lg font-bold text-gray-800">{{ $reseller ? 'Edit Reseller' : 'Tambah Reseller Baru' }}</h2>
        <p class="text-xs text-gray-500 mt-0.5">Data utama mitra reseller dan paket yang dijual.</p>
    </div>

    {{-- Identitas --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">Nama Reseller <span class="text-red-500">*</span></label>
            <input type="text" name="name" value="{{ old('name', $reseller?->name) }}" required maxlength="150"
                   placeholder="Nama usaha / brand reseller"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nama Pemilik</label>
            <input type="text" name="owner_name" value="{{ old('owner_name', $reseller?->owner_name) }}" maxlength="150"
                   placeholder="Nama lengkap pemilik usaha"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            @error('owner_name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Telepon / WA</label>
            <input type="text" name="phone" value="{{ old('phone', $reseller?->phone) }}" maxlength="30"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
            <input type="email" name="email" value="{{ old('email', $reseller?->email) }}" maxlength="150"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nomor KTP</label>
            <input type="text" name="nik" value="{{ old('nik', $reseller?->nik) }}" maxlength="20"
                   placeholder="16 digit NIK"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
            @error('nik')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">NPWP</label>
            <input type="text" name="npwp" value="{{ old('npwp', $reseller?->npwp) }}" maxlength="30"
                   placeholder="00.000.000.0-000.000"
                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
            @error('npwp')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">Alamat</label>
            <textarea name="address" rows="2" maxlength="500"
                      class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">{{ old('address', $reseller?->address) }}</textarea>
        </div>
    </div>

    {{-- Rekening Bank --}}
    <div class="border-t border-gray-100 pt-4">
        <h3 class="text-sm font-semibold text-gray-800 mb-2"><i class="fas fa-building-columns text-green-500 mr-1.5"></i>Rekening Bank</h3>
        <p class="text-xs text-gray-500 mb-3">Untuk pencairan komisi reseller.</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nama Bank</label>
                <input type="text" name="bank_name" value="{{ old('bank_name', $reseller?->bank_name) }}" maxlength="100"
                       placeholder="cth: BCA, Mandiri, BRI"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                @error('bank_name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nomor Rekening</label>
                <input type="text" name="bank_account" value="{{ old('bank_account', $reseller?->bank_account) }}" maxlength="50"
                       placeholder="contoh: 1234567890 a.n. Nama Pemilik"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                @error('bank_account')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    {{-- Upload Dokumen --}}
    <div class="border-t border-gray-100 pt-4">
        <h3 class="text-sm font-semibold text-gray-800 mb-2"><i class="fas fa-id-card text-purple-500 mr-1.5"></i>Upload Dokumen</h3>
        <p class="text-xs text-gray-500 mb-3">Format JPG/PNG/PDF, maks 5 MB per file.</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Upload KTP</label>
                <input type="file" name="ktp_file" accept="image/*,.pdf"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:text-xs file:bg-purple-50 file:text-purple-700 hover:file:bg-purple-100">
                @if($reseller?->ktp_file)
                <p class="text-xs text-gray-500 mt-1">
                    <i class="fas fa-paperclip mr-1"></i>
                    File saat ini: <a href="/storage/{{ $reseller->ktp_file }}" target="_blank" class="text-blue-600 hover:underline">{{ basename($reseller->ktp_file) }}</a>
                    <span class="text-gray-400">— upload baru untuk mengganti.</span>
                </p>
                @endif
                @error('ktp_file')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Upload NPWP</label>
                <input type="file" name="npwp_file" accept="image/*,.pdf"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:text-xs file:bg-purple-50 file:text-purple-700 hover:file:bg-purple-100">
                @if($reseller?->npwp_file)
                <p class="text-xs text-gray-500 mt-1">
                    <i class="fas fa-paperclip mr-1"></i>
                    File saat ini: <a href="/storage/{{ $reseller->npwp_file }}" target="_blank" class="text-blue-600 hover:underline">{{ basename($reseller->npwp_file) }}</a>
                    <span class="text-gray-400">— upload baru untuk mengganti.</span>
                </p>
                @endif
                @error('npwp_file')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    {{-- Catatan & Status --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
            <textarea name="notes" rows="2" maxlength="1000"
                      class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">{{ old('notes', $reseller?->notes) }}</textarea>
        </div>
        <div class="flex flex-wrap items-center gap-5">
        </div>
    </div>

    {{-- Pengaturan Setoran ke ISP --}}
    @php
        $stBasis = old('setoran_basis', $reseller?->setoran_basis ?: 'percent');
    @endphp
    <div class="border-t border-gray-100 pt-4" x-data="{ basis: @js($stBasis) }">
        <h3 class="text-sm font-semibold text-gray-800 mb-2"><i class="fas fa-hand-holding-dollar text-indigo-500 mr-1.5"></i>Pengaturan Setoran ke ISP</h3>
        <div class="bg-indigo-50 border border-indigo-100 rounded-lg px-3 py-2 text-xs text-indigo-700 mb-3 flex items-start gap-2">
            <i class="fas fa-circle-info mt-0.5 flex-shrink-0"></i>
            <span>Dipakai hanya saat sistem reseller = <strong>Setoran ke ISP</strong> (reseller menagih sendiri lalu menyetor bagian ISP tiap bulan).
                @if($reseller)
                Sistem saat ini: <strong>{{ $reseller->modeLabel() }}</strong> — ubah lewat tombol switch di halaman detail reseller.
                @else
                Sistem default reseller baru: <strong>Bagi Hasil</strong> — ubah lewat tombol switch di halaman detail reseller.
                @endif
            </span>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Dasar Perhitungan Setoran</label>
                <select name="setoran_basis" x-model="basis"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <option value="percent" @selected($stBasis === 'percent')>Persentase dari pendapatan</option>
                    <option value="per_invoice" @selected($stBasis === 'per_invoice')>Nominal tetap per invoice lunas</option>
                </select>
                @error('setoran_basis')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div x-show="basis === 'percent'">
                <label class="block text-sm font-medium text-gray-700 mb-1">Persentase Setoran ISP (%)</label>
                <input type="number" step="0.01" min="0" max="100" name="setoran_percent"
                       value="{{ old('setoran_percent', $reseller?->setoran_percent) }}"
                       placeholder="cth: 60"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                <p class="text-[11px] text-gray-400 mt-1">Pendapatan (total invoice − biaya admin) × persen ini.</p>
                @error('setoran_percent')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div x-show="basis === 'per_invoice'" x-cloak>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nominal per Invoice (Rp)</label>
                <input type="number" step="any" min="0" name="setoran_flat_amount"
                       value="{{ old('setoran_flat_amount', $reseller?->setoran_flat_amount) }}"
                       placeholder="cth: 50000"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                <p class="text-[11px] text-gray-400 mt-1">Jumlah invoice lunas × nominal ini.</p>
                @error('setoran_flat_amount')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jatuh Tempo Setoran (tanggal)</label>
                <input type="number" min="1" max="31" name="setoran_due_day"
                       value="{{ old('setoran_due_day', $reseller?->setoran_due_day ?: 10) }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                <p class="text-[11px] text-gray-400 mt-1">Setoran periode bulan ini jatuh tempo pada tanggal ini di bulan berikutnya.</p>
                @error('setoran_due_day')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    {{-- Akun Login --}}
    <div class="border-t border-gray-100 pt-4">
        <h3 class="text-sm font-semibold text-gray-800 mb-2"><i class="fas fa-key text-amber-500 mr-1.5"></i>Akun Login Reseller</h3>
        @if(!$reseller)
        <div class="bg-blue-50 border border-blue-100 rounded-lg px-3 py-2 text-xs text-blue-700 mb-3 flex items-start gap-2">
            <i class="fas fa-circle-info mt-0.5 flex-shrink-0"></i>
            <span>Kosongkan untuk <strong>auto-generate</strong> username & password dari nama/email reseller. Kredensial akan ditampilkan setelah reseller disimpan.</span>
        </div>
        @else
        <p class="text-xs text-gray-500 mb-3">Username & password untuk login ke <strong>portal reseller</strong>. Kosongkan password untuk tidak mengubah.</p>
        @endif
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Username</label>
                <input type="text" name="login_username" value="{{ old('login_username', $reseller?->user?->username) }}" maxlength="100"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                @error('login_username')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                <input type="password" name="login_password" minlength="6" maxlength="100" autocomplete="new-password"
                       placeholder="{{ $reseller?->user_id ? 'Kosongkan untuk tidak mengubah' : 'Min. 6 karakter' }}"
                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono">
                @error('login_password')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>

    {{-- Paket reseller --}}
    <div class="border-t border-gray-100 pt-4">
        <h3 class="text-sm font-semibold text-gray-800 mb-2"><i class="fas fa-box text-blue-500 mr-1.5"></i>Paket yang Dijual</h3>
        <p class="text-xs text-gray-500 mb-3">Pilih paket yang ditawarkan reseller. Harga opsional — kosongkan untuk pakai harga paket utama.</p>
        <div class="border border-gray-200 rounded-lg overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-10"></th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-4 py-1.5 text-right text-xs font-semibold text-gray-500 uppercase">Harga Utama</th>
                        <th class="px-4 py-1.5 text-left text-xs font-semibold text-gray-500 uppercase w-48">Harga Reseller</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach ($packages as $i => $p)
                    @php $checked = isset($assigned[$p->id]); $price = $assigned[$p->id] ?? null; @endphp
                    <tr>
                        <td class="px-4 py-1.5">
                            <input type="checkbox" name="packages[{{ $i }}][id]" value="{{ $p->id }}" {{ $checked ? 'checked' : '' }} class="rounded">
                        </td>
                        <td class="px-4 py-1.5">
                            <div class="text-xs font-medium text-gray-800">{{ $p->name }}</div>
                            <div class="text-[11px] text-gray-400">{{ $p->speed_limit ?: $p->speed_label }}</div>
                        </td>
                        <td class="px-4 py-1.5 text-right text-xs font-mono text-gray-700">Rp {{ number_format($p->price, 0, ',', '.') }}</td>
                        <td class="px-4 py-1.5">
                            <input type="number" step="any" min="0" name="packages[{{ $i }}][price]" value="{{ $price }}"
                                   placeholder="Default paket utama"
                                   class="w-full px-2 py-1 border border-gray-300 rounded text-xs font-mono">
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
        <a href="{{ route('kemitraan.resellers') }}" class="px-4 py-2 text-sm text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50">Batal</a>
        <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700">
            <i class="fas fa-save mr-1"></i> Simpan
        </button>
    </div>
</form>
@endsection
