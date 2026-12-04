@extends('layouts.app')
@section('title', 'Audit & Anti-Kecurangan')
@section('breadcrumb')
<span class="text-gray-400">Laporan</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Audit & Anti-Kecurangan</span>
@endsection

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $S = \App\Support\Features\Audit\AuditFinding::class;
@endphp
<div class="space-y-5" x-data="{ showSettings: false }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Audit & Anti-Kecurangan</h1>
            <p class="text-gray-500 text-sm mt-1">Temuan otomatis: diskon besar, pembatalan, tunai tidak wajar, setoran kurang, invoice hilang, paket diturunkan, referensi ganda</p>
        </div>
        <div class="flex items-center gap-2">
            @if($ready)
            <a href="{{ route('audit-findings.export', request()->query()) }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
                <i class="fas fa-file-csv"></i> Ekspor CSV
            </a>
            <a href="{{ route('audit-findings.export-excel', request()->query()) }}"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
                <i class="fas fa-file-excel text-green-600"></i> Ekspor Excel
            </a>
            @endif
            @if($canEdit)
            @if($ready && $enabled)
            <form method="POST" action="{{ route('audit-findings.scan') }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl transition-colors">
                    <i class="fas fa-magnifying-glass-chart"></i> Pindai sekarang
                </button>
            </form>
            @endif
            <button type="button" @click="showSettings = !showSettings"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl transition-colors">
                <i class="fas fa-gear"></i> Pengaturan
            </button>
            @endif
        </div>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
    </div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ $errors->first() }}</div>
    @endif

    @if(!$enabled)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-power-off mr-1"></i> Fitur Audit & Anti-Kecurangan sedang <b>nonaktif</b> — pemindaian otomatis & notifikasi tidak berjalan. Temuan lama tetap bisa dilihat.
    </div>
    @endif

    {{-- Pengaturan --}}
    @if($canEdit)
    <form x-show="showSettings" x-cloak method="POST" action="{{ route('audit-findings.settings.update') }}"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-5 text-sm">
        @csrf @method('PUT')
        @php $s = $settings; $inp = 'mt-1 w-full border border-gray-200 rounded-lg px-3 py-2'; @endphp
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="space-y-3">
                <h4 class="font-semibold text-gray-700">Umum</h4>
                <label class="flex items-center gap-2"><input type="checkbox" name="audit_enabled" value="1" class="rounded" @checked($s['audit_enabled'])> Aktifkan Audit & Anti-Kecurangan</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="audit_notify_staff" value="1" class="rounded" @checked($s['audit_notify_staff'])> Notifikasi lonceng ke Administrator / pemegang izin Audit</label>
                <label class="block"><span class="text-gray-600">Nomor WA owner (ringkasan harian, pisah koma)</span>
                    <input type="text" name="audit_wa_numbers" value="{{ $s['audit_wa_numbers'] }}" placeholder="0812xxxx, 0813xxxx" class="{{ $inp }}"></label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block"><span class="text-gray-600">Jam ringkasan WA</span>
                        <input type="time" name="audit_wa_digest_time" value="{{ $s['audit_wa_digest_time'] }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Jendela log (jam)</span>
                        <input type="number" name="audit_lookback_hours" min="1" max="720" value="{{ (int) $s['audit_lookback_hours'] }}" class="{{ $inp }}"></label>
                </div>
                <p class="text-xs text-gray-500">Pemindaian tiap jam di kedua perusahaan. Ringkasan WA dikirim sekali sehari (bukan per temuan) berisi temuan baru yang belum ditinjau.</p>
            </div>

            <div class="space-y-3">
                <h4 class="font-semibold text-gray-700">Diskon, pembatalan & paket</h4>
                <label class="flex items-center gap-2"><input type="checkbox" name="audit_rule_discount" value="1" class="rounded" @checked($s['audit_rule_discount'])> (a) Diskon manual pelanggan / invoice besar</label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block"><span class="text-gray-600">Batas diskon (%)</span>
                        <input type="number" step="0.1" name="audit_discount_percent" min="0" max="100" value="{{ $s['audit_discount_percent'] }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">atau batas (Rp)</span>
                        <input type="number" name="audit_discount_amount" min="0" value="{{ (int) $s['audit_discount_amount'] }}" class="{{ $inp }}"></label>
                </div>
                <label class="flex items-center gap-2"><input type="checkbox" name="audit_rule_cancel" value="1" class="rounded" @checked($s['audit_rule_cancel'])> (b) Invoice dihapus/dibatalkan, pembayaran dibatalkan/dihapus/dikurangi</label>
                <label class="block"><span class="text-gray-600">Minimal nominal (Rp, 0 = semua)</span>
                    <input type="number" name="audit_cancel_min_amount" min="0" value="{{ (int) $s['audit_cancel_min_amount'] }}" class="{{ $inp }}"></label>
                <label class="flex items-center gap-2"><input type="checkbox" name="audit_rule_package" value="1" class="rounded" @checked($s['audit_rule_package'])> (f) Harga paket diturunkan / paket pelanggan diturunkan tanpa pengajuan</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="audit_rule_duplicate_ref" value="1" class="rounded" @checked($s['audit_rule_duplicate_ref'])> (g) Referensi transaksi gateway dipakai ganda</label>
                <label class="block"><span class="text-gray-600">Jendela referensi ganda (hari)</span>
                    <input type="number" name="audit_duplicate_days" min="1" max="365" value="{{ (int) $s['audit_duplicate_days'] }}" class="{{ $inp }}"></label>
            </div>

            <div class="space-y-3">
                <h4 class="font-semibold text-gray-700">Tunai, setoran & invoice</h4>
                <label class="flex items-center gap-2"><input type="checkbox" name="audit_rule_cash" value="1" class="rounded" @checked($s['audit_rule_cash'])> (c) Tunai per user tidak wajar / di luar jam kerja</label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block"><span class="text-gray-600">Kelipatan rata-rata</span>
                        <input type="number" step="0.1" name="audit_cash_multiplier" min="1" max="100" value="{{ $s['audit_cash_multiplier'] }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Minimal harian (Rp)</span>
                        <input type="number" name="audit_cash_min_amount" min="0" value="{{ (int) $s['audit_cash_min_amount'] }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Jam kerja mulai</span>
                        <input type="time" name="audit_work_start" value="{{ $s['audit_work_start'] }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Jam kerja selesai</span>
                        <input type="time" name="audit_work_end" value="{{ $s['audit_work_end'] }}" class="{{ $inp }}"></label>
                </div>
                <label class="flex items-center gap-2"><input type="checkbox" name="audit_rule_deposit" value="1" class="rounded" @checked($s['audit_rule_deposit'])> (d) Setoran kolektor / mitra kurang</label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block"><span class="text-gray-600">Toleransi selisih (Rp)</span>
                        <input type="number" name="audit_deposit_tolerance" min="0" value="{{ (int) $s['audit_deposit_tolerance'] }}" class="{{ $inp }}"></label>
                    <label class="block"><span class="text-gray-600">Maks. hari belum setor</span>
                        <input type="number" name="audit_deposit_max_days" min="1" max="60" value="{{ (int) $s['audit_deposit_max_days'] }}" class="{{ $inp }}"></label>
                </div>
                <label class="flex items-center gap-2"><input type="checkbox" name="audit_rule_missing_invoice" value="1" class="rounded" @checked($s['audit_rule_missing_invoice'])> (e) Pelanggan aktif tanpa invoice bulan ini</label>
                <label class="block"><span class="text-gray-600">Mulai dicek tanggal</span>
                    <input type="number" name="audit_missing_invoice_day" min="1" max="28" value="{{ (int) $s['audit_missing_invoice_day'] }}" class="{{ $inp }}"></label>
            </div>
        </div>
        <div class="flex justify-end">
            <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">Simpan</button>
        </div>
    </form>
    @endif

    @if(!$ready)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-14 text-center text-gray-500">
        <i class="fas fa-database text-3xl text-gray-300 mb-3"></i>
        <p>Tabel temuan audit belum tersedia. Jalankan migrasi terlebih dahulu.</p>
    </div>
    @else

    {{-- Kartu ringkasan --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500">Belum ditinjau</div>
            <div class="text-2xl font-bold text-amber-600">{{ (int) ($summary['status']['open'] ?? 0) }}</div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500">Tingkat tinggi (terbuka)</div>
            <div class="text-2xl font-bold text-red-600">{{ (int) ($summary['severity']['high'] ?? 0) }}</div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500">Nominal terbuka</div>
            <div class="text-lg font-bold text-gray-800">{{ $rp($summary['open_amount']) }}</div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500">Temuan hari ini</div>
            <div class="text-2xl font-bold text-gray-800">{{ (int) $summary['today'] }}</div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <div class="text-xs text-gray-500">Sudah ditinjau</div>
            <div class="text-2xl font-bold text-green-600">{{ (int) ($summary['status']['ok'] ?? 0) + (int) ($summary['status']['ditindaklanjuti'] ?? 0) }}</div>
        </div>
    </div>

    @if(!empty($summary['rules']))
    <div class="flex flex-wrap gap-2 text-xs">
        @foreach($summary['rules'] as $rule => $n)
        <a href="{{ route('audit-findings.index', ['status' => 'open', 'rule' => $rule]) }}" class="px-3 py-1.5 rounded-lg bg-amber-50 text-amber-800 hover:bg-amber-100 border border-amber-100">
            {{ $S::RULES[$rule] ?? $rule }} <b>{{ $n }}</b>
        </a>
        @endforeach
    </div>
    @endif

    {{-- Filter --}}
    <form method="GET" action="{{ route('audit-findings.index') }}" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 grid grid-cols-2 lg:grid-cols-7 gap-3 text-sm">
        <select name="status" class="border border-gray-200 rounded-lg px-3 py-2">
            @foreach($S::STATUSES as $k => $label)
            <option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $label }}</option>
            @endforeach
            <option value="all" @selected($filters['status'] === 'all')>Semua status</option>
        </select>
        <select name="severity" class="border border-gray-200 rounded-lg px-3 py-2">
            <option value="">Semua tingkat</option>
            @foreach($S::SEVERITIES as $k => $label)
            <option value="{{ $k }}" @selected($filters['severity'] === $k)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="rule" class="border border-gray-200 rounded-lg px-3 py-2">
            <option value="">Semua aturan</option>
            @foreach($S::RULES as $k => $label)
            <option value="{{ $k }}" @selected($filters['rule'] === $k)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="actor" class="border border-gray-200 rounded-lg px-3 py-2">
            <option value="">Semua pelaku</option>
            @foreach($actors as $id => $name)
            <option value="{{ $id }}" @selected($filters['actor'] === (string) $id)>{{ $name }}</option>
            @endforeach
        </select>
        <input type="date" name="from" value="{{ $filters['from'] }}" class="border border-gray-200 rounded-lg px-3 py-2" title="Dari tanggal">
        <input type="date" name="to" value="{{ $filters['to'] }}" class="border border-gray-200 rounded-lg px-3 py-2" title="Sampai tanggal">
        <div class="flex gap-2">
            <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Cari…" class="w-full border border-gray-200 rounded-lg px-3 py-2">
            <button type="submit" class="px-3 py-2 bg-gray-800 text-white rounded-lg"><i class="fas fa-filter"></i></button>
        </div>
    </form>

    {{-- Daftar temuan --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-5 py-2">Temuan</th>
                        <th class="text-left px-3 py-2">Tingkat</th>
                        <th class="text-left px-3 py-2">Pelaku</th>
                        <th class="text-right px-3 py-2">Nominal</th>
                        <th class="text-left px-3 py-2">Terdeteksi</th>
                        <th class="text-left px-3 py-2">Status</th>
                        <th class="text-right px-5 py-2">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($findings as $f)
                    <tr>
                        <td class="px-5 py-2.5">
                            <a href="{{ route('audit-findings.show', $f->id) }}" class="text-blue-600 hover:underline font-medium">{{ $f->title }}</a>
                            <div class="text-xs text-gray-400">{{ $f->ruleLabel() }}@if($f->subject_label) · {{ $f->subject_label }}@endif</div>
                        </td>
                        <td class="px-3 py-2.5"><span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $f->severityBadge() }}">{{ $f->severityLabel() }}</span></td>
                        <td class="px-3 py-2.5 text-gray-700">{{ $f->actor_name ?: '-' }}</td>
                        <td class="px-3 py-2.5 text-right font-mono">{{ $f->amount !== null ? $rp($f->amount) : '-' }}</td>
                        <td class="px-3 py-2.5 text-gray-500 whitespace-nowrap">{{ $f->created_at?->format('d/m/Y H:i') }}</td>
                        <td class="px-3 py-2.5">
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $f->statusBadge() }}">{{ $f->statusLabel() }}</span>
                            @if($f->reviewer_name)<div class="text-xs text-gray-400">{{ $f->reviewer_name }}</div>@endif
                        </td>
                        <td class="px-5 py-2.5 text-right whitespace-nowrap">
                            @if($canEdit && $f->status === 'open')
                            <form method="POST" action="{{ route('audit-findings.update', $f->id) }}" class="inline">
                                @csrf @method('PUT')
                                <input type="hidden" name="status" value="ok">
                                <button type="submit" class="px-2.5 py-1 text-xs rounded-lg bg-green-50 text-green-700 hover:bg-green-100" title="Tandai wajar">
                                    <i class="fas fa-check"></i> Wajar
                                </button>
                            </form>
                            @endif
                            <a href="{{ route('audit-findings.show', $f->id) }}" class="px-2.5 py-1 text-xs rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200">Detail</a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-5 py-10 text-center text-gray-400">Tidak ada temuan untuk filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($findings && $findings->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $findings->links() }}</div>
        @endif
    </div>
    @endif
</div>
@endsection
