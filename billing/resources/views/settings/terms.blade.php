@extends('layouts.app')
@section('title', 'Syarat & Ketentuan')
@section('breadcrumb')
<a href="{{ route('settings.index') }}" class="text-gray-400 hover:text-gray-600">Pengaturan</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Syarat &amp; Ketentuan</span>
@endsection

@section('content')
@php
    $steps = [
        ['badge' => 'Tanggal ' . $generateDay, 'title' => 'Invoice Dibuat',    'desc' => 'Sistem membuat tagihan periode berikutnya secara otomatis.',              'icon' => 'fa-file-invoice',   'color' => 'indigo'],
        ['badge' => 'Tanggal ' . $invoiceDate, 'title' => 'Tanggal Invoice',    'desc' => 'Tanggal resmi invoice tetap tanggal 1, sebagai awal periode berjalan.',    'icon' => 'fa-calendar-day',   'color' => 'blue'],
        ['badge' => 'Tanggal ' . $dueDate,     'title' => 'Jatuh Tempo',        'desc' => 'Batas akhir pembayaran tagihan sebelum masa tenggang berjalan.',           'icon' => 'fa-hourglass-half', 'color' => 'amber'],
        ['badge' => $graceDays . ' Hari',      'title' => 'Masa Tenggang',      'desc' => 'Toleransi keterlambatan ' . $graceDays . ' hari setelah jatuh tempo.',     'icon' => 'fa-clock',          'color' => 'orange'],
        ['badge' => 'Tanggal ' . $isolirDate,  'title' => 'Isolir Layanan',     'desc' => 'Jika belum dibayar, layanan internet diputus (isolir) secara otomatis.',    'icon' => 'fa-ban',            'color' => 'red'],
    ];
    $cmap = [
        'indigo' => ['bg' => 'bg-indigo-500', 'soft' => 'bg-indigo-50 text-indigo-700 border-indigo-200', 'ring' => 'ring-indigo-100'],
        'blue'   => ['bg' => 'bg-blue-500',   'soft' => 'bg-blue-50 text-blue-700 border-blue-200',       'ring' => 'ring-blue-100'],
        'amber'  => ['bg' => 'bg-amber-500',  'soft' => 'bg-amber-50 text-amber-700 border-amber-200',    'ring' => 'ring-amber-100'],
        'orange' => ['bg' => 'bg-orange-500', 'soft' => 'bg-orange-50 text-orange-700 border-orange-200', 'ring' => 'ring-orange-100'],
        'red'    => ['bg' => 'bg-red-500',    'soft' => 'bg-red-50 text-red-700 border-red-200',          'ring' => 'ring-red-100'],
    ];
@endphp

