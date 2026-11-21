<?php

namespace App\AppModules\Keuangan;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Finance → Transaksi Kas (FinanceController::transactions*): pemasukan, pengeluaran, transfer antar akun. */
class FinanceTransactionModule extends AppModule
{
    public const TYPES = ['income' => 'Pemasukan', 'expense' => 'Pengeluaran', 'transfer' => 'Transfer'];
    public const TONES = ['income' => 'success', 'expense' => 'danger', 'transfer' => 'info'];

    public function key(): string { return 'finance-transactions'; }
    public function menuRoutes(): array { return ['finance.transactions.index']; }
    public function title(): string { return 'Transaksi Kas'; }
    public function icon(): string { return 'fa-right-left'; }

    public function query(User $user, Request $request): Builder
    {
        return FinanceTransaction::with(['account', 'toAccount', 'category', 'createdBy']);
    }

    public function defaultSort(): array { return ['trx_date', 'desc']; }
    public function sortable(): array { return ['trx_date' => 'Tanggal', 'amount' => 'Jumlah', 'created_at' => 'Dibuat']; }
    public function searchable(): array { return ['description', 'trx_number', 'reference']; }

    private static function accounts(bool $activeOnly = false): \Closure
    {
        return fn () => FinanceAccount::when($activeOnly, fn ($q) => $q->active())->orderBy('name')->get()
            ->mapWithKeys(fn ($a) => [$a->id => $a->name . ' (' . $a->type_label . ')'])->all();
    }

    private static function categories(): \Closure
    {
        return fn () => FinanceCategory::active()->orderBy('name')->get()
            ->mapWithKeys(fn ($c) => [$c->id => $c->name . ' — ' . ($c->type === 'income' ? 'Pemasukan' : 'Pengeluaran')])->all();
    }

    /** Filter sama dengan form filter web: type, account_id (asal/tujuan), category_id, from, to. */
    public function filters(): array
    {
        return [
            Field::make('type', 'Jenis')->type('select')->options(self::TYPES),
            Field::make('account_id', 'Akun')->type('select')->options(self::accounts())
                ->apply(fn ($q, $v) => $q->where(fn ($x) => $x->where('account_id', $v)->orWhere('to_account_id', $v))),
            Field::make('category_id', 'Kategori')->type('select')->options(self::categories()),
            Field::make('from', 'Dari Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('trx_date', '>=', $v)),
            Field::make('to', 'Sampai Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('trx_date', '<=', $v)),
        ];
    }

    public function row(Model $m): array
    {
        $acc = $m->type === 'transfer'
            ? ($m->account?->name ?? '-') . ' → ' . ($m->toAccount?->name ?? '-')
            : ($m->account?->name ?? '-') . ($m->category ? ' · ' . $m->category->name : '');
        $sign = $m->type === 'income' ? '+' : ($m->type === 'expense' ? '-' : '');

        return [
            'id'       => $m->id,
            'title'    => $m->description ?: $m->trx_number,
            'subtitle' => $m->trx_date?->format('d M Y') . ' · ' . $acc,
            'badge'    => ['label' => self::TYPES[$m->type] ?? $m->type, 'tone' => self::TONES[$m->type] ?? 'neutral'],
            'meta'     => $sign . Field::formatMoney($m->amount),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('trx_number', 'No. Transaksi'),
            Field::make('type', 'Jenis')->type('select')->options(self::TYPES)->badge(self::TONES),
            Field::make('trx_date', 'Tanggal')->type('date'),
            Field::make('amount', 'Jumlah')->type('money'),
            Field::make('account', 'Akun')->value(fn ($m) => $m->account?->name),
            Field::make('to_account', 'Akun Tujuan')->value(fn ($m) => $m->toAccount?->name),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->category?->name),
            Field::make('description', 'Keterangan'),
            Field::make('reference', 'Referensi'),
            Field::make('attachment', 'Lampiran')->type('url')->value(fn ($m) => $m->attachment ? Storage::disk('public')->url($m->attachment) : null),
            Field::make('created_by', 'Dibuat oleh')->value(fn ($m) => $m->createdBy?->name),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Input sama dengan finance/transactions/form (type hidden dari tab jenis, to_account_id hanya transfer). */
    public function formFields(): array
    {
        return [
            Field::make('type', 'Jenis')->type('select')->required()->options(self::TYPES)->default('expense'),
            Field::make('account_id', 'Akun')->type('select')->required()->options(self::accounts(true))
                ->help('Akun sumber untuk pengeluaran / transfer'),
            Field::make('to_account_id', 'Akun Tujuan')->type('select')->options(self::accounts(true))->showIf('type', '=', 'transfer'),
            Field::make('category_id', 'Kategori')->type('select')->options(self::categories())->showIf('type', '!=', 'transfer'),
            Field::make('amount', 'Jumlah')->type('money')->required()->min(0.01),
            Field::make('trx_date', 'Tanggal')->type('date')->required()->default(now()->toDateString()),
            Field::make('description', 'Keterangan')->max(255),
            Field::make('reference', 'Referensi')->max(150)->placeholder('No. nota / bukti'),
            Field::make('attachment', 'Lampiran')->type('file')->help('jpg, png, pdf — maks 4 MB'),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'finance.transactions.store',
            'update'  => 'finance.transactions.update',
            'destroy' => 'finance.transactions.destroy',
            'edit'    => 'finance.transactions.edit',
        ];
    }
}
