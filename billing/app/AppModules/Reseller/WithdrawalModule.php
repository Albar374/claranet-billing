<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\ResellerWithdrawal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Keuangan → Riwayat Pencairan (ResellerPortalController::withdrawalHistory).
 * Pencairan milik reseller, filter status. Hapus = batalkan pencairan (saldo.cancel, hanya status Menunggu).
 * Aksi upload surat pengajuan / kwitansi bertanda tangan (PDF). Cetak surat/kwitansi tetap di web.
 */
class WithdrawalModule extends ResellerModule
{
    public const STATUS = ['pending' => 'Menunggu', 'processing' => 'Di Proses', 'completed' => 'Selesai', 'rejected' => 'Ditolak'];
    public const TONE = ['pending' => 'warning', 'processing' => 'info', 'completed' => 'success', 'rejected' => 'danger'];

    public function key(): string { return 'reseller-withdrawals'; }
    public function menuRoutes(): array { return ['reseller.withdrawals']; }
    public function title(): string { return 'Riwayat Pencairan'; }
    public function icon(): string { return 'fa-clock-rotate-left'; }

    public function query(User $user, Request $request): Builder
    {
        return ResellerWithdrawal::where('reseller_id', $this->rid($user))->latest();
    }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(self::STATUS)];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => Field::formatMoney($m->amount),
            'subtitle' => Field::formatDate($m->created_at) . ($m->notes ? ' · ' . $m->notes : ''),
            'badge'    => ['label' => self::STATUS[$m->status] ?? $m->status, 'tone' => self::TONE[$m->status] ?? 'neutral'],
            'meta'     => 'Diterima ' . Field::formatMoney($m->net_amount ?? $m->amount) . ' (PPh 21 ' . Field::formatMoney($m->pph21_amount) . ')',
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('amount', 'Nominal Pengajuan')->money(),
            Field::make('pph21_amount', 'PPh 21')->money(),
            Field::make('net_amount', 'Diterima Bersih')->money(),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::TONE),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
            Field::make('approved_at', 'Diproses Admin')->type('datetime'),
            Field::make('surat_signed', 'Surat Bertanda Tangan')->type('toggle')->value(fn ($m) => (bool) $m->surat_signed_file),
            Field::make('kwitansi_signed', 'Kwitansi Bertanda Tangan')->type('toggle')->value(fn ($m) => (bool) $m->kwitansi_signed_file),
            Field::make('proof', 'Bukti Transfer')->type('toggle')->value(fn ($m) => (bool) $m->proof_image),
        ];
    }

    /** Batalkan (DELETE saldo/{withdrawal}). */
    public function routes(): array
    {
        return ['destroy' => 'reseller.saldo.cancel'];
    }

    public function allows(string $ability, Model $m): bool
    {
        return $ability !== 'delete' || $m->canResellerModify();
    }

    public function actions(): array
    {
        return [
            Action::make('upload-surat', 'Upload Surat Bertanda Tangan')->route('reseller.saldo.surat.upload')->icon('fa-file-signature')
                ->visible(fn ($m) => $m && $m->status !== 'rejected')
                ->fields([Field::make('surat_file', 'File Surat (PDF)')->type('file')->required()->help('PDF, maks 5 MB')]),
            Action::make('upload-kwitansi', 'Upload Kwitansi Bertanda Tangan')->route('reseller.saldo.kwitansi.upload')->icon('fa-receipt')
                ->visible(fn ($m) => $m && $m->status === 'completed' && $m->kwitansi_admin_file)
                ->fields([Field::make('kwitansi_file', 'File Kwitansi (PDF)')->type('file')->required()->help('PDF, maks 5 MB')]),
        ];
    }
}
