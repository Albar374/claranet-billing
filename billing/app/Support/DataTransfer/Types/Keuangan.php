<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\AccAccountImport;
use App\Imports\FinanceAccountImport;
use App\Imports\FinanceBudgetImport;
use App\Imports\FinanceCategoryImport;
use App\Imports\FinanceTransactionImport;
use App\Models\AccAccount;
use App\Models\FinanceAccount;
use App\Models\FinanceBudget;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;

/**
 * Keuangan & Akuntansi — Akun Kas & Bank, Kategori Keuangan, Transaksi Kas, Anggaran, Bagan Akun.
 * Relasi dicocokkan by NAMA (akun/kategori) atau KODE (induk bagan akun), case-insensitive.
 * Export memuat nominal → ditolak (403) untuk user dengan Sensor Nominal (hide_nominal), selaras
 * middleware GuardNominalExport.
 */
class Keuangan
{
    private const ACCOUNT_HEAD  = ['nama', 'jenis', 'nama_bank', 'no_rekening', 'atas_nama', 'saldo_awal', 'catatan', 'aktif', 'urutan'];
    private const CATEGORY_HEAD = ['nama', 'jenis', 'warna', 'catatan', 'aktif', 'urutan', 'kecuali_laba_rugi'];
    private const TRX_HEAD      = ['tanggal', 'jenis', 'akun', 'akun_tujuan', 'kategori', 'nominal', 'keterangan', 'referensi', 'no_transaksi'];
    private const BUDGET_HEAD   = ['kategori', 'periode', 'nominal', 'catatan'];
    private const COA_HEAD      = ['kode', 'nama', 'tipe', 'induk', 'saldo_awal', 'deskripsi', 'aktif'];

