<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorWithdrawal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Vendor → Pencairan (VendorController::withdrawals): pengajuan pencairan semua vendor +
 * proses / selesai / tolak (PATCH vendor.withdrawals.update, alur pending→processing→completed).
 */
class VendorWithdrawalModule extends OperasionalModule
{
    public const STATUSES = ['pending' => 'Menunggu', 'processing' => 'Diproses', 'completed' => 'Selesai', 'rejected' => 'Ditolak'];
    public const TONES = ['pending' => 'warning', 'processing' => 'info', 'completed' => 'success', 'rejected' => 'danger'];

    public function key(): string { return 'vendor-withdrawals'; }
    public function menuRoutes(): array { return ['vendor.withdrawals']; }
    public function title(): string { return 'Pencairan Vendor'; }
    public function icon(): string { return 'fa-money-check-dollar'; }

    /** Vendor kanonik di mysql (VendorWithdrawal di-pin ke mysql) — relasi di-set manual seperti web. */
    public function query(User $user, Request $request): Builder
    {
        return VendorWithdrawal::with('approver');
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Tanggal', 'amount' => 'Nominal']; }
    public function searchable(): array { return ['notes']; }

    protected static function vendorOptions(): \Closure
    {
        return fn () => Vendor::on('mysql')->orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::STATUSES),
            Field::make('vendor_id', 'Vendor')->type('select')->options(self::vendorOptions()),
        ];
    }

    protected static function vendorOf(Model $m): ?Vendor
    {
        static $cache = [];
        return $cache[$m->vendor_id] ??= Vendor::on('mysql')->find($m->vendor_id);
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => self::vendorOf($model)?->name ?? 'Vendor #' . $model->vendor_id,
            'subtitle' => self::rupiah($model->amount) . ' · ' . Field::formatDate($model->created_at),
            'badge'    => self::statusBadge($model->status, self::STATUSES, self::TONES),
            'meta'     => $model->notes ?: null,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('vendor', 'Vendor')->value(fn ($m) => self::vendorOf($m)?->name),
            Field::make('amount', 'Nominal')->money(),
            Field::make('status', 'Status')->type('select')->options(self::STATUSES)->badge(self::TONES),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('vendor', 'Vendor')->value(fn ($m) => self::vendorOf($m)?->name),
            Field::make('amount', 'Nominal')->money(),
            Field::make('status', 'Status')->type('select')->options(self::STATUSES)->badge(self::TONES),
            Field::make('bank', 'Rekening Tujuan')->value(function ($m) {
                $v = self::vendorOf($m);
                return $v && $v->bank_account ? trim($v->bank_name . ' ' . $v->bank_account . ' a.n. ' . $v->bank_holder) : null;
            }),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('proof_image', 'Bukti Transfer')->type('image')
                ->value(fn ($m) => $m->proof_image ? asset('storage/' . $m->proof_image) : null),
            Field::make('approver', 'Diproses Oleh')->value(fn ($m) => $m->approver?->name),
            Field::make('approved_at', 'Diproses')->type('datetime'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        $v = self::vendorOf($model);
        if (!$v) return parent::detail($model);
        return parent::detail($model) + ['sections' => [
            ['title' => 'Saldo Vendor', 'fields' => [
                self::line('Total bagi hasil', self::rupiah($v->profitShareTotal())),
                self::line('Sudah dicairkan / diajukan', self::rupiah($v->withdrawnTotal())),
                self::line('Saldo tersedia', self::rupiah($v->availableBalance())),
            ]],
        ]];
    }

    /** Tombol status di vendor/withdrawals.blade.php (nama input status, notes, proof_image). */
    public function actions(): array
    {
        $notes = Field::make('notes', 'Catatan')->type('textarea')->max(500);
        $make = fn (string $key, string $label, string $status, array $from) => Action::make($key, $label)
            ->route('vendor.withdrawals.update')->method('PATCH')
            ->visible(fn ($m) => !$m || in_array($m->status, $from, true))
            ->input(fn () => ['status' => $status]);

        return [
            $make('process', 'Proses', 'processing', ['pending'])->icon('fa-spinner')->fields([$notes])
                ->confirm('Proses pencairan ini? Vendor tidak bisa membatalkan lagi.'),
            $make('complete', 'Selesai (Sudah Transfer)', 'completed', ['processing'])->icon('fa-check')->tone('success')
                ->fields([$notes, Field::make('proof_image', 'Bukti Transfer')->type('image')->help('Opsional, maks 5 MB')]),
            $make('reject', 'Tolak', 'rejected', ['pending', 'processing'])->icon('fa-xmark')->tone('danger')->fields([$notes])
                ->confirm('Tolak pencairan ini?'),
        ];
    }
}
