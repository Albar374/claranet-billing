<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\ResellerWithdrawal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Request → Pencairan Dana (KemitraanController::pencairanIndex). Semua pencairan reseller,
 * filter status/reseller, cari nama reseller/pemilik. Alur 3 tahap: Proses → Selesaikan (bukti bayar)
 * / Tolak; unggah kwitansi bertanda tangan admin; hapus (kecuali selesai). Cetak surat/kwitansi tetap di web.
 */
class WithdrawalModule extends KemitraanModule
{
    public const STATUS = ['pending' => 'Menunggu', 'processing' => 'Di Proses', 'completed' => 'Selesai', 'rejected' => 'Ditolak'];
    public const TONE = ['pending' => 'warning', 'processing' => 'info', 'completed' => 'success', 'rejected' => 'danger'];

    public function key(): string { return 'kemitraan-pencairan'; }
    public function menuRoutes(): array { return ['kemitraan.pencairan']; }
    public function title(): string { return 'Pencairan Dana'; }
    public function icon(): string { return 'fa-money-bill-transfer'; }

    public function query(User $user, Request $request): Builder
    {
        $q = self::scopeSafeReseller(ResellerWithdrawal::with(['reseller', 'creator', 'approver']));
        if (($s = $this->takeSearch($request)) !== '') {
            $q->whereHas('reseller', fn ($r) => $r->where('name', 'like', "%{$s}%")->orWhere('owner_name', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function searchable(): array { return ['reseller.name']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'amount' => 'Jumlah']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::STATUS),
            $this->resellerFilter(),
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->reseller?->name ?? 'Reseller #' . $m->reseller_id,
            'subtitle' => Field::formatMoney($m->amount) . ' · diterima ' . Field::formatMoney($m->net_amount),
            'badge'    => ['label' => self::STATUS[$m->status] ?? $m->status, 'tone' => self::TONE[$m->status] ?? 'neutral'],
            'meta'     => Field::formatDate($m->created_at) . ($m->notes ? ' · ' . \Illuminate\Support\Str::limit($m->notes, 60) : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('amount', 'Jumlah')->money(),
            Field::make('net_amount', 'Diterima')->money(),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::TONE),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    public function detailFields(): array
    {
        $file = fn ($col) => fn ($m) => $m->{$col} ? asset('storage/' . $m->{$col}) : null;
        return [
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('owner', 'Pemilik')->value(fn ($m) => $m->reseller?->owner_name),
            Field::make('bank', 'Rekening')->value(fn ($m) => $m->reseller ? trim($m->reseller->bank_name . ' ' . $m->reseller->bank_account) : null),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::TONE),
            Field::make('amount', 'Jumlah Pencairan')->money(),
            Field::make('pph21_amount', 'PPh 21')->money(),
            Field::make('net_amount', 'Diterima Reseller')->money(),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('creator', 'Diajukan oleh')->value(fn ($m) => $m->creator?->name),
            Field::make('created_at', 'Diajukan')->type('datetime'),
            Field::make('approver', 'Diproses oleh')->value(fn ($m) => $m->approver?->name),
            Field::make('approved_at', 'Tanggal Proses')->type('datetime'),
            Field::make('proof_image', 'Bukti Pembayaran')->type('url')->value($file('proof_image')),
            Field::make('surat_signed_file', 'Surat Pengajuan (TTD)')->type('url')->value($file('surat_signed_file')),
            Field::make('kwitansi_admin_file', 'Kwitansi TTD Admin')->type('url')->value($file('kwitansi_admin_file')),
            Field::make('kwitansi_signed_file', 'Kwitansi Final')->type('url')->value($file('kwitansi_signed_file')),
        ];
    }

    public function routes(): array
    {
        return ['destroy' => 'kemitraan.pencairan.destroy'];
    }

    public function allows(string $ability, Model $m): bool
    {
        return $ability !== 'delete' || $m->status !== ResellerWithdrawal::STATUS_COMPLETED;
    }

    public function actions(): array
    {
        $notes = fn () => Field::make('notes', 'Catatan')->type('textarea')->max(500);
        return [
            Action::make('process', 'Proses Pencairan')->route('kemitraan.pencairan.process')->icon('fa-hourglass-half')
                ->visible(fn ($m) => $m && $m->status === 'pending')
                ->fields([$notes()])
                ->confirm('Mulai proses pencairan? Reseller tidak bisa lagi membatalkan / mengedit.'),
            Action::make('approve', 'Selesaikan')->route('kemitraan.pencairan.approve')->icon('fa-check')->tone('success')
                ->visible(fn ($m) => $m && in_array($m->status, ['pending', 'processing'], true))
                ->fields([
                    Field::make('proof_image', 'Bukti Pembayaran')->type('file')->help('Gambar / PDF maks 10 MB'),
                    $notes(),
                ])
                ->confirm('Tandai pencairan ini SELESAI?'),
            Action::make('reject', 'Tolak')->route('kemitraan.pencairan.reject')->icon('fa-xmark')->tone('danger')
                ->visible(fn ($m) => $m && in_array($m->status, ['pending', 'processing'], true))
                ->fields([$notes()])
                ->confirm('Tolak pencairan ini?'),
            Action::make('kwitansi', 'Unggah Kwitansi TTD Admin')->route('kemitraan.pencairan.kwitansi.upload')->icon('fa-file-signature')->tone('neutral')
                ->visible(fn ($m) => $m && $m->status === 'completed')
                ->fields([Field::make('kwitansi_file', 'File Kwitansi (PDF)')->type('file')->required()->help('PDF maks 5 MB')]),
        ];
    }
}
