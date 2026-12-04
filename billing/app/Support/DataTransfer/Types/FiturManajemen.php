<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\InvestorContractImport;
use App\Imports\InvestorImport;
use App\Imports\ProfitCostItemImport;
use App\Support\Features\Investor\Investor;
use App\Support\Features\Investor\InvestorContract;
use App\Support\Features\Investor\InvestorService;
use App\Support\Features\Profit\Profit;
use App\Support\Features\Profit\ProfitCostItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manajemen & Keuangan (fitur 1.0.5x–1.0.61) — data master yang wajar diisi massal:
 *  - investor          : Bagi Hasil Investor › investor
 *  - kontrak-investor  : Bagi Hasil Investor › kontrak (cakupan area by nama)
 *  - biaya-laba-pop    : Laba per POP/Area › item biaya per POP/ODC/Area/Regional
 * Persetujuan, temuan audit, laporan bagi hasil, laporan owner & kontrak digital pelanggan dibuat sistem → hanya
 * diekspor dari halamannya masing-masing (tanpa import). Semua data = perusahaan aktif (koneksi default).
 */
class FiturManajemen
{
    private const INVESTOR_HEADINGS = ['nama', 'no_wa', 'bank', 'no_rekening', 'atas_nama', 'catatan', 'aktif'];

    private const CONTRACT_HEADINGS = [
        'investor', 'nama_kontrak', 'modal', 'mulai', 'selesai', 'bagi_hasil_persen', 'dasar', 'tanpa_ppn',
        'potongan_bulanan', 'ket_potongan', 'stop_balik_modal', 'status', 'odp', 'odc', 'pop', 'area', 'regional', 'catatan',
    ];

    private const PROFIT_HEADINGS = [
        'dimensi', 'pop_area', 'kategori', 'nama', 'sumber', 'nominal', 'referensi_sumber', 'alokasi_persen',
        'periode_mulai', 'periode_akhir', 'aktif', 'catatan',
    ];

    /** Batas baris sheet referensi (ODP bisa ribuan). */
    private const REF_LIMIT = 5000;

    public static function types(): array
    {
        return [
            'investor' => [
                'permission' => 'investor.index',
                'group' => 'keuangan', 'label' => 'Investor (Bagi Hasil)', 'title' => 'Import Investor',
                'desc'  => 'Data investor Bagi Hasil Investor (WA, rekening). Dicocokkan dengan nama: ada → diperbarui, belum → dibuat.',
                'icon'  => 'fa-user-tie', 'color' => 'indigo',
                'cols'  => 'nama*, no_wa, bank, no_rekening, atas_nama, catatan, aktif',
                'import'   => InvestorImport::class,
                'template' => fn () => self::investorTemplate(),
                'export'   => fn () => new RowsExport('Investor', self::INVESTOR_HEADINGS, self::investorRows()),
                'count'    => fn () => InvestorService::ready() ? Investor::query()->count() : 0,
            ],
            'kontrak-investor' => [
                'permission' => 'investor.index',
                'group' => 'keuangan', 'label' => 'Kontrak Investor', 'title' => 'Import Kontrak Investor',
                'desc'  => 'Kontrak bagi hasil (modal, %, dasar, potongan) + cakupan area by nama ODP/ODC/POP/Area/Regional. Investor harus sudah ada.',
                'icon'  => 'fa-file-signature', 'color' => 'blue',
                'cols'  => 'investor*, nama_kontrak*, modal*, mulai*, bagi_hasil_persen*, dasar, status, odp, odc, pop, area, regional, …',
                'import'   => InvestorContractImport::class,
                'template' => fn () => self::contractTemplate(),
                'export'   => fn () => new RowsExport('Kontrak Investor', self::CONTRACT_HEADINGS, self::contractRows()),
                'count'    => fn () => InvestorService::ready() ? InvestorContract::query()->count() : 0,
            ],
            'biaya-laba-pop' => [
                'permission' => 'profit.index',
                'group' => 'keuangan', 'label' => 'Item Biaya Laba per POP/Area', 'title' => 'Import Item Biaya per POP/Area',
                'desc'  => 'Biaya bandwidth/listrik/sewa/lainnya per POP, ODC, Area atau Regional untuk laporan Laba per POP/Area.',
                'icon'  => 'fa-receipt', 'color' => 'emerald',
                'cols'  => 'dimensi*, pop_area*, nama*, kategori, sumber, nominal, referensi_sumber, alokasi_persen, periode_mulai, …',
                'import'   => ProfitCostItemImport::class,
                'template' => fn () => self::profitTemplate(),
                'export'   => fn () => new RowsExport('Item Biaya', self::PROFIT_HEADINGS, self::profitRows()),
                'count'    => fn () => Profit::ready() ? ProfitCostItem::query()->count() : 0,
            ],
        ];
    }

