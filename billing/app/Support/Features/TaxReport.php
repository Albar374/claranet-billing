<?php

namespace App\Support\Features;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * LAPORAN PAJAK & REGULASI (per perusahaan — koneksi default request / koneksi yang diberikan).
 *
 *  - PPN keluaran: DPP & PPN per invoice. Sumber data:
 *      a) invoice.tax_amount > 0        → PPN dihitung di atas (eksklusif) saat invoice dibuat: PPN = tax_amount,
 *                                          DPP = total − tax_amount.
 *      b) invoice.tax_percent > 0       → tarif dari invoice, harga TERMASUK PPN (pola aplikasi: tax_amount=0,
 *                                          PPN diturunkan saat tampil) → DPP = total × 100/(100+tarif).
 *      c) tanpa data pajak (pelanggan ber-NPWP) → tarif setting tax_ppn_rate (default 11) dan
 *                                          tax_ppn_inclusive (default 1 = harga termasuk PPN).
 *    PPN = floor(DPP × tarif / 100) (pembulatan ke bawah seperti validasi e-Faktur).
 *    Invoice "kena PPN" = tax_percent > 0, tax_amount > 0, atau pelanggan ber-NPWP.
 *  - e-Faktur: CSV format impor e-Faktur DJP (baris FK / LT / OF) untuk invoice pelanggan ber-NPWP saja.
 *  - Coretax: XML impor Faktur Pajak Keluaran (TaxInvoiceBulk, template DJP v1.6) untuk pelanggan ber-NPWP.
 *    Kode transaksi 04 (default) = DPP Nilai Lain 11/12 x tarif 12 % (PMK 131/2024); kode lain: DPP = harga, tarif PPN.
 *  - BHP Telekomunikasi & USO: tarif tax_bhp_rate (0,5 %) & tax_uso_rate (1,25 %) dari pendapatan kotor
 *    (pembayaran diterima), plus tagihan diterbitkan sebagai pembanding.
 *
 * Setting: tax_reports_enabled (1), tax_ppn_rate (11), tax_ppn_inclusive (1), tax_bhp_rate (0.5), tax_uso_rate (1.25),
 *          tax_seller_npwp, tax_seller_nitku, tax_coretax_trx_code (04), tax_coretax_unit (UM.0033), tax_coretax_item_code (000000).
 */
class TaxReport
{
    public const SETTING = 'tax_reports_enabled';

    public const EFAKTUR_HEADERS = [
        ['FK', 'KD_JENIS_TRANSAKSI', 'FG_PENGGANTI', 'NOMOR_FAKTUR', 'MASA_PAJAK', 'TAHUN_PAJAK', 'TANGGAL_FAKTUR',
         'NPWP', 'NAMA', 'ALAMAT_LENGKAP', 'JUMLAH_DPP', 'JUMLAH_PPN', 'JUMLAH_PPNBM', 'ID_KETERANGAN_TAMBAHAN',
         'FG_UANG_MUKA', 'UANG_MUKA_DPP', 'UANG_MUKA_PPN', 'UANG_MUKA_PPNBM', 'REFERENSI', 'KODE_DOKUMEN_PENDUKUNG'],
        ['LT', 'NPWP', 'NAMA', 'JALAN', 'BLOK', 'NOMOR', 'RT', 'RW', 'KECAMATAN', 'KELURAHAN', 'KABUPATEN',
         'PROPINSI', 'KODE_POS', 'NOMOR_TELEPON'],
        ['OF', 'KODE_OBJEK', 'NAMA', 'HARGA_SATUAN', 'JUMLAH_BARANG', 'HARGA_TOTAL', 'DISKON', 'DPP', 'PPN',
         'TARIF_PPNBM', 'PPNBM'],
    ];

    private static function flag(string $key, string $default): bool
    {
        return in_array(strtolower(trim((string) setting($key, $default))), ['1', 'true', 'on', 'yes'], true);
    }

    private static function num(string $key, float $default): float
    {
        $v = str_replace(',', '.', trim((string) setting($key, (string) $default)));
        return is_numeric($v) ? max(0.0, (float) $v) : $default;
    }

    public static function enabled(): bool  { return self::flag(self::SETTING, '1'); }
    public static function ppnRate(): float  { return self::num('tax_ppn_rate', 11.0); }
    public static function ppnInclusive(): bool { return self::flag('tax_ppn_inclusive', '1'); }
    public static function bhpRate(): float  { return self::num('tax_bhp_rate', 0.5); }
    public static function usoRate(): float  { return self::num('tax_uso_rate', 1.25); }