    public static function types(): array
    {
        return [
            'keuangan-akun' => [
                'group' => 'keuangan', 'label' => 'Akun Kas & Bank', 'title' => 'Import Akun Kas & Bank',
                'desc'  => 'Akun kas tunai, rekening bank & e-wallet beserta saldo awal.',
                'icon'  => 'fa-wallet', 'color' => 'emerald',
                'cols'  => 'nama*, jenis, nama_bank, no_rekening, atas_nama, saldo_awal, catatan, aktif, urutan',
                'import'   => FinanceAccountImport::class,
                'template' => fn () => new TemplateExport('Import Akun Kas & Bank', self::ACCOUNT_HEAD, [
                    ['Kas Kecil', 'kas', '', '', '', 500000, 'Kas operasional harian', 'ya', 1],
                    ['BCA Operasional', 'bank', 'BCA', '1234567890', 'PT Contoh Net', 15000000, '', 'ya', 2],
                    ['DANA', 'ewallet', '', '081234567890', 'PT Contoh Net', 0, '', 'ya', 3],
                ], [
                    'nama* : nama akun (wajib, maks 150 karakter). Nama yang sudah ada (abaikan besar/kecil) DILEWATI — akun lama tidak diubah.',
                    'jenis : kas / bank / ewallet / lainnya (kosong = kas).',
                    'nama_bank, no_rekening, atas_nama : opsional, untuk rekening bank / e-wallet.',
                    'saldo_awal : angka ≥ 0 (boleh 1.500.000). Kosong = 0. Saldo berjalan = saldo awal + transaksi.',
                    'aktif : ya / tidak (kosong = ya). urutan : angka urutan tampil (kosong = 0).',
                    'Akun kas di Bagan Akun & jurnal saldo awal dibuat otomatis, sama seperti tambah akun di menu Akun Kas & Bank.',
                    'Import tidak pernah menghapus data. Baris contoh boleh dihapus/diganti.',
                ]),
                'export'   => fn () => self::guarded(fn () => new RowsExport('Akun Kas & Bank', self::ACCOUNT_HEAD,
                    FinanceAccount::query()->orderBy('sort_order')->orderBy('name')->get()->map(fn ($a) => [
                        $a->name, FinanceAccountImport::TYPE_TEXT[$a->type] ?? $a->type, $a->bank_name, $a->account_number,
                        $a->account_holder, (float) $a->opening_balance, $a->notes, (bool) $a->is_active, (int) $a->sort_order,
                    ]))),
                'count'    => fn () => FinanceAccount::query()->count(),
            ],

            'keuangan-kategori' => [
                'group' => 'keuangan', 'label' => 'Kategori Keuangan', 'title' => 'Import Kategori Keuangan',
                'desc'  => 'Kategori pemasukan & pengeluaran untuk Transaksi Kas dan Anggaran.',
                'icon'  => 'fa-tags', 'color' => 'teal',
                'cols'  => 'nama*, jenis*, warna, catatan, aktif, urutan, kecuali_laba_rugi',
                'import'   => FinanceCategoryImport::class,
                'template' => fn () => new TemplateExport('Import Kategori Keuangan', self::CATEGORY_HEAD, [
                    ['Pendapatan Instalasi', 'pemasukan', '#16a34a', '', 'ya', 1, 'tidak'],
                    ['Sewa Tower', 'pengeluaran', '#dc2626', 'Sewa bulanan tower', 'ya', 2, 'tidak'],
                ], [
                    'nama* : nama kategori (wajib, maks 150 karakter).',
                    'jenis* : pemasukan / pengeluaran.',
                    'Kategori dengan nama + jenis yang sama (abaikan besar/kecil) sudah ada → DILEWATI, tidak diubah.',
                    'warna : opsional, mis. #16a34a. aktif : ya / tidak (kosong = ya). urutan : angka (kosong = 0).',
                    'kecuali_laba_rugi : ya bila kategori bukan pendapatan/beban (mis. kasbon) sehingga tidak masuk Laba Rugi (kosong = tidak).',
                    'Akun Bagan Akun untuk kategori dibuat otomatis saat kategori pertama kali dipakai transaksi.',
                    'Import tidak pernah menghapus data.',
                ], [
                    'Kategori Ada' => array_merge([['nama', 'jenis']], FinanceCategory::query()->orderBy('type')->orderBy('name')->get()
                        ->map(fn ($c) => [$c->name, FinanceCategoryImport::TYPE_TEXT[$c->type] ?? $c->type])->all()),
                ]),
                'export'   => fn () => self::guarded(fn () => new RowsExport('Kategori Keuangan', self::CATEGORY_HEAD,
                    FinanceCategory::query()->orderBy('type')->orderBy('sort_order')->orderBy('name')->get()->map(fn ($c) => [
                        $c->name, FinanceCategoryImport::TYPE_TEXT[$c->type] ?? $c->type, $c->color, $c->notes,
                        (bool) $c->is_active, (int) $c->sort_order, (bool) ($c->exclude_from_pl ?? false),
                    ]))),
                'count'    => fn () => FinanceCategory::query()->count(),
            ],

            'keuangan-transaksi' => [
                'group' => 'keuangan', 'label' => 'Transaksi Kas', 'title' => 'Import Transaksi Kas',
                'desc'  => 'Buku transaksi pemasukan, pengeluaran & transfer antar akun.',
                'icon'  => 'fa-money-bill-transfer', 'color' => 'green',
                'cols'  => 'tanggal*, jenis*, akun*, akun_tujuan, kategori, nominal*, keterangan, referensi, no_transaksi',
                'import'   => FinanceTransactionImport::class,
                'template' => fn () => new TemplateExport('Import Transaksi Kas', self::TRX_HEAD, [
                    [now()->toDateString(), 'pengeluaran', 'Kas Utama', '', 'Listrik & Utilitas', 750000, 'Token listrik kantor', 'INV-PLN-001', ''],
                    [now()->toDateString(), 'pemasukan', 'Kas Utama', '', 'Pendapatan Instalasi', 250000, 'Pasang baru a.n. Budi', '', ''],
                    [now()->toDateString(), 'transfer', 'Kas Utama', 'BCA Operasional', '', 1000000, 'Setor kas ke bank', '', ''],
                ], [
                    'tanggal* : YYYY-MM-DD atau DD/MM/YYYY (atau sel tanggal Excel).',
                    'jenis* : pemasukan / pengeluaran / transfer.',
                    'akun* : NAMA akun kas/bank (lihat sheet "Akun"). Akun tak dikenal → baris DITOLAK.',
                    'akun_tujuan : wajib untuk transfer (nama akun, harus berbeda dengan akun).',
                    'kategori : NAMA kategori (lihat sheet "Kategori"), harus sejenis dengan transaksi. Kosong = tanpa kategori. Transfer tanpa kategori. Kategori tak dikenal → baris DITOLAK.',
                    'nominal* : angka lebih dari 0 (boleh 1.500.000).',
                    'keterangan, referensi : opsional.',
                    'PERHATIAN: duplikat tidak bisa dideteksi pasti — SEMUA baris valid diimport sebagai transaksi BARU (nomor FIN-YYYYMM-#### dibuat otomatis). Pastikan file tidak diupload dua kali.',
                    'no_transaksi : kosongkan untuk transaksi baru. Diisi otomatis pada file Export — baris yang nomornya sudah ada di sistem DILEWATI (tidak diubah), jadi file Export aman diupload ulang untuk menambah baris baru.',
                    'Saldo akun & jurnal akuntansi terbentuk otomatis seperti input di menu Transaksi Kas. Import tidak pernah menghapus/mengubah transaksi lama.',
                ], [
                    'Akun' => array_merge([['nama', 'jenis', 'aktif']], FinanceAccount::query()->orderBy('name')->get()
                        ->map(fn ($a) => [$a->name, FinanceAccountImport::TYPE_TEXT[$a->type] ?? $a->type, (bool) $a->is_active])->all()),
                    'Kategori' => array_merge([['nama', 'jenis', 'aktif']], FinanceCategory::query()->orderBy('type')->orderBy('name')->get()
                        ->map(fn ($c) => [$c->name, FinanceCategoryImport::TYPE_TEXT[$c->type] ?? $c->type, (bool) $c->is_active])->all()),
                ]),
                'export'   => fn () => self::guarded(fn () => new RowsExport('Transaksi Kas', self::TRX_HEAD,
                    FinanceTransaction::query()->with(['account:id,name', 'toAccount:id,name', 'category:id,name'])
                        ->orderBy('trx_date')->orderBy('id')->lazy(500)->map(fn ($t) => [
                            $t->trx_date, FinanceTransactionImport::TYPE_TEXT[$t->type] ?? $t->type, $t->account?->name,
                            $t->toAccount?->name, $t->category?->name, (float) $t->amount, $t->description, $t->reference, $t->trx_number,
                        ]))),
                'count'    => fn () => FinanceTransaction::query()->count(),
            ],

            'keuangan-anggaran' => [
                'group' => 'keuangan', 'label' => 'Anggaran', 'title' => 'Import Anggaran',
                'desc'  => 'Anggaran pengeluaran bulanan per kategori.',
                'icon'  => 'fa-chart-pie', 'color' => 'amber',
                'cols'  => 'kategori*, periode*, nominal*, catatan',
                'import'   => FinanceBudgetImport::class,
                'template' => fn () => new TemplateExport('Import Anggaran', self::BUDGET_HEAD, [
                    ['Listrik & Utilitas', now()->format('Y-m'), 1500000, ''],
                    ['Transport & BBM', now()->format('Y-m'), 2000000, 'Operasional teknisi'],
                ], [
                    'kategori* : NAMA kategori PENGELUARAN (lihat sheet "Kategori Pengeluaran"). Tak dikenal / kategori pemasukan → baris DITOLAK.',
                    'periode* : bulan anggaran format YYYY-MM (mis. ' . now()->format('Y-m') . '); 11/2026 atau tanggal juga diterima.',
                    'nominal* : angka lebih dari 0 (boleh 1.500.000).',
                    'Anggaran kategori + periode yang sudah ada → nominal DIPERBARUI (catatan ikut diperbarui bila diisi).',
                    'Import tidak menghapus anggaran — hapus lewat menu Anggaran.',
                ], [
                    'Kategori Pengeluaran' => array_merge([['nama', 'aktif']], FinanceCategory::query()->where('type', 'expense')->orderBy('name')->get()
                        ->map(fn ($c) => [$c->name, (bool) $c->is_active])->all()),
                ]),
                'export'   => fn () => self::guarded(fn () => new RowsExport('Anggaran', self::BUDGET_HEAD,
                    FinanceBudget::query()->with('category:id,name')->orderBy('period')->orderBy('category_id')->get()
                        ->map(fn ($b) => [$b->category?->name, $b->period, (float) $b->amount, $b->notes]))),
                'count'    => fn () => FinanceBudget::query()->count(),
            ],

            'akuntansi-akun' => [
                'group' => 'keuangan', 'label' => 'Bagan Akun', 'title' => 'Import Bagan Akun',
                'desc'  => 'Bagan akun (chart of accounts) akuntansi beserta akun induk & saldo awal.',
                'icon'  => 'fa-book', 'color' => 'indigo',
                'cols'  => 'kode*, nama*, tipe*, induk, saldo_awal, deskripsi, aktif',
                'import'   => AccAccountImport::class,
                'template' => fn () => new TemplateExport('Import Bagan Akun', self::COA_HEAD, [
                    ['1-1500', 'Peralatan Jaringan', 'aset', '', 25000000, 'Aset tetap perangkat', 'ya'],
                    ['2-1300', 'Hutang Bank', 'kewajiban', '', 10000000, '', 'ya'],
                    ['5-2000', 'Beban Penyusutan', 'beban', '', '', '', 'ya'],
                    ['5-2001', 'Penyusutan Peralatan', 'beban', '5-2000', '', '', 'ya'],
                ], [
                    'kode* : kode akun unik (maks 20 karakter, mis. 1-1500). Kode yang sudah ada (termasuk akun sistem & akun kas) DILEWATI, tidak diubah.',
                    'nama* : nama akun (maks 150 karakter).',
                    'tipe* : aset / kewajiban / ekuitas / pendapatan / beban (atau ASSET / LIABILITY / EQUITY / REVENUE / EXPENSE).',
                    'induk : KODE akun induk (opsional) — akun yang sudah ada (lihat sheet "Akun Ada") atau baris lain di file ini. Tipe induk harus sama; akun kas/kategori tidak bisa menjadi induk.',
                    'saldo_awal : hanya untuk aset/kewajiban/ekuitas (boleh negatif); pendapatan/beban diabaikan (0). Jurnal saldo awal dibuat otomatis lawan 3-9000 Saldo Awal.',
                    'aktif : ya / tidak (kosong = ya).',
                    'Akun kas/bank & akun kategori tidak perlu diimport — dibuat otomatis dari Akun Kas & Bank dan Kategori Keuangan.',
                    'Import tidak pernah menghapus data.',
                ], [
                    'Akun Ada' => array_merge([['kode', 'nama', 'tipe', 'bisa_jadi_induk']], AccAccount::query()->orderBy('code')->get()
                        ->map(fn ($a) => [$a->code, $a->name, AccAccountImport::TYPE_TEXT[$a->type] ?? $a->type,
                            !($a->finance_account_id || $a->finance_category_id)])->all()),
                ]),
                'export'   => fn () => self::guarded(fn () => new RowsExport('Bagan Akun', self::COA_HEAD,
                    AccAccount::query()->with('parent:id,code')->orderBy('code')->get()->map(fn ($a) => [
                        $a->code, $a->name, AccAccountImport::TYPE_TEXT[$a->type] ?? $a->type, $a->parent?->code,
                        (float) $a->opening_balance, $a->description, (bool) $a->is_active,
                    ]))),
                'count'    => fn () => AccAccount::query()->count(),
            ],
        ];
    }

    /** Export data keuangan memuat nominal → tolak (403) bila nominal disensor untuk user ini. */
    private static function guarded(\Closure $make): object
    {
        $user = auth()->user();
        abort_if($user && method_exists($user, 'hidesNominal') && $user->hidesNominal(), 403,
            'Akses dokumen berisi nominal (export) dinonaktifkan untuk akun Anda.');

        return $make();
    }
}
