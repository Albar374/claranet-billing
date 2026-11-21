@extends('layouts.app')
@section('title', 'Backup Database')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-database mr-1"></i> Backup Database</span>
@endsection

@section('content')
<div class="space-y-6 max-w-4xl">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Backup Database</h1>
        <p class="text-gray-500 text-sm mt-1">Unduh seluruh isi database setiap perusahaan dalam format SQL</p>
    </div>

    <div class="bg-yellow-50 border border-yellow-200 rounded-lg px-4 py-3 text-sm text-yellow-800 flex items-start gap-2">
        <i class="fas fa-triangle-exclamation mt-0.5"></i>
        <span>
            File backup tidak termasuk tabel sistem Laravel (<span class="font-mono text-[12px]">cache</span>, <span class="font-mono text-[12px]">sessions</span>, <span class="font-mono text-[12px]">jobs</span>).
            Simpan di tempat aman — file ini berisi seluruh data pelanggan, invoice, dan konfigurasi sistem.
        </span>
    </div>

    @forelse($companies as $c)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
        <div class="flex items-start justify-between gap-4 flex-wrap">
            <div class="flex items-start gap-4">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center flex-shrink-0"
                     style="background-color:{{ $c['key'] === 'a' ? '#dbeafe' : '#fce7f3' }}">
                    <i class="fas fa-database text-xl"
                       style="color:{{ $c['key'] === 'a' ? '#2563eb' : '#db2777' }}"></i>
                </div>
                <div>
                    <h2 class="font-semibold text-gray-800 flex items-center gap-2">
                        {{ $c['name'] }}
                        <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full"
                              style="background-color:{{ $c['key'] === 'a' ? '#dbeafe' : '#fce7f3' }};color:{{ $c['key'] === 'a' ? '#1e3a8a' : '#9d174d' }}">
                            Perusahaan {{ strtoupper($c['key']) }}
                        </span>
                        @if($c['reachable'])
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-green-50 text-green-700"><i class="fas fa-circle text-[6px] mr-1"></i>Terhubung</span>
                        @else
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-red-50 text-red-700"><i class="fas fa-circle text-[6px] mr-1"></i>Tidak Terhubung</span>
                        @endif
                    </h2>
                    <p class="text-xs text-gray-500 mt-0.5">Koneksi Laravel: <span class="font-mono">{{ $c['connection'] }}</span></p>
                </div>
            </div>

            @if($c['reachable'])
            <a href="{{ route('backup.download', ['company' => $c['key']]) }}"
               style="background-color:{{ $c['key'] === 'a' ? '#2563eb' : '#db2777' }};color:#fff;"
               class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-semibold rounded-xl hover:opacity-90 transition-opacity">
                <i class="fas fa-download"></i> Download Backup
            </a>
            @else
            <button disabled
                    class="inline-flex items-center gap-2 px-5 py-2.5 bg-gray-200 text-gray-400 text-sm font-medium rounded-xl cursor-not-allowed">
                <i class="fas fa-ban"></i> Tidak Tersedia
            </button>
            @endif
        </div>

        <div class="border-t border-gray-100 mt-4 pt-4 grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
            <div class="bg-gray-50 rounded-lg px-3 py-2.5">
                <div class="text-[10px] uppercase tracking-wide text-gray-400 mb-0.5">Database</div>
                <div class="font-mono font-semibold text-gray-700 text-xs truncate">{{ $c['database'] ?: '—' }}</div>
            </div>
            <div class="bg-gray-50 rounded-lg px-3 py-2.5">
                <div class="text-[10px] uppercase tracking-wide text-gray-400 mb-0.5">Host</div>
                <div class="font-mono font-semibold text-gray-700 text-xs truncate">{{ $c['host'] ?: '—' }}{{ $c['port'] ? ':'.$c['port'] : '' }}</div>
            </div>
            <div class="bg-gray-50 rounded-lg px-3 py-2.5">
                <div class="text-[10px] uppercase tracking-wide text-gray-400 mb-0.5">Total Tabel</div>
                <div class="font-semibold text-gray-700">{{ $c['tables'] !== null ? $c['tables'] : '—' }}</div>
            </div>
            <div class="bg-gray-50 rounded-lg px-3 py-2.5">
                <div class="text-[10px] uppercase tracking-wide text-gray-400 mb-0.5">Waktu Server</div>
                <div class="font-semibold text-gray-700 text-xs">{{ now()->format('d M Y H:i') }}</div>
            </div>
        </div>
    </div>
    @empty
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-10 text-center">
        <i class="fas fa-lock text-gray-300 text-3xl mb-2"></i>
        <p class="text-gray-500">Tidak ada perusahaan yang dapat di-backup dengan akun Anda.</p>
    </div>
    @endforelse

</div>
@endsection