<div class="max-w-4xl mx-auto space-y-6">

    {{-- Hero --}}
    <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-blue-600 via-indigo-600 to-purple-600 text-white shadow-lg">
        <div class="absolute inset-0 opacity-10" style="background-image: radial-gradient(circle at 20% 20%, #fff 2px, transparent 2px); background-size: 28px 28px;"></div>
        <div class="relative px-6 py-8 md:px-10 md:py-10">
            <div class="flex items-center gap-3 mb-2">
                <div class="w-12 h-12 rounded-xl bg-white/15 backdrop-blur flex items-center justify-center">
                    <i class="fas fa-file-contract text-2xl"></i>
                </div>
                <div>
                    <h1 class="text-2xl md:text-3xl font-bold leading-tight">Syarat &amp; Ketentuan Layanan</h1>
                    <p class="text-white/80 text-sm">Alur kerja sistem billing &amp; kebijakan layanan</p>
                </div>
            </div>
            <p class="text-white/90 text-sm md:text-base max-w-2xl mt-3">
                Dokumen ini menjelaskan siklus penagihan, masa tenggang, isolir, serta kebijakan
                penonaktifan sementara dan pengaktifan kembali pelanggan.
            </p>
        </div>
    </div>

    {{-- Siklus penagihan --}}
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 md:p-8">
        <div class="flex items-center gap-2 mb-6">
            <i class="fas fa-timeline text-blue-600"></i>
            <h2 class="text-lg font-bold text-gray-800">Alur Siklus Penagihan</h2>
        </div>

        <div class="relative">
            {{-- rail --}}
            <div class="absolute left-5 top-3 bottom-3 w-0.5 bg-gray-100"></div>

            <div class="space-y-5">
                @foreach ($steps as $i => $s)
                    @php $c = $cmap[$s['color']]; @endphp
                    <div class="relative flex items-start gap-4">
                        <div class="relative z-10 w-10 h-10 rounded-full {{ $c['bg'] }} text-white flex items-center justify-center shadow ring-4 {{ $c['ring'] }} shrink-0">
                            <i class="fas {{ $s['icon'] }}"></i>
                        </div>
                        <div class="flex-1 min-w-0 pb-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="font-semibold text-gray-800">{{ $s['title'] }}</h3>
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full border {{ $c['soft'] }}">{{ $s['badge'] }}</span>
                            </div>
                            <p class="text-sm text-gray-500 mt-0.5">{{ $s['desc'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="mt-6 flex items-start gap-2 text-xs text-gray-500 bg-gray-50 border border-gray-100 rounded-xl p-3">
            <i class="fas fa-circle-info mt-0.5 text-gray-400"></i>
            <span>Contoh: tagihan bulan Juli dibuat tanggal {{ $generateDay }} Juni, tertanggal 1 Juli,
                jatuh tempo 5 Juli, dan bila belum dibayar hingga masa tenggang berakhir, layanan diisolir pada tanggal {{ $isolirDate }} Juli.</span>
        </div>
    </div>

    {{-- Kebijakan --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

        {{-- Off sementara --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
            <div class="w-11 h-11 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center mb-3">
                <i class="fas fa-power-off text-lg"></i>
            </div>
            <h3 class="font-bold text-gray-800 mb-1">Penonaktifan Sementara (Off Sementara)</h3>
            <p class="text-sm text-gray-500 mb-3">Layanan dihentikan sementara atas kehendak pelanggan.</p>
            <ul class="space-y-2 text-sm">
                <li class="flex items-start gap-2">
                    <i class="fas fa-check-circle text-emerald-500 mt-0.5"></i>
                    <span class="text-gray-700">Permintaan off sementara <b>harus dari pelanggan langsung</b>.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="fas fa-xmark-circle text-red-500 mt-0.5"></i>
                    <span class="text-gray-700"><b>Tidak boleh</b> atas permintaan reseller/mitra.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="fas fa-plug-circle-xmark text-purple-500 mt-0.5"></i>
                    <span class="text-gray-700">Selama off sementara, layanan internet dinonaktifkan.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="fas fa-hourglass-start text-blue-500 mt-0.5"></i>
                    <span class="text-gray-700">Pengajuan off sementara <b>minimal sebelum tagihan keluar</b> (tanggal {{ $generateDay }}).</span>
                </li>
            </ul>
        </div>

        {{-- Aktivasi kembali --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
            <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center mb-3">
                <i class="fas fa-rotate-right text-lg"></i>
            </div>
            <h3 class="font-bold text-gray-800 mb-1">Pengaktifan Kembali</h3>
            <p class="text-sm text-gray-500 mb-3">Syarat mengaktifkan kembali pelanggan yang non-aktif.</p>
            <ul class="space-y-2 text-sm">
                <li class="flex items-start gap-2">
                    <i class="fas fa-money-bill-wave text-emerald-500 mt-0.5"></i>
                    <span class="text-gray-700">Wajib <b>melunasi tunggakan bulan sebelumnya</b> terlebih dahulu.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="fas fa-scale-balanced text-blue-500 mt-0.5"></i>
                    <span class="text-gray-700">Tagihan bulan berjalan dihitung <b>prorata (prorate)</b> sesuai sisa hari pemakaian.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="fas fa-bolt text-amber-500 mt-0.5"></i>
                    <span class="text-gray-700">Layanan aktif kembali setelah pembayaran dikonfirmasi.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="fas fa-ban text-red-500 mt-0.5"></i>
                    <span class="text-gray-700">Jika saat diaktifkan kembali <b>masih ada tagihan yang jatuh tempo</b>, internet tetap <b>terisolir</b> sampai tunggakan dilunasi.</span>
                </li>
            </ul>
        </div>

        {{-- Off permanen --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
            <div class="w-11 h-11 rounded-xl bg-gray-100 text-gray-600 flex items-center justify-center mb-3">
                <i class="fas fa-user-slash text-lg"></i>
            </div>
            <h3 class="font-bold text-gray-800 mb-1">Penonaktifan Permanen (Off Permanen)</h3>
            <p class="text-sm text-gray-500 mb-3">Pelanggan berhenti berlangganan secara permanen.</p>
            <ul class="space-y-2 text-sm">
                <li class="flex items-start gap-2">
                    <i class="fas fa-database text-blue-500 mt-0.5"></i>
                    <span class="text-gray-700">Data pelanggan off permanen <b>tidak dihapus</b> dari sistem.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="fas fa-user-check text-emerald-500 mt-0.5"></i>
                    <span class="text-gray-700">Penghapusan data hanya atas <b>permintaan pelanggan langsung</b>.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="fas fa-id-card text-amber-500 mt-0.5"></i>
                    <span class="text-gray-700">Wajib melalui <b>verifikasi data yang valid</b> sebelum data dihapus.</span>
                </li>
            </ul>
        </div>

        {{-- Pencairan dana reseller --}}
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
            <div class="w-11 h-11 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center mb-3">
                <i class="fas fa-money-bill-transfer text-lg"></i>
            </div>
            <h3 class="font-bold text-gray-800 mb-1">Pencairan Dana Reseller</h3>
            <p class="text-sm text-gray-500 mb-3">Ketentuan penarikan saldo komisi mitra/reseller.</p>
            <ul class="space-y-2 text-sm">
                <li class="flex items-start gap-2">
                    <i class="fas fa-hand-holding-dollar text-teal-500 mt-0.5"></i>
                    <span class="text-gray-700">Pengajuan pencairan hanya <b>1 permintaan dalam satu waktu</b>.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="fas fa-list-check text-blue-500 mt-0.5"></i>
                    <span class="text-gray-700">Pengajuan baru menunggu <b>proses pencairan sebelumnya selesai</b> dulu.</span>
                </li>
                <li class="flex items-start gap-2">
                    <i class="fas fa-clock text-amber-500 mt-0.5"></i>
                    <span class="text-gray-700">Proses pencairan dilakukan <b>maksimal 1×24 jam kerja</b>.</span>
                </li>
            </ul>
        </div>
    </div>

    {{-- Callout penting --}}
    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 flex items-start gap-3">
        <div class="w-9 h-9 rounded-lg bg-amber-400/20 text-amber-600 flex items-center justify-center shrink-0">
            <i class="fas fa-triangle-exclamation"></i>
        </div>
        <div class="text-sm text-amber-800">
            <p class="font-semibold mb-0.5">Catatan Penting</p>
            <p>Prorata hanya berlaku untuk tagihan bulan berjalan saat pengaktifan kembali. Tunggakan bulan-bulan sebelumnya
               tetap ditagih penuh dan wajib dilunasi sebelum layanan diaktifkan.</p>
        </div>
    </div>

    <p class="text-center text-xs text-gray-400">
        Ketentuan dapat berubah sewaktu-waktu mengikuti kebijakan sistem &amp; pengaturan jadwal billing.
    </p>
</div>
@endsection
