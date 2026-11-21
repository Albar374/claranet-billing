@extends('layouts.app')

@section('title', 'Penggajian ' . $label)

@section('content')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $badges = ['DRAFT' => 'bg-amber-100 text-amber-700', 'APPROVED' => 'bg-blue-100 text-blue-700', 'PAID' => 'bg-green-100 text-green-700'];
    $statuses = \App\Models\HrPayrollPeriod::STATUSES;
    $start = \Illuminate\Support\Carbon::parse($period->start_date);
    $end   = \Illuminate\Support\Carbon::parse($period->end_date);
    $financeUrl = \Illuminate\Support\Facades\Route::has('finance.payroll.index') ? route('finance.payroll.index') : null;
    // Kontrak v2: tipe periode (REGULAR/THR/BONUS) & total tambahan.
    $ptype     = $period->type ?? 'REGULAR';
    $isRegular = $ptype === 'REGULAR';
    $types     = \App\Http\Controllers\PayrollController::TYPES;
    $typeBadge = \App\Http\Controllers\PayrollController::TYPE_BADGES[$ptype] ?? 'bg-gray-100 text-gray-700';
    $approveBody = $isRegular
        ? 'Setelah disetujui periode TERKUNCI: absensi, izin & koreksi pada tanggal ' . $start->format('d/m/Y') . ' – ' . $end->format('d/m/Y') . ' tidak bisa diubah/disetujui lagi, dan slip tampil ke karyawan. Pembayaran dilanjutkan oleh Finance.'
        : 'Slip ' . ($types[$ptype] ?? $ptype) . ' dikunci dan tampil ke karyawan. Periode THR/Bonus tidak mengunci absensi. Pembayaran dilanjutkan oleh Finance.';
    $extraTotals = array_filter([
        ['Reimburse via gaji', (float) ($period->total_reimburse ?? 0), 'fa-receipt', 'bg-teal-50 text-teal-600'],
        ['Cicilan kasbon', (float) ($period->total_loan_deduction ?? 0), 'fa-hand-holding-dollar', 'bg-orange-50 text-orange-600'],
        ['Biaya perusahaan', (float) ($period->total_employer_cost ?? 0), 'fa-building', 'bg-indigo-50 text-indigo-600'],
    ], fn ($r) => $r[1] != 0);
