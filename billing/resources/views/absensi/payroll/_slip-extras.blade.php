{{--
    Informasi tambahan slip (kontrak v2 §4/§11): iuran BPJS perusahaan & rincian PPh 21.
    Variabel: $payslip, $lines (PayrollService::payslipLines → key 'employer' & 'tax').
--}}
@php
    $rpx = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $employerLines = collect($lines['employer'] ?? ($payslip->employer_contributions ?? []))
        ->filter(fn ($l) => is_array($l) && (float) ($l['amount'] ?? 0) != 0)->values();
    $tax = $lines['tax'] ?? ($payslip->tax_details ?? null);
    $tax = is_array($tax) && $tax ? $tax : null;
    $taxMethods = \App\Http\Controllers\SalaryProfileController::TAX_METHODS;
    // Nominal PPh: dari tax_details.amount, atau baris potongan TAX.
    $taxAmount = $tax['amount'] ?? collect($lines['deductions'] ?? [])->firstWhere('code', 'TAX')['amount'] ?? null;
    $annualLabels = [
        'taxable_gross' => 'Bruto pajak setahun', 'gross' => 'Bruto setahun', 'bruto' => 'Bruto setahun',
        'biaya_jabatan' => 'Biaya jabatan', 'iuran_pensiun' => 'Iuran JHT + JP karyawan', 'pension' => 'Iuran JHT + JP karyawan',
        'netto' => 'Penghasilan neto', 'ptkp' => 'PTKP', 'pkp' => 'PKP (dibulatkan ribuan)',
        'pph_terutang' => 'PPh 21 terutang setahun', 'annual_tax' => 'PPh 21 terutang setahun',
        'tax_paid' => 'PPh 21 dipotong Jan–Nov', 'months' => 'Jumlah bulan', 'ytd_tax' => 'PPh 21 dipotong bulan sebelumnya', 'paid_before' => 'PPh 21 dipotong sebelumnya', 'pph_dipotong' => 'PPh 21 dipotong sebelumnya',
    ];
    $tenure = (($payslip->period?->type ?? 'REGULAR') === 'THR') ? $payslip->tenure_months : null;
@endphp
@if($employerLines->isNotEmpty() || $tax || $tenure !== null)
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    @if($employerLines->isNotEmpty())
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100">
            <p class="font-semibold text-gray-800"><i class="fas fa-building text-indigo-600"></i> Iuran perusahaan</p>
            <p class="text-xs text-gray-500">Informasi — dibayar perusahaan, tidak mengurangi gaji bersih.</p>
        </div>
        <table class="w-full text-sm">
            <tbody class="divide-y divide-gray-100">
                @foreach($employerLines as $l)
                <tr><td class="px-4 py-2 text-gray-700">{{ $l['label'] ?? ($l['code'] ?? '-') }}</td><td class="px-4 py-2 text-right whitespace-nowrap text-gray-800">{{ $rpx($l['amount'] ?? 0) }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr class="bg-gray-50 font-semibold"><td class="px-4 py-2">Total iuran perusahaan</td><td class="px-4 py-2 text-right whitespace-nowrap">{{ $rpx($employerLines->sum(fn ($l) => (float) ($l['amount'] ?? 0))) }}</td></tr></tfoot>
        </table>
    </div>
    @endif

    @if($tax || $tenure !== null)
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-gray-100 font-semibold text-gray-800"><i class="fas fa-receipt text-amber-600"></i> Rincian PPh 21</div>
        <dl class="text-sm divide-y divide-gray-100">
            @if($tenure !== null)
            <div class="px-4 py-2 flex justify-between gap-3"><dt class="text-gray-500">Masa kerja</dt><dd class="text-gray-800">{{ (int) $tenure }} bulan</dd></div>
            @endif
            @if($tax)
            <div class="px-4 py-2 flex justify-between gap-3"><dt class="text-gray-500">Metode</dt><dd class="text-gray-800">{{ $taxMethods[$tax['method'] ?? ''] ?? ($tax['method'] ?? '-') }}</dd></div>
            @if(!empty($tax['ptkp']))
            <div class="px-4 py-2 flex justify-between gap-3"><dt class="text-gray-500">Status PTKP</dt><dd class="text-gray-800">{{ $tax['ptkp'] }}@if(!empty($tax['category'])) · kategori TER {{ $tax['category'] }}@endif</dd></div>
            @endif
            @if(isset($tax['rate']) && $tax['rate'] !== null)
            <div class="px-4 py-2 flex justify-between gap-3"><dt class="text-gray-500">Tarif</dt><dd class="text-gray-800">{{ rtrim(rtrim(number_format((float) $tax['rate'], 2, ',', '.'), '0'), ',') }}%</dd></div>
            @endif
            @if(isset($tax['taxable_gross']))
            <div class="px-4 py-2 flex justify-between gap-3"><dt class="text-gray-500">Bruto kena pajak</dt><dd class="text-gray-800 whitespace-nowrap">{{ $rpx($tax['taxable_gross']) }}</dd></div>
            @endif
            @if(!empty($tax['annual']) && is_array($tax['annual']))
            <div class="px-4 py-2 bg-amber-50/50">
                <p class="text-xs font-semibold text-amber-700 uppercase mb-1">Perhitungan ulang setahun (Pasal 17)</p>
                @foreach($tax['annual'] as $k => $v)
                @if(is_scalar($v))
                <div class="flex justify-between gap-3 py-0.5"><span class="text-gray-500">{{ $annualLabels[$k] ?? ucfirst(str_replace('_', ' ', (string) $k)) }}</span><span class="text-gray-800 whitespace-nowrap">{{ in_array($k, ['months', 'rate', 'year'], true) ? $v : (is_bool($v) ? ($v ? 'Ya' : 'Tidak') : (is_numeric($v) ? $rpx($v) : $v)) }}</span></div>
                @endif
                @endforeach
            </div>
            @endif
            @if($taxAmount !== null)
            <div class="px-4 py-2 flex justify-between gap-3 font-semibold"><dt>PPh 21 bulan ini</dt><dd class="whitespace-nowrap">{{ $rpx($taxAmount) }}</dd></div>
            @endif
            @if(!empty($tax['borne_by_company']) || !empty($tax['tax_borne_by_company']))
            <div class="px-4 py-2 text-xs text-indigo-700"><i class="fas fa-circle-info"></i> PPh 21 ditanggung perusahaan — tidak dipotong dari gaji, tetap dilaporkan.</div>
            @endif
            @endif
        </dl>
    </div>
    @endif
</div>
@endif