    // ── Investor ────────────────────────────────────────────────────────────

    private static function investorRows(): array
    {
        if (!InvestorService::ready()) return [];
        return Investor::query()->orderBy('name')->get()
            ->map(fn (Investor $i) => [
                $i->name, $i->phone, $i->bank_name, $i->bank_account, $i->bank_holder, $i->notes, (bool) $i->is_active,
            ])->all();
    }

    private static function investorTemplate(): TemplateExport
    {
        return new TemplateExport('Investor', self::INVESTOR_HEADINGS, [
            ['Budi Santoso', '081234567890', 'BCA', '1234567890', 'Budi Santoso', 'Investor ODP Blok A', 'ya'],
            ['CV Maju Jaya', '', 'Mandiri', '9876543210', 'CV Maju Jaya', '', 'ya'],
        ], [
            'Kolom wajib: nama (maks 150 karakter).',
            'Investor dicocokkan dengan NAMA (tidak membedakan huruf besar/kecil): sudah ada → data DIPERBARUI; belum ada → dibuat baru. Nama kembar di database → baris dilewati.',
            'no_wa: nomor WhatsApp untuk kirim ringkasan laporan (maks 30 karakter). Link laporan berbagi diatur dari halaman Bagi Hasil Investor.',
            'aktif: ya/tidak (bawaan ya; saat memperbarui, kosong = tidak berubah).',
            'Setelah investor ada, import kontraknya lewat jenis "Kontrak Investor".',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ]);
    }

    // ── Kontrak investor ────────────────────────────────────────────────────

    private static function contractRows(): array
    {
        if (!InvestorService::ready()) return [];
        $types = array_flip(InvestorContractImport::SCOPE_COLUMNS); // scope_type => kolom
        return InvestorContract::with(['investor:id,name', 'areas'])->orderBy('investor_id')->orderBy('name')->get()
            ->map(function (InvestorContract $k) use ($types) {
                $scopes = array_fill_keys(array_values($types), []);
                foreach ($k->areas as $s) {
                    $col = $types[$s->scope_type] ?? null;
                    if ($col) $scopes[$col][] = (string) ($s->scope_name ?: '#' . $s->scope_id);
                }
                return [
                    $k->investor?->name, $k->name, (float) $k->capital_amount, $k->start_date?->format('Y-m-d'),
                    $k->end_date?->format('Y-m-d'), (float) $k->share_percent, $k->basis, (bool) $k->exclude_tax,
                    (float) $k->monthly_cost, $k->cost_note, (bool) $k->stop_at_payback, $k->status,
                    implode(', ', $scopes['odp']), implode(', ', $scopes['odc']), implode(', ', $scopes['pop']),
                    implode(', ', $scopes['area']), implode(', ', $scopes['regional']), $k->notes,
                ];
            })->all();
    }

