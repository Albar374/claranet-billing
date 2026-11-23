@extends('layouts.app')
@section('title', 'Setting Android')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 py-6 space-y-6">

    {{-- Header --}}
    <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center">
            <i class="fas fa-mobile-screen-button text-indigo-600"></i>
        </div>
        <div>
            <h1 class="text-lg font-bold text-gray-800">Setting Android</h1>
            <p class="text-xs text-gray-500">Kelola aplikasi mobile pelanggan, data perangkat, dan pembaruan APK</p>
        </div>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-9 h-9 rounded-lg bg-blue-50 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-mobile-alt text-blue-500 text-sm"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-gray-800">{{ $stats['total'] }}</p>
                <p class="text-xs text-gray-500">Total Perangkat</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-9 h-9 rounded-lg bg-green-50 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-circle-check text-green-500 text-sm"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-gray-800">{{ $stats['active_30d'] }}</p>
                <p class="text-xs text-gray-500">Aktif 30 Hari</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-9 h-9 rounded-lg bg-purple-50 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-location-dot text-purple-500 text-sm"></i>
            </div>
            <div>
                <p class="text-2xl font-bold text-gray-800">{{ $stats['with_location'] }}</p>
                <p class="text-xs text-gray-500">Ada Lokasi</p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <div class="w-9 h-9 rounded-lg bg-orange-50 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-code-branch text-orange-500 text-sm"></i>
            </div>
            <div class="min-w-0">
                @if($stats['versions']->count())
                <p class="text-2xl font-bold text-gray-800">v{{ $stats['versions']->first() }}</p>
                @else
                <p class="text-2xl font-bold text-gray-400">—</p>
                @endif
                <p class="text-xs text-gray-500">Versi Terbaru Aktif</p>
            </div>
        </div>
    </div>

    {{-- ── Pembaruan Aplikasi Android ──────────────────────────────────────── --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
        <div class="flex items-center gap-3 mb-5">
            <div class="w-9 h-9 rounded-xl bg-green-50 flex items-center justify-center">
                <i class="fas fa-mobile-alt text-green-600 text-sm"></i>
            </div>
            <div>
                <h3 class="font-semibold text-gray-800">Pembaruan Aplikasi Android</h3>
                <p class="text-xs text-gray-500">Kelola versi APK aplikasi pelanggan lama (MyPandawa)</p>
            </div>
        </div>

        <form action="{{ route('settings.update') }}" method="POST">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Versi Terbaru <span class="text-gray-400">(contoh: 1.2.0)</span></label>
                    <input type="text" name="app_latest_version" value="{{ setting('app_latest_version','1.0.0') }}"
                           placeholder="1.0.0" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Kode Versi Terbaru <span class="text-gray-400">(angka bulat)</span></label>
                    <input type="number" min="0" name="app_latest_version_code" value="{{ setting('app_latest_version_code','0') }}"
                           placeholder="1" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Kode Versi Minimum <span class="text-gray-400">(di bawah ini = paksa update)</span></label>
                    <input type="number" min="0" name="app_min_version_code" value="{{ setting('app_min_version_code','0') }}"
                           placeholder="0 = tidak ada paksa update" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">URL APK Eksternal <span class="text-gray-400">(kosongkan jika upload di bawah)</span></label>
                    <input type="text" name="app_apk_url" value="{{ setting('app_apk_url','') }}"
                           placeholder="https://..." class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan Rilis</label>
                    <textarea name="app_release_notes" rows="3" placeholder="Apa yang baru di versi ini..."
                              class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ setting('app_release_notes','') }}</textarea>
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="px-5 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                    <i class="fas fa-save mr-1.5"></i> Simpan Info Versi
                </button>
            </div>
        </form>

        <hr class="my-5 border-gray-100">

        <div>
            <p class="text-sm font-medium text-gray-700 mb-3">Upload File APK ke Server</p>
            @php
                $apkPath = setting('app_apk_url','');
                $apkDisplayUrl = $apkPath
                    ? (str_starts_with($apkPath,'http') ? $apkPath : asset('storage/'.$apkPath))
                    : '';
            @endphp
            @if($apkPath)
            <div class="flex items-center gap-3 p-3 bg-green-50 border border-green-200 rounded-lg mb-3">
                <i class="fas fa-android text-green-600"></i>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-green-800">APK tersedia</p>
                    <a href="{{ $apkDisplayUrl }}" target="_blank" class="text-xs text-green-600 hover:underline truncate block">{{ $apkDisplayUrl }}</a>
                </div>
                <form action="{{ route('settings.app-apk.delete') }}" method="POST"
                      onsubmit="return confirm('Hapus APK?')">
                    @csrf
                    <input type="hidden" name="_method" value="DELETE">
                    <button type="submit" class="text-red-500 hover:text-red-700 text-sm px-2 py-1 rounded hover:bg-red-50 transition-colors">
                        <i class="fas fa-trash"></i> Hapus
                    </button>
                </form>
            </div>
            @endif

            <form id="apk-upload-form" action="{{ route('settings.app-apk.upload') }}" method="POST" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <div class="flex items-center gap-3">
                    <label class="flex-1 flex items-center gap-2 cursor-pointer border-2 border-dashed border-gray-200 rounded-lg px-4 py-3 hover:border-blue-400 transition-colors">
                        <i class="fas fa-upload text-gray-400"></i>
                        <span id="apk-label" class="text-sm text-gray-500">Pilih file .apk (maks. 100 MB)</span>
                        <input type="file" name="app_apk" accept=".apk" class="hidden" id="apk-file-input" onchange="onApkFileSelected(this)">
                    </label>
                    <button id="apk-upload-btn" type="button" disabled onclick="startApkUpload()"
                            class="px-4 py-3 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap">
                        <i class="fas fa-cloud-upload-alt mr-1"></i> Upload
                    </button>
                </div>
                <div id="apk-progress-wrap" class="hidden">
                    <div class="flex items-center justify-between mb-1">
                        <span id="apk-progress-label" class="text-xs font-medium text-gray-600">Mengunggah...</span>
                        <span id="apk-progress-pct" class="text-xs font-bold text-green-700">0%</span>
                    </div>
                    <div class="w-full bg-gray-100 rounded-full h-3 overflow-hidden">
                        <div id="apk-progress-bar" class="h-3 rounded-full bg-green-500 transition-all duration-150" style="width:0%"></div>
                    </div>
                    <p id="apk-progress-size" class="text-xs text-gray-400 mt-1"></p>
                </div>
                <div id="apk-upload-result" class="hidden"></div>
            </form>
            <p class="text-xs text-gray-400 mt-2"><i class="fas fa-info-circle mr-1"></i>Setelah upload, URL APK otomatis diperbarui. Pelanggan akan mendapat notifikasi update saat membuka aplikasi.</p>
        </div>
    </div>

    {{-- ── Aplikasi Pelanggan (baru, native) ─────────────────────────────────
         Terpisah dari APK lama di atas: dibaca /api/pelanggan/app-version?app=pelanggan
         dan diutamakan oleh /aplikasi/unduh. Kode versi 0 = tidak menawarkan pembaruan. --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
        <div class="flex items-center gap-3 mb-5">
            <div class="w-9 h-9 rounded-xl bg-purple-50 flex items-center justify-center">
                <i class="fas fa-mobile-screen-button text-purple-600 text-sm"></i>
            </div>
            <div>
                <h3 class="font-semibold text-gray-800">Aplikasi Pelanggan (baru)</h3>
                <p class="text-xs text-gray-500">APK aplikasi pelanggan native — terpisah dari APK aplikasi lama di atas</p>
            </div>
        </div>

        <form action="{{ route('settings.update') }}" method="POST">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Versi Terbaru <span class="text-gray-400">(contoh: 1.0.0)</span></label>
                    <input type="text" name="customer_app_version" value="{{ setting('customer_app_version','') }}"
                           placeholder="1.0.0" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Kode Versi Terbaru <span class="text-gray-400">(0 = tidak ada pembaruan)</span></label>
                    <input type="number" min="0" name="customer_app_version_code" value="{{ setting('customer_app_version_code','0') }}"
                           placeholder="0" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Kode Versi Minimum <span class="text-gray-400">(di bawah ini = paksa update)</span></label>
                    <input type="number" min="0" name="customer_app_min_version_code" value="{{ setting('customer_app_min_version_code','0') }}"
                           placeholder="0 = tidak ada paksa update" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">URL APK Eksternal <span class="text-gray-400">(kosongkan jika upload di bawah)</span></label>
                    <input type="text" name="customer_app_apk_url" value="{{ setting('customer_app_apk_url','') }}"
                           placeholder="https://..." class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Catatan Rilis</label>
                    <textarea name="customer_app_notes" rows="3" placeholder="Apa yang baru di versi ini..."
                              class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ setting('customer_app_notes','') }}</textarea>
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="px-5 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                    <i class="fas fa-save mr-1.5"></i> Simpan Info Versi
                </button>
            </div>
        </form>

        <hr class="my-5 border-gray-100">

        <div>
            <p class="text-sm font-medium text-gray-700 mb-3">Upload File APK ke Server <span class="text-xs text-gray-400">(disimpan sebagai apk/pelanggan.apk)</span></p>
            @php
                $newApkPath = setting('customer_app_apk_url','');
                $newApkDisplayUrl = $newApkPath
                    ? (str_starts_with($newApkPath,'http') ? $newApkPath : asset('storage/'.$newApkPath))
                    : '';
            @endphp
            @if($newApkPath)
            <div class="flex items-center gap-3 p-3 bg-green-50 border border-green-200 rounded-lg mb-3">
                <i class="fas fa-android text-green-600"></i>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-green-800">APK tersedia</p>
                    <a href="{{ $newApkDisplayUrl }}" target="_blank" class="text-xs text-green-600 hover:underline truncate block">{{ $newApkDisplayUrl }}</a>
                </div>
                <form action="{{ route('settings.customer-app-apk.delete') }}" method="POST"
                      onsubmit="return confirm('Hapus APK aplikasi pelanggan?')">
                    @csrf
                    <input type="hidden" name="_method" value="DELETE">
                    <button type="submit" class="text-red-500 hover:text-red-700 text-sm px-2 py-1 rounded hover:bg-red-50 transition-colors">
                        <i class="fas fa-trash"></i> Hapus
                    </button>
                </form>
            </div>
            @endif

            <form action="{{ route('settings.customer-app-apk.upload') }}" method="POST" enctype="multipart/form-data"
                  class="flex items-center gap-3" onsubmit="var b=this.querySelector('button[type=submit]'); b.disabled=true; b.textContent='Mengunggah...';">
                @csrf
                <label class="flex-1 flex items-center gap-2 cursor-pointer border-2 border-dashed border-gray-200 rounded-lg px-4 py-3 hover:border-blue-400 transition-colors">
                    <i class="fas fa-upload text-gray-400"></i>
                    <span class="text-sm text-gray-500" data-label>Pilih file .apk (maks. 100 MB)</span>
                    <input type="file" name="customer_app_apk" accept=".apk" class="hidden" required
                           onchange="this.parentElement.querySelector('[data-label]').textContent = this.files[0] ? this.files[0].name : 'Pilih file .apk (maks. 100 MB)'">
                </label>
                <button type="submit" class="px-4 py-3 bg-green-600 text-white text-sm font-medium rounded-lg hover:bg-green-700 transition-colors whitespace-nowrap">
                    <i class="fas fa-cloud-upload-alt mr-1"></i> Upload
                </button>
            </form>
            <p class="text-xs text-gray-400 mt-2"><i class="fas fa-info-circle mr-1"></i>Isi juga Kode Versi Terbaru (versionCode APK) agar aplikasi menawarkan pembaruan. Halaman /aplikasi/unduh memakai APK ini bila ada, selain itu APK lama.</p>
        </div>
    </div>

    {{-- ── Data Perangkat Pelanggan ─────────────────────────────────────────── --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 px-5 py-4 border-b border-gray-100">
            <div class="flex items-center gap-2">
                <i class="fas fa-tablet-screen-button text-indigo-500"></i>
                <h3 class="font-semibold text-gray-800 text-sm">Perangkat Terdaftar</h3>
                <span class="text-xs text-gray-400 bg-gray-100 px-2 py-0.5 rounded-full">{{ $devices->total() }} perangkat</span>
            </div>
            <form method="GET" class="flex items-center gap-2 flex-wrap">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Cari pelanggan / IP / perangkat..."
                       class="px-3 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-indigo-400 w-56">
                <select name="version" class="px-3 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-indigo-400 bg-white">
                    <option value="">Semua Versi</option>
                    @foreach($stats['versions'] as $v)
                    <option value="{{ $v }}" {{ request('version') == $v ? 'selected' : '' }}>v{{ $v }}</option>
                    @endforeach
                </select>
                <button type="submit" class="px-3 py-1.5 bg-indigo-600 text-white rounded-lg text-xs font-medium hover:bg-indigo-700">
                    <i class="fas fa-search mr-1"></i> Filter
                </button>
                @if(request()->hasAny(['search','version','platform']))
                <a href="{{ route('customer-android.index') }}" class="px-3 py-1.5 bg-gray-100 text-gray-600 rounded-lg text-xs hover:bg-gray-200">Reset</a>
                @endif
            </form>
        </div>

        {{-- Tabel desktop --}}
        <div class="hidden sm:block overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-3 text-left">Pelanggan</th>
                        <th class="px-4 py-3 text-left">Perangkat</th>
                        <th class="px-4 py-3 text-left">Android / App</th>
                        <th class="px-4 py-3 text-left">IP Address</th>
                        <th class="px-4 py-3 text-left">Lokasi</th>
                        <th class="px-4 py-3 text-left">Izin</th>
                        <th class="px-4 py-3 text-left">Login Terakhir</th>
                        <th class="px-4 py-3 text-left">Aktif Terakhir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($devices as $d)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-3">
                            @if($d->customer)
                            <div class="font-medium text-xs text-gray-800">{{ $d->customer->name }}</div>
                            <div class="text-gray-400 text-xs">{{ $d->customer->customer_id }}</div>
                            @else
                            <span class="text-gray-400 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <i class="fas fa-mobile-alt text-gray-400 text-xs"></i>
                                <div>
                                    <div class="text-xs font-medium text-gray-700">{{ $d->device_name ?: ($d->device_brand ? $d->device_brand.' '.$d->device_model : '—') }}</div>
                                    @if($d->device_model && $d->device_name)
                                    <div class="text-xs text-gray-400">{{ $d->device_brand }} · {{ $d->device_model }}</div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="text-xs text-gray-700">
                                @if($d->android_version)
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-green-50 text-green-700 rounded text-xs font-mono">
                                    <i class="fab fa-android text-[10px]"></i> {{ $d->android_version }}
                                </span>
                                @endif
                            </div>
                            <div class="mt-0.5">
                                @if($d->app_version)
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-indigo-50 text-indigo-700 rounded text-xs font-mono">
                                    v{{ $d->app_version }}@if($d->app_build)+{{ $d->app_build }}@endif
                                </span>
                                @else
                                <span class="text-gray-400 text-xs">—</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            @if($d->ip_address)
                            <span class="font-mono text-xs text-gray-700">{{ $d->ip_address }}</span>
                            @else
                            <span class="text-gray-400 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if($d->latitude && $d->longitude)
                            <a href="https://maps.google.com/?q={{ $d->latitude }},{{ $d->longitude }}" target="_blank"
                               class="inline-flex items-center gap-1 text-xs text-purple-600 hover:text-purple-800 hover:underline">
                                <i class="fas fa-location-dot text-[10px]"></i>
                                {{ number_format($d->latitude, 5) }}, {{ number_format($d->longitude, 5) }}
                            </a>
                            @else
                            <span class="text-gray-400 text-xs">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <span title="Kamera" class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-xs font-medium
                                    {{ $d->perm_camera ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-400' }}">
                                    <i class="fas fa-camera text-[10px]"></i>
                                    {{ $d->perm_camera ? 'Ya' : 'Tidak' }}
                                </span>
                                <span title="Galeri / File" class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-xs font-medium
                                    {{ $d->perm_storage ? 'bg-blue-50 text-blue-700' : 'bg-gray-100 text-gray-400' }}">
                                    <i class="fas fa-images text-[10px]"></i>
                                    {{ $d->perm_storage ? 'Ya' : 'Tidak' }}
                                </span>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500">
                            {{ $d->last_login_at ? $d->last_login_at->diffForHumans() : '—' }}
                        </td>
                        <td class="px-4 py-3">
                            @if($d->last_used_at)
                            @php $isActive = $d->last_used_at->gt(now()->subDays(7)); @endphp
                            <span class="inline-flex items-center gap-1 text-xs {{ $isActive ? 'text-green-600' : 'text-gray-400' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $isActive ? 'bg-green-500' : 'bg-gray-300' }}"></span>
                                {{ $d->last_used_at->diffForHumans() }}
                            </span>
                            @else
                            <span class="text-gray-400 text-xs">—</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-4 py-12 text-center text-gray-400 text-sm">Belum ada perangkat terdaftar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Kartu mobile --}}
        <div class="sm:hidden divide-y divide-gray-100">
            @forelse($devices as $d)
            <div class="p-4 space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-sm font-semibold text-gray-800">{{ $d->customer?->name ?? '—' }}</p>
                        <p class="text-xs text-gray-400">{{ $d->customer?->customer_id }}</p>
                    </div>
                    @if($d->last_used_at)
                    @php $isActive = $d->last_used_at->gt(now()->subDays(7)); @endphp
                    <span class="inline-flex items-center gap-1 text-xs px-2 py-0.5 rounded-full {{ $isActive ? 'bg-green-50 text-green-600' : 'bg-gray-100 text-gray-400' }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $isActive ? 'bg-green-500' : 'bg-gray-300' }}"></span>
                        {{ $d->last_used_at->diffForHumans() }}
                    </span>
                    @endif
                </div>
                <div class="flex flex-wrap gap-1.5">
                    @if($d->device_name)
                    <span class="text-xs bg-gray-100 text-gray-600 px-2 py-0.5 rounded"><i class="fas fa-mobile-alt mr-1 text-gray-400"></i>{{ $d->device_name }}</span>
                    @endif
                    @if($d->android_version)
                    <span class="text-xs bg-green-50 text-green-700 px-2 py-0.5 rounded font-mono"><i class="fab fa-android mr-1"></i>{{ $d->android_version }}</span>
                    @endif
                    @if($d->app_version)
                    <span class="text-xs bg-indigo-50 text-indigo-700 px-2 py-0.5 rounded font-mono">v{{ $d->app_version }}</span>
                    @endif
                    @if($d->ip_address)
                    <span class="text-xs bg-blue-50 text-blue-700 px-2 py-0.5 rounded font-mono">{{ $d->ip_address }}</span>
                    @endif
                    @if($d->latitude && $d->longitude)
                    <a href="https://maps.google.com/?q={{ $d->latitude }},{{ $d->longitude }}" target="_blank"
                       class="text-xs bg-purple-50 text-purple-700 px-2 py-0.5 rounded">
                        <i class="fas fa-location-dot mr-1"></i>Lihat Peta
                    </a>
                    @endif
                    <span class="text-xs px-2 py-0.5 rounded {{ $d->perm_camera ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-400' }}">
                        <i class="fas fa-camera mr-1"></i>Kamera: {{ $d->perm_camera ? 'Ya' : 'Tidak' }}
                    </span>
                    <span class="text-xs px-2 py-0.5 rounded {{ $d->perm_storage ? 'bg-blue-50 text-blue-700' : 'bg-gray-100 text-gray-400' }}">
                        <i class="fas fa-images mr-1"></i>Galeri: {{ $d->perm_storage ? 'Ya' : 'Tidak' }}
                    </span>
                </div>
            </div>
            @empty
            <div class="py-12 text-center text-gray-400 text-sm">Belum ada perangkat terdaftar.</div>
            @endforelse
        </div>

        {{-- Pagination --}}
        @if($devices->hasPages())
        <div class="px-5 py-4 border-t border-gray-100">
            {{ $devices->links() }}
        </div>
        @endif
    </div>

</div>

{{-- Script upload APK (sama seperti di settings) --}}
<script>
function onApkFileSelected(input) {
    if (!input.files.length) return;
    document.getElementById('apk-label').textContent = input.files[0].name;
    document.getElementById('apk-upload-btn').disabled = false;
    document.getElementById('apk-upload-result').classList.add('hidden');
    document.getElementById('apk-progress-wrap').classList.add('hidden');
    document.getElementById('apk-progress-bar').style.width = '0%';
}

function startApkUpload() {
    const form = document.getElementById('apk-upload-form');
    const input = document.getElementById('apk-file-input');
    if (!input.files.length) return;

    const btn = document.getElementById('apk-upload-btn');
    const wrap = document.getElementById('apk-progress-wrap');
    const bar = document.getElementById('apk-progress-bar');
    const pct = document.getElementById('apk-progress-pct');
    const lbl = document.getElementById('apk-progress-label');
    const sz = document.getElementById('apk-progress-size');
    const result = document.getElementById('apk-upload-result');

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Mengupload...';
    wrap.classList.remove('hidden');
    result.classList.add('hidden');
    bar.style.width = '0%';
    bar.className = 'h-3 rounded-full bg-green-500 transition-all duration-150';
    pct.textContent = '0%';
    pct.className = 'text-xs font-bold text-green-700';
    lbl.textContent = 'Mengunggah...';

    const xhr = new XMLHttpRequest();

    xhr.upload.addEventListener('progress', function(e) {
        if (!e.lengthComputable) return;
        const p = Math.round(e.loaded / e.total * 100);
        const sent = (e.loaded / 1024 / 1024).toFixed(1);
        const tot = (e.total / 1024 / 1024).toFixed(1);
        bar.style.width = p + '%';
        pct.textContent = p + '%';
        sz.textContent = sent + ' MB / ' + tot + ' MB';
        if (p === 100) {
            lbl.textContent = 'Memproses di server...';
            bar.className = 'h-3 rounded-full bg-blue-500 transition-all duration-150 animate-pulse';
            pct.className = 'text-xs font-bold text-blue-600';
        }
    });

    xhr.addEventListener('load', function() {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-cloud-upload-alt mr-1"></i> Upload';
        wrap.classList.add('hidden');
        result.classList.remove('hidden');
        if (xhr.status >= 200 && xhr.status < 400) {
            result.innerHTML = '<div class="flex items-center gap-2 p-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-700 font-medium"><i class="fas fa-check-circle text-green-500"></i> APK berhasil diupload. Halaman akan diperbarui...</div>';
            setTimeout(() => location.reload(), 1500);
        } else {
            let msg = 'Gagal mengupload APK.';
            try { const j = JSON.parse(xhr.responseText); msg = j.message || msg; } catch(e) {}
            result.innerHTML = '<div class="flex items-center gap-2 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700"><i class="fas fa-times-circle text-red-500"></i> ' + msg + '</div>';
        }
    });

    xhr.addEventListener('error', function() {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-cloud-upload-alt mr-1"></i> Upload';
        wrap.classList.add('hidden');
        result.classList.remove('hidden');
        result.innerHTML = '<div class="flex items-center gap-2 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700"><i class="fas fa-times-circle text-red-500"></i> Koneksi gagal. Periksa jaringan dan coba lagi.</div>';
    });

    xhr.open('POST', form.action);
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.send(new FormData(form));
}
</script>
@endsection
