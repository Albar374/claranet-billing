@extends('layouts.app')
@section('title', 'Pengaturan')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-gear mr-1"></i> Pengaturan</span>
@endsection

@section('content')
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Pengaturan Sistem</h1>
        <p class="text-gray-500 text-sm mt-1">Konfigurasi aplikasi billing ISP Anda</p>
    </div>

    {{-- Logo & Favicon Upload --}}
    @php $logoPath = setting('company_logo'); $faviconPath = setting('company_favicon'); @endphp
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-6 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800">Logo & Favicon Aplikasi</h3>
        </div>
        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">

            {{-- Logo --}}
            <div class="flex items-start gap-4">
                <div class="w-14 h-14 rounded-lg border border-dashed border-gray-200 flex items-center justify-center bg-gray-50 overflow-hidden shrink-0" id="logo-preview-wrap">
                    @if($logoPath)
                    <img src="{{ storage_url($logoPath) }}" alt="Logo" class="w-full h-full object-contain p-1">
                    @else
                    <div class="flex flex-col items-center text-gray-300">
                        <i class="fas fa-image text-3xl mb-1"></i>
                        <span class="text-xs">No logo</span>
                    </div>
                    @endif
                </div>
                <div class="flex-1 min-w-0">
                    <form method="POST" action="{{ route('settings.logo.upload') }}" enctype="multipart/form-data">
                        @csrf
                        <label class="block text-sm font-medium text-gray-700 mb-2">Logo Aplikasi</label>
                        <div class="flex items-center gap-2 flex-wrap">
                            <label class="cursor-pointer inline-flex items-center gap-2 px-3 py-2 border border-gray-300 rounded-xl text-sm text-gray-700 hover:bg-gray-50 transition-colors">
                                <i class="fas fa-upload text-gray-400"></i>
                                <span id="file-label">Pilih file...</span>
                                <input type="file" name="company_logo" accept="image/png,image/jpeg,image/jpg,image/svg+xml,image/webp"
                                       class="hidden" onchange="previewLogo(this)">
                            </label>
                            <button type="submit" id="logo-submit-btn" disabled
                                    class="px-3 py-2 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors">
                                <i class="fas fa-save mr-1"></i> Simpan
                            </button>
                            @if($logoPath)
                            <form method="POST" action="{{ route('settings.logo.delete') }}" onsubmit="return confirm('Hapus logo ini?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="px-3 py-2 bg-red-50 text-red-600 text-sm rounded-xl hover:bg-red-100 transition-colors">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                            @endif
                        </div>
                        <p class="text-xs text-gray-400 mt-1">PNG, JPG, SVG, WEBP. Maks 2MB.</p>
                    </form>
                </div>
            </div>

            {{-- Favicon --}}
            <div class="flex items-start gap-4">
                <div class="w-14 h-14 rounded-lg border border-dashed border-gray-200 flex items-center justify-center bg-gray-50 overflow-hidden shrink-0" id="favicon-preview-wrap">
                    @if($faviconPath)
                    <img src="{{ storage_url($faviconPath) }}" alt="Favicon" class="w-full h-full object-contain p-2">
                    @else
                    <div class="flex flex-col items-center text-gray-300">
                        <i class="fas fa-star text-3xl mb-1"></i>
                        <span class="text-xs">No favicon</span>
                    </div>
                    @endif
                </div>
                <div class="flex-1 min-w-0">
                    <form method="POST" action="{{ route('settings.favicon.upload') }}" enctype="multipart/form-data">
                        @csrf
                        <label class="block text-sm font-medium text-gray-700 mb-2">Favicon</label>
                        <div class="flex items-center gap-2 flex-wrap">
                            <label class="cursor-pointer inline-flex items-center gap-2 px-3 py-2 border border-gray-300 rounded-xl text-sm text-gray-700 hover:bg-gray-50 transition-colors">
                                <i class="fas fa-upload text-gray-400"></i>
                                <span id="favicon-file-label">Pilih file...</span>
                                <input type="file" name="company_favicon" accept="image/png,image/jpeg,image/x-icon,image/webp"
                                       class="hidden" onchange="previewFavicon(this)">
                            </label>
                            <button type="submit" id="favicon-submit-btn" disabled
                                    class="px-3 py-2 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors">
                                <i class="fas fa-save mr-1"></i> Simpan
                            </button>
                            @if($faviconPath)
                            <form method="POST" action="{{ route('settings.favicon.delete') }}" onsubmit="return confirm('Hapus favicon ini?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="px-3 py-2 bg-red-50 text-red-600 text-sm rounded-xl hover:bg-red-100 transition-colors">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                            @endif
                        </div>
                        <p class="text-xs text-gray-400 mt-1">PNG, JPG, ICO, WEBP. Maks 512KB.</p>
                    </form>
                </div>
            </div>

        </div>

        @if(session('success') && (str_contains(session('success'), 'Logo') || str_contains(session('success'), 'Favicon')))
        <div class="mx-6 mb-6 bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">
            <i class="fas fa-check-circle mr-2"></i>{{ session('success') }}
        </div>
        @endif
    </div>

    {{-- Notifikasi Suara & Browser --}}
    @php $notifSound = setting('notif_sound'); @endphp
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
            <div>
                <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                    <i class="fas fa-bell text-amber-500"></i> Notifikasi
                </h3>
                <p class="text-xs text-gray-400 mt-0.5">Suara saat ada notifikasi baru dan izin notifikasi browser.</p>
            </div>
            <button type="button" onclick="adminNotifTest()"
                    class="px-3 py-1.5 text-xs font-medium bg-amber-100 text-amber-700 rounded-lg hover:bg-amber-200">
                <i class="fas fa-volume-high mr-1"></i> Test Suara
            </button>
        </div>
        <div class="p-6 space-y-5">
            {{-- Upload Suara MP3 --}}
            <div class="flex items-start gap-4">
                <div class="w-14 h-14 rounded-lg border border-dashed border-gray-200 flex items-center justify-center bg-gray-50 shrink-0">
                    <i class="fas {{ $notifSound ? 'fa-music text-amber-500' : 'fa-music text-gray-300' }} text-2xl"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Suara Notifikasi (MP3)</label>
                    @if($notifSound)
                    <audio id="notif-sound-preview" controls class="w-full max-w-md mb-2" style="height:36px">
                        <source src="{{ storage_url($notifSound) }}" type="audio/mpeg">
                    </audio>
                    @endif
                    <form method="POST" action="{{ route('settings.notif-sound.upload') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="flex items-center gap-2 flex-wrap">
                            <label class="cursor-pointer inline-flex items-center gap-2 px-3 py-2 border border-gray-300 rounded-xl text-sm text-gray-700 hover:bg-gray-50">
                                <i class="fas fa-upload text-gray-400"></i>
                                <span id="notif-sound-label">Pilih file MP3...</span>
                                <input type="file" name="notif_sound" accept="audio/mpeg,audio/mp3,audio/wav,audio/ogg"
                                       class="hidden" onchange="document.getElementById('notif-sound-label').textContent = this.files[0]?.name || 'Pilih file...'; document.getElementById('notif-sound-submit').disabled = !this.files.length">
                            </label>
                            <button type="submit" id="notif-sound-submit" disabled
                                    class="px-3 py-2 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700 disabled:opacity-40 disabled:cursor-not-allowed">
                                <i class="fas fa-save mr-1"></i> Simpan
                            </button>
                            @if($notifSound)
                            <form method="POST" action="{{ route('settings.notif-sound.delete') }}" onsubmit="return confirm('Hapus suara notifikasi? Akan kembali ke nada default.')" class="inline">
                                @csrf @method('DELETE')
                                <button type="submit" class="px-3 py-2 bg-red-50 text-red-600 text-sm rounded-xl hover:bg-red-100">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                            @endif
                        </div>
                        <p class="text-xs text-gray-400 mt-1">Format: MP3 / WAV / OGG. Maks 1 MB. Jika kosong, pakai nada default (synth beep).</p>
                    </form>
                </div>
            </div>

            {{-- Izin Notifikasi Browser --}}
            <div class="flex items-start gap-4 pt-5 border-t border-gray-100">
                <div class="w-14 h-14 rounded-lg border border-dashed border-gray-200 flex items-center justify-center bg-gray-50 shrink-0">
                    <i class="fas fa-bell-on text-2xl text-gray-300" id="notif-perm-icon"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Notifikasi Browser</label>
                    <p class="text-xs text-gray-500 mb-2" id="notif-perm-status">Memeriksa izin notifikasi browser...</p>
                    <button type="button" onclick="adminRequestNotifPerm()" id="notif-perm-btn"
                            class="px-3 py-2 bg-blue-600 text-white text-sm rounded-xl hover:bg-blue-700">
                        <i class="fas fa-bell mr-1"></i> Aktifkan Notifikasi Browser
                    </button>
                    <p class="text-xs text-gray-400 mt-1">Saat aktif, notifikasi muncul di pojok layar walaupun tab tidak fokus.</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Tema Tampilan (per-user) --}}
    @php $currentTheme = auth()->user()?->admin_theme ?: setting('admin_theme', 'tailwind'); @endphp
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-6 py-4 border-b border-gray-100">
            <h3 class="font-semibold text-gray-800">Tema Tampilan Admin</h3>
            <p class="text-xs text-gray-500 mt-0.5">Pilih gaya visual portal admin. Tema ini <b>hanya untuk akun Anda</b> — tidak memengaruhi pengguna lain.</p>
        </div>
        <form method="POST" action="{{ route('settings.theme') }}" class="p-6" x-data="{ sel: '{{ $currentTheme }}' }">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <label class="theme-option-card block bg-white rounded-xl border overflow-hidden cursor-pointer transition"
                       :class="sel === 'tailwind' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-gray-200 hover:border-blue-300'">
                    <input type="radio" name="admin_theme" value="tailwind" x-model="sel" class="sr-only">
                    <div class="h-32 bg-gradient-to-br from-slate-900 via-slate-800 to-blue-600 relative">
                        <div class="absolute top-3 left-3 w-16 h-2 bg-white/30 rounded"></div>
                        <div class="absolute top-7 left-3 w-10 h-2 bg-white/20 rounded"></div>
                        <div class="absolute bottom-3 left-3 right-3 h-12 bg-white/90 rounded-md flex items-center px-3 gap-2">
                            <div class="w-6 h-6 rounded-full bg-blue-500"></div>
                            <div class="flex-1 space-y-1">
                                <div class="h-1.5 bg-gray-300 rounded w-full"></div>
                                <div class="h-1.5 bg-gray-200 rounded w-2/3"></div>
                            </div>
                        </div>
                    </div>
                    <div class="px-4 py-3 flex items-center justify-between">
                        <div>
                            <div class="font-semibold text-gray-800 text-sm">Tailwind (Default)</div>
                            <div class="text-xs text-gray-500">Tampilan bawaan saat ini</div>
                        </div>
                        @if($currentTheme === 'tailwind')
                        <span class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium bg-blue-100 text-blue-700 rounded-full">
                            <i class="fas fa-check-circle"></i> Aktif
                        </span>
                        @endif
                    </div>
                </label>

                <label class="theme-option-card block bg-white rounded-xl border overflow-hidden cursor-pointer transition"
                       :class="sel === 'nextadmin' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-gray-200 hover:border-blue-300'">
                    <input type="radio" name="admin_theme" value="nextadmin" x-model="sel" class="sr-only">
                    <div class="h-32 relative" style="background: linear-gradient(135deg, #1C2434 0%, #24303F 55%, #3C50E0 100%)">
                        <div class="absolute top-3 left-3 w-16 h-2 bg-white/30 rounded"></div>
                        <div class="absolute top-7 left-3 w-10 h-2 bg-white/20 rounded"></div>
                        <div class="absolute bottom-3 left-3 right-3 h-12 bg-white rounded-md flex items-center px-3 gap-2" style="box-shadow:0 1px 3px rgba(0,0,0,.1)">
                            <div class="w-6 h-6 rounded-full" style="background:#3C50E0"></div>
                            <div class="flex-1 space-y-1">
                                <div class="h-1.5 rounded w-full" style="background:#E2E8F0"></div>
                                <div class="h-1.5 rounded w-2/3" style="background:#E2E8F0"></div>
                            </div>
                        </div>
                    </div>
                    <div class="px-4 py-3 flex items-center justify-between">
                        <div>
                            <div class="font-semibold text-gray-800 text-sm">NextAdmin</div>
                            <div class="text-xs text-gray-500">Tema gelap-navy & biru indigo</div>
                        </div>
                        @if($currentTheme === 'nextadmin')
                        <span class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-white rounded-full" style="background:#3C50E0">
                            <i class="fas fa-check-circle"></i> Aktif
                        </span>
                        @endif
                    </div>
                </label>

                <label class="theme-option-card block bg-white rounded-xl border overflow-hidden cursor-pointer transition"
                       :class="sel === 'softui' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-gray-200 hover:border-blue-300'">
                    <input type="radio" name="admin_theme" value="softui" x-model="sel" class="sr-only">
                    <div class="h-32 relative" style="background:#f8f9fa">
                        <div class="absolute top-3 bottom-3 left-3 w-14 bg-white rounded-xl" style="box-shadow:0 20px 27px 0 rgba(0,0,0,.08)">
                            <div class="mx-2 mt-3 h-6 rounded-lg" style="background:linear-gradient(310deg,#2152ff,#21d4fd)"></div>
                            <div class="mx-2 mt-2 h-2 rounded bg-gray-200"></div>
                            <div class="mx-2 mt-1.5 h-2 rounded bg-gray-100"></div>
                        </div>
                        <div class="absolute top-3 right-3 left-20 h-10 bg-white rounded-xl" style="box-shadow:0 20px 27px 0 rgba(0,0,0,.06)"></div>
                        <div class="absolute bottom-3 right-3 left-20 h-14 bg-white rounded-xl flex items-center px-3 gap-2" style="box-shadow:0 20px 27px 0 rgba(0,0,0,.06)">
                            <div class="w-8 h-8 rounded-xl" style="background:linear-gradient(310deg,#2152ff,#21d4fd)"></div>
                            <div class="flex-1 space-y-1">
                                <div class="h-1.5 rounded w-full bg-gray-200"></div>
                                <div class="h-1.5 rounded w-2/3 bg-gray-100"></div>
                            </div>
                        </div>
                    </div>
                    <div class="px-4 py-3 flex items-center justify-between">
                        <div>
                            <div class="font-semibold text-gray-800 text-sm">Soft UI</div>
                            <div class="text-xs text-gray-500">Kartu membulat, soft shadow & tombol gradien</div>
                        </div>
                        @if($currentTheme === 'softui')
                        <span class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-white rounded-full" style="background:#5e72e4">
                            <i class="fas fa-check-circle"></i> Aktif
                        </span>
                        @endif
                    </div>
                </label>

                <label class="theme-option-card block bg-white rounded-xl border overflow-hidden cursor-pointer transition"
                       :class="sel === 'materio' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-gray-200 hover:border-blue-300'">
                    <input type="radio" name="admin_theme" value="materio" x-model="sel" class="sr-only">
                    <div class="h-32 relative" style="background:#f4f5fa">
                        <div class="absolute top-3 bottom-3 left-3 w-14 bg-white rounded-xl" style="box-shadow:0 2px 10px 0 rgba(58,53,65,.10)">
                            <div class="mx-2 mt-3 h-6 rounded-lg" style="background:#666cff"></div>
                            <div class="mx-2 mt-2 h-2 rounded" style="background:#ebedf4"></div>
                            <div class="mx-2 mt-1.5 h-2 rounded" style="background:#f1f2f7"></div>
                        </div>
                        <div class="absolute top-3 right-3 left-20 h-10 bg-white rounded-xl" style="box-shadow:0 2px 10px 0 rgba(58,53,65,.08)"></div>
                        <div class="absolute bottom-3 right-3 left-20 h-14 bg-white rounded-xl flex items-center px-3 gap-2" style="box-shadow:0 2px 10px 0 rgba(58,53,65,.08)">
                            <div class="w-8 h-8 rounded-xl" style="background:#666cff"></div>
                            <div class="flex-1 space-y-1">
                                <div class="h-1.5 rounded w-full" style="background:#ebedf4"></div>
                                <div class="h-1.5 rounded w-2/3" style="background:#f1f2f7"></div>
                            </div>
                        </div>
                    </div>
                    <div class="px-4 py-3 flex items-center justify-between">
                        <div>
                            <div class="font-semibold text-gray-800 text-sm">Materio</div>
                            <div class="text-xs text-gray-500">Ungu modern, kartu membulat & shadow lembut</div>
                        </div>
                        @if($currentTheme === 'materio')
                        <span class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-white rounded-full" style="background:#666cff">
                            <i class="fas fa-check-circle"></i> Aktif
                        </span>
                        @endif
                    </div>
                </label>

                <label class="theme-option-card block bg-white rounded-xl border overflow-hidden cursor-pointer transition"
                       :class="sel === 'modernize' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-gray-200 hover:border-blue-300'">
                    <input type="radio" name="admin_theme" value="modernize" x-model="sel" class="sr-only">
                    <div class="h-32 relative" style="background:#f6f9fc">
                        <div class="absolute top-3 bottom-3 left-3 w-14 bg-white rounded-lg" style="box-shadow:rgba(145,158,171,.3) 0 0 2px 0, rgba(145,158,171,.06) 0 12px 24px -4px">
                            <div class="mx-2 mt-3 h-6 rounded-md" style="background:#5d87ff"></div>
                            <div class="mx-2 mt-2 h-2 rounded" style="background:#eaeff4"></div>
                            <div class="mx-2 mt-1.5 h-2 rounded" style="background:#f2f6fa"></div>
                        </div>
                        <div class="absolute top-3 right-3 left-20 h-10 bg-white rounded-lg" style="box-shadow:rgba(145,158,171,.3) 0 0 2px 0"></div>
                        <div class="absolute bottom-3 right-3 left-20 h-14 bg-white rounded-lg flex items-center px-3 gap-2" style="box-shadow:rgba(145,158,171,.3) 0 0 2px 0">
                            <div class="w-8 h-8 rounded-lg" style="background:#5d87ff"></div>
                            <div class="flex-1 space-y-1">
                                <div class="h-1.5 rounded w-full" style="background:#eaeff4"></div>
                                <div class="h-1.5 rounded w-2/3" style="background:#f2f6fa"></div>
                            </div>
                        </div>
                    </div>
                    <div class="px-4 py-3 flex items-center justify-between">
                        <div>
                            <div class="font-semibold text-gray-800 text-sm">Modernize</div>
                            <div class="text-xs text-gray-500">Biru bersih, sidebar terang & kartu radius kecil</div>
                        </div>
                        @if($currentTheme === 'modernize')
                        <span class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-white rounded-full" style="background:#5d87ff">
                            <i class="fas fa-check-circle"></i> Aktif
                        </span>
                        @endif
                    </div>
                </label>

                <label class="theme-option-card block bg-white rounded-xl border overflow-hidden cursor-pointer transition"
                       :class="sel === 'sneat' ? 'ring-2 ring-blue-500 border-blue-500' : 'border-gray-200 hover:border-blue-300'">
                    <input type="radio" name="admin_theme" value="sneat" x-model="sel" class="sr-only">
                    <div class="h-32 relative" style="background:#f5f5f9">
                        <div class="absolute top-3 bottom-3 left-3 w-14 bg-white rounded-lg" style="box-shadow:0 .25rem 1.125rem rgba(75,70,92,.1)">
                            <div class="mx-2 mt-3 h-6 rounded-md" style="background:linear-gradient(72deg,#696cff,#9a9cff)"></div>
                            <div class="mx-2 mt-2 h-2 rounded" style="background:#e7e7ff"></div>
                            <div class="mx-2 mt-1.5 h-2 rounded" style="background:#eceef1"></div>
                        </div>
                        <div class="absolute top-3 right-3 left-20 h-10 bg-white rounded-lg" style="box-shadow:0 .25rem 1.125rem rgba(75,70,92,.08)"></div>
                        <div class="absolute bottom-3 right-3 left-20 h-14 bg-white rounded-lg flex items-center px-3 gap-2" style="box-shadow:0 .25rem 1.125rem rgba(75,70,92,.08)">
                            <div class="w-8 h-8 rounded-lg" style="background:linear-gradient(72deg,#696cff,#9a9cff)"></div>
                            <div class="flex-1 space-y-1">
                                <div class="h-1.5 rounded w-full" style="background:#e7e7ff"></div>
                                <div class="h-1.5 rounded w-2/3" style="background:#eceef1"></div>
                            </div>
                        </div>
                    </div>
                    <div class="px-4 py-3 flex items-center justify-between">
                        <div>
                            <div class="font-semibold text-gray-800 text-sm">Sneat</div>
                            <div class="text-xs text-gray-500">Ungu, sidebar terang & kartu soft shadow (MIT)</div>
                        </div>
                        @if($currentTheme === 'sneat')
                        <span class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-white rounded-full" style="background:#696cff">
                            <i class="fas fa-check-circle"></i> Aktif
                        </span>
                        @endif
                    </div>
                </label>
            </div>
            <div class="mt-5 flex items-center justify-between">
                <p class="text-xs text-gray-400"><i class="fas fa-info-circle mr-1"></i> Tema disimpan per akun & hanya berlaku di portal admin. Portal pelanggan, teknisi, dan gudang tidak terpengaruh.</p>
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                    <i class="fas fa-save"></i> Terapkan Tema
                </button>
            </div>
        </form>
    </div>

    {{-- Cloudflare Turnstile --}}
    @php
        $turnstileSiteKey   = setting('turnstile_site_key', '');
        $turnstileSecretKey = setting('turnstile_secret_key', '');
        $turnstileActive    = !empty($turnstileSiteKey) && !empty($turnstileSecretKey);
    @endphp
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 bg-orange-100 rounded-lg flex items-center justify-center">
                    <i class="fas fa-shield-halved text-orange-600 text-sm"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800">Verifikasi Login – Cloudflare Turnstile</h3>
                    <p class="text-xs text-gray-500">Ganti captcha matematika dengan widget Turnstile. Aktif jika kedua kunci diisi.</p>
                </div>
            </div>
            @if($turnstileActive)
            <span id="turnstile_status_badge" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-green-700 bg-green-100 rounded-full">
                <i class="fas fa-circle-check"></i> Aktif
            </span>
            @else
            <span id="turnstile_status_badge" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-amber-700 bg-amber-100 rounded-full">
                <i class="fas fa-circle-exclamation"></i> Tidak Aktif (captcha matematika)
            </span>
            @endif
        </div>
        <div class="p-6">
            <div class="space-y-4">
                <div class="grid grid-cols-3 gap-4 items-start">
                    <div class="col-span-1">
                        <label class="block text-sm font-medium text-gray-700">Site Key</label>
                        <p class="text-xs text-gray-500 mt-0.5">Kunci publik dari dashboard Turnstile.</p>
                    </div>
                    <div class="col-span-2">
                        <input type="text" id="turnstile_site_key_input" value="{{ $turnstileSiteKey }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="0x4AAAAAAA...">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-4 items-start">
                    <div class="col-span-1">
                        <label class="block text-sm font-medium text-gray-700">Secret Key</label>
                        <p class="text-xs text-gray-500 mt-0.5">Kunci rahasia untuk verifikasi server.</p>
                    </div>
                    <div class="col-span-2">
                        <input type="password" id="turnstile_secret_key_input" value="{{ $turnstileSecretKey }}"
                               autocomplete="new-password"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 font-mono"
                               placeholder="••••••••••••••••">
                    </div>
                </div>
                <div class="flex items-center justify-between pt-1">
                    <a href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank" rel="noopener"
                       class="text-xs text-blue-600 hover:underline flex items-center gap-1">
                        <i class="fas fa-external-link-alt text-[10px]"></i> Dapatkan kunci di Cloudflare Dashboard
                    </a>
                    <div class="flex items-center gap-2">
                        <button type="button" id="turnstile_hapus_btn"
                                onclick="saveTurnstileKeys('', '')"
                                class="hidden inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-red-600 bg-red-50 border border-red-200 rounded-xl hover:bg-red-100 transition-colors">
                            <i class="fas fa-trash-can text-xs"></i> Hapus & Kembali ke Captcha
                        </button>
                        <button type="button" id="turnstile_save_btn" onclick="saveTurnstileKeys()"
                                class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                            <i class="fas fa-save"></i> Simpan Konfigurasi Turnstile
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('settings.update') }}" class="space-y-5">
        @csrf

        @php $__u = auth()->user(); @endphp
        @if($__u && ($__u->hasRole('Administrator') || $__u->isDeveloper()))
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-6 py-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800">Pindah Pelanggan Antar Perusahaan</h3>
                <p class="text-xs text-gray-500 mt-0.5">Izinkan memindahkan pelanggan ISP dari Perusahaan A ke B (dan sebaliknya) beserta seluruh riwayatnya.</p>
            </div>
            <div class="p-6">
                <div class="flex items-center gap-2">
                    <input type="hidden" name="customer_transfer_enabled" value="0">
                    <input type="checkbox" name="customer_transfer_enabled" value="1" id="s_customer_transfer_enabled"
                           {{ setting('customer_transfer_enabled', '0') === '1' ? 'checked' : '' }}
                           class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                    <label for="s_customer_transfer_enabled" class="text-sm text-gray-600">Aktifkan fitur pindah pelanggan (hanya Administrator/Developer)</label>
                </div>
                <p class="text-[11px] text-amber-600 mt-2"><i class="fas fa-triangle-exclamation"></i> Pemindahan bersifat lintas-database dan sulit dibatalkan. Hanya berlaku untuk pelanggan ISP (bukan reseller).</p>
            </div>
        </div>
        @endif

        @php
        $groupLabels = [
            'general'        => 'Informasi & Konfigurasi Umum',
            'multi_company'  => 'Multi-Perusahaan (Perusahaan A & B)',
        ];
        $labelOverrides = [
            'app_name'             => 'Nama Aplikasi',
            'company_name'         => 'Nama Perusahaan',
            'company_a_name'       => 'Nama Perusahaan A (Database Utama)',
            'company_b_name'       => 'Nama Perusahaan B (Database Kedua)',
            'company_email'        => 'Email Perusahaan',
            'company_phone'        => 'Nomor Telepon',
            'company_address'      => 'Alamat Perusahaan',
            'currency'             => 'Mata Uang',
            'tax_percent'          => 'Pajak (%)',
            'invoice_prefix'       => 'Awalan Nomor Invoice',
            'invoice_due_days'         => 'Jatuh Tempo Tagihan (Hari)',
            'new_customer_due_hours'   => 'Jatuh Tempo Invoice Pelanggan Baru (Jam)',
            'auto_suspend_days'    => 'Toleransi Suspend (Hari)',
            'auto_generate_invoice'=> 'Generate Tagihan Otomatis',
            'pppoe_domain'         => 'Domain PPPoE',
            'default_billing_date'   => 'Tanggal Tagihan Default (1-28)',
            'default_use_admin_fee'  => 'Gunakan Biaya Admin di Invoice',
        ];
        $excludedKeys = ['company_logo', 'company_favicon', 'test', 'point_dismantle', 'point_pemasangan', 'new_customer_due_hours', 'customer_transfer_enabled'];
        @endphp

        @foreach($groups as $group => $settings)
        <div class="bg-white rounded-xl shadow-sm border border-gray-100">
            <div class="px-6 py-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-800">{{ $groupLabels[$group] ?? ucwords(str_replace('_', ' ', $group)) }}</h3>
            </div>
            <div class="p-6 space-y-4">
                @foreach($settings->filter(fn($s) => !in_array($s->key, $excludedKeys)) as $setting)
                @php $displayLabel = $labelOverrides[$setting->key] ?? ($setting->label ?: $setting->key); @endphp
                <div class="grid grid-cols-3 gap-4 items-start">
                    <div class="col-span-1">
                        <label class="block text-sm font-medium text-gray-700">{{ $displayLabel }}</label>
                        @if($setting->description)
                        <p class="text-xs text-gray-500 mt-0.5">{{ $setting->description }}</p>
                        @endif
                    </div>
                    <div class="col-span-2">
                        @if($setting->type === 'textarea')
                        <textarea name="{{ $setting->key }}" rows="3"
                                  class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old($setting->key, $setting->value) }}</textarea>
                        @elseif($setting->type === 'boolean')
                        <div class="flex items-center gap-2">
                            <input type="hidden" name="{{ $setting->key }}" value="0">
                            <input type="checkbox" name="{{ $setting->key }}" value="1" id="s_{{ $setting->key }}"
                                   {{ $setting->value ? 'checked' : '' }}
                                   class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                            <label for="s_{{ $setting->key }}" class="text-sm text-gray-600">Aktifkan</label>
                        </div>
                        @elseif($setting->type === 'select')
                        <select name="{{ $setting->key }}" class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            @foreach(explode(',', $setting->options ?? '') as $opt)
                            <option value="{{ trim($opt) }}" {{ $setting->value === trim($opt) ? 'selected' : '' }}>{{ trim($opt) }}</option>
                            @endforeach
                        </select>
                        @else
                        <input type="{{ $setting->type === 'number' ? 'number' : 'text' }}" name="{{ $setting->key }}" value="{{ old($setting->key, $setting->value) }}"
                               class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        @endforeach

        @if($groups->isEmpty())
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-12 text-center">
            <i class="fas fa-gear text-gray-300 text-4xl mb-3 block"></i>
            <p class="text-gray-500 text-sm">Belum ada pengaturan. Jalankan seeder untuk mengisi data awal.</p>
            <code class="mt-2 block text-xs text-gray-400">php artisan db:seed</code>
        </div>
        @endif

        {{-- Invoice Pelanggan Baru --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-3">
                <div class="w-9 h-9 bg-sky-100 rounded-lg flex items-center justify-center">
                    <i class="fas fa-file-invoice-dollar text-sky-600 text-sm"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800">Invoice Pelanggan Baru (Tgl 26–Akhir Bulan)</h3>
                    <p class="text-xs text-gray-500">Pelanggan aktif tgl 26–31 mendapat dua invoice terpisah: satu gratis (bulan ini) dan satu tagihan bulan depan.</p>
                </div>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-3 gap-4 items-start">
                    <div class="col-span-1">
                        <label class="block text-sm font-medium text-gray-700">Jatuh Tempo Invoice Bulan Depan (Jam)</label>
                        <p class="text-xs text-gray-500 mt-0.5">Dihitung dari waktu invoice dibuat. Setelah melewati batas ini, invoice otomatis menjadi <em>overdue</em>.</p>
                    </div>
                    <div class="col-span-2">
                        <div class="flex items-center gap-2">
                            <input type="number" name="new_customer_due_hours"
                                   value="{{ old('new_customer_due_hours', setting('new_customer_due_hours', 3)) }}"
                                   min="1" max="720"
                                   class="w-32 px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <span class="text-sm text-gray-500">jam</span>
                        </div>
                        <p class="text-xs text-gray-400 mt-1">Contoh: 3 = jatuh tempo 3 jam setelah invoice dibuat. Maksimal 720 jam (30 hari).</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Kontak Aplikasi Pelanggan --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-3">
                <div class="w-9 h-9 bg-green-100 rounded-lg flex items-center justify-center">
                    <i class="fas fa-headset text-green-600 text-sm"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800">Kontak – Aplikasi Pelanggan</h3>
                    <p class="text-xs text-gray-500">Informasi kontak yang ditampilkan di menu "Hubungi Kami" pada aplikasi Android pelanggan</p>
                </div>
            </div>
            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama CS / Customer Service</label>
                    <input type="text" name="contact_cs_name" value="{{ setting('contact_cs_name','Customer Service') }}"
                           placeholder="Contoh: Tim Dukungan MyPandawa"
                           class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">WhatsApp CS</label>
                    <input type="text" name="contact_cs_whatsapp" value="{{ setting('contact_cs_whatsapp','') }}"
                           placeholder="628xxxxxxxxxx (format internasional)"
                           class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Telepon CS</label>
                    <input type="text" name="contact_cs_phone" value="{{ setting('contact_cs_phone','') }}"
                           placeholder="Nomor telepon CS"
                           class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama Admin Pembayaran</label>
                    <input type="text" name="contact_payment_name" value="{{ setting('contact_payment_name','Admin Pembayaran') }}"
                           placeholder="Contoh: Admin Tagihan"
                           class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">WhatsApp Admin Pembayaran</label>
                    <input type="text" name="contact_payment_whatsapp" value="{{ setting('contact_payment_whatsapp','') }}"
                           placeholder="628xxxxxxxxxx"
                           class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Telepon Admin Pembayaran</label>
                    <input type="text" name="contact_payment_phone" value="{{ setting('contact_payment_phone','') }}"
                           placeholder="Nomor telepon admin pembayaran"
                           class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Email Kontak</label>
                    <input type="text" name="contact_email" value="{{ setting('contact_email', setting('company_email','')) }}"
                           placeholder="Email untuk kontak pelanggan"
                           class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Jam Operasional</label>
                    <input type="text" name="contact_hours" value="{{ setting('contact_hours','Senin – Sabtu, 08.00 – 17.00') }}"
                           placeholder="Contoh: Senin–Sabtu, 08.00–17.00 WIB"
                           class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Alamat Kantor</label>
                    <textarea name="contact_address" rows="2" placeholder="Alamat lengkap kantor"
                              class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ setting('contact_address', setting('company_address','')) }}</textarea>
                </div>
            </div>
        </div>

        {{-- Sistem Poin --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-3">
                <div class="w-9 h-9 bg-yellow-100 rounded-lg flex items-center justify-center">
                    <i class="fas fa-star text-yellow-600 text-sm"></i>
                </div>
                <div>
                    <h3 class="font-semibold text-gray-800">Sistem Poin Teknisi</h3>
                    <p class="text-xs text-gray-500">Poin diberikan ke teknisi saat tiket selesai. Poin gangguan diatur per jenis di halaman Jenis Perbaikan.</p>
                </div>
            </div>
            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Poin Tiket Dismantle</label>
                    <input type="number" name="point_dismantle" min="0" max="999" value="{{ setting('point_dismantle', 2) }}"
                           class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-xs text-gray-400 mt-1">Poin per tiket dismantle yang diselesaikan</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Poin Tiket Pemasangan</label>
                    <input type="number" name="point_pemasangan" min="0" max="999" value="{{ setting('point_pemasangan', 10) }}"
                           class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    <p class="text-xs text-gray-400 mt-1">Poin per tiket pemasangan yang diselesaikan</p>
                </div>
            </div>
        </div>

        @if($groups->isNotEmpty())
        <div class="flex justify-end">
            <button type="submit" class="px-6 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
                <i class="fas fa-save mr-1.5"></i> Simpan Pengaturan
            </button>
        </div>
        @endif
    </form>

</div>
@endsection
@push('scripts')
<script>
function previewLogo(input) {
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    document.getElementById('file-label').textContent = file.name;
    document.getElementById('logo-submit-btn').disabled = false;
    const reader = new FileReader();
    reader.onload = function(e) {
        document.getElementById('logo-preview-wrap').innerHTML =
            '<img src="' + e.target.result + '" alt="Preview" class="w-full h-full object-contain p-1">';
    };
    reader.readAsDataURL(file);
}

function previewFavicon(input) {
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    document.getElementById('favicon-file-label').textContent = file.name;
    document.getElementById('favicon-submit-btn').disabled = false;
    const reader = new FileReader();
    reader.onload = function(e) {
        document.getElementById('favicon-preview-wrap').innerHTML =
            '<img src="' + e.target.result + '" alt="Preview" class="w-full h-full object-contain p-2">';
    };
    reader.readAsDataURL(file);
}

// ── Notifikasi Suara & Browser Permission ──────────────────────────────────
window.adminNotifTest = function() {
    // Play uploaded sound jika ada, fallback ke synth beep
    var preview = document.getElementById('notif-sound-preview');
    if (preview) {
        preview.currentTime = 0;
        preview.play().catch(function() {});
    } else if (window.playNotifSound) {
        window.playNotifSound();
    }
    // Sekaligus test browser notif
    if (window.Notification && Notification.permission === 'granted') {
        new Notification('Test Notifikasi', {
            body: 'Notifikasi browser aktif — Anda akan menerima notif baru di sini.',
            icon: '{{ setting('company_favicon') ? storage_url(setting('company_favicon')) : asset('favicon.ico') }}',
            silent: true,
        });
    }
};

function refreshNotifPermUI() {
    var statusEl = document.getElementById('notif-perm-status');
    var btnEl    = document.getElementById('notif-perm-btn');
    var iconEl   = document.getElementById('notif-perm-icon');
    if (!('Notification' in window)) {
        statusEl.textContent = 'Browser Anda tidak mendukung notifikasi.';
        btnEl.disabled = true;
        btnEl.classList.add('opacity-40', 'cursor-not-allowed');
        return;
    }
    var perm = Notification.permission;
    if (perm === 'granted') {
        statusEl.innerHTML = '<i class="fas fa-check-circle text-emerald-500"></i> Notifikasi browser <strong class="text-emerald-700">aktif</strong>.';
        btnEl.innerHTML    = '<i class="fas fa-check mr-1"></i> Sudah Diaktifkan';
        btnEl.disabled     = true;
        btnEl.classList.remove('bg-blue-600', 'hover:bg-blue-700');
        btnEl.classList.add('bg-emerald-100', 'text-emerald-700');
        iconEl.classList.remove('text-gray-300');
        iconEl.classList.add('text-emerald-500');
    } else if (perm === 'denied') {
        statusEl.innerHTML = '<i class="fas fa-ban text-red-500"></i> Izin <strong class="text-red-700">diblokir</strong>. Buka pengaturan browser untuk mengaktifkan ulang.';
        btnEl.disabled = true;
        btnEl.classList.add('opacity-40', 'cursor-not-allowed');
    } else {
        statusEl.textContent = 'Izin notifikasi browser belum diberikan. Klik tombol di bawah untuk mengizinkan.';
    }
}

window.adminRequestNotifPerm = function() {
    if (!('Notification' in window)) return;
    Notification.requestPermission().then(function(perm) {
        refreshNotifPermUI();
        if (perm === 'granted') {
            new Notification('Notifikasi Aktif', {
                body: 'Sekarang Anda akan menerima notifikasi dari sistem billing.',
                icon: '{{ setting('company_favicon') ? storage_url(setting('company_favicon')) : asset('favicon.ico') }}',
            });
        }
    });
};

document.addEventListener('DOMContentLoaded', refreshNotifPermUI);

// ── Turnstile Settings ─────────────────────────────────────────────────────
(function() {
    const siteEl   = document.getElementById('turnstile_site_key_input');
    const secretEl = document.getElementById('turnstile_secret_key_input');
    const hapusBtn = document.getElementById('turnstile_hapus_btn');
    if (hapusBtn && siteEl && secretEl && (siteEl.value || secretEl.value)) {
        hapusBtn.classList.remove('hidden');
    }
})();

async function _doSaveTurnstileKeys(siteKey, secretKey) {
    const siteEl  = document.getElementById('turnstile_site_key_input');
    const saveBtn = document.getElementById('turnstile_save_btn');

    saveBtn.disabled = true;
    saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan...';

    try {
        const body = new URLSearchParams({
            _token              : window.csrfToken,
            turnstile_site_key  : siteKey,
            turnstile_secret_key: secretKey,
        });

        const res = await fetch('{{ route('settings.update') }}', {
            method : 'POST',
            headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Content-Type': 'application/x-www-form-urlencoded' },
            body   : body.toString(),
        });

        if (res.ok) {
            showToast('success', 'Konfigurasi Turnstile berhasil disimpan.');
            document.getElementById('turnstile_site_key_input').value   = siteKey;
            document.getElementById('turnstile_secret_key_input').value = secretKey;
            const hapusBtn = document.getElementById('turnstile_hapus_btn');
            if (hapusBtn) hapusBtn.classList.toggle('hidden', !siteKey && !secretKey);
            const active = !!(siteKey && secretKey);
            document.getElementById('turnstile_status_badge').outerHTML = active
                ? '<span id="turnstile_status_badge" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-green-700 bg-green-100 rounded-full"><i class="fas fa-circle-check"></i> Aktif</span>'
                : '<span id="turnstile_status_badge" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-amber-700 bg-amber-100 rounded-full"><i class="fas fa-circle-exclamation"></i> Tidak Aktif (captcha matematika)</span>';
        } else {
            showToast('error', 'Gagal menyimpan. Status: ' + res.status);
        }
    } catch (err) {
        showToast('error', 'Gagal menyimpan: ' + err.message);
    } finally {
        saveBtn.disabled = false;
        saveBtn.className = 'inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors';
        saveBtn.innerHTML = '<i class="fas fa-save"></i> Simpan Konfigurasi Turnstile';
    }
}

function saveTurnstileKeys(site, secret) {
    if (site === '' && secret === '') {
        confirmDialog('Hapus konfigurasi Turnstile dan kembali ke captcha matematika?', function() {
            _doSaveTurnstileKeys('', '');
        }, 'Ya, Hapus');
        return;
    }
    const siteEl   = document.getElementById('turnstile_site_key_input');
    const secretEl = document.getElementById('turnstile_secret_key_input');
    _doSaveTurnstileKeys(siteEl.value.trim(), secretEl.value.trim());
}
</script>
@endpush
