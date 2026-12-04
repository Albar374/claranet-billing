<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\CollectorAssignmentImport;
use App\Imports\WalletBalanceImport;
use App\Models\CustomerWallet;
use App\Models\Zone;
use App\Support\Features\Collector\Collector;
use App\Support\Features\Collector\CollectorAssignment;
use App\Support\Features\Wallet;

/**
 * Pembayaran & Penagihan (fitur 1.0.48+) — data setup yang layak diimport massal:
 *   - penugasan-kolektor : penugasan Kolektor Lapangan ↔ area / pelanggan
 *   - saldo-pelanggan    : saldo awal / penyesuaian saldo massal (lewat Wallet::credit/debit, catatan wajib)
 * Mutasi Bank tetap diimpor dari halaman Mutasi Bank (CSV/tempel; ada tombol unduh template di sana).
 * Pembayaran, setoran, kunjungan & masa aktif prabayar = data transaksi → hanya ekspor dari halaman modul.
 */
class FiturPembayaran
{
    public const KEY_COLLECTOR = 'penugasan-kolektor';
    public const KEY_WALLET = 'saldo-pelanggan';

    private const COLLECTOR_HEADINGS = ['kolektor_email', 'kolektor_nama', 'area', 'id_pelanggan', 'nama_pelanggan'];

    private const WALLET_HEADINGS = ['id_pelanggan', 'nama_pelanggan', 'saldo_target', 'penyesuaian', 'catatan', 'referensi'];

    public static function types(): array
    {
        return [
            self::KEY_COLLECTOR => [
                'permission' => 'collector.index',
                'group' => 'billing', 'label' => 'Penugasan Kolektor', 'title' => 'Import Penugasan Kolektor Lapangan',
                'desc'  => 'Tugaskan staf kolektor ke area (zona) dan/atau pelanggan tertentu. Penugasan yang sudah ada dilewati; tidak ada yang dihapus.',
                'icon'  => 'fa-person-walking', 'color' => 'emerald',
                'cols'  => 'kolektor_email* (atau kolektor_nama), area, id_pelanggan — minimal area atau id_pelanggan',
                'import'   => CollectorAssignmentImport::class,
                'template' => fn () => self::collectorTemplate(),
                'export'   => fn () => new RowsExport('Penugasan Kolektor', self::COLLECTOR_HEADINGS, self::collectorRows()),
                'count'    => fn () => Collector::ready() ? CollectorAssignment::query()->count() : 0,
            ],
            self::KEY_WALLET => [
                'permission' => 'saldo.index',
                'group' => 'billing', 'label' => 'Saldo Pelanggan', 'title' => 'Import Saldo Awal / Penyesuaian Saldo',
                'desc'  => 'Set saldo awal (saldo_target) atau tambah/kurangi saldo massal (penyesuaian) dengan catatan wajib. Tercatat di mutasi saldo sebagai Penyesuaian.',
                'icon'  => 'fa-wallet', 'color' => 'green',
                'cols'  => 'id_pelanggan*, saldo_target ATAU penyesuaian, catatan*, referensi',
                'import'   => WalletBalanceImport::class,
                'template' => fn () => self::walletTemplate(),
                'export'   => fn () => new RowsExport('Saldo Pelanggan', self::WALLET_HEADINGS, self::walletRows()),
                'count'    => fn () => Wallet::ready() ? CustomerWallet::query()->count() : 0,
            ],
        ];
    }

    // ── Penugasan kolektor ──────────────────────────────────────────────────

    private static function collectorRows(): array
    {
        if (!Collector::ready()) return [];
        $rows = CollectorAssignment::with(['zone:id,name', 'customer:id,name,customer_id'])
            ->orderBy('user_id')->orderBy('zone_id')->orderBy('id')->limit(50000)->get();
        $users = \App\Models\User::whereIn('id', $rows->pluck('user_id')->unique()->all())->get(['id', 'name', 'email'])->keyBy('id');
        return $rows->map(fn (CollectorAssignment $a) => [
            $users->get($a->user_id)?->email, $users->get($a->user_id)?->name ?? ('User #' . $a->user_id),
            $a->zone?->name, $a->customer?->customer_id, $a->customer?->name,
        ])->all();
    }

