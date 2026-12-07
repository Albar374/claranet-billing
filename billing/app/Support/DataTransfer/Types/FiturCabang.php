<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\BranchImport;
use App\Imports\BranchZoneMapImport;
use App\Models\Branch;
use App\Models\User;
use App\Support\Features\Branch\BranchAdmin;
use Illuminate\Support\Facades\DB;

/**
 * Multi Cabang (1.0.65) — master cabang + pemetaan zona → cabang (perusahaan aktif).
 * Penugasan user, logo, dan cabang pelanggan TIDAK diimpor (diatur di halaman Cabang / sinkron otomatis).
 * Export = data saat ini dengan kolom sama dengan template (bisa diedit lalu diimport ulang).
 */
class FiturCabang
{
    public const MAX_EXPORT = 50000;

    public static function types(): array
    {
        return [
            'cabang' => [
                'permission' => BranchAdmin::PERMISSION,
                'group' => 'billing', 'label' => 'Cabang', 'title' => 'Import Cabang',
                'desc'  => 'Master cabang + profil untuk tagihan (alamat, kontak, kepala cabang, rekening, catatan). Dicocokkan dengan kode; kolom kosong tidak menimpa.',
                'icon'  => 'fa-code-branch', 'color' => 'indigo',
                'cols'  => 'kode*, nama*, aktif, alamat, telepon, whatsapp, email, kepala_cabang, rekening, catatan_tagihan',
                'import'   => BranchImport::class,
                'template' => fn () => self::branchTemplate(),
                'export'   => fn () => new RowsExport('Cabang', BranchImport::HEADINGS, self::branchRows()),
                'count'    => fn () => BranchAdmin::ready() ? Branch::query()->count() : 0,
            ],
            'pemetaan-zona-cabang' => [
                'permission' => BranchAdmin::PERMISSION,
                'group' => 'billing', 'label' => 'Pemetaan Zona → Cabang', 'title' => 'Import Pemetaan Zona → Cabang',
                'desc'  => 'Tentukan cabang tiap zona (kode cabang kosong = lepas). Pelanggan lama ikut setelah Sinkronkan di halaman Cabang.',
                'icon'  => 'fa-map-location-dot', 'color' => 'teal',
                'cols'  => 'zona*, kode_cabang',
                'import'   => BranchZoneMapImport::class,
                'template' => fn () => self::zoneTemplate(),
                'export'   => fn () => new RowsExport('Pemetaan Zona', BranchZoneMapImport::HEADINGS, self::zoneRows()),
                'count'    => fn () => BranchAdmin::ready() ? DB::table('zones')->whereNotNull('branch_id')->count() : 0,
            ],
        ];
    }

    private static function branchRows(): array
    {
        if (!BranchAdmin::ready()) return [];
        $heads = User::query()->pluck('name', 'id');
        return Branch::query()->orderBy('code')->limit(self::MAX_EXPORT)->get()
            ->map(fn (Branch $b) => [
                $b->code, $b->name, $b->is_active ? 'ya' : 'tidak', $b->address, $b->phone, $b->whatsapp, $b->email,
                $b->head_user_id ? ($heads[$b->head_user_id] ?? null) : null,
                BranchImport::formatBankAccounts($b->bank_accounts), $b->invoice_note,
            ])->all();
    }

    private static function zoneRows(): array
    {
        if (!BranchAdmin::ready()) return [];
        $codes = Branch::query()->pluck('code', 'id');
        return DB::table('zones')->orderBy('name')->limit(self::MAX_EXPORT)->get(['name', 'branch_id'])
            ->map(fn ($z) => [$z->name, $z->branch_id ? ($codes[$z->branch_id] ?? null) : null])->all();
    }

    private static function branchTemplate(): TemplateExport
    {
        $users = [['nama', 'email']];
        try {
            foreach (User::query()->where('is_active', true)->orderBy('name')->get(['name', 'email']) as $u) $users[] = [$u->name, $u->email];
        } catch (\Throwable) {
        }

        return new TemplateExport('Cabang', BranchImport::HEADINGS, [
            ['CBG-UTARA', 'Cabang Utara', 'ya', 'Jl. Merdeka No. 1', '0211234567', '081234567890', 'utara@contoh.id', '',
                'BCA|1234567890|PT Contoh; Mandiri|0987654321|PT Contoh', 'Pembayaran tunai di loket cabang 08.00–16.00'],
            ['CBG-SELATAN', 'Cabang Selatan', 'ya', '', '', '', '', '', '', ''],
        ], [
            'Kolom wajib: kode (unik, huruf/angka/titik/strip/garis bawah, maks 30) dan nama (untuk cabang baru).',
            'Dicocokkan dengan KODE: sudah ada → DIPERBARUI (kolom kosong tidak menimpa), belum ada → dibuat. Tidak ada cabang yang dihapus.',
            'aktif: ya/tidak (bawaan ya). kepala_cabang: nama atau email user (lihat sheet User).',
            'rekening: format Bank|Nomor|Atas Nama, beberapa rekening dipisah titik koma (;), maks ' . BranchAdmin::MAX_BANK_ACCOUNTS . '.',
            'Logo dan pengguna cabang diatur di menu Cabang. Hapus baris contoh sebelum import.',
        ], ['User' => $users]);
    }

    private static function zoneTemplate(): TemplateExport
    {
        $zones = [['zona']];
        $branches = [['kode_cabang', 'nama']];
        if (BranchAdmin::ready()) {
            foreach (DB::table('zones')->orderBy('name')->pluck('name') as $name) $zones[] = [$name];
            foreach (Branch::query()->orderBy('code')->get(['code', 'name']) as $b) $branches[] = [$b->code, $b->name];
        }

        return new TemplateExport('Pemetaan Zona → Cabang', BranchZoneMapImport::HEADINGS, [
            ['Area Utara', 'CBG-UTARA'],
            ['Area Lama', ''],
        ], [
            'zona: nama zona persis seperti di Pengaturan → Zona (lihat sheet Zona). kode_cabang: kode cabang (lihat sheet Cabang); kosong = lepas dari cabang.',
            'Hanya pemetaan zona yang berubah. Pelanggan BARU otomatis mengikuti cabang zonanya; pelanggan LAMA ikut setelah tombol Sinkronkan di menu Cabang.',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], ['Zona' => $zones, 'Cabang' => $branches]);
    }
}
