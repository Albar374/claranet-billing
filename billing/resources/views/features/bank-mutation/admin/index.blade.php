@extends('layouts.app')
@section('title', 'Mutasi Bank')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-building-columns mr-1"></i> Mutasi Bank</span>
@endsection

@use('App\Support\Features\BankMutation\BankMutation')
@use('App\Support\Features\BankMutation\Mutation')
@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $badge = [
        'matched'   => 'bg-green-100 text-green-700',
        'review'    => 'bg-yellow-100 text-yellow-800',
        'unmatched' => 'bg-red-100 text-red-700',
        'ignored'   => 'bg-gray-100 text-gray-500',
    ];
    $accRows = $accounts ?: [['bank' => '', 'number' => '', 'name' => '']];
@endphp
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Mutasi Bank</h1>
        <p class="text-gray-500 text-sm mt-1">Pelanggan mentransfer sisa tagihan + kode unik (1–{{ $settings['bank_mutation_code_max'] }}). Mutasi kredit dari webhook (gaya Moota) atau impor CSV dicocokkan otomatis bila nominalnya tepat sama dengan satu invoice terbuka; selebihnya masuk antrian tinjau. Kode unik tidak mengubah total invoice.</p>
    </div>

    @unless($settings['bank_mutation_enabled'])
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Fitur Mutasi Bank sedang <b>nonaktif</b> — kode unik tidak ditampilkan ke pelanggan dan webhook menolak kiriman. Pembayaran lain berjalan seperti biasa.
    </div>
    @endunless
    @unless($codesReady)
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <i class="fas fa-triangle-exclamation mr-1"></i> Tabel kode unik belum ada di perusahaan aktif. Jalankan <code>php artisan migrate</code>.
    </div>
    @endunless

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach([
            ['Perlu Ditinjau', number_format($summary['open']), $summary['open'] ? 'text-yellow-600' : 'text-gray-800'],
            ['Cocok Hari Ini', number_format($summary['matched_today']), 'text-green-600'],
            ['Cocok Otomatis Bulan Ini', number_format($summary['auto_month']), 'text-gray-800'],
            ['Diterima Bulan Ini', BankMutation::rp($summary['amount_month']), 'text-blue-600'],
        ] as [$label, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
            <p class="text-xs text-gray-500">{{ $label }}</p>
            <p class="text-lg font-bold {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    {{-- Daftar mutasi --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 border-b border-gray-100">
            <div class="flex gap-1 text-sm">
                @foreach(['review' => 'Perlu Ditinjau', 'matched' => 'Cocok', 'ignored' => 'Diabaikan', 'all' => 'Semua'] as $k => $label)
                <a href="{{ route('bank-mutations.index', ['tab' => $k]) }}"
                   class="px-3 py-1.5 rounded-lg {{ $tab === $k || ($k === 'review' && !in_array($tab, ['matched','ignored','all'])) ? 'bg-blue-600 text-white' : 'text-gray-600 hover:bg-gray-100' }}">{{ $label }}</a>
                @endforeach
            </div>
            <form method="GET" class="flex gap-2">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Nominal / keterangan / invoice" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                <button class="px-3 py-1.5 bg-gray-800 text-white text-sm rounded-lg"><i class="fas fa-search"></i></button>
                @unless(auth()->user()?->hidesNominal())
                <a href="{{ route('bank-mutations.export', array_filter(['tab' => $tab, 'search' => request('search')], fn ($v) => $v !== null && $v !== '')) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700" title="Ekspor daftar sesuai tab & pencarian">
                    <i class="fas fa-file-excel"></i> Ekspor Excel</a>
                @endunless
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">Tanggal</th>
                        <th class="px-4 py-2 text-right">Nominal</th>
                        <th class="px-4 py-2 text-left">Keterangan</th>
                        <th class="px-4 py-2 text-left">Status</th>
                        <th class="px-4 py-2 text-left">Invoice</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($mutations as $m)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 whitespace-nowrap text-gray-600">{{ $m->mutation_date?->format('d/m/Y H:i') }}<span class="block text-xs text-gray-400">{{ $m->source }}{{ $m->bank ? ' · ' . $m->bank : '' }}</span></td>
                        <td class="px-4 py-2 text-right font-semibold text-gray-800 whitespace-nowrap">{{ BankMutation::rp($m->amount) }}</td>
                        <td class="px-4 py-2 text-gray-600 max-w-xs truncate" title="{{ $m->description }}">{{ \Illuminate\Support\Str::limit((string) $m->description, 60) }}</td>
                        <td class="px-4 py-2">
                            <span class="text-xs px-2 py-0.5 rounded-full font-semibold {{ $badge[$m->status] ?? 'bg-gray-100 text-gray-600' }}">{{ Mutation::STATUS_LABELS[$m->status] ?? $m->status }}</span>
                            @if($m->status === 'matched')<span class="block text-xs text-gray-400">{{ $m->match_type === 'auto' ? 'otomatis' : 'manual' }}</span>@endif
                            @if($m->isOpen() && $m->note)<span class="block text-xs text-gray-400 max-w-[14rem] truncate" title="{{ $m->note }}">{{ $m->note }}</span>@endif
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-600">
                            @if($m->invoice_number){{ $m->invoice_number }}<span class="block text-gray-400">{{ $m->customer_name }}</span>
                            @elseif($m->isOpen() && is_array($m->candidates) && count($m->candidates))<span class="text-yellow-700">{{ count($m->candidates) }} kandidat</span>
                            @else - @endif
                        </td>
                        <td class="px-4 py-2 text-right"><a href="{{ route('bank-mutations.show', $m->id) }}" class="text-blue-600 hover:underline text-xs">{{ $m->isOpen() && $canManage ? 'Tinjau' : 'Detail' }}</a></td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Belum ada mutasi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($mutations->hasPages())<div class="px-5 py-3">{{ $mutations->links() }}</div>@endif
    </div>

    @if($canManage)
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Impor & input manual --}}
        <div class="space-y-5">
            <form method="POST" action="{{ route('bank-mutations.import.store') }}" enctype="multipart/form-data" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
                @csrf
                <h2 class="font-semibold text-gray-800"><i class="fas fa-file-import text-blue-500 mr-1"></i> Impor Mutasi (CSV / tempel)</h2>
                <textarea name="text" rows="5" class="{{ $inp }} font-mono text-xs" placeholder="tanggal;keterangan;nominal;tipe&#10;28/11/2026;TRSF E-BANKING CR BUDI;150.123;CR"></textarea>
                <input type="file" name="file" accept=".csv,.txt" class="text-sm">
                <p class="text-xs text-gray-400">Pemisah tab, <code>;</code> atau <code>,</code>. Header dikenali (tanggal, keterangan, nominal/kredit/debet, tipe, rekening). Tanpa kolom tipe dianggap kredit; nominal negatif / DB dilewati. Baris yang sama tidak diimpor dua kali.
                    <a href="{{ route('bank-mutations.template') }}" class="text-blue-600 hover:underline whitespace-nowrap"><i class="fas fa-download mr-0.5"></i>Unduh template CSV</a></p>
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700"><i class="fas fa-upload"></i> Impor & Cocokkan</button>
            </form>

            <form method="POST" action="{{ route('bank-mutations.manual.store') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
                @csrf
                <h2 class="font-semibold text-gray-800"><i class="fas fa-pen text-blue-500 mr-1"></i> Catat Satu Mutasi Masuk</h2>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="block text-xs text-gray-600 mb-1">Tanggal</label><input type="datetime-local" name="date" value="{{ now()->format('Y-m-d\TH:i') }}" required class="{{ $inp }}"></div>
                    <div><label class="block text-xs text-gray-600 mb-1">Nominal (Rp)</label><input type="number" name="amount" min="1" step="1" required class="{{ $inp }}"></div>
                </div>
                <input type="text" name="description" maxlength="500" placeholder="Keterangan mutasi" class="{{ $inp }}">
                <input type="text" name="account" maxlength="60" placeholder="No. rekening tujuan (opsional)" class="{{ $inp }}">
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-green-600 text-white text-sm font-medium rounded-xl hover:bg-green-700"><i class="fas fa-plus"></i> Catat & Cocokkan</button>
            </form>
        </div>

        {{-- Pengaturan --}}
        <form method="POST" action="{{ route('bank-mutations.settings.update') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3"
              x-data="{ rows: @js($accRows) }">
            @csrf
            <h2 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan</h2>
            @foreach([
                'bank_mutation_enabled'    => 'Aktifkan Mutasi Bank (tampilkan kode unik di portal, invoice publik & aplikasi; terima webhook)',
                'bank_mutation_auto_match' => 'Cocokkan otomatis bila tepat satu invoice cocok (mati = semua masuk antrian tinjau)',
                'bank_mutation_notify'     => 'Kirim notifikasi ke pelanggan saat transfer tercocokkan',
            ] as $key => $label)
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="{{ $key }}" value="1" @checked($settings[$key]) class="rounded mt-0.5"> {{ $label }}
            </label>
            @endforeach

            <div class="grid grid-cols-2 gap-2">
                <div><label class="block text-xs text-gray-600 mb-1">Jendela pencocokan / masa berlaku kode (hari)</label>
                    <input type="number" name="bank_mutation_window_days" min="1" max="60" value="{{ $settings['bank_mutation_window_days'] }}" class="{{ $inp }}"></div>
                <div><label class="block text-xs text-gray-600 mb-1">Kode unik maksimum</label>
                    <input type="number" name="bank_mutation_code_max" min="10" max="999" value="{{ $settings['bank_mutation_code_max'] }}" class="{{ $inp }}"></div>
            </div>
            <div><label class="block text-xs text-gray-600 mb-1">Kelebihan transfer (kode unik / lebih bayar)</label>
                <select name="bank_mutation_extra_handling" class="{{ $inp }}">
                    <option value="ignore" @selected($settings['bank_mutation_extra_handling'] === 'ignore')>Abaikan (hanya dicatat di catatan pembayaran)</option>
                    <option value="saldo" @selected($settings['bank_mutation_extra_handling'] === 'saldo')>Kreditkan ke Saldo pelanggan</option>
                </select></div>

            <div>
                <label class="block text-xs text-gray-600 mb-1">Rekening tujuan transfer</label>
                <template x-for="(r, i) in rows" :key="i">
                    <div class="grid grid-cols-12 gap-1 mb-1">
                        <input type="text" :name="`accounts[${i}][bank]`" x-model="r.bank" placeholder="Bank" class="col-span-3 px-2 py-1.5 border border-gray-300 rounded-lg text-sm">
                        <input type="text" :name="`accounts[${i}][number]`" x-model="r.number" placeholder="No. rekening" class="col-span-4 px-2 py-1.5 border border-gray-300 rounded-lg text-sm">
                        <input type="text" :name="`accounts[${i}][name]`" x-model="r.name" placeholder="Atas nama" class="col-span-4 px-2 py-1.5 border border-gray-300 rounded-lg text-sm">
                        <button type="button" @click="rows.splice(i, 1)" class="col-span-1 text-red-500 text-sm"><i class="fas fa-xmark"></i></button>
                    </div>
                </template>
                <button type="button" @click="rows.length < 10 && rows.push({bank: '', number: '', name: ''})" class="text-xs text-blue-600 hover:underline"><i class="fas fa-plus mr-1"></i> Tambah rekening</button>
                <p class="text-xs text-gray-400 mt-1">Kosong → memakai rekening di Pengaturan umum (bank_name / bank_account). Mutasi dari rekening lain masuk antrian tinjau.</p>
            </div>

            <div><label class="block text-xs text-gray-600 mb-1">Catatan untuk pelanggan (opsional)</label>
                <textarea name="bank_mutation_note" rows="2" maxlength="500" class="{{ $inp }}" placeholder="{{ BankMutation::note() }}">{{ $settings['bank_mutation_note'] }}</textarea></div>

            <div class="rounded-lg bg-gray-50 p-3 space-y-2">
                <p class="text-xs text-gray-600"><b>Webhook (Moota / penyedia mutasi):</b> <code class="break-all">{{ $webhookUrl }}</code></p>
                <p class="text-xs text-gray-500">Header <code>Signature</code> = HMAC-SHA256 body mentah dengan rahasia di bawah. Status rahasia: <b>{{ $settings['has_secret'] ? 'sudah diisi' : 'BELUM diisi (webhook ditolak)' }}</b>.</p>
                <input type="password" name="webhook_secret" autocomplete="new-password" placeholder="Rahasia webhook baru (kosongkan = tidak diubah)" class="{{ $inp }}">
                @if($settings['has_secret'])
                <label class="flex items-center gap-2 text-xs text-red-600"><input type="checkbox" name="clear_secret" value="1" class="rounded"> Hapus rahasia webhook</label>
                @endif
            </div>

            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700"><i class="fas fa-save"></i> Simpan</button>
        </form>
    </div>
    @endif

    {{-- Log audit --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-clock-rotate-left text-blue-500 mr-1"></i> Log Audit Terbaru</h2>
            @unless(auth()->user()?->hidesNominal())
            <form method="GET" action="{{ route('bank-mutations.export-log') }}" class="flex flex-wrap items-center gap-2 text-sm">
                <input type="date" name="from" value="{{ now()->subDays(30)->toDateString() }}" class="px-2 py-1 border border-gray-300 rounded-lg text-sm">
                <span class="text-gray-400">–</span>
                <input type="date" name="to" value="{{ now()->toDateString() }}" class="px-2 py-1 border border-gray-300 rounded-lg text-sm">
                <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700"><i class="fas fa-file-excel"></i> Ekspor Log</button>
            </form>
            @endunless
        </div>
        <div class="divide-y divide-gray-100 text-sm">
            @forelse($logs as $log)
            <div class="py-2 flex flex-wrap gap-x-3 text-gray-600">
                <span class="text-xs text-gray-400 w-32 shrink-0">{{ $log->created_at?->format('d/m/Y H:i') }}</span>
                <span class="text-xs font-mono text-gray-500 w-24 shrink-0">{{ $log->action }}</span>
                <span class="flex-1">{{ $log->message }}
                    @if($log->bank_mutation_id)<a href="{{ route('bank-mutations.show', $log->bank_mutation_id) }}" class="text-blue-600 text-xs ml-1">#{{ $log->bank_mutation_id }}</a>@endif</span>
                <span class="text-xs text-gray-400">{{ $log->user_name ?? 'sistem' }}</span>
            </div>
            @empty
            <p class="text-gray-400 text-sm">Belum ada aktivitas.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