    public static function settings(): array
    {
        return ['enabled' => self::enabled(), 'ppn_rate' => self::ppnRate(), 'ppn_inclusive' => self::ppnInclusive(),
                'bhp_rate' => self::bhpRate(), 'uso_rate' => self::usoRate()] + self::coretaxSettings();
    }

    /** Pengaturan ekspor Coretax (NPWP/NITKU penjual, kode transaksi, satuan & kode jasa). */
    public static function coretaxSettings(): array
    {
        $trx = preg_replace('/\D/', '', (string) setting('tax_coretax_trx_code', '04'));
        return [
            'seller_npwp'  => self::npwp16((string) setting('tax_seller_npwp', '')),
            'seller_nitku' => preg_replace('/\D/', '', (string) setting('tax_seller_nitku', '')),
            'trx_code'     => str_pad($trx !== '' ? substr($trx, 0, 2) : '04', 2, '0', STR_PAD_LEFT),
            'unit'         => trim((string) setting('tax_coretax_unit', 'UM.0033')) ?: 'UM.0033',
            'item_code'    => preg_replace('/\D/', '', (string) setting('tax_coretax_item_code', '000000')) ?: '000000',
        ];
    }

    /** NPWP 15/16 digit -> 16 digit (NPWP lama 15 digit diawali 0). '' bila kosong/tidak valid. */
    public static function npwp16(string $npwp): string
    {
        $d = preg_replace('/\D/', '', $npwp);
        if (strlen($d) === 15) return '0' . $d;
        return strlen($d) === 16 ? $d : '';
    }

    public static function hasNpwpColumn(?string $conn = null): bool
    {
        try {
            return Schema::connection($conn ?? DB::getDefaultConnection())->hasColumn('customers', 'npwp');
        } catch (\Throwable) {
            return false;
        }
    }

    // ── Perhitungan ─────────────────────────────────────────────────────────

    /**
     * Pisahkan DPP & PPN dari nominal.
     * inclusive=true : nominal sudah termasuk PPN → DPP = round(nominal × 100/(100+tarif)).
     * inclusive=false: nominal = DPP.
     * PPN = floor(DPP × tarif / 100). Hasil bilangan bulat rupiah.
     *
     * @return array{dpp:int, ppn:int, rate:float}
     */
    public static function splitPpn(float $amount, float $rate, bool $inclusive): array
    {
        $amount = max(0.0, $amount);
        if ($rate <= 0) return ['dpp' => (int) round($amount), 'ppn' => 0, 'rate' => 0.0];
        $dpp = $inclusive ? (int) round($amount * 100 / (100 + $rate)) : (int) round($amount);
        $ppn = (int) floor(round($dpp * $rate / 100, 6));
        return ['dpp' => $dpp, 'ppn' => $ppn, 'rate' => $rate];
    }

