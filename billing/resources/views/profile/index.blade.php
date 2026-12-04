@extends($layout ?? 'layouts.app')
@section('title', 'Profil Saya')
@section('header', 'Profil Saya')
@section('breadcrumb')
<span class="text-gray-600">Profil Saya</span>
@endsection

@section('content')
<div class="max-w-4xl mx-auto space-y-4">

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('success_password'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success_password') }}
    </div>
    @endif

    {{-- Foto Profil (compact horizontal) --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-4 py-3 flex items-center gap-4">
            {{-- Avatar --}}
            <div class="w-12 h-12 rounded-full overflow-hidden border-2 border-gray-100 bg-gray-100 flex items-center justify-center shrink-0" id="avatar-wrap">
                @if($user->avatar)
                <img src="{{ storage_url($user->avatar) }}" alt="Avatar" class="w-full h-full object-cover">
                @else
                <div class="w-full h-full flex items-center justify-center bg-blue-600 text-white text-xl font-bold">
                    {{ strtoupper(substr($user->name, 0, 1)) }}
                </div>
                @endif
            </div>

            {{-- Info --}}
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold text-gray-800 truncate">{{ $user->name }}</p>
                <p class="text-xs text-gray-400">{{ $user->username }}
                    @if($user->roles->first())
                    <span class="ml-1 px-1.5 py-0.5 rounded text-xs font-medium bg-blue-50 text-blue-600">{{ $user->roles->first()->name }}</span>
                    @endif
                </p>
            </div>

            {{-- Upload --}}
            <form method="POST" action="{{ route('profile.avatar') }}" enctype="multipart/form-data" class="flex items-center gap-2">
                @csrf
                <label class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 border border-gray-300 rounded-lg text-xs text-gray-600 hover:bg-gray-50 transition-colors">
                    <i class="fas fa-upload text-gray-400" style="font-size:10px"></i>
                    <span id="avatar-file-label">Ganti Foto</span>
                    <input type="file" name="avatar" accept="image/png,image/jpeg,image/jpg,image/webp"
                           class="hidden" onchange="previewAvatar(this)">
                </label>
                <button type="submit" id="avatar-submit-btn" disabled
                        class="px-3 py-1.5 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors">
                    <i class="fas fa-save mr-1"></i> Simpan
                </button>
            </form>

            @if($user->avatar)
            <form method="POST" action="{{ route('profile.avatar.delete') }}" onsubmit="return confirm('Hapus foto profil?')">
                @csrf @method('DELETE')
                <button type="submit" class="px-3 py-1.5 bg-red-50 text-red-500 text-xs rounded-lg hover:bg-red-100 transition-colors">
                    <i class="fas fa-trash"></i>
                </button>
            </form>
            @endif
        </div>
    </div>

    {{-- Informasi Profil & Ganti Password (side by side) --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-start">

        {{-- Informasi Profil --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-4 py-3 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-id-card mr-2 text-indigo-500"></i>Informasi Profil</h3>
            </div>
            <div class="px-4 py-4">
                <form method="POST" action="{{ route('profile.update') }}" class="space-y-3">
                    @csrf @method('PUT')
                    @if($canEditName ?? true)
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Nama Lengkap <span class="text-red-500">*</span></label>
                        <input type="text" name="name" value="{{ old('name', $user->name) }}" required
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('name') border-red-400 @enderror">
                        @error('name')<p class="text-xs text-red-500 mt-0.5">{{ $message }}</p>@enderror
                    </div>
                    @else
                    {{-- Teknisi tidak boleh ubah nama sendiri (lihat ProfileController::canEditOwnName).
                         Tanpa atribut name= agar tidak terkirim; server juga menolaknya. --}}
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Nama Lengkap</label>
                        <input type="text" value="{{ $user->name }}" disabled
                               class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm bg-gray-50 text-gray-400 cursor-not-allowed">
                        <p class="text-[11px] text-gray-400 mt-0.5">
                            <i class="fas fa-lock mr-0.5"></i> Nama hanya bisa diubah oleh admin. Hubungi admin bila perlu dikoreksi.
                        </p>
                    </div>
                    @endif
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Username</label>
                        <input type="text" value="{{ $user->username }}" disabled
                               class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm bg-gray-50 text-gray-400 cursor-not-allowed">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Email <span class="text-red-500">*</span></label>
                        <input type="email" name="email" value="{{ old('email', $user->email) }}" required
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 @error('email') border-red-400 @enderror">
                        @error('email')<p class="text-xs text-red-500 mt-0.5">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Nomor HP</label>
                        <input type="text" name="phone" value="{{ old('phone', $user->phone) }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div class="flex justify-end pt-1">
                        <button type="submit" class="px-5 py-2 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700 transition-colors">
                            <i class="fas fa-save mr-1"></i> Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Ganti Password --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-4 py-3 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-lock mr-2 text-orange-500"></i>Ganti Password</h3>
            </div>
            <div class="px-4 py-4">
                <form method="POST" action="{{ route('profile.password') }}" class="space-y-3">
                    @csrf @method('PUT')
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Password Saat Ini <span class="text-red-500">*</span></label>
                        <input type="password" name="current_password" required
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-orange-400 @error('current_password') border-red-400 @enderror">
                        @error('current_password')<p class="text-xs text-red-500 mt-0.5">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Password Baru <span class="text-red-500">*</span></label>
                        <input type="password" name="password" required minlength="6"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-orange-400 @error('password') border-red-400 @enderror">
                        @error('password')<p class="text-xs text-red-500 mt-0.5">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Konfirmasi Password Baru <span class="text-red-500">*</span></label>
                        <input type="password" name="password_confirmation" required minlength="6"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-orange-400">
                    </div>
                    <div class="flex justify-end pt-1">
                        <button type="submit" class="px-5 py-2 bg-orange-500 text-white text-xs font-semibold rounded-lg hover:bg-orange-600 transition-colors">
                            <i class="fas fa-lock mr-1"></i> Ganti Password
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Kunci Layar (PIN 6 digit) — hanya admin (bukan portal reseller/teknisi/gudang/sales). --}}
        @if(empty(auth()->user()->portalType()))
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-shield-halved mr-2 text-blue-500"></i>Kunci Layar (PIN)</h3>
                @if(!empty(auth()->user()->lock_pin))
                <span class="inline-flex items-center gap-1 text-[11px] font-medium px-2 py-0.5 rounded-full bg-green-100 text-green-700"><i class="fas fa-check-circle"></i> Aktif</span>
                @else
                <span class="inline-flex items-center gap-1 text-[11px] font-medium px-2 py-0.5 rounded-full bg-amber-100 text-amber-700"><i class="fas fa-triangle-exclamation"></i> Belum diset</span>
                @endif
            </div>
            <div class="px-4 py-4">
                @if(session('success_lockpin'))
                <div class="mb-3 px-3 py-2 bg-green-50 border border-green-200 text-green-700 text-xs rounded-lg"><i class="fas fa-check-circle mr-1"></i>{{ session('success_lockpin') }}</div>
                @endif
                <p class="text-xs text-gray-500 mb-3">Layar otomatis terkunci setelah 1 menit tidak aktif. Masukkan PIN 6 digit dua kali untuk konfirmasi. Salah 3 kali saat membuka akan keluar otomatis.</p>
                <form method="POST" action="{{ route('lock.set') }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">{{ !empty(auth()->user()->lock_pin) ? 'PIN Baru' : 'PIN' }} <span class="text-red-500">*</span></label>
                        <input type="password" name="pin" required inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="6 digit angka"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm tracking-widest text-center focus:outline-none focus:ring-2 focus:ring-blue-400 @error('pin', 'lockpin') border-red-400 @enderror">
                        @error('pin', 'lockpin')<p class="text-xs text-red-500 mt-0.5">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 mb-1">Konfirmasi PIN <span class="text-red-500">*</span></label>
                        <input type="password" name="pin_confirmation" required inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="Ulangi PIN"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm tracking-widest text-center focus:outline-none focus:ring-2 focus:ring-blue-400 @error('pin_confirmation', 'lockpin') border-red-400 @enderror">
                        @error('pin_confirmation', 'lockpin')<p class="text-xs text-red-500 mt-0.5">{{ $message }}</p>@enderror
                    </div>
                    <div class="flex justify-end pt-1">
                        <button type="submit" class="px-5 py-2 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700 transition-colors">
                            <i class="fas fa-shield-halved mr-1"></i> Simpan PIN
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

    </div>

    @includeWhen(view()->exists('features.security.profile-section') && \Illuminate\Support\Facades\Route::has('profile.security.totp.start'), 'features.security.profile-section')

</div>
@endsection

@push('scripts')
<script>
function previewAvatar(input) {
    if (!input.files || !input.files[0]) return;
    document.getElementById('avatar-file-label').textContent = input.files[0].name;
    document.getElementById('avatar-submit-btn').disabled = false;
    const reader = new FileReader();
    reader.onload = e => {
        document.getElementById('avatar-wrap').innerHTML =
            '<img src="' + e.target.result + '" class="w-full h-full object-cover">';
    };
    reader.readAsDataURL(input.files[0]);
}
</script>
@endpush