    private static function contractTemplate(): TemplateExport
    {
        $investors = [['nama', 'aktif']];
        $areas = [['jenis', 'kolom', 'nama']];
        try {
            if (InvestorService::ready()) {
                foreach (Investor::query()->orderBy('name')->limit(self::REF_LIMIT)->get(['name', 'is_active']) as $i) {
                    $investors[] = [$i->name, (bool) $i->is_active];
                }
                $cols = array_flip(InvestorContractImport::SCOPE_COLUMNS);
                foreach (InvestorService::scopeOptions() as $type => $opts) {
                    foreach (array_slice($opts, 0, self::REF_LIMIT, true) as $n) {
                        $areas[] = [InvestorService::SCOPE_TYPES[$type] ?? $type, $cols[$type] ?? $type, $n];
                    }
                }
            }
        } catch (\Throwable) {
        }
        $statuses = [['status', 'keterangan']];
        foreach (InvestorContract::STATUSES as $k => $v) $statuses[] = [$k, $v];

        return new TemplateExport('Kontrak Investor', self::CONTRACT_HEADINGS, [
            ['Budi Santoso', 'ODP Blok A', 15000000, '2026-01-01', '', 40, 'paid', 'ya', 50000, 'Sewa tiang', 'ya', 'active', 'ODP-A01, ODP-A02', '', '', '', '', ''],
            ['CV Maju Jaya', 'Area Utara', 50000000, '2026-03-01', '2028-12-31', 30, 'billed', 'ya', 0, '', 'tidak', 'active', '', '', '', 'Area Utara', '', 'Contoh cakupan satu area'],
        ], [
            'Kolom wajib: investor (nama investor yang SUDAH ADA — lihat sheet Investor), nama_kontrak, modal, mulai, bagi_hasil_persen.',
            'Kontrak dicocokkan dengan (investor, nama_kontrak) tanpa membedakan huruf besar/kecil: sudah ada → DIPERBARUI; belum ada → dibuat baru.',
            'modal: angka rupiah 0 – 100.000.000.000. bagi_hasil_persen: 0 – 100. potongan_bulanan: biaya tetap / bulan yang dipotong dari bagi hasil.',
            'mulai / selesai: tanggal YYYY-MM-DD atau DD/MM/YYYY (selesai boleh kosong, tidak boleh sebelum mulai).',
            'dasar: paid = pembayaran diterima di bulan tsb (bawaan), billed = tagihan terbit periode tsb.',
            'tanpa_ppn: ya/tidak (bawaan ya — PPN dikeluarkan dari dasar). stop_balik_modal: ya/tidak (bawaan tidak).',
            'status: active / paused / completed / ended (lihat sheet Status; bawaan active).',
            'Cakupan: isi nama di kolom odp, odc, pop, area, regional — beberapa nama dipisah koma (lihat sheet Area). Kontrak baru wajib minimal satu cakupan.',
            'Saat memperbarui: bila SEMUA kolom cakupan kosong, cakupan lama dipertahankan; bila ada yang diisi, cakupan diganti dengan isi file.',
            'Laporan yang sudah dibuat tidak berubah — laporan draft bisa dihitung ulang dari halaman Bagi Hasil Investor.',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], [
            'Investor' => $investors,
            'Area'     => $areas,
            'Status'   => $statuses,
        ]);
    }

    // ── Item biaya Laba per POP/Area ────────────────────────────────────────

    private static function profitRows(): array
    {
        if (!Profit::ready()) return [];
        $recurrings = self::lookup('finance_recurrings', 'description');
        $categories = self::lookup('finance_categories', 'name');
        $dimCol = ['pop' => 'pop', 'odc' => 'odc', 'zone' => 'area', 'regional' => 'regional'];
        return ProfitCostItem::query()->orderBy('scope_type')->orderBy('scope_name')->orderBy('name')->get()
            ->map(function (ProfitCostItem $it) use ($recurrings, $categories, $dimCol) {
                $ref = match ($it->source) {
                    'finance_recurring' => $recurrings[(int) $it->source_id] ?? null,
                    'finance_category'  => $categories[(int) $it->source_id] ?? null,
                    'finance_bill'      => $it->source_text,
                    default             => null,
                };
                return [
                    $dimCol[$it->scope_type] ?? $it->scope_type, $it->scope_name, $it->category, $it->name, $it->source,
                    $it->source === 'fixed' ? (float) $it->amount : null, $ref, (float) $it->allocation_percent,
                    $it->start_period, $it->end_period, (bool) $it->is_active, $it->notes,
                ];
            })->all();
    }

