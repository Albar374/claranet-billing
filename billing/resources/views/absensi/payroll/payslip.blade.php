@extends($layout)

@section('title', 'Slip Gaji ' . $label)

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $badges = ['DRAFT' => 'bg-amber-100 text-amber-700', 'APPROVED' => 'bg-blue-100 text-blue-700', 'PAID' => 'bg-green-100 text-green-700'];
    $statuses = \App\Models\HrPayrollPeriod::STATUSES;
    $emp = $payslip->employee;
    $earnings    = $lines['earnings'] ?? [];
    $deductions  = $lines['deductions'] ?? [];
    $adjustments = $lines['adjustments'] ?? [];
    $hours = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
    $pdfUrl = $self ? route('absensi.my-payslips.show', [$payslip, 'pdf' => 1]) : route('absensi.payroll.payslip.show', [$payslip, 'pdf' => 1]);
    // Penyesuaian untuk editor: nominal positif + jenis (tambahan / potongan).
    $adjRows = collect($payslip->adjustments ?? [])->map(fn ($a) => [
        'label'  => (string) ($a['label'] ?? ''),
        'type'   => ((float) ($a['amount'] ?? 0)) < 0 ? 'MINUS' : 'PLUS',
        'amount' => abs((float) ($a['amount'] ?? 0)),
    ])->values();
