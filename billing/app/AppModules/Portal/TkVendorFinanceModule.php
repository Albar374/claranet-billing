<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;
use App\Models\User;
use App\Models\VendorWithdrawal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Vendor → Keuangan (finance / withdrawStore / withdrawCancel): riwayat pencairan vendor + saldo.
 * Tambah = ajukan pencairan (teknisi.vendor.withdraw); hapus = batalkan (hanya status Menunggu).
 */
class TkVendorFinanceModule extends TkVendorBase
{
    public const STATUS = ['pending' => 'Menunggu', 'processing' => 'Diproses', 'completed' => 'Selesai', 'rejected' => 'Ditolak'];
    public const STATUS_TONE = ['pending' => 'warning', 'processing' => 'info', 'completed' => 'success', 'rejected' => 'danger'];

    public function key(): string { return 'tk-vendor-finance'; }
    public function menuRoutes(): array { return ['teknisi.vendor.finance']; }
    public function title(): string { return 'Keuangan Vendor'; }
    public function icon(): string { return 'fa-wallet'; }

    public function query(User $user, Request $request): Builder
    {
        return VendorWithdrawal::with('approver')->where('vendor_withdrawals.vendor_id', self::vendorOf($user)?->id ?? 0);
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(self::STATUS)];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => Field::formatMoney($model->amount),
            'subtitle' => $model->notes,
            'badge'    => self::badgeOf(self::STATUS, self::STATUS_TONE, $model->status),
            'meta'     => Field::formatDate($model->created_at),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('amount', 'Jumlah')->money(),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('proof_image', 'Bukti Transfer')->type('image')->value(fn ($m) => self::photo($m->proof_image)),
            Field::make('approver_name', 'Diproses oleh')->value(fn ($m) => $m->approver?->name),
            Field::make('approved_at', 'Diproses')->type('datetime'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    /** Saldo vendor (kartu ringkasan web). */
    public function detail(Model $model): array
    {
        $v = self::vendorOf($this->user);
        return parent::detail($model) + ['sections' => [
            ['title' => 'Saldo Vendor', 'fields' => $v ? [
                self::money('Total bagi hasil', $v->profitShareTotal()),
                self::money('Sudah dicairkan / diajukan', $v->withdrawnTotal()),
                self::money('Saldo tersedia', $v->availableBalance()),
            ] : []],
        ]];
    }

    public function formFields(): array
    {
        $avail = fn () => ($v = self::vendorOf($this->user)) ? 'Saldo tersedia ' . Field::formatMoney($v->availableBalance()) : null;
        return [
            Field::make('amount', 'Jumlah Pencairan')->money()->required()->min(1)->on('create')->help($this->user ? $avail() : null),
            Field::make('notes', 'Catatan')->type('textarea')->max(500)->on('create'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'teknisi.vendor.withdraw', 'destroy' => 'teknisi.vendor.withdraw.cancel'];
    }

    public function allows(string $ability, Model $model): bool
    {
        return $ability === 'delete' ? $model->isCancelable() : true;
    }
}