    /** [id => teks] tabel finance (kosong bila tabel tak ada). */
    private static function lookup(string $table, string $col): array
    {
        try {
            return Schema::hasTable($table) ? DB::table($table)->pluck($col, 'id')->mapWithKeys(fn ($v, $k) => [(int) $k => (string) $v])->all() : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private static function profitTemplate(): TemplateExport
    {
        $entities = [['dimensi', 'nama']];
        $dimCol = ['pop' => 'pop', 'odc' => 'odc', 'zone' => 'area', 'regional' => 'regional'];
        foreach (array_keys(Profit::DIMENSIONS) as $d) {
            foreach (array_slice(Profit::entities($d), 0, self::REF_LIMIT, true) as $n) $entities[] = [$dimCol[$d], $n];
        }
        $sources = [['sumber', 'keterangan', 'referensi_sumber berisi']];
        $refHint = [
            'fixed'             => '(kosong) — isi kolom nominal',
            'finance_recurring' => 'deskripsi Biaya Rutin (pengeluaran) — lihat sheet Biaya Rutin',
            'finance_category'  => 'nama kategori pengeluaran — lihat sheet Kategori',
            'finance_bill'      => 'nama supplier Hutang Vendor',
        ];
        foreach (ProfitCostItem::SOURCES as $k => $v) $sources[] = [$k, $v, $refHint[$k] ?? ''];
        $cats = [['kategori', 'keterangan']];
        foreach (ProfitCostItem::CATEGORIES as $k => $v) $cats[] = [$k, $v];

        $recurrings = [['deskripsi', 'nominal']];
        $categories = [['nama']];
        try {
            if (Schema::hasTable('finance_recurrings')) {
                foreach (DB::table('finance_recurrings')->where('type', 'expense')->orderBy('description')->limit(self::REF_LIMIT)->get(['description', 'amount']) as $r) {
                    $recurrings[] = [(string) $r->description, (float) $r->amount];
                }
            }
            if (Schema::hasTable('finance_categories')) {
                foreach (DB::table('finance_categories')->where('type', 'expense')->orderBy('name')->limit(self::REF_LIMIT)->pluck('name') as $n) {
                    $categories[] = [(string) $n];
                }
            }
        } catch (\Throwable) {
        }

        return new TemplateExport('Item Biaya per POP/Area', self::PROFIT_HEADINGS, [
            ['pop', 'POP Pusat', 'bandwidth', 'Upstream 1 Gbps', 'fixed', 7500000, '', 100, '2026-01', '', 'ya', ''],
            ['area', 'Area Utara', 'listrik', 'Listrik OLT', 'finance_category', '', 'Listrik', 50, '', '', 'ya', 'Dibagi 2 area'],
        ], [
            'Kolom wajib: dimensi (pop / odc / area / regional), pop_area (nama POP/ODC/Area/Regional yang SUDAH ADA — lihat sheet POP-Area), nama.',
            'Item dicocokkan dengan (dimensi, pop_area, nama) tanpa membedakan huruf besar/kecil: sudah ada → DIPERBARUI; belum ada → dibuat baru. Tidak ada data yang dihapus.',
            'kategori: bandwidth / listrik / sewa / lainnya (bawaan lainnya). sumber: lihat sheet Sumber (bawaan fixed).',
            'nominal: rupiah per bulan, hanya untuk sumber fixed. referensi_sumber: deskripsi Biaya Rutin / nama kategori pengeluaran / nama supplier sesuai sumber.',
            'alokasi_persen: porsi biaya yang dibebankan ke POP/area ini, 0 – 100 (bawaan 100).',
            'periode_mulai / periode_akhir: YYYY-MM (opsional, masa berlaku). aktif: ya/tidak (bawaan ya).',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], [
            'POP-Area'    => $entities,
            'Sumber'      => $sources,
            'Kategori Biaya' => $cats,
            'Biaya Rutin' => $recurrings,
            'Kategori'    => $categories,
        ]);
    }
}
