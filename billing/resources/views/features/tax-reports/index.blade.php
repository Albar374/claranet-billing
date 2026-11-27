@extends('layouts.app')
@section('title', 'Laporan Pajak & Regulasi')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-landmark mr-1"></i> Laporan Pajak & Regulasi</span>
@endsection

@section('content')
@php
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',') . '%';
    $months = [];
    for ($i = 1; $i <= 12; $i++) $months[$i] = \Carbon\Carbon::create(2000, $i, 1)->locale('id')->isoFormat('MMMM');
    $periodLabel = \Carbon\Carbon::create($year, $month, 1)->locale('id')->isoFormat('MMMM YYYY');
    $bhpLabel = $scope === 'year' ? 'Tahun ' . $year : $periodLabel;
    $q = ['year' => $year, 'month' => $month, 'scope' => $scope];
    $npwpRows = array_values(array_filter($rows, fn ($r) => $r['has_npwp']));
@endphp
<div class="space-y-5">

    <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Laporan Pajak & Regulasi</h1>
            <p class="text-gray-500 text-sm mt-1">PPN keluaran, ekspor CSV e-Faktur, dan rekap BHP Telekomunikasi / USO — <b>{{ $company }}</b>.</p>
        </div>
        <form method="GET" class="flex flex-wrap gap-2 items-end">
            <div>
                <label class="block text-xs text-gray-500 mb-1">Bulan</label>
                <select name="month" class="{{ $inp }} bg-white w-36">
                    @foreach($months as $n => $label)<option value="{{ $n }}" @selected($month === $n)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Tahun</label>
                <input type="number" name="year" value="{{ $year }}" min="2000" max="2100" class="{{ $inp }} w-24">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">Rekap BHP/USO</label>
                <select name="scope" class="{{ $inp }} bg-white w-32">
                    <option value="month" @selected($scope === 'month')>Bulanan</option>
                    <option value="year" @selected($scope === 'year')>Tahunan</option>
                </select>
            </div>
            <button class="px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"><i class="fas fa-filter mr-1"></i> Tampilkan</button>
        </form>
    </div>

    @if(!$settings['enabled'])
    <div class="px-4 py-3 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-pause mr-1"></i> Laporan Pajak & Regulasi <b>dinonaktifkan</b> — ekspor tidak tersedia. Aktifkan di Pengaturan Tarif di bawah.
    </div>
    @endif
    @if(!$hasNpwp)
    <div class="px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <i class="fas fa-triangle-exclamation mr-1"></i> Kolom NPWP pelanggan belum ada (jalankan <code>php artisan migrate</code>). CSV e-Faktur akan kosong.
    </div>
    @endif

    {{-- PPN keluaran --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-receipt text-blue-500 mr-1"></i> PPN Keluaran — {{ $periodLabel }}</h2>
            @if($settings['enabled'])
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('tax-reports.export-coretax', $q) }}" class="inline-flex items-center gap-1 px-3 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700"
                   @if($settings['seller_npwp'] === '') title="Isi NPWP perusahaan di Pengaturan dulu" @endif>
                    <i class="fas fa-file-code"></i> Ekspor XML Coretax ({{ count($npwpRows) }} faktur)
                </a>
                <a href="{{ route('tax-reports.export-efaktur', $q) }}" class="inline-flex items-center gap-1 px-3 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200">
                    <i class="fas fa-file-csv"></i> CSV e-Faktur Desktop (lama)
                </a>
            </div>
            @endif
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div class="rounded-lg bg-gray-50 px-3 py-2"><p class="text-xs text-gray-500">Invoice kena PPN</p><p class="font-bold text-gray-800">{{ $summary['count'] }}</p></div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><p class="text-xs text-gray-500">Total tagihan</p><p class="font-bold text-gray-800 nominal">{{ $rp($summary['total']) }}</p></div>
            <div class="rounded-lg bg-blue-50 px-3 py-2"><p class="text-xs text-blue-700">DPP</p><p class="font-bold text-blue-700 nominal">{{ $rp($summary['dpp']) }}</p></div>
            <div class="rounded-lg bg-blue-50 px-3 py-2"><p class="text-xs text-blue-700">PPN keluaran</p><p class="font-bold text-blue-700 nominal">{{ $rp($summary['ppn']) }}</p></div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
            <div class="rounded-lg border border-gray-100 px-3 py-2">
                <p class="text-xs text-gray-500">Pembeli ber-NPWP (masuk CSV e-Faktur)</p>
                <p>{{ $summary['npwp_count'] }} invoice · DPP <span class="nominal">{{ $rp($summary['npwp_dpp']) }}</span> · PPN <span class="nominal">{{ $rp($summary['npwp_ppn']) }}</span></p>
            </div>
            <div class="rounded-lg border border-gray-100 px-3 py-2">
                <p class="text-xs text-gray-500">Pembeli tanpa NPWP (PPN dari invoice, tidak diekspor)</p>
                <p>{{ $summary['other_count'] }} invoice · DPP <span class="nominal">{{ $rp($summary['other_dpp']) }}</span> · PPN <span class="nominal">{{ $rp($summary['other_ppn']) }}</span></p>
            </div>
        </div>

        <div class="overflow-x-auto max-h-[420px] overflow-y-auto border border-gray-100 rounded-lg">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase sticky top-0">
                    <tr>
                        <th class="text-left px-3 py-2">Tanggal</th>
                        <th class="text-left px-3 py-2">Invoice</th>
                        <th class="text-left px-3 py-2">Pelanggan</th>
                        <th class="text-left px-3 py-2">NPWP</th>
                        <th class="text-right px-3 py-2">Total</th>
                        <th class="text-right px-3 py-2">DPP</th>
                        <th class="text-right px-3 py-2">PPN</th>
                        <th class="text-left px-3 py-2">Sumber</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $r)
                    <tr>
                        <td class="px-3 py-2 whitespace-nowrap">{{ \Carbon\Carbon::parse($r['invoice_date'])->format('d/m/Y') }}</td>
                        <td class="px-3 py-2 font-mono text-xs">{{ $r['invoice_number'] }}</td>
                        <td class="px-3 py-2">{{ $r['customer_name'] }} <span class="text-xs text-gray-400">{{ $r['customer_code'] }}</span></td>
                        <td class="px-3 py-2 text-xs">{{ $r['has_npwp'] ? ($r['npwp'] ?? '') : '-' }}</td>
                        <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($r['total_amount']) }}</td>
                        <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($r['dpp']) }}</td>
                        <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($r['ppn']) }}</td>
                        <td class="px-3 py-2 text-xs text-gray-500">{{ $r['tax_source'] === 'invoice' ? 'Invoice ' . $pct($r['rate']) : 'Setting ' . $pct($r['rate']) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="px-3 py-8 text-center text-gray-400">Tidak ada invoice kena PPN pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="rounded-xl border border-yellow-200 bg-yellow-50 p-4 text-xs text-yellow-900 space-y-2">
            <p class="font-semibold text-sm"><i class="fas fa-circle-info mr-1"></i> Format CSV e-Faktur — <u>periksa kembali sebelum upload ke e-Faktur</u></p>
            <p>Format impor e-Faktur DJP (semua nilai dikutip, pemisah koma). Tiga baris pertama adalah header; tiap invoice pelanggan ber-NPWP menjadi 3 baris:</p>
            <ul class="list-disc pl-5 space-y-1">
                <li><b>FK</b>: KD_JENIS_TRANSAKSI=01, FG_PENGGANTI=0, NOMOR_FAKTUR <i>kosong</i> (isi NSFP Anda), MASA_PAJAK &amp; TAHUN_PAJAK dari tanggal invoice, TANGGAL_FAKTUR (dd/mm/yyyy), NPWP (angka saja), NAMA, ALAMAT_LENGKAP (alamat pemasangan), JUMLAH_DPP, JUMLAH_PPN, JUMLAH_PPNBM=0, FG_UANG_MUKA=0, REFERENSI = nomor invoice.</li>
                <li><b>LT</b>: data lawan transaksi — NPWP, NAMA, JALAN (alamat), NOMOR_TELEPON; kolom blok/RT/RW/kecamatan/kelurahan/kabupaten/provinsi/kode pos kosong.</li>
                <li><b>OF</b>: satu objek per invoice — NAMA "Jasa Layanan Internet &lt;paket&gt; &lt;periode&gt;", HARGA_SATUAN = HARGA_TOTAL = DPP, JUMLAH_BARANG=1, DISKON=0, DPP, PPN, TARIF_PPNBM=0, PPNBM=0.</li>
            </ul>
            <p><b>Perhitungan:</b> invoice dengan PPN tersimpan (tax_amount) dipakai apa adanya; invoice dengan tarif PPN (pelanggan "Aktifkan PPN") dianggap harga termasuk PPN → DPP = total × 100/(100+tarif); invoice tanpa data pajak memakai tarif setting ({{ $pct($settings['ppn_rate']) }}, {{ $settings['ppn_inclusive'] ? 'termasuk PPN' : 'belum termasuk PPN' }}). PPN dibulatkan ke bawah. Hanya pelanggan dengan NPWP terisi (form edit pelanggan) yang diekspor.</p>
            <p><b>XML Coretax</b> mengikuti template impor Faktur Pajak Keluaran DJP (Coretax &rarr; e-Faktur &rarr; Pajak Keluaran &rarr; Impor). Kode transaksi {{ $settings['trx_code'] }}{{ $settings['trx_code'] === '04' ? ': DPP Nilai Lain = 11/12 × harga jual, tarif 12% (efektif 11%)' : '' }}. Faktur masuk sebagai draf di Coretax; periksa lalu tandatangani dari sana. <b>CSV e-Faktur Desktop</b> hanya untuk arsip/aplikasi lama. Pastikan kode transaksi &amp; satuan sesuai arahan konsultan pajak Anda.</p>
        </div>
    </div>

    {{-- BHP / USO --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-tower-broadcast text-blue-500 mr-1"></i> Rekap BHP Telekomunikasi & USO — {{ $bhpLabel }}</h2>
            @if($settings['enabled'])
            <div class="flex gap-2">
                <a href="{{ route('tax-reports.export-bhp', $q + ['format' => 'xlsx']) }}" class="inline-flex items-center gap-1 px-3 py-2 bg-green-600 text-white text-sm rounded-lg hover:bg-green-700"><i class="fas fa-file-excel"></i> XLSX</a>
                <a href="{{ route('tax-reports.export-bhp', $q + ['format' => 'csv']) }}" class="inline-flex items-center gap-1 px-3 py-2 bg-gray-100 text-gray-700 text-sm rounded-lg hover:bg-gray-200"><i class="fas fa-file-csv"></i> CSV</a>
            </div>
            @endif
        </div>
        <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
            <div class="rounded-lg bg-gray-50 px-3 py-2"><p class="text-xs text-gray-500">Tagihan diterbitkan</p><p class="font-bold text-gray-800 nominal">{{ $rp($bhp['billed']) }}</p></div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><p class="text-xs text-gray-500">Pendapatan kotor (diterima)</p><p class="font-bold text-gray-800 nominal">{{ $rp($bhp['revenue']) }}</p></div>
            <div class="rounded-lg bg-blue-50 px-3 py-2"><p class="text-xs text-blue-700">BHP ({{ $pct($bhp['bhp_rate']) }})</p><p class="font-bold text-blue-700 nominal">{{ $rp($bhp['bhp']) }}</p></div>
            <div class="rounded-lg bg-blue-50 px-3 py-2"><p class="text-xs text-blue-700">USO ({{ $pct($bhp['uso_rate']) }})</p><p class="font-bold text-blue-700 nominal">{{ $rp($bhp['uso']) }}</p></div>
            <div class="rounded-lg bg-indigo-50 px-3 py-2"><p class="text-xs text-indigo-700">Total BHP + USO</p><p class="font-bold text-indigo-700 nominal">{{ $rp($bhp['bhp_uso_total']) }}</p></div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="text-left px-3 py-2">Periode</th>
                        <th class="text-right px-3 py-2">Tagihan Diterbitkan</th>
                        <th class="text-right px-3 py-2">Pendapatan Kotor</th>
                        <th class="text-right px-3 py-2">BHP</th>
                        <th class="text-right px-3 py-2">USO</th>
                        <th class="text-right px-3 py-2">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($bhp['months'] as $m)
                    <tr>
                        <td class="px-3 py-2">{{ $m['label'] }}</td>
                        <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($m['billed']) }}</td>
                        <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($m['revenue']) }}</td>
                        <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($m['bhp']) }}</td>
                        <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($m['uso']) }}</td>
                        <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($m['bhp_uso_total']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
                @if(count($bhp['months']) > 1)
                <tfoot class="bg-gray-50 font-semibold">
                    <tr>
                        <td class="px-3 py-2">Total</td>
                        <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($bhp['billed']) }}</td>
                        <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($bhp['revenue']) }}</td>
                        <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($bhp['bhp']) }}</td>
                        <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($bhp['uso']) }}</td>
                        <td class="px-3 py-2 text-right font-mono nominal">{{ $rp($bhp['bhp_uso_total']) }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
        <p class="text-xs text-gray-500"><i class="fas fa-circle-info mr-1"></i> Dasar perhitungan = pendapatan kotor dari pembayaran yang diterima pada periode (semua metode). Sebagai pembanding, BHP+USO dari tagihan diterbitkan: <span class="nominal">{{ $rp($bhp['billed_amounts']['bhp_uso_total']) }}</span>. Pengurang yang diizinkan regulasi (mis. PPN, piutang tak tertagih, interkoneksi) belum dikurangkan — periksa kembali sebelum pelaporan.</p>
    </div>

    {{-- Pengaturan tarif --}}
    @if($canManage)
    <form method="POST" action="{{ route('tax-reports.settings') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4">
        @csrf
        <h2 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan Tarif</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tarif PPN (%) <span class="text-xs text-gray-400">invoice tanpa data pajak</span></label>
                <input type="number" step="0.01" min="0" max="100" name="ppn_rate" value="{{ old('ppn_rate', $settings['ppn_rate']) }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tarif BHP Telekomunikasi (%)</label>
                <input type="number" step="0.01" min="0" max="100" name="bhp_rate" value="{{ old('bhp_rate', $settings['bhp_rate']) }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tarif kontribusi USO (%)</label>
                <input type="number" step="0.01" min="0" max="100" name="uso_rate" value="{{ old('uso_rate', $settings['uso_rate']) }}" class="{{ $inp }}">
            </div>
        </div>
        <h3 class="font-semibold text-gray-700 text-sm pt-2 border-t border-gray-100"><i class="fas fa-file-code text-blue-500 mr-1"></i> Faktur Coretax</h3>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">NPWP perusahaan (16 digit) <span class="text-red-500">*</span></label>
                <input type="text" name="seller_npwp" value="{{ old('seller_npwp', $settings['seller_npwp']) }}" placeholder="0012345678901000" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">NITKU perusahaan <span class="text-xs text-gray-400">22 digit, kosong = NPWP + 000000</span></label>
                <input type="text" name="seller_nitku" value="{{ old('seller_nitku', $settings['seller_nitku']) }}" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kode transaksi</label>
                <select name="trx_code" class="{{ $inp }}">
                    @foreach(['04' => '04 - DPP Nilai Lain (umum, 12% x 11/12)', '01' => '01 - DPP = harga jual', '02' => '02 - Pemungut instansi pemerintah', '03' => '03 - Pemungut selain instansi pemerintah'] as $k => $lbl)
                        <option value="{{ $k }}" @selected(old('trx_code', $settings['trx_code']) === $k)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kode satuan</label>
                <input type="text" name="unit" value="{{ old('unit', $settings['unit']) }}" placeholder="UM.0033" class="{{ $inp }}">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kode jasa</label>
                <input type="text" name="item_code" value="{{ old('item_code', $settings['item_code']) }}" placeholder="000000" class="{{ $inp }}">
            </div>
        </div>
        <div class="flex flex-col sm:flex-row gap-4 text-sm text-gray-700">
            <input type="hidden" name="ppn_inclusive" value="0">
            <label class="inline-flex items-center gap-2"><input type="checkbox" name="ppn_inclusive" value="1" @checked($settings['ppn_inclusive']) class="rounded"> Harga termasuk PPN (invoice tanpa data pajak)</label>
            <input type="hidden" name="enabled" value="0">
            <label class="inline-flex items-center gap-2"><input type="checkbox" name="enabled" value="1" @checked($settings['enabled']) class="rounded"> Fitur laporan pajak aktif</label>
        </div>
        <div class="flex justify-end">
            <button class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-save mr-1"></i> Simpan</button>
        </div>
    </form>
    @endif
</div>
@endsection
