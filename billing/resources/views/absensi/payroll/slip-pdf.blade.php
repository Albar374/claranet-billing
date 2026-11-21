{{--
    Slip gaji PDF (A4, DomPDF) — view standalone, dipakai web HR, "Slip Gaji Saya" & API aplikasi.
    Variabel: $payslip (HrPayslip + period, employee.department/position), $lines (PayrollService::payslipLines),
    $company (array name/address/phone/email/logo — opsional, default dari setting()).
--}}
@php
    $company = $company ?? (class_exists(\App\Http\Controllers\PayrollController::class)
        ? \App\Http\Controllers\PayrollController::companyInfo()
        : ['name' => setting('company_name', config('app.name')), 'address' => setting('company_address', ''), 'phone' => setting('company_phone', ''), 'email' => setting('company_email', ''), 'logo' => null]);
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $emp = $payslip->employee;
    $per = $payslip->period;
    $periodLabel = $per && preg_match('/^\d{4}-\d{2}$/', (string) $per->period)
        ? \Illuminate\Support\Carbon::createFromFormat('!Y-m', $per->period)->translatedFormat('F Y')
        : (string) ($per->period ?? '');
    $statusLabel = ['DRAFT' => 'DRAF', 'APPROVED' => 'DISETUJUI', 'PAID' => 'DIBAYAR'][$payslip->status] ?? $payslip->status;
    $earnings    = $lines['earnings'] ?? [];
    $deductions  = $lines['deductions'] ?? [];
    foreach ($lines['adjustments'] ?? [] as $a) {
        $amt = (float) ($a['amount'] ?? 0);
        if ($amt > 0) $earnings[] = ['label' => ($a['label'] ?? '-') . ' (penyesuaian)', 'amount' => $amt];
        elseif ($amt < 0) $deductions[] = ['label' => ($a['label'] ?? '-') . ' (penyesuaian)', 'amount' => abs($amt)];
    }
    $rows = max(count($earnings), count($deductions), 1);
    // Kontrak v2: tipe periode, iuran perusahaan & rincian pajak.
    $ptype = $per->type ?? 'REGULAR';
    if ($ptype !== 'REGULAR' && $per) {
        $periodLabel = (trim((string) ($per->label ?? '')) ?: ($ptype === 'THR' ? 'THR' : 'Bonus')) . ' · ' . $periodLabel;
    }
    $employer = collect($lines['employer'] ?? ($payslip->employer_contributions ?? []))
        ->filter(fn ($l) => is_array($l) && (float) ($l['amount'] ?? 0) != 0)->values();
    $tax = $lines['tax'] ?? ($payslip->tax_details ?? null);
    $tax = is_array($tax) && $tax ? $tax : null;
    $taxMethodLabel = ['NONE' => 'Tidak dipotong', 'PERCENT' => 'Persen sederhana', 'TER' => 'TER (PP 58/2023)'];
    $taxAmount = $tax['amount'] ?? collect($lines['deductions'] ?? [])->firstWhere('code', 'TAX')['amount'] ?? null;
    $hours = rtrim(rtrim(number_format((float) $payslip->overtime_hours, 2, ',', '.'), '0'), ',');
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Slip Gaji {{ $payslip->slip_number }}</title>
<style>
    * { box-sizing: border-box; }
    @page { margin: 28px 32px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #1f2937; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: top; }
    .company { font-size: 15px; font-weight: bold; color: #1e3a8a; }
    .muted { color: #6b7280; font-size: 9.5px; }
    .title { text-align: right; }
    .title h1 { margin: 0; font-size: 18px; letter-spacing: 1px; color: #111827; }
    .badge { display: inline-block; padding: 2px 8px; border-radius: 8px; font-size: 9px; font-weight: bold; background: #e0e7ff; color: #3730a3; }
    .badge.paid { background: #dcfce7; color: #166534; }
    .badge.draft { background: #fef3c7; color: #92400e; }
    hr { border: 0; border-top: 2px solid #1d4ed8; margin: 10px 0 12px; }
    .info td { padding: 2px 0; }
    .info .k { color: #6b7280; width: 26%; }
    .box { border: 1px solid #e5e7eb; }
    .att th, .att td { border: 1px solid #e5e7eb; padding: 5px 4px; text-align: center; }
    .att th { background: #f3f4f6; font-size: 8.5px; text-transform: uppercase; color: #374151; }
    .att td { font-size: 11px; font-weight: bold; }
    .lines th { background: #f3f4f6; text-align: left; padding: 6px 8px; font-size: 9.5px; text-transform: uppercase; color: #374151; border: 1px solid #e5e7eb; }
    .lines td { padding: 5px 8px; border-left: 1px solid #e5e7eb; border-right: 1px solid #e5e7eb; }
    .lines td.r { text-align: right; white-space: nowrap; }
    .lines tr.tot td { border-top: 1px solid #d1d5db; border-bottom: 1px solid #e5e7eb; background: #f9fafb; font-weight: bold; }
    .net { margin-top: 12px; background: #1d4ed8; color: #fff; }
    .net td { padding: 10px 12px; }
    .net .amt { text-align: right; font-size: 17px; font-weight: bold; }
    .sign td { padding-top: 6px; text-align: center; vertical-align: bottom; }
    .foot { color: #9ca3af; font-size: 8.5px; margin-top: 16px; }
</style>
</head>
<body>
    <table class="head">
        <tr>
            <td style="width:60%">
                @if(!empty($company['logo']))<img src="{{ $company['logo'] }}" alt="Logo" style="height:40px;margin-bottom:4px;display:block">@endif
                <div class="company">{{ $company['name'] ?? '' }}</div>
                @if(!empty($company['address']))<div class="muted">{{ $company['address'] }}</div>@endif
                <div class="muted">
                    @if(!empty($company['phone']))Telp: {{ $company['phone'] }}@endif
                    @if(!empty($company['phone']) && !empty($company['email'])) · @endif
                    @if(!empty($company['email'])){{ $company['email'] }}@endif
                </div>
            </td>
            <td class="title">
                <h1>SLIP GAJI</h1>
                <div style="margin-top:3px">{{ $periodLabel }}</div>
                <div class="muted">{{ $payslip->slip_number }}</div>
                <div style="margin-top:4px"><span class="badge {{ $payslip->status === 'PAID' ? 'paid' : ($payslip->status === 'DRAFT' ? 'draft' : '') }}">{{ $statusLabel }}</span></div>
            </td>
        </tr>
    </table>
    <hr>

    <table class="info">
        <tr>
            <td class="k">Nama</td><td style="width:24%"><b>{{ $emp?->full_name ?? '-' }}</b></td>
            <td class="k">{{ $ptype === 'REGULAR' ? 'Periode absensi' : 'Periode' }}</td>
            <td>@if($per){{ \Illuminate\Support\Carbon::parse($per->start_date)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($per->end_date)->format('d/m/Y') }}@else - @endif</td>
        </tr>
        <tr>
            <td class="k">Kode karyawan</td><td>{{ $emp?->employee_code ?? '-' }}</td>
            <td class="k">Tipe gaji</td><td>{{ $payslip->salary_type === 'DAILY' ? 'Harian' : 'Bulanan' }}</td>
        </tr>
        <tr>
            <td class="k">Jabatan</td><td>{{ $emp?->position?->name ?? $emp?->title ?? '-' }}</td>
            <td class="k">Rekening</td>
            <td>@if($payslip->bank_account_number){{ $payslip->bank_name }} {{ $payslip->bank_account_number }}@else - @endif</td>
        </tr>
        <tr>
            <td class="k">Departemen</td><td>{{ $emp?->department?->name ?? '-' }}</td>
            <td class="k">Atas nama</td><td>{{ $payslip->bank_account_holder ?: ($payslip->bank_account_number ? ($emp?->full_name ?? '-') : '-') }}</td>
        </tr>
    </table>

    @if($ptype === 'REGULAR')
    <table class="att" style="margin-top:12px">
        <tr>
            <th>Hari kerja</th><th>Hadir</th><th>Telat</th><th>Menit telat</th><th>Pulang cepat</th>
            <th>Izin dibayar</th><th>Izin tdk dibayar</th><th>Alpa</th><th>Lembur (jam)</th>
        </tr>
        <tr>
            <td>{{ $payslip->scheduled_days }}</td><td>{{ $payslip->present_days }}</td><td>{{ $payslip->late_count }}</td>
            <td>{{ $payslip->late_minutes }}</td><td>{{ $payslip->early_leave_count }}</td><td>{{ $payslip->paid_leave_days }}</td>
            <td>{{ $payslip->unpaid_leave_days }}</td><td>{{ $payslip->absent_days }}</td><td>{{ $hours }}</td>
        </tr>
    </table>
    @elseif($payslip->tenure_months !== null)
    <div class="muted" style="margin-top:10px">Masa kerja: <b>{{ (int) $payslip->tenure_months }} bulan</b>@if($per?->pay_date) (s/d {{ \Illuminate\Support\Carbon::parse($per->pay_date)->format('d/m/Y') }})@endif</div>
    @endif

    <table class="lines" style="margin-top:12px">
        <tr>
            <th colspan="2" style="width:50%">Pendapatan</th>
            <th colspan="2" style="width:50%">Potongan</th>
        </tr>
        @for($i = 0; $i < $rows; $i++)
        <tr>
            <td>{{ $earnings[$i]['label'] ?? '' }}</td>
            <td class="r">{{ isset($earnings[$i]) ? $rp($earnings[$i]['amount'] ?? 0) : '' }}</td>
            <td>{{ $deductions[$i]['label'] ?? '' }}</td>
            <td class="r">{{ isset($deductions[$i]) ? $rp($deductions[$i]['amount'] ?? 0) : '' }}</td>
        </tr>
        @endfor
        <tr class="tot">
            <td>Total bruto</td><td class="r">{{ $rp($payslip->gross) }}</td>
            <td>Total potongan</td><td class="r">{{ $rp($payslip->total_deductions) }}</td>
        </tr>
    </table>

    <table class="net">
        <tr>
            <td>GAJI BERSIH (TAKE HOME PAY)</td>
            <td class="amt">{{ $rp($payslip->net) }}</td>
        </tr>
    </table>

    @if($employer->isNotEmpty() || $tax)
    <table style="margin-top:12px">
        <tr>
            <td style="width:50%;vertical-align:top;padding-right:6px">
                @if($employer->isNotEmpty())
                <table class="lines">
                    <tr><th colspan="2">Iuran perusahaan (informasi)</th></tr>
                    @foreach($employer as $l)
                    <tr><td>{{ $l['label'] ?? ($l['code'] ?? '-') }}</td><td class="r">{{ $rp($l['amount'] ?? 0) }}</td></tr>
                    @endforeach
                    <tr class="tot"><td>Total</td><td class="r">{{ $rp($employer->sum(fn ($l) => (float) ($l['amount'] ?? 0))) }}</td></tr>
                </table>
                <div class="muted" style="margin-top:3px">Dibayar perusahaan, tidak mengurangi gaji bersih.</div>
                @endif
            </td>
            <td style="width:50%;vertical-align:top;padding-left:6px">
                @if($tax)
                <table class="lines">
                    <tr><th colspan="2">Rincian PPh 21</th></tr>
                    <tr><td>Metode</td><td class="r">{{ $taxMethodLabel[$tax['method'] ?? ''] ?? ($tax['method'] ?? '-') }}</td></tr>
                    @if(!empty($tax['ptkp']))<tr><td>Status PTKP</td><td class="r">{{ $tax['ptkp'] }}@if(!empty($tax['category'])) (kat. {{ $tax['category'] }})@endif</td></tr>@endif
                    @if(isset($tax['rate']) && $tax['rate'] !== null)<tr><td>Tarif</td><td class="r">{{ rtrim(rtrim(number_format((float) $tax['rate'], 2, ',', '.'), '0'), ',') }}%</td></tr>@endif
                    @if(isset($tax['taxable_gross']))<tr><td>Bruto kena pajak</td><td class="r">{{ $rp($tax['taxable_gross']) }}</td></tr>@endif
                    @if(!empty($tax['annual']) && is_array($tax['annual']))<tr><td colspan="2" class="muted">Desember / bulan terakhir: dihitung ulang setahun (Pasal 17).</td></tr>@endif
                    @if($taxAmount !== null)<tr class="tot"><td>PPh 21</td><td class="r">{{ $rp($taxAmount) }}</td></tr>@endif
                </table>
                @if(!empty($tax['borne_by_company']) || !empty($tax['tax_borne_by_company']))<div class="muted" style="margin-top:3px">PPh 21 ditanggung perusahaan.</div>@endif
                @endif
            </td>
        </tr>
    </table>
    @endif

    @if($payslip->notes)<div class="muted" style="margin-top:8px">Catatan: {{ $payslip->notes }}</div>@endif

    <table class="sign" style="margin-top:28px">
        <tr>
            <td style="width:50%">Diterima oleh,</td>
            <td style="width:50%">{{ $company['name'] ?? '' }}</td>
        </tr>
        <tr>
            <td style="height:60px"></td><td></td>
        </tr>
        <tr>
            <td><b>{{ $emp?->full_name ?? '' }}</b></td>
            <td><b>HRD / Keuangan</b></td>
        </tr>
    </table>

    <div class="foot">
        Dokumen dibuat otomatis oleh sistem{{ $per?->paid_at ? ' · dibayar ' . \Illuminate\Support\Carbon::parse($per->paid_at)->format('d/m/Y') : '' }} · dicetak {{ now()->format('d/m/Y H:i') }}.
    </div>
</body>
</html>
