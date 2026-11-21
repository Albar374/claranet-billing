{{--
    Bukti Potong PPh 21 tahunan (format ringkas 1721-A1) — PDF A4 (DomPDF), view standalone.
    Dipakai web HR (absensi.payroll.a1 ?pdf=1), Slip Saya (absensi.my-payslips.a1) & API aplikasi.
    Variabel: $employee (HrEmployee), $year (int), $summary (PayrollTax::annualSummary), $company (array).
--}}
@php
    $company = $company ?? \App\Http\Controllers\PayrollController::companyInfo();
    $rp = fn ($v) => number_format((float) $v, 0, ',', '.');
    $emp = $summary['employee'] ?? [];
    $employee->loadMissing(['position', 'department']);
    $months = collect($summary['months'] ?? []);
    $regular = $months->where('type', 'REGULAR');
    $first = $regular->first()['period'] ?? ($months->first()['period'] ?? null);
    $last  = $regular->last()['period'] ?? ($months->last()['period'] ?? null);
    $masa = ($first ? (int) substr($first, 5, 2) : 1) . ' – ' . ($last ? (int) substr($last, 5, 2) : 12);
    $typeLabel = \App\Http\Controllers\PayrollController::TYPES;
    $monthLabel = fn ($p) => \App\Http\Controllers\PayrollController::periodLabel($p);
    $rows = [
        ['1', 'Gaji / pensiun atau THT / JHT', $summary['gross_salary'] ?? 0],
        ['2', 'Tunjangan PPh', $summary['tunjangan_pph'] ?? 0],
        ['3', 'Tunjangan lainnya, uang lembur, dsb.', 0],
        ['4', 'Honorarium dan imbalan lain sejenisnya', 0],
        ['5', 'Premi asuransi yang dibayar pemberi kerja', $summary['premi_asuransi'] ?? 0],
        ['6', 'Penerimaan dalam bentuk natura & kenikmatan lainnya', 0],
        ['7', 'Tantiem, bonus, gratifikasi, jasa produksi & THR', $summary['bonus_thr'] ?? 0],
        ['8', 'JUMLAH PENGHASILAN BRUTO (1 s/d 7)', $summary['bruto'] ?? 0, 'b'],
        ['9', 'Biaya jabatan', $summary['biaya_jabatan'] ?? 0],
        ['10', 'Iuran pensiun atau iuran THT / JHT', $summary['iuran_pensiun'] ?? 0],
        ['11', 'JUMLAH PENGURANGAN (9 s/d 10)', (float) ($summary['biaya_jabatan'] ?? 0) + (float) ($summary['iuran_pensiun'] ?? 0), 'b'],
        ['12', 'Jumlah penghasilan neto (8 − 11)', $summary['netto'] ?? 0, 'b'],
        ['13', 'Penghasilan neto masa sebelumnya', 0],
        ['14', 'Jumlah penghasilan neto untuk penghitungan PPh 21 (setahun / disetahunkan)', $summary['netto'] ?? 0],
        ['15', 'Penghasilan Tidak Kena Pajak (PTKP)', $summary['ptkp'] ?? 0],
        ['16', 'Penghasilan Kena Pajak setahun / disetahunkan (14 − 15)', $summary['pkp'] ?? 0],
        ['17', 'PPh Pasal 21 atas penghasilan kena pajak setahun / disetahunkan', $summary['pph_terutang'] ?? 0],
        ['18', 'PPh Pasal 21 yang telah dipotong masa sebelumnya', 0],
        ['19', 'PPh Pasal 21 terutang', $summary['pph_terutang'] ?? 0, 'b'],
        ['20', 'PPh Pasal 21 yang telah dipotong & dilunasi', $summary['pph_dipotong'] ?? 0, 'b'],
    ];
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Bukti Potong 1721-A1 {{ $year }} — {{ $emp['name'] ?? $employee->full_name }}</title>
<style>
    * { box-sizing: border-box; }
    @page { margin: 26px 30px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #1f2937; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: top; }
    .company { font-size: 14px; font-weight: bold; color: #1e3a8a; }
    .muted { color: #6b7280; font-size: 8.5px; }
    .title { text-align: right; }
    .title h1 { margin: 0; font-size: 15px; color: #111827; }
    hr { border: 0; border-top: 2px solid #1d4ed8; margin: 8px 0 10px; }
    .sec { background: #1d4ed8; color: #fff; font-weight: bold; padding: 4px 6px; margin-top: 10px; font-size: 9.5px; }
    .kv td { padding: 2px 4px; }
    .kv .k { color: #6b7280; width: 22%; }
    .grid td, .grid th { border: 1px solid #d1d5db; padding: 4px 6px; }
    .grid th { background: #f3f4f6; text-align: left; font-size: 8.5px; text-transform: uppercase; }
    .grid td.r { text-align: right; white-space: nowrap; width: 22%; }
    .grid td.n { width: 6%; text-align: center; color: #6b7280; }
    .grid tr.b td { font-weight: bold; background: #f9fafb; }
    .sign td { padding-top: 4px; vertical-align: bottom; }
    .foot { color: #9ca3af; font-size: 8px; margin-top: 12px; }
</style>
</head>
<body>
    <table class="head">
        <tr>
            <td style="width:60%">
                @if(!empty($company['logo']))<img src="{{ $company['logo'] }}" alt="Logo" style="height:36px;margin-bottom:4px;display:block">@endif
                <div class="company">{{ $company['name'] ?? '' }}</div>
                @if(!empty($company['address']))<div class="muted">{{ $company['address'] }}</div>@endif
            </td>
            <td class="title">
                <h1>BUKTI PEMOTONGAN PPh PASAL 21</h1>
                <div style="margin-top:2px">Pegawai Tetap — Format 1721-A1</div>
                <div class="muted">Tahun pajak {{ $year }} · Masa {{ $masa }}</div>
            </td>
        </tr>
    </table>
    <hr>

    <div class="sec">A. IDENTITAS PENERIMA PENGHASILAN</div>
    <table class="kv">
        <tr>
            <td class="k">Nama</td><td style="width:28%"><b>{{ $emp['name'] ?? $employee->full_name }}</b></td>
            <td class="k">Status PTKP</td><td>{{ $emp['ptkp'] ?? '-' }}</td>
        </tr>
        <tr>
            <td class="k">NIK</td><td>{{ ($emp['nik'] ?? null) ?: '-' }}</td>
            <td class="k">Jabatan</td><td>{{ $employee->position?->name ?? $employee->title ?? '-' }}</td>
        </tr>
        <tr>
            <td class="k">NPWP</td><td>{{ ($emp['npwp'] ?? null) ?: '-' }}</td>
            <td class="k">Kode karyawan</td><td>{{ $emp['code'] ?? $employee->employee_code ?? '-' }}</td>
        </tr>
        <tr>
            <td class="k">Alamat</td><td colspan="3">{{ $employee->address ?? '-' }}</td>
        </tr>
    </table>

    <div class="sec">B. RINCIAN PENGHASILAN DAN PENGHITUNGAN PPh PASAL 21</div>
    <table class="grid">
        <tr><th style="width:6%">No</th><th>Uraian</th><th style="text-align:right">Jumlah (Rp)</th></tr>
        @foreach($rows as $row)
        <tr class="{{ ($row[3] ?? '') === 'b' ? 'b' : '' }}">
            <td class="n">{{ $row[0] }}</td>
            <td>{{ $row[1] }}</td>
            <td class="r">{{ $rp($row[2]) }}</td>
        </tr>
        @endforeach
    </table>

    @if($months->isNotEmpty())
    <div class="sec">RINCIAN PER MASA PAJAK</div>
    <table class="grid">
        <tr><th>Masa</th><th style="text-align:right">Bruto kena pajak (Rp)</th><th style="text-align:right">PPh 21 (Rp)</th></tr>
        @foreach($months as $m)
        <tr>
            <td>{{ $monthLabel($m['period'] ?? '') }}@if(($m['type'] ?? 'REGULAR') !== 'REGULAR') ({{ $typeLabel[$m['type']] ?? $m['type'] }})@endif</td>
            <td class="r">{{ $rp($m['taxable_gross'] ?? 0) }}</td>
            <td class="r">{{ $rp($m['tax'] ?? 0) }}</td>
        </tr>
        @endforeach
    </table>
    @endif

    <div class="sec">C. IDENTITAS PEMOTONG</div>
    <table class="sign">
        <tr>
            <td style="width:60%">
                <div>Nama pemotong: <b>{{ $company['name'] ?? '' }}</b></div>
                <div class="muted">NPWP pemotong: {{ setting('company_npwp', '-') ?: '-' }}</div>
            </td>
            <td style="text-align:center">
                <div>{{ now()->translatedFormat('d F Y') }}</div>
                <div style="height:52px"></div>
                <div><b>HRD / Keuangan</b></div>
            </td>
        </tr>
    </table>

    <div class="foot">
        Dokumen dibuat otomatis oleh sistem dari slip gaji yang sudah dibayar · dicetak {{ now()->format('d/m/Y H:i') }}.
        Bukti potong ini bersifat informasi internal; bukti potong resmi diterbitkan melalui aplikasi DJP (e-Bupot).
    </div>
</body>
</html>