@endphp
<div class="space-y-6 {{ $self ? 'max-w-5xl' : '' }}">
    @if($self)
    @include('absen._nav')
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-2xl font-bold text-gray-800">Slip Gaji {{ $label }}</h1>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $badges[$payslip->status] ?? 'bg-gray-100 text-gray-700' }}">{{ $statuses[$payslip->status] ?? $payslip->status }}</span>
            </div>
            <p class="text-sm text-gray-500 mt-1">{{ $payslip->slip_number }}@if($payslip->period) · periode {{ \Illuminate\Support\Carbon::parse($payslip->period->start_date)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($payslip->period->end_date)->format('d/m/Y') }}@endif</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($self)
            <a href="{{ route('absensi.my-payslips') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50"><i class="fas fa-arrow-left"></i> Slip Saya</a>
            @elseif($payslip->period)
            <a href="{{ route('absensi.payroll.show', $payslip->period) }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50"><i class="fas fa-arrow-left"></i> Periode {{ $label }}</a>
            @endif
            <a href="{{ $pdfUrl }}" target="_blank" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white bg-red-600 hover:bg-red-700"><i class="fas fa-file-pdf"></i> PDF</a>
        </div>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if(!$self && $errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    {{-- Identitas karyawan --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="flex items-center gap-3">
            <span class="w-11 h-11 rounded-full bg-blue-100 text-blue-700 font-bold flex items-center justify-center">{{ $emp?->initials ?? '?' }}</span>
            <div>
                <p class="font-semibold text-gray-800">{{ $emp?->full_name ?? '-' }}</p>
                <p class="text-xs text-gray-500">{{ $emp?->employee_code }}</p>
            </div>
        </div>
        <div class="text-sm">
            <p class="text-xs text-gray-500">Jabatan / Departemen</p>
            <p class="text-gray-800">{{ $emp?->position?->name ?? $emp?->title ?? '—' }} · {{ $emp?->department?->name ?? '—' }}</p>
            <p class="text-xs text-gray-500 mt-1">Tipe gaji: {{ $payslip->salary_type === 'DAILY' ? 'Harian' : 'Bulanan' }}</p>
        </div>
        <div class="text-sm">
            <p class="text-xs text-gray-500">Rekening</p>
            @if($payslip->bank_account_number)
            <p class="text-gray-800">{{ $payslip->bank_name ?: '—' }} · {{ $payslip->bank_account_number }}</p>
            <p class="text-xs text-gray-500">a.n. {{ $payslip->bank_account_holder ?: ($emp?->full_name ?? '-') }}</p>
            @else
            <p class="text-amber-600 text-xs"><i class="fas fa-triangle-exclamation"></i> Rekening bank belum diisi di data karyawan.</p>
            @endif
        </div>
    </div>

    {{-- Kehadiran (hanya slip reguler; THR/Bonus tidak memakai absensi) --}}
    @if(($payslip->period?->type ?? 'REGULAR') === 'REGULAR')
    <div class="grid grid-cols-3 sm:grid-cols-5 lg:grid-cols-9 gap-3">
        @foreach([
            ['Hari kerja', $payslip->scheduled_days, 'text-gray-800'],
            ['Hadir', $payslip->present_days, 'text-green-700'],
            ['Telat', $payslip->late_count, $payslip->late_count ? 'text-amber-600' : 'text-gray-800'],
            ['Menit telat', $payslip->late_minutes, $payslip->late_minutes ? 'text-amber-600' : 'text-gray-800'],
            ['Pulang cepat', $payslip->early_leave_count, 'text-gray-800'],
            ['Izin dibayar', $payslip->paid_leave_days, 'text-gray-800'],
            ['Izin tdk dibayar', $payslip->unpaid_leave_days, $payslip->unpaid_leave_days ? 'text-red-600' : 'text-gray-800'],
            ['Alpa', $payslip->absent_days, $payslip->absent_days ? 'text-red-600' : 'text-gray-800'],
            ['Lembur (jam)', $hours($payslip->overtime_hours), 'text-gray-800'],
        ] as [$lbl, $val, $cls])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-3 text-center">
            <p class="text-[11px] font-semibold text-gray-500 uppercase leading-tight">{{ $lbl }}</p>
            <p class="text-xl font-bold mt-1 {{ $cls }}">{{ $val }}</p>
        </div>
        @endforeach
    </div>
    @endif

    {{-- Pendapatan & potongan --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-100 font-semibold text-gray-800"><i class="fas fa-arrow-trend-up text-green-600"></i> Pendapatan</div>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($earnings as $l)
                    <tr><td class="px-4 py-2 text-gray-700">{{ $l['label'] ?? '-' }}</td><td class="px-4 py-2 text-right whitespace-nowrap text-gray-800">{{ $rp($l['amount'] ?? 0) }}</td></tr>
                    @empty
                    <tr><td colspan="2" class="px-4 py-4 text-center text-gray-400">Tidak ada pendapatan.</td></tr>
                    @endforelse
                    @foreach($adjustments as $a)
                    @if((float) ($a['amount'] ?? 0) > 0)
                    <tr><td class="px-4 py-2 text-gray-700">{{ $a['label'] ?? '-' }} <span class="text-[11px] text-indigo-600">(penyesuaian)</span></td><td class="px-4 py-2 text-right whitespace-nowrap text-gray-800">{{ $rp($a['amount']) }}</td></tr>
                    @endif
                    @endforeach
                </tbody>
                <tfoot><tr class="bg-gray-50 font-semibold"><td class="px-4 py-2">Total bruto</td><td class="px-4 py-2 text-right whitespace-nowrap">{{ $rp($payslip->gross) }}</td></tr></tfoot>
            </table>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-100 font-semibold text-gray-800"><i class="fas fa-arrow-trend-down text-red-600"></i> Potongan</div>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    @forelse($deductions as $l)
                    <tr><td class="px-4 py-2 text-gray-700">{{ $l['label'] ?? '-' }}</td><td class="px-4 py-2 text-right whitespace-nowrap text-red-600">{{ $rp($l['amount'] ?? 0) }}</td></tr>
                    @empty
                    <tr><td colspan="2" class="px-4 py-4 text-center text-gray-400">Tidak ada potongan.</td></tr>
                    @endforelse
                    @foreach($adjustments as $a)
                    @if((float) ($a['amount'] ?? 0) < 0)
                    <tr><td class="px-4 py-2 text-gray-700">{{ $a['label'] ?? '-' }} <span class="text-[11px] text-indigo-600">(penyesuaian)</span></td><td class="px-4 py-2 text-right whitespace-nowrap text-red-600">{{ $rp(abs((float) $a['amount'])) }}</td></tr>
                    @endif
                    @endforeach
                </tbody>
                <tfoot><tr class="bg-gray-50 font-semibold"><td class="px-4 py-2">Total potongan</td><td class="px-4 py-2 text-right whitespace-nowrap text-red-600">{{ $rp($payslip->total_deductions) }}</td></tr></tfoot>
            </table>
        </div>
    </div>

    <div class="rounded-2xl p-5 text-white shadow-sm flex flex-wrap items-center justify-between gap-3" style="background:linear-gradient(135deg,#2563eb 0%,#1d4ed8 60%,#1e40af 100%)">
        <div>
            <p class="text-sm text-blue-100">Gaji bersih (take home pay)</p>
            <p class="text-3xl font-bold tabular-nums">{{ $rp($payslip->net) }}</p>
        </div>
        <div class="text-right text-sm text-blue-100">
            @if($payslip->status === 'PAID' && $payslip->period?->paid_at)
            <p><i class="fas fa-circle-check"></i> Dibayar {{ \Illuminate\Support\Carbon::parse($payslip->period->paid_at)->translatedFormat('d F Y') }}</p>
            @elseif($payslip->status === 'APPROVED')
            <p><i class="fas fa-hourglass-half"></i> Disetujui, menunggu pembayaran</p>
            @else
            <p><i class="fas fa-pen-ruler"></i> Draf — dapat berubah sampai periode disetujui</p>
            @endif
            @if($payslip->calculated_at)<p class="text-xs mt-1">Dihitung {{ \Illuminate\Support\Carbon::parse($payslip->calculated_at)->format('d/m/Y H:i') }}</p>@endif
        </div>
    </div>

    @include('absensi.payroll._slip-extras')

    {{-- Editor penyesuaian manual (HR, hanya Draf) --}}
    @if($canEdit)
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5" x-data="adjEditor(@js($adjRows))">
        <form action="{{ route('absensi.payroll.payslip.update', $payslip) }}" method="POST" class="space-y-3">
            @csrf
            @method('PUT')
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p class="font-semibold text-gray-800">Penyesuaian manual</p>
                    <p class="text-xs text-gray-500">Bonus, kasbon, denda, dll. Tetap dipertahankan saat slip dihitung ulang.</p>
                </div>
                <button type="button" @click="add()" class="px-2.5 py-1 rounded-lg text-xs border border-blue-300 text-blue-700 hover:bg-blue-50"><i class="fas fa-plus"></i> Tambah baris</button>
            </div>
            <template x-for="(r, i) in rows" :key="r.key">
                <div class="grid grid-cols-12 gap-2 items-center">
                    <input type="text" :name="'adjustments[' + i + '][label]'" x-model="r.label" maxlength="100" placeholder="Keterangan (mis. Bonus target)" class="col-span-12 sm:col-span-6 border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <select :name="'adjustments[' + i + '][type]'" x-model="r.type" data-no-search class="col-span-5 sm:col-span-2 border border-gray-300 rounded-lg px-2 py-2 text-sm">
                        <option value="PLUS">Tambahan (+)</option>
                        <option value="MINUS">Potongan (−)</option>
                    </select>
                    <input type="number" :name="'adjustments[' + i + '][amount]'" x-model="r.amount" min="0" step="1" placeholder="Nominal" class="col-span-5 sm:col-span-3 border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <button type="button" @click="rows.splice(i, 1)" class="col-span-2 sm:col-span-1 p-2 text-gray-400 hover:text-red-600" title="Hapus"><i class="fas fa-trash"></i></button>
                </div>
            </template>
            <p x-show="!rows.length" class="text-xs text-gray-400">Belum ada penyesuaian.</p>
            <div class="flex justify-end">
                <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-floppy-disk"></i> Simpan Penyesuaian</button>
            </div>
        </form>
    </div>
    @push('scripts')
    <script>
    function adjEditor(rows) {
        let seq = 0;
        return {
            rows: rows.map(r => Object.assign({ key: ++seq }, r)),
            add() { this.rows.push({ key: ++seq, label: '', type: 'PLUS', amount: '' }); },
        };
    }
    </script>
    @endpush
    @elseif(!$self && $payslip->status !== 'DRAFT')
    <p class="text-xs text-gray-500"><i class="fas fa-lock"></i> Slip terkunci karena periode sudah {{ strtolower($statuses[$payslip->status] ?? $payslip->status) }}. Buka kembali periode untuk mengubah penyesuaian.</p>
    @endif

    @if($payslip->notes)<p class="text-xs text-gray-500">Catatan: {{ $payslip->notes }}</p>@endif
</div>
@endsection