@endphp
<div class="space-y-6" x-data="{ confirm: false, action: '', title: '', body: '', btn: '', btnClass: '' }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-2xl font-bold text-gray-800">Penggajian {{ $label }}</h1>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $typeBadge }}">{{ $types[$ptype] ?? $ptype }}</span>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $badges[$period->status] ?? 'bg-gray-100 text-gray-700' }}">
                    @if($period->status !== 'DRAFT')<i class="fas fa-lock text-[9px]"></i>@endif {{ $statuses[$period->status] ?? $period->status }}
                </span>
            </div>
            @if(!$isRegular)
            <p class="text-sm text-gray-500 mt-1">
                @if($period->pay_date){{ $ptype === 'THR' ? 'Tanggal acuan THR' : 'Tanggal bayar' }} {{ \Illuminate\Support\Carbon::parse($period->pay_date)->translatedFormat('d M Y') }}@endif
                @if($ptype === 'BONUS' && $period->bonus_multiplier !== null) · pengali {{ rtrim(rtrim(number_format((float) $period->bonus_multiplier, 2, ',', '.'), '0'), ',') }}× gaji pokok @endif
            </p>
            @endif
            <p class="text-sm text-gray-500 mt-1">{{ $isRegular ? 'Periode absensi' : 'Bulan' }} {{ $start->translatedFormat('d M Y') }} – {{ $end->translatedFormat('d M Y') }}@if($period->calculated_at) · dihitung {{ \Illuminate\Support\Carbon::parse($period->calculated_at)->format('d/m/Y H:i') }}@endif</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('absensi.payroll.index') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium border border-gray-300 text-gray-700 bg-white hover:bg-gray-50">
                <i class="fas fa-arrow-left"></i> Daftar Periode
            </a>
            @if($canEdit && $period->status === 'DRAFT')
            <button type="button" @click="confirm = true; action = '{{ route('absensi.payroll.recalculate.update', $period) }}'; title = 'Hitung ulang slip?'; body = 'Semua slip draf dihitung ulang dari absensi, izin, lembur & profil gaji terbaru. Penyesuaian manual tetap dipertahankan.'; btn = 'Hitung Ulang'; btnClass = 'bg-indigo-600 hover:bg-indigo-700'"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700">
                <i class="fas fa-rotate"></i> Hitung Ulang
            </button>
            <button type="button" @click="confirm = true; action = '{{ route('absensi.payroll.approve.update', $period) }}'; title = {{ \Illuminate\Support\Js::from('Setujui periode ' . $label . '?') }}; body = {{ \Illuminate\Support\Js::from($approveBody) }}; btn = 'Setujui & Kunci'; btnClass = 'bg-green-600 hover:bg-green-700'"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white bg-green-600 hover:bg-green-700">
                <i class="fas fa-lock"></i> Setujui
            </button>
            @endif
            @if($canEdit && $period->status === 'APPROVED')
            <button type="button" @click="confirm = true; action = '{{ route('absensi.payroll.reopen.update', $period) }}'; title = {{ \Illuminate\Support\Js::from('Buka kembali periode ' . $label . '?') }}; body = 'Status kembali menjadi Draf, kunci absensi dilepas dan slip disembunyikan dari karyawan sampai disetujui lagi.'; btn = 'Buka Kembali'; btnClass = 'bg-amber-600 hover:bg-amber-700'"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white bg-amber-600 hover:bg-amber-700">
                <i class="fas fa-lock-open"></i> Buka Kembali
            </button>
            @endif
            @if($financeUrl && in_array($period->status, ['APPROVED', 'PAID'], true))
            <a href="{{ $financeUrl }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium text-white" style="background:#1d4ed8">
                <i class="fas fa-money-bill-transfer"></i> {{ $period->status === 'PAID' ? 'Lihat Pembayaran' : 'Bayar di Finance' }}
            </a>
            @endif
        </div>
    </div>

    @if(session('success'))<div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm">&#10004; {{ session('success') }}</div>@endif
    @if(session('error'))<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ session('error') }}</div>@endif
    @if($errors->any())<div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-700 text-sm">&#9888; {{ $errors->first() }}</div>@endif

    @if(!$isRegular && $period->status !== 'PAID')
    <div class="p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-sm flex gap-3">
        <i class="fas fa-gift mt-0.5"></i>
        <div>Periode <b>{{ $types[$ptype] ?? $ptype }}</b> dihitung terpisah dari gaji bulanan: tanpa potongan absensi, BPJS & kasbon. @if($ptype === 'THR')THR = upah × masa kerja/12 (maks 1× upah); karyawan dengan masa kerja &lt; 1 bulan tidak mendapat slip.@else Nominal bonus dapat ditambah per slip lewat penyesuaian manual.@endif Periode ini tidak mengunci absensi.</div>
    </div>
    @endif

    @if($period->status === 'DRAFT')
    <div class="p-4 bg-amber-50 border border-amber-200 rounded-xl text-amber-800 text-sm flex gap-3">
        <i class="fas fa-circle-info mt-0.5"></i>
        <div>Periode masih <b>Draf</b>: slip ikut diperbarui otomatis setiap ada perubahan absensi, izin, koreksi, lembur, jadwal atau profil gaji. Periode yang <b>disetujui akan terkunci</b> — absensi/izin/koreksi pada rentang tanggalnya tidak bisa diubah sampai periode dibuka kembali.</div>
    </div>
    @elseif($period->status === 'APPROVED')
    <div class="p-4 bg-blue-50 border border-blue-200 rounded-xl text-blue-800 text-sm flex gap-3">
        <i class="fas fa-lock mt-0.5"></i>
        <div>Periode <b>disetujui & terkunci</b>@if($period->approved_at) sejak {{ \Illuminate\Support\Carbon::parse($period->approved_at)->format('d/m/Y H:i') }}@endif. Absensi, izin & koreksi tanggal {{ $start->format('d/m/Y') }} – {{ $end->format('d/m/Y') }} tidak bisa diubah. Menunggu pembayaran oleh Finance @if($financeUrl) (<a href="{{ $financeUrl }}" class="underline font-medium">Pembayaran Gaji</a>)@endif. Untuk mengoreksi, buka kembali periode.</div>
    </div>
    @else
    <div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-800 text-sm flex gap-3">
        <i class="fas fa-circle-check mt-0.5"></i>
        <div>Periode <b>sudah dibayar</b>@if($period->paid_at) pada {{ \Illuminate\Support\Carbon::parse($period->paid_at)->format('d/m/Y') }}@endif dan terkunci permanen. Pengeluaran tercatat di Keuangan ({{ $isRegular ? 'kategori Gaji & Upah' : 'kategori ' . setting('payroll_thr_category', 'THR & Bonus') }}) — rincian transaksi kas di bawah.</div>
    </div>
    @endif

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        @foreach([
            ['Karyawan', $period->employee_count, 'fa-users', 'bg-indigo-50 text-indigo-600'],
            ['Bruto', $rp($period->total_gross), 'fa-arrow-trend-up', 'bg-blue-50 text-blue-600'],
            ['Potongan', $rp($period->total_deductions), 'fa-arrow-trend-down', 'bg-red-50 text-red-600'],
            ['Neto (dibayar)', $rp($period->total_net), 'fa-sack-dollar', 'bg-green-50 text-green-600'],
            ['Status', $statuses[$period->status] ?? $period->status, $period->status === 'DRAFT' ? 'fa-pen-ruler' : 'fa-lock', 'bg-amber-50 text-amber-600'],
        ] as [$lbl, $val, $icon, $color])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-gray-500 uppercase">{{ $lbl }}</p>
                <span class="w-9 h-9 rounded-lg {{ $color }} flex items-center justify-center"><i class="fas {{ $icon }}"></i></span>
            </div>
            <p class="text-xl font-bold text-gray-800 mt-2 whitespace-nowrap">{{ $val }}</p>
        </div>
        @endforeach
    </div>

    @if($extraTotals)
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        @foreach($extraTotals as [$lbl, $val, $icon, $color])
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 flex items-center gap-3">
            <span class="w-9 h-9 rounded-lg {{ $color }} flex items-center justify-center"><i class="fas {{ $icon }}"></i></span>
            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase">{{ $lbl }}</p>
                <p class="text-lg font-bold text-gray-800 whitespace-nowrap">{{ $rp($val) }}</p>
            </div>
        </div>
        @endforeach
    </div>
    <p class="text-xs text-gray-500 -mt-3"><i class="fas fa-circle-info text-blue-500"></i> Reimburse ikut dibayar bersama gaji (sudah termasuk di neto), cicilan kasbon dipotong dari slip, biaya perusahaan = iuran BPJS perusahaan + PPh ditanggung perusahaan (tidak mengurangi neto).</p>
    @endif

    @if(isset($cashTransactions) && $cashTransactions->isNotEmpty())
    @php $cashNet = $cashTransactions->sum(fn ($t) => $t->type === 'income' ? (float) $t->amount : -(float) $t->amount); @endphp
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
            <p class="font-semibold text-gray-800"><i class="fas fa-right-left text-blue-600"></i> Transaksi kas pembayaran</p>
            <p class="text-xs {{ abs($cashNet + (float) $period->total_net) < 0.5 ? 'text-green-700' : 'text-red-600' }}">
                Efek kas bersih {{ $rp($cashNet) }} @if(abs($cashNet + (float) $period->total_net) < 0.5)<i class="fas fa-circle-check"></i> cocok dengan neto @else <i class="fas fa-triangle-exclamation"></i> selisih {{ $rp($cashNet + (float) $period->total_net) }} @endif
            </p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-2 text-left">No. Transaksi</th>
                        <th class="px-4 py-2 text-left">Referensi</th>
                        <th class="px-4 py-2 text-left">Kategori</th>
                        <th class="px-4 py-2 text-left">Akun</th>
                        <th class="px-4 py-2 text-right">Jumlah</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($cashTransactions as $t)
                    <tr>
                        <td class="px-4 py-2 font-mono text-xs text-gray-700">{{ $t->trx_number }}</td>
                        <td class="px-4 py-2 font-mono text-xs text-gray-500">{{ $t->reference }}</td>
                        <td class="px-4 py-2 text-gray-700">{{ $t->category?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-gray-600">{{ $t->account?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-right whitespace-nowrap font-medium {{ $t->type === 'income' ? 'text-green-700' : 'text-red-600' }}">{{ $t->type === 'income' ? '+' : '−' }}{{ $rp($t->amount) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    <form method="GET" class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <div class="col-span-2 md:col-span-1">
            <label class="block text-xs font-medium text-gray-600 mb-1">Cari</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama / kode / no. slip" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Departemen</label>
            <select name="department_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua</option>
                <option value="none" @selected(request('department_id') === 'none')>Tanpa departemen</option>
                @foreach($departments as $d)<option value="{{ $d->id }}" @selected((string) request('department_id') === (string) $d->id)>{{ $d->name }}</option>@endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button class="flex-1 px-4 py-2 rounded-lg text-sm text-white" style="background:#1d4ed8"><i class="fas fa-filter"></i> Filter</button>
            <a href="{{ route('absensi.payroll.show', $period) }}" class="px-3 py-2 rounded-lg text-sm border border-gray-300 text-gray-600"><i class="fas fa-rotate-left"></i></a>
        </div>
    </form>

    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Karyawan</th>
                        <th class="px-3 py-3 text-right" title="Hari kerja terjadwal">Hari Kerja</th>
                        <th class="px-3 py-3 text-right">Hadir</th>
                        <th class="px-3 py-3 text-right">Telat</th>
                        <th class="px-3 py-3 text-right" title="Izin dibayar / tidak dibayar">Izin</th>
                        <th class="px-3 py-3 text-right">Alpa</th>
                        <th class="px-3 py-3 text-right">Lembur</th>
                        <th class="px-4 py-3 text-right">Bruto</th>
                        <th class="px-4 py-3 text-right">Potongan</th>
                        <th class="px-4 py-3 text-right">Neto</th>
                        <th class="px-4 py-3 text-right">Slip</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($payslips as $s)
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-800">{{ $s->employee?->full_name ?? '-' }}</p>
                            <p class="text-xs text-gray-400">{{ $s->employee?->employee_code }}@if($s->employee?->department) · {{ $s->employee->department->name }}@endif · {{ $s->salary_type === 'DAILY' ? 'Harian' : 'Bulanan' }}</p>
                            @if(!empty($s->adjustments))<p class="text-[11px] text-indigo-600 mt-0.5"><i class="fas fa-sliders"></i> {{ count($s->adjustments) }} penyesuaian manual</p>@endif
                        </td>
                        <td class="px-3 py-3 text-right text-gray-700">{{ $s->scheduled_days }}</td>
                        <td class="px-3 py-3 text-right text-gray-700">{{ $s->present_days }}</td>
                        <td class="px-3 py-3 text-right whitespace-nowrap {{ $s->late_count ? 'text-amber-600' : 'text-gray-400' }}">{{ $s->late_count }}@if($s->late_minutes)<span class="text-[11px]"> ({{ $s->late_minutes }}m)</span>@endif</td>
                        <td class="px-3 py-3 text-right whitespace-nowrap text-gray-700">{{ $s->paid_leave_days }}@if($s->unpaid_leave_days)<span class="text-[11px] text-red-500"> +{{ $s->unpaid_leave_days }}</span>@endif</td>
                        <td class="px-3 py-3 text-right {{ $s->absent_days ? 'text-red-600 font-medium' : 'text-gray-400' }}">{{ $s->absent_days }}</td>
                        <td class="px-3 py-3 text-right whitespace-nowrap text-gray-700">{{ rtrim(rtrim(number_format((float) $s->overtime_hours, 2, ',', '.'), '0'), ',') }} j</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-700">{{ $rp($s->gross) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-red-600">{{ $rp($s->total_deductions) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap font-semibold text-gray-800">{{ $rp($s->net) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('absensi.payroll.payslip.show', $s) }}" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg hover:bg-blue-50" title="Detail slip"><i class="fas fa-eye text-xs"></i></a>
                            <a href="{{ route('absensi.payroll.payslip.show', [$s, 'pdf' => 1]) }}" target="_blank" class="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50" title="PDF"><i class="fas fa-file-pdf text-xs"></i></a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="11" class="px-4 py-10 text-center text-gray-400">Belum ada slip. Pastikan karyawan sudah punya profil gaji aktif di menu <a href="{{ route('absensi.salaries.index') }}" class="text-blue-600 hover:underline">Gaji Karyawan</a>, lalu klik Hitung Ulang.</td></tr>
                    @endforelse
                </tbody>
                @if($payslips->isNotEmpty())
                <tfoot class="bg-gray-50 font-semibold text-gray-800">
                    <tr>
                        <td class="px-4 py-3" colspan="7">Total {{ $payslips->count() }} slip{{ (request('search') || request('department_id')) ? ' (sesuai filter)' : '' }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $rp($payslips->sum('gross')) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-red-600">{{ $rp($payslips->sum('total_deductions')) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">{{ $rp($payslips->sum('net')) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

    {{-- Modal konfirmasi aksi periode --}}
    <div x-show="confirm" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" @click.self="confirm=false">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
            <form :action="action" method="POST" class="p-6 space-y-4">
                @csrf
                <h3 class="text-lg font-bold text-gray-800" x-text="title"></h3>
                <p class="text-sm text-gray-600" x-text="body"></p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="confirm=false" class="px-4 py-2 rounded-lg text-sm border border-gray-300 text-gray-600">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg text-sm text-white" :class="btnClass" x-text="btn"></button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
