@extends('layouts.app')
@section('title', 'Kredit Berhenti Langganan')
@section('breadcrumb')
<span class="text-gray-400">Pelanggan</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Kredit Berhenti Langganan</span>
@endsection

@section('content')
@php $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); @endphp
<div class="space-y-5" x-data="{ showSettings: false }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Kredit Berhenti Langganan</h1>
            <p class="text-gray-500 text-sm mt-1">Sisa masa aktif (prorata) tagihan lunas milik pelanggan yang berhenti di tengah periode — tidak ada uang keluar otomatis</p>
        </div>
        @if($canEdit)
        <button type="button" @click="showSettings = !showSettings"
                class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl">
            <i class="fas fa-gear"></i> Pengaturan
        </button>
        @endif
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ $errors->first() }}</div>
    @endif

    @if(!$enabled)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-circle-info"></i> Fitur nonaktif — kredit tidak dibuat saat pelanggan berhenti. Aktifkan lewat Pengaturan bila owner menyetujui kebijakan ini.
    </div>
    @endif

    @if($canEdit)
    <form x-show="showSettings" x-cloak method="POST" action="{{ route('termination-credits.settings.update') }}"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
        @csrf @method('PUT')
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" name="termination_credit_enabled" value="1" class="rounded" @checked($enabled)>
            Buat kredit sisa masa aktif otomatis saat pelanggan dinonaktifkan (off permanen)
        </label>
        <label class="block text-sm text-gray-600 max-w-xs">Sisa hari minimum
            <input type="number" name="termination_credit_min_days" min="0" max="31" value="{{ $minDays }}" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 text-sm">
            <span class="text-xs text-gray-400">Sisa masa aktif di bawah ini diabaikan.</span>
        </label>
        <p class="text-xs text-gray-500">Rumus: (dibayar − biaya admin) × sisa hari setelah tanggal berhenti ÷ total hari periode. Kredit hanya dicatat; admin memutuskan masuk saldo, dikembalikan tunai, atau ditolak.</p>
        <div class="flex justify-end">
            <button class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl"><i class="fas fa-save"></i> Simpan</button>
        </div>
    </form>
    @endif

    @if($notReady)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-14 text-center text-gray-500">
        <i class="fas fa-database text-3xl text-gray-300 mb-3"></i>
        <p>Tabel kredit belum tersedia. Jalankan migrasi terlebih dahulu.</p>
    </div>
    @else

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach(\App\Models\TerminationCredit::STATUS_LABELS as $k => $l)
        @php $sm = $summary->get($k); @endphp
        <a href="{{ route('termination-credits.index', ['status' => $k]) }}" class="bg-white rounded-xl shadow-sm border {{ $status === $k ? 'border-blue-300' : 'border-gray-100' }} p-4 hover:border-blue-300">
            <p class="text-xs text-gray-500 uppercase tracking-wide">{{ $l }}</p>
            <p class="text-2xl font-bold text-gray-800 mt-1">{{ (int) ($sm->n ?? 0) }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $rp($sm->total ?? 0) }}</p>
        </a>
        @endforeach
    </div>

    <div class="flex items-center gap-2 text-sm">
        <span class="text-gray-500">Status:</span>
        @foreach(['pending' => 'Menunggu', 'semua' => 'Semua'] as $k => $l)
        <a href="{{ route('termination-credits.index', ['status' => $k]) }}" class="px-3 py-1 rounded-lg {{ $status === $k ? 'bg-blue-600 text-white' : 'bg-white border border-gray-200 text-gray-600' }}">{{ $l }}</a>
        @endforeach
        @if(\Illuminate\Support\Facades\Route::has('termination-credits.export') && !auth()->user()?->hidesNominal())
        <a href="{{ route('termination-credits.export', ['status' => $status]) }}" class="ml-auto inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-green-600 text-white hover:bg-green-700">
            <i class="fas fa-file-excel"></i> Ekspor Excel
        </a>
        @endif
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Pelanggan</th>
                        <th class="px-4 py-3 text-left">Invoice &amp; periode</th>
                        <th class="px-4 py-3 text-left">Berhenti</th>
                        <th class="px-4 py-3 text-right">Sisa hari</th>
                        <th class="px-4 py-3 text-right">Kredit</th>
                        <th class="px-4 py-3 text-left">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($credits as $c)
                    <tr class="align-top" x-data="{ open: false }">
                        <td class="px-4 py-3">
                            @if($c->customer)
                            <a href="{{ route('customers.show', $c->customer_id) }}" class="font-semibold text-gray-800 hover:text-blue-600">{{ $c->customer->name }}</a>
                            <p class="text-xs text-gray-400 font-mono">{{ $c->customer->customer_id }}</p>
                            @else
                            <span class="text-gray-400">Pelanggan #{{ $c->customer_id }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">
                            <p class="font-mono">{{ $c->invoice->invoice_number ?? '-' }}</p>
                            <p>{{ $c->period_start?->format('d/m/Y') }} – {{ $c->period_end?->format('d/m/Y') }} ({{ $c->total_days }} hari)</p>
                            <p class="text-gray-400">Dasar {{ $rp($c->base_amount) }}</p>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">{{ $c->stop_date?->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 text-right">{{ $c->days_unused }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-800">{{ $rp($c->amount) }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium {{ $c->statusBadge() }}">{{ $c->statusLabel() }}</span>
                            @if($c->status !== 'pending')
                                <p class="text-[11px] text-gray-400 mt-1">{{ $c->decided_at?->format('d/m/Y H:i') }}</p>
                                @if($c->note)<p class="text-[11px] text-gray-500">{{ $c->note }}</p>@endif
                            @elseif($canEdit)
                                <button type="button" @click="open = !open" class="block mt-2 text-xs text-blue-600 hover:underline">Putuskan</button>
                                <form x-show="open" x-cloak method="POST" action="{{ route('termination-credits.update', $c->id) }}" class="mt-2 space-y-2 min-w-[14rem]">
                                    @csrf @method('PUT')
                                    <textarea name="note" rows="2" maxlength="490" placeholder="Catatan (opsional)" class="w-full border border-gray-200 rounded-lg px-2 py-1.5 text-xs"></textarea>
                                    <div class="flex flex-wrap gap-1.5">
                                        @if($walletOn)
                                        <button name="decision" value="credited" onclick="return confirm('Masukkan {{ $rp($c->amount) }} ke saldo pelanggan?')"
                                                class="px-2.5 py-1.5 bg-emerald-600 text-white text-xs font-medium rounded-lg">Masukkan ke saldo</button>
                                        @endif
                                        <button name="decision" value="refunded_cash" onclick="return confirm('Tandai sudah dikembalikan tunai?')"
                                                class="px-2.5 py-1.5 bg-blue-600 text-white text-xs font-medium rounded-lg">Sudah dikembalikan tunai</button>
                                        <button name="decision" value="rejected" onclick="return confirm('Tolak kredit ini?')"
                                                class="px-2.5 py-1.5 bg-gray-200 text-gray-700 text-xs font-medium rounded-lg">Tolak</button>
                                    </div>
                                </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-12 text-center text-gray-400">Tidak ada kredit pada status ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($credits->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $credits->links() }}</div>
        @endif
    </div>
    @endif
</div>
@endsection
