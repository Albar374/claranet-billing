@extends('layouts.app')

@section('title', 'Komisi')

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $statusBadge = ['PENDING' => 'bg-amber-100 text-amber-700', 'PAID' => 'bg-green-100 text-green-700', 'CANCELLED' => 'bg-gray-100 text-gray-500'];
    $amountText = fn ($r) => $r->amount_type === 'PERCENT_PACKAGE'
        ? rtrim(rtrim(number_format((float) $r->amount, 2, ',', '.'), '0'), ',') . '% harga paket'
        : $rp($r->amount) . ' / item';
    $rulePayload = $rules->mapWithKeys(fn ($r) => [$r->id => [
        'action'      => route('absensi.commissions.rules.update', $r),
        'name'        => $r->name,
        'source'      => $r->source,
        'ticket_type' => $r->ticket_type ?? '',
        'amount_type' => $r->amount_type,
        'amount'      => (float) $r->amount,
        'is_active'   => (bool) $r->is_active,
    ]]);
    $sumOf = fn ($st) => (float) ($totals[$st]->total ?? 0);
    $cntOf = fn ($st) => (int) ($totals[$st]->c ?? 0);
@endphp
<div class="space-y-6" x-data="commissionAdmin(@js($rulePayload), @js(route('absensi.commissions.rules.store')), @js($tab))">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Komisi</h1>
            <p class="text-sm text-gray-500 mt-1">Komisi sales (pelanggan baru) & teknisi (tiket selesai) dihitung otomatis dari aturan, masuk slip gaji reguler sebagai pendapatan "Komisi" dan ikut dipajaki.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('absensi.payroll.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-file-invoice-dollar"></i> Penggajian
            </a>
            @if($canEdit)
            <form method="POST" action="{{ route('absensi.commissions.sync.update') }}" class="flex items-center gap-2">
                @csrf
                <input type="month" name="period" value="{{ $suggestPeriod }}" required class="border border-gray-300 rounded-xl px-3 py-2 text-sm">
                <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700">
                    <i class="fas fa-rotate"></i> Sinkron
                </button>
            </form>
            @endif
        </div>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    {{-- Tab --}}
    <div class="flex gap-1 border-b border-gray-200">
        <button type="button" @click="tab = 'list'" :class="tab === 'list' ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-700'" class="px-4 py-2 text-sm font-medium border-b-2 -mb-px">
            <i class="fas fa-list"></i> Daftar Komisi
        </button>
        <button type="button" @click="tab = 'rules'" :class="tab === 'rules' ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-700'" class="px-4 py-2 text-sm font-medium border-b-2 -mb-px">
            <i class="fas fa-sliders"></i> Aturan <span class="ml-1 text-xs text-gray-400">({{ $rules->where('is_active', true)->count() }} aktif)</span>
        </button>
    </div>

    {{-- ── Daftar komisi ── --}}
    <div x-show="tab === 'list'" class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            @foreach([['PENDING', 'fa-hourglass-half', 'bg-amber-50 text-amber-600'], ['PAID', 'fa-circle-check', 'bg-green-50 text-green-600'], ['CANCELLED', 'fa-ban', 'bg-gray-100 text-gray-500']] as [$st, $icon, $color])
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-gray-500 uppercase">{{ $statuses[$st] }}</p>
                    <span class="w-9 h-9 rounded-lg {{ $color }} flex items-center justify-center"><i class="fas {{ $icon }}"></i></span>
                </div>
                <p class="text-xl font-bold text-gray-800 mt-2 whitespace-nowrap">{{ $rp($sumOf($st)) }}</p>
                <p class="text-xs text-gray-400">{{ $cntOf($st) }} item{{ $period ? ' · periode ' . \App\Http\Controllers\PayrollController::periodLabel($period) : '' }}</p>
            </div>
            @endforeach
        </div>

        <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-5 gap-3 items-end">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Periode gaji</label>
                <input type="month" name="period" value="{{ $period }}" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Karyawan</label>
                <select name="employee_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">Semua</option>
                    @foreach($employees as $e)<option value="{{ $e->id }}" @selected((string) request('employee_id') === (string) $e->id)>{{ $e->full_name }}{{ $e->employee_code ? ' (' . $e->employee_code . ')' : '' }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Aturan</label>
                <select name="rule_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">Semua</option>
                    @foreach($rules as $r)<option value="{{ $r->id }}" @selected((string) request('rule_id') === (string) $r->id)>{{ $r->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
                <select name="status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">Semua</option>
                    @foreach($statuses as $k => $v)<option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="flex gap-2">
                <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i> Filter</button>
                <a href="{{ route('absensi.commissions.index') }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
            </div>
        </form>
        @if($rangeLabel)<p class="text-xs text-gray-500 -mt-2"><i class="fas fa-circle-info text-blue-500"></i> Rentang periode {{ \App\Http\Controllers\PayrollController::periodLabel($period) }}: {{ $rangeLabel }} (tanggal komisi diperoleh).</p>@endif

        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left">Tanggal</th>
                            <th class="px-4 py-3 text-left">Karyawan</th>
                            <th class="px-4 py-3 text-left">Keterangan</th>
                            <th class="px-4 py-3 text-left">Aturan</th>
                            <th class="px-4 py-3 text-right">Nominal</th>
                            <th class="px-4 py-3 text-left">Status / Slip</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($commissions as $c)
                        <tr class="hover:bg-gray-50 align-top">
                            <td class="px-4 py-3 whitespace-nowrap text-gray-600">{{ $c->earned_date?->format('d/m/Y') ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-gray-800">{{ $c->employee?->full_name ?? '(karyawan terhapus)' }}</p>
                                <p class="text-xs text-gray-400">{{ $c->employee?->employee_code }}@if($c->employee?->department) · {{ $c->employee->department->name }}@endif</p>
                            </td>
                            <td class="px-4 py-3 text-gray-700">
                                {{ $c->description }}
                                <p class="text-[11px] text-gray-400">{{ \App\Models\HrCommission::SOURCE_TYPES[$c->source_type] ?? $c->source_type }} #{{ $c->source_id }}</p>
                            </td>
                            <td class="px-4 py-3 text-gray-600">{{ $c->rule?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-right whitespace-nowrap font-semibold {{ $c->status === 'CANCELLED' ? 'text-gray-400 line-through' : 'text-gray-800' }}">{{ $rp($c->amount) }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $statusBadge[$c->status] ?? 'bg-gray-100 text-gray-600' }}">{{ $statuses[$c->status] ?? $c->status }}</span>
                                @if($c->payslip)
                                <a href="{{ route('absensi.payroll.payslip.show', $c->payslip) }}" class="block text-[11px] text-blue-600 hover:underline mt-1">{{ $c->payslip->slip_number }}</a>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                @if($canEdit && $c->status === 'PENDING' && (!$c->payslip || $c->payslip->status === 'DRAFT'))
                                <button type="button" @click="openCancel(@js(route('absensi.commissions.cancel.update', $c)), @js(($c->employee?->full_name ?? '') . ' — ' . $rp($c->amount)))"
                                        class="px-2.5 py-1 rounded-lg text-xs border border-red-300 text-red-600 hover:bg-red-50"><i class="fas fa-ban"></i> Batalkan</button>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Belum ada komisi. @if($canEdit)Buat aturan di tab <b>Aturan</b>, lalu klik <b>Sinkron</b>.@endif</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($commissions->hasPages())<div class="px-4 py-3 border-t border-gray-100">{{ $commissions->links() }}</div>@endif
        </div>
    </div>

    {{-- ── Aturan ── --}}
    <div x-show="tab === 'rules'" x-cloak class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm text-gray-500">Pelanggan baru: dihitung dari kolom <b>Sales</b> pelanggan (akun user sales → karyawan). Tiket selesai: dari teknisi yang menyelesaikan tiket. Akun user harus terhubung ke data karyawan.</p>
            @if($canEdit)
            <button type="button" @click="openRule(null)" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8"><i class="fas fa-plus"></i> Tambah Aturan</button>
            @endif
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-3 text-left">Nama</th>
                            <th class="px-4 py-3 text-left">Sumber</th>
                            <th class="px-4 py-3 text-right">Nominal</th>
                            <th class="px-4 py-3 text-right">Komisi</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($rules as $r)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-medium text-gray-800">{{ $r->name }}</td>
                            <td class="px-4 py-3 text-gray-600">
                                {{ $sources[$r->source] ?? $r->source }}
                                @if($r->source === 'TICKET_RESOLVED')<p class="text-[11px] text-gray-400">Tipe tiket: {{ $r->ticket_type ? ($ticketTypes[$r->ticket_type] ?? $r->ticket_type) : 'semua' }}</p>@endif
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap text-gray-800">{{ $amountText($r) }}</td>
                            <td class="px-4 py-3 text-right text-gray-600 whitespace-nowrap">{{ $r->commissions_count }}@if($r->pending_count)<span class="text-[11px] text-amber-600"> ({{ $r->pending_count }} belum dibayar)</span>@endif</td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $r->is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ $r->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                @if($canEdit)
                                <button type="button" @click="openRule({{ $r->id }})" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Ubah"><i class="fas fa-pen text-xs"></i></button>
                                <form method="POST" action="{{ route('absensi.commissions.rules.destroy', $r) }}" class="inline" onsubmit="return confirm('Hapus aturan komisi ini? Komisi yang belum masuk slip ikut terhapus.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="Hapus"><i class="fas fa-trash text-xs"></i></button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-gray-400">Belum ada aturan komisi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Modal aturan --}}
    @if($canEdit)
    <div x-show="ruleModal" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="ruleModal=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg">
            <form :action="r.action" method="POST" class="p-6 space-y-4">
                @csrf
                <template x-if="r.id"><input type="hidden" name="_method" value="PUT"></template>
                <h3 class="text-lg font-bold text-gray-800" x-text="r.id ? 'Ubah Aturan Komisi' : 'Tambah Aturan Komisi'"></h3>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Nama aturan *</label>
                    <input type="text" name="name" x-model="r.name" maxlength="100" required placeholder="mis. Komisi sales pelanggan baru" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Sumber *</label>
                        <select name="source" x-model="r.source" data-no-search class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            @foreach($sources as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div x-show="r.source === 'TICKET_RESOLVED'">
                        <label class="block text-xs font-medium text-gray-600 mb-1">Tipe tiket</label>
                        <select name="ticket_type" x-model="r.ticket_type" data-no-search class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            <option value="">Semua tipe</option>
                            @foreach($ticketTypes as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Jenis nominal *</label>
                        <select name="amount_type" x-model="r.amount_type" data-no-search class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                            @foreach($amountTypes as $k => $v)<option value="{{ $k }}" @if($k === 'PERCENT_PACKAGE') x-bind:disabled="r.source !== 'NEW_CUSTOMER'" @endif>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1"><span x-text="r.amount_type === 'PERCENT_PACKAGE' ? 'Persen dari harga paket (%) *' : 'Nominal per item (Rp) *'"></span></label>
                        <input type="number" name="amount" x-model="r.amount" min="0" :max="r.amount_type === 'PERCENT_PACKAGE' ? 100 : null" :step="r.amount_type === 'PERCENT_PACKAGE' ? '0.01' : '1'" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    </div>
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="is_active" value="1" x-model="r.is_active"> Aktif
                </label>
                <p class="text-xs text-gray-500">Perubahan aturan memperbarui komisi yang belum dibayar saat sinkron berikutnya. Komisi yang sudah dibayar tidak berubah.</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="ruleModal=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal batal komisi --}}
    <div x-show="cancelModal" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="cancelModal=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="cancelAction" method="POST" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800">Batalkan komisi?</h3>
                <p class="text-sm text-gray-600" x-text="cancelLabel"></p>
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Alasan (opsional)</label>
                    <input type="text" name="reason" maxlength="150" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <p class="text-xs text-gray-500">Komisi yang dibatalkan tidak dibayar dan tidak dibuat ulang saat sinkron.</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="cancelModal=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Tutup</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white bg-red-600 hover:bg-red-700">Batalkan Komisi</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
function commissionAdmin(rules, storeUrl, tab) {
    return {
        tab: tab || 'list',
        rules,
        ruleModal: false,
        r: {},
        cancelModal: false,
        cancelAction: '',
        cancelLabel: '',
        openRule(id) {
            const row = id ? this.rules[id] : null;
            this.r = row
                ? Object.assign({ id }, row)
                : { id: null, action: storeUrl, name: '', source: 'NEW_CUSTOMER', ticket_type: '', amount_type: 'FIXED', amount: '', is_active: true };
            this.ruleModal = true;
        },
        openCancel(action, label) {
            this.cancelAction = action;
            this.cancelLabel = label;
            this.cancelModal = true;
        },
    };
}
</script>
@endpush
