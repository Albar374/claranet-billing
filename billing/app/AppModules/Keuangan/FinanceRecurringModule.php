<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\FinanceAccount;
use App\Models\FinanceCategory;
use App\Models\FinanceRecurring;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Finance → Biaya Rutin (FinanceRecurringController): transaksi berulang bulanan + "Catat sekarang". */
class FinanceRecurringModule extends AppModule
{
    public const TYPES = FinanceRecurring::TYPES;
    public const TONES = ['income' => 'success', 'expense' => 'danger'];

    public function key(): string { return 'finance-recurrings'; }
    public function menuRoutes(): array { return ['finance.recurrings.index']; }
    public function title(): string { return 'Biaya Rutin'; }
    public function icon(): string { return 'fa-clock-rotate-left'; }

    public function query(User $user, Request $request): Builder
    {
        return FinanceRecurring::with(['account', 'category', 'createdBy']);
    }

    public function defaultSort(): array { return ['day_of_month', 'asc']; }
    public function sortable(): array
    {
        return ['day_of_month' => 'Tanggal', 'amount' => 'Jumlah', 'description' => 'Keterangan', 'created_at' => 'Dibuat'];
    }
    public function searchable(): array { return ['description']; }

    private static function accounts(): \Closure
    {
        return fn () => FinanceAccount::active()->orderBy('name')->get()
            ->mapWithKeys(fn ($a) => [$a->id => $a->name . ' (' . $a->type_label . ')'])->all();
    }

    private static function categories(): \Closure
    {
        return fn () => FinanceCategory::active()->orderBy('name')->get()
            ->mapWithKeys(fn ($c) => [$c->id => $c->name . ' — ' . ($c->type === 'income' ? 'Pemasukan' : 'Pengeluaran')])->all();
    }

    private static function days(): array
    {
        $out = [];
        for ($d = 1; $d <= 28; $d++) {
            $out[$d] = 'Tanggal ' . $d;
        }
        return $out;
    }

    public function filters(): array
    {
        return [
            Field::make('type', 'Jenis')->type('select')->options(self::TYPES),
            Field::make('status', 'Status')->type('select')->options(['active' => 'Aktif', 'inactive' => 'Nonaktif'])
                ->apply(fn ($q, $v) => $q->where('is_active', $v === 'active')),
        ];
    }

    private static function statusText(Model $m): string
    {
        if ($m->last_generated_period === now()->format('Y-m')) return 'Tercatat bulan ini';
        return $m->is_active ? 'Menunggu tgl ' . $m->day_of_month : 'Nonaktif';
    }

    public function row(Model $m): array
    {
        $sign = $m->type === 'income' ? '+' : '-';

        return [
            'id'       => $m->id,
            'title'    => $m->description,
            'subtitle' => 'Tgl ' . $m->day_of_month . ' · ' . ($m->account?->name ?? '-')
                . ($m->category ? ' · ' . $m->category->name : '') . ' · ' . self::statusText($m),
            'badge'    => $m->is_active
                ? ['label' => self::TYPES[$m->type] ?? $m->type, 'tone' => self::TONES[$m->type] ?? 'neutral']
                : ['label' => 'Nonaktif', 'tone' => 'neutral'],
            'meta'     => $sign . Field::formatMoney($m->amount),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $active = (clone $q)->where('is_active', true);

        return [
            ['label' => 'Pengeluaran / bln', 'value' => (float) (clone $active)->where('type', 'expense')->sum('amount'), 'type' => 'money', 'tone' => 'danger'],
            ['label' => 'Pemasukan / bln', 'value' => (float) (clone $active)->where('type', 'income')->sum('amount'), 'type' => 'money', 'tone' => 'success'],
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('description', 'Keterangan'),
            Field::make('type', 'Jenis')->type('select')->options(self::TYPES)->badge(self::TONES),
            Field::make('amount', 'Jumlah')->type('money'),
            Field::make('day_of_month', 'Tanggal tiap bulan')->type('number'),
            Field::make('account', 'Akun')->value(fn ($m) => $m->account?->name),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->category?->name),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('status_now', 'Status bulan ini')->value(fn ($m) => self::statusText($m)),
            Field::make('last_generated_period', 'Terakhir dicatat (periode)'),
            Field::make('created_by', 'Dibuat oleh')->value(fn ($m) => $m->createdBy?->name),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Input sama dengan modal web finance/biaya-rutin. */
    public function formFields(): array
    {
        return [
            Field::make('description', 'Keterangan')->required()->max(255)->placeholder('mis. Sewa kantor, Biaya upstream'),
            Field::make('type', 'Jenis')->type('select')->required()->options(self::TYPES)->default('expense'),
            Field::make('account_id', 'Akun')->type('select')->required()->options(self::accounts()),
            Field::make('category_id', 'Kategori')->type('select')->options(self::categories())
                ->help('Jenis kategori harus sama dengan jenis transaksi'),
            Field::make('amount', 'Jumlah')->type('money')->required()->min(0.01),
            Field::make('day_of_month', 'Tanggal tiap bulan')->type('select')->required()->options(self::days())->default(1)
                ->help('Bila tanggal bulan ini sudah lewat saat ditambahkan, pencatatan otomatis mulai bulan depan'),
            Field::make('is_active', 'Aktif (dicatat otomatis)')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'finance.recurrings.store',
            'update'  => 'finance.recurrings.update',
            'destroy' => 'finance.recurrings.destroy',
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('generate', 'Catat sekarang')->route('finance.recurrings.generate')
                ->icon('fa-bolt')->tone('success')
                ->visible(fn ($m) => $m && $m->last_generated_period !== now()->format('Y-m'))
                ->confirm('Catat transaksi biaya rutin ini sekarang (tanggal hari ini)?'),
        ];
    }
}