    /** DPP/PPN satu invoice (objek/array dengan total_amount, tax_percent, tax_amount). */
    public static function taxForInvoice($inv): array
    {
        $inv = (object) $inv;
        $total = (float) ($inv->total_amount ?? 0);
        $taxAmt = (float) ($inv->tax_amount ?? 0);
        $pct = (float) ($inv->tax_percent ?? 0);

        if ($taxAmt > 0) {
            $rate = $pct > 0 ? $pct : self::ppnRate();
            return ['dpp' => (int) round($total - $taxAmt), 'ppn' => (int) round($taxAmt), 'rate' => $rate, 'source' => 'invoice'];
        }
        if ($pct > 0) {
            return self::splitPpn($total, $pct, true) + ['source' => 'invoice'];
        }
        return self::splitPpn($total, self::ppnRate(), self::ppnInclusive()) + ['source' => 'setting'];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public static function range(int $year, ?int $month): array
    {
        $year = max(2000, min(2100, $year));
        if ($month && $month >= 1 && $month <= 12) {
            $s = Carbon::create($year, $month, 1)->startOfDay();
            return [$s, $s->copy()->endOfMonth()];
        }
        $s = Carbon::create($year, 1, 1)->startOfDay();
        return [$s, $s->copy()->endOfYear()];
    }

    /**
     * Invoice kena PPN pada bulan (berdasar invoice_date), status ≠ cancelled, total > 0.
     * @return array<int, array> baris siap pakai (termasuk dpp/ppn/rate/has_npwp)
     */
    public static function ppnInvoices(int $year, int $month, ?string $conn = null): array
    {
        $conn ??= DB::getDefaultConnection();
        [$start, $end] = self::range($year, $month);
        $npwp = self::hasNpwpColumn($conn);

        $q = DB::connection($conn)->table('invoices as i')
            ->join('customers as c', 'c.id', '=', 'i.customer_id')
            ->leftJoin('packages as p', 'p.id', '=', 'i.package_id')
            ->whereBetween('i.invoice_date', [$start->toDateString(), $end->toDateString()])
            ->where('i.status', '!=', 'cancelled')
            ->where('i.total_amount', '>', 0)
            ->where(function ($w) use ($npwp) {
                $w->where('i.tax_percent', '>', 0)->orWhere('i.tax_amount', '>', 0);
                if ($npwp) $w->orWhere(fn ($x) => $x->whereNotNull('c.npwp')->where('c.npwp', '!=', ''));
            })
            ->orderBy('i.invoice_date')->orderBy('i.id')
            ->select([
                'i.id', 'i.invoice_number', 'i.customer_id', 'i.invoice_date', 'i.period_start', 'i.period_end',
                'i.subtotal', 'i.tax_percent', 'i.tax_amount', 'i.discount_amount', 'i.admin_fee', 'i.total_amount',
                'i.paid_amount', 'i.status', 'c.name as customer_name', 'c.customer_id as customer_code',
                'c.address', 'c.installation_address', 'c.whatsapp', 'c.email', 'p.name as package_name',
            ]);
        if ($npwp) {
            $q->addSelect(['c.npwp', DB::raw(Schema::connection($conn)->hasColumn('customers', 'nitku') ? 'c.nitku' : 'NULL as nitku')]);
        }

        $rows = [];
        foreach ($q->get() as $r) {
            $tax = self::taxForInvoice($r);
            $npwpDigits = preg_replace('/\D/', '', (string) ($r->npwp ?? ''));
            $rows[] = (array) $r + [
                'dpp' => $tax['dpp'], 'ppn' => $tax['ppn'], 'rate' => $tax['rate'], 'tax_source' => $tax['source'],
                'npwp_digits' => $npwpDigits, 'has_npwp' => $npwpDigits !== '',
            ];
        }
        return $rows;
    }

    /** Ringkasan PPN keluaran bulan ini. */
    public static function ppnSummary(array $rows): array
    {
        $s = ['count' => 0, 'dpp' => 0, 'ppn' => 0, 'total' => 0.0,
              'npwp_count' => 0, 'npwp_dpp' => 0, 'npwp_ppn' => 0,
              'other_count' => 0, 'other_dpp' => 0, 'other_ppn' => 0];
        foreach ($rows as $r) {
            $s['count']++; $s['dpp'] += $r['dpp']; $s['ppn'] += $r['ppn']; $s['total'] += (float) $r['total_amount'];
            $k = $r['has_npwp'] ? 'npwp' : 'other';
            $s[$k . '_count']++; $s[$k . '_dpp'] += $r['dpp']; $s[$k . '_ppn'] += $r['ppn'];
        }
        $s['total'] = round($s['total'], 2);
        return $s;
    }

    /** Baris CSV e-Faktur (3 baris header + FK/LT/OF per invoice pelanggan ber-NPWP). */
    public static function efakturRows(array $rows): array
    {
        $out = self::EFAKTUR_HEADERS;
        foreach ($rows as $r) {
            if (empty($r['has_npwp'])) continue;
            $date = Carbon::parse($r['invoice_date']);
            $address = trim((string) ($r['installation_address'] ?: $r['address'] ?: '-'));
            $address = preg_replace('/\s+/', ' ', $address);
            $name = trim((string) $r['customer_name']);
            $period = '';
            if (!empty($r['period_start'])) {
                $period = ' ' . Carbon::parse($r['period_start'])->locale('id')->isoFormat('MMMM YYYY');
            }
            $item = 'Jasa Layanan Internet' . (!empty($r['package_name']) ? ' ' . $r['package_name'] : '') . $period;

            $out[] = ['FK', '01', '0', '', (string) $date->month, (string) $date->year, $date->format('d/m/Y'),
                      $r['npwp_digits'], $name, $address, (string) $r['dpp'], (string) $r['ppn'], '0', '',
                      '0', '0', '0', '0', (string) $r['invoice_number'], ''];
            $out[] = ['LT', $r['npwp_digits'], $name, $address, '', '', '', '', '', '', '', '', '',
                      preg_replace('/\D/', '', (string) ($r['whatsapp'] ?? ''))];
            $out[] = ['OF', '', $item, (string) $r['dpp'], '1', (string) $r['dpp'], '0', (string) $r['dpp'],
                      (string) $r['ppn'], '0', '0'];
        }
        return $out;
    }

    /**
     * Angka satu faktur Coretax. Kode 04: DPP Nilai Lain = DPP x 11/12 (2 desimal), tarif 12, PPN = 12 % x DPP Nilai Lain
     * dibulatkan ke rupiah (~ 11 % DPP). Kode lain: DPP Nilai Lain = DPP, tarif = tarif invoice, PPN = PPN invoice.
     *
     * @return array{tax_base:int, other_tax_base:float, vat_rate:float, vat:int}
     */
    public static function coretaxAmounts(int $dpp, int $ppn, float $rate, string $trxCode): array
    {
        if ($trxCode === '04') {
            $other = round($dpp * 11 / 12, 2);
            return ['tax_base' => $dpp, 'other_tax_base' => $other, 'vat_rate' => 12.0, 'vat' => (int) round($other * 12 / 100)];
        }
        return ['tax_base' => $dpp, 'other_tax_base' => (float) $dpp, 'vat_rate' => $rate, 'vat' => $ppn];
    }

    /** Angka Coretax: titik desimal, tanpa pemisah ribuan, maks. 2 desimal, tanpa nol berlebih. */
    public static function num2(float $v): string
    {
        $s = number_format($v, 2, '.', '');
        return rtrim(rtrim($s, '0'), '.');
    }

    /**
     * XML impor Faktur Pajak Keluaran Coretax (TaxInvoiceBulk) - satu TaxInvoice per invoice pelanggan ber-NPWP.
     * Struktur & urutan elemen mengikuti template/converter DJP (termasuk ejaan resmi "BuyerAdress").
     * Pembeli: BuyerDocument TIN, BuyerTin = NPWP 16 digit, BuyerIDTKU = NITKU pelanggan atau NPWP + 000000 (pusat).
     *
     * @throws \InvalidArgumentException bila NPWP penjual belum diisi
     */
    public static function coretaxXml(array $rows): string
    {
        $cfg = self::coretaxSettings();
        if ($cfg['seller_npwp'] === '') {
            throw new \InvalidArgumentException('NPWP perusahaan (penjual) belum diisi di Pengaturan Laporan Pajak.');
        }
        $sellerIdtku = strlen($cfg['seller_nitku']) === 22 ? $cfg['seller_nitku'] : $cfg['seller_npwp'] . '000000';

        $x = new \XMLWriter();
        $x->openMemory();
        $x->setIndent(true);
        $x->setIndentString('  ');
        $x->startDocument('1.0', 'utf-8');
        $x->startElement('TaxInvoiceBulk');
        $x->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $x->writeAttribute('xsi:noNamespaceSchemaLocation', 'TaxInvoice.xsd');
        $x->writeElement('TIN', $cfg['seller_npwp']);
        $x->startElement('ListOfTaxInvoice');
        $el = function (string $name, ?string $value) use ($x) {
            if ($value === null || $value === '') { $x->startElement($name); $x->endElement(); }
            else $x->writeElement($name, $value);
        };
        foreach ($rows as $r) {
            if (empty($r['has_npwp'])) continue;
            $buyerTin = self::npwp16((string) ($r['npwp_digits'] ?? ''));
            if ($buyerTin === '') continue;
            $nitku = preg_replace('/\D/', '', (string) ($r['nitku'] ?? ''));
            $buyerIdtku = strlen($nitku) === 22 ? $nitku : $buyerTin . '000000';
            $address = preg_replace('/\s+/', ' ', trim((string) ($r['installation_address'] ?: $r['address'] ?: '-')));
            $period = !empty($r['period_start']) ? ' ' . Carbon::parse($r['period_start'])->locale('id')->isoFormat('MMMM YYYY') : '';
            $item = 'Jasa Layanan Internet' . (!empty($r['package_name']) ? ' ' . $r['package_name'] : '') . $period;
            $a = self::coretaxAmounts((int) $r['dpp'], (int) $r['ppn'], (float) $r['rate'], $cfg['trx_code']);

            $x->startElement('TaxInvoice');
            $el('TaxInvoiceDate', Carbon::parse($r['invoice_date'])->format('Y-m-d'));
            $el('TaxInvoiceOpt', 'Normal');
            $el('TrxCode', $cfg['trx_code']);
            $el('AddInfo', null);
            $el('CustomDoc', null);
            $el('CustomDocMonthYear', null);
            $el('RefDesc', (string) $r['invoice_number']);
            $el('FacilityStamp', null);
            $el('SellerIDTKU', $sellerIdtku);
            $el('BuyerTin', $buyerTin);
            $el('BuyerDocument', 'TIN');
            $el('BuyerCountry', 'IDN');
            $el('BuyerDocumentNumber', '-');
            $el('BuyerName', trim((string) $r['customer_name']));
            $el('BuyerAdress', $address);
            $el('BuyerEmail', trim((string) ($r['email'] ?? '')));
            $el('BuyerIDTKU', $buyerIdtku);
            $x->startElement('ListOfGoodService');
            $x->startElement('GoodService');
            $el('Opt', 'B');
            $el('Code', $cfg['item_code']);
            $el('Name', mb_substr($item, 0, 255));
            $el('Unit', $cfg['unit']);
            $el('Price', (string) $a['tax_base']);
            $el('Qty', '1');
            $el('TotalDiscount', '0');
            $el('TaxBase', (string) $a['tax_base']);
            $el('OtherTaxBase', self::num2($a['other_tax_base']));
            $el('VATRate', self::num2($a['vat_rate']));
            $el('VAT', (string) $a['vat']);
            $el('STLGRate', '0');
            $el('STLG', '0');
            $x->endElement(); // GoodService
            $x->endElement(); // ListOfGoodService
            $x->endElement(); // TaxInvoice
        }
        $x->endElement(); // ListOfTaxInvoice
        $x->endElement(); // TaxInvoiceBulk
        $x->endDocument();
        return $x->outputMemory();
    }

    /** Teks CSV (semua nilai dikutip, pemisah koma, CRLF) — seperti template impor e-Faktur. */
    public static function toCsv(array $rows): string
    {
        $lines = [];
        foreach ($rows as $row) {
            $lines[] = implode(',', array_map(fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"', $row));
        }
        return implode("\r\n", $lines) . "\r\n";
    }

    /**
     * Rekap BHP Telekomunikasi & USO. $month null → setahun penuh (dengan rincian per bulan).
     * revenue = pembayaran diterima (payments.paid_at) ; billed = tagihan diterbitkan (invoice_date, ≠ cancelled).
     */
    public static function bhpUso(int $year, ?int $month = null, ?string $conn = null): array
    {
        $conn ??= DB::getDefaultConnection();
        [$start, $end] = self::range($year, $month);
        $bhpRate = self::bhpRate();
        $usoRate = self::usoRate();

        $months = [];
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $months[$cursor->format('Y-m')] = ['key' => $cursor->format('Y-m'),
                'label' => $cursor->copy()->locale('id')->isoFormat('MMMM YYYY'), 'revenue' => 0.0, 'billed' => 0.0];
            $cursor->addMonthNoOverflow()->startOfMonth();
        }

        $db = DB::connection($conn);
        $pay = $db->table('payments')
            ->whereBetween('paid_at', [$start->toDateTimeString(), $end->copy()->endOfDay()->toDateTimeString()])
            ->selectRaw("DATE_FORMAT(paid_at, '%Y-%m') as ym, SUM(amount) as total")
            ->groupBy('ym')->pluck('total', 'ym');
        $inv = $db->table('invoices')
            ->whereBetween('invoice_date', [$start->toDateString(), $end->toDateString()])
            ->where('status', '!=', 'cancelled')
            ->selectRaw("DATE_FORMAT(invoice_date, '%Y-%m') as ym, SUM(total_amount) as total")
            ->groupBy('ym')->pluck('total', 'ym');

        foreach ($months as $k => &$m) {
            $m['revenue'] = round((float) ($pay[$k] ?? 0), 2);
            $m['billed'] = round((float) ($inv[$k] ?? 0), 2);
            $c = self::bhpUsoAmounts($m['revenue'], $bhpRate, $usoRate);
            $m += $c;
        }
        unset($m);

        $revenue = round(array_sum(array_column($months, 'revenue')), 2);
        $billed = round(array_sum(array_column($months, 'billed')), 2);
        return [
            'year' => $year, 'month' => $month, 'start' => $start, 'end' => $end,
            'bhp_rate' => $bhpRate, 'uso_rate' => $usoRate,
            'revenue' => $revenue, 'billed' => $billed,
            'billed_amounts' => self::bhpUsoAmounts($billed, $bhpRate, $usoRate),
            'months' => array_values($months),
        ] + self::bhpUsoAmounts($revenue, $bhpRate, $usoRate);
    }

    /** @return array{bhp:float, uso:float, bhp_uso_total:float} */
    public static function bhpUsoAmounts(float $base, float $bhpRate, float $usoRate): array
    {
        $bhp = round($base * $bhpRate / 100);
        $uso = round($base * $usoRate / 100);
        return ['bhp' => (float) $bhp, 'uso' => (float) $uso, 'bhp_uso_total' => (float) ($bhp + $uso)];
    }
}