    private static function collectorTemplate(): TemplateExport
    {
        $collectors = [['kolektor_email', 'kolektor_nama']];
        foreach (Collector::collectorUsers() as $u) $collectors[] = [$u->email, $u->name];
        $zones = [['area']];
        try {
            foreach (Zone::query()->whereNull('reseller_id')->orderBy('name')->pluck('name') as $n) $zones[] = [$n];
        } catch (\Throwable) {
        }

        return new TemplateExport('Penugasan Kolektor', self::COLLECTOR_HEADINGS, [
            ['kolektor@contoh.id', 'Budi Kolektor', 'Area Utara', '', ''],
            ['kolektor@contoh.id', 'Budi Kolektor', '', 'PLG0001', 'Contoh Pelanggan'],
        ], [
            'Kolom wajib: kolektor_email (atau kolektor_nama bila email kosong), lalu minimal salah satu dari area / id_pelanggan.',
            'Kolektor = staf dengan izin "Tagih Lapangan" (lihat sheet Kolektor). Nama dipakai bila email kosong; nama ganda → isi email.',
            'area: nama zona persis seperti di Pengaturan → Zona (lihat sheet Area). Kolektor menagih semua pelanggan di area itu kecuali yang ditugaskan langsung ke kolektor lain.',
            'id_pelanggan: ID pelanggan (bukan nama). Penugasan langsung mengalahkan penugasan area. nama_pelanggan hanya keterangan, tidak dibaca.',
            'Area dan id_pelanggan boleh diisi bersamaan dalam satu baris → dibuat dua penugasan.',
            'Penugasan yang sudah ada dilewati (import ulang aman). Import tidak menghapus penugasan — hapus dari halaman Kolektor Lapangan.',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama.',
        ], [
            'Kolektor' => $collectors,
            'Area'     => $zones,
        ]);
    }

    // ── Saldo pelanggan ─────────────────────────────────────────────────────

    private static function walletRows(): array
    {
        if (!Wallet::ready()) return [];
        return CustomerWallet::query()
            ->join('customers', 'customers.id', '=', 'customer_wallets.customer_id')
            ->orderBy('customers.customer_id')->limit(50000)
            ->get(['customers.customer_id as code', 'customers.name as cname', 'customer_wallets.balance'])
            ->map(fn ($w) => [(string) $w->code, $w->cname, (float) $w->balance, '', '', ''])
            ->all();
    }

    private static function walletTemplate(): TemplateExport
    {
        return new TemplateExport('Saldo Pelanggan', self::WALLET_HEADINGS, [
            ['PLG0001', 'Contoh Pelanggan', 150000, '', 'Saldo awal migrasi dari sistem lama', ''],
            ['PLG0002', 'Contoh Pelanggan 2', '', 25000, 'Kompensasi gangguan November', 'KOMP-NOV-01'],
            ['PLG0003', 'Contoh Pelanggan 3', '', -10000, 'Koreksi salah input top up', ''],
        ], [
            'Kolom wajib: id_pelanggan, catatan, dan SALAH SATU dari saldo_target / penyesuaian.',
            'saldo_target: saldo akhir yang diinginkan (mis. saldo awal). Selisih dengan saldo sekarang dicatat sebagai Penyesuaian. Saldo sudah sama → baris dilewati, jadi file Export bisa diedit lalu diimport ulang tanpa menggandakan.',
            'penyesuaian: angka positif = tambah saldo, negatif = kurangi saldo. Baris yang sama (pelanggan + nominal + catatan, atau referensi yang sama) tidak diproses dua kali — isi kolom referensi berbeda untuk penyesuaian baru yang sama nilainya.',
            'Saldo tidak boleh minus: pengurangan melebihi saldo ditolak.',
            'Bila Persetujuan Berjenjang aktif untuk "Kurangi / tarik saldo pelanggan", pengurangan yang perlu persetujuan DITOLAK di import — lakukan dari halaman Saldo pelanggan.',
            'Import tidak mengirim notifikasi WA dan tidak menjalankan auto-bayar tagihan. nama_pelanggan hanya keterangan, tidak dibaca.',
            'Hapus baris contoh sebelum import.',
        ]);
    }
}
