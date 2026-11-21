<?php

namespace App\AppModules\Keuangan;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\FinanceCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Finance → Kategori Keuangan (FinanceController::categories*): kategori pemasukan & pengeluaran. */
class FinanceCategoryModule extends AppModule
{
    public const TYPES = ['income' => 'Pemasukan', 'expense' => 'Pengeluaran'];

    public function key(): string { return 'finance-categories'; }
    public function menuRoutes(): array { return ['finance.categories.index']; }
    public function title(): string { return 'Kategori Keuangan'; }
    public function icon(): string { return 'fa-tags'; }

    public function query(User $user, Request $request): Builder
    {
        return FinanceCategory::query()->withCount('transactions');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'sort_order' => 'Urutan', 'transactions_count' => 'Jumlah transaksi']; }
    public function searchable(): array { return ['name', 'notes']; }

    public function filters(): array
    {
        return [
            Field::make('type', 'Jenis')->type('select')->options(self::TYPES),
            Field::make('status', 'Status')->type('select')->options(['active' => 'Aktif', 'inactive' => 'Nonaktif'])
                ->apply(fn ($q, $v) => $q->where('is_active', $v === 'active')),
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => (self::TYPES[$m->type] ?? $m->type) . ($m->notes ? ' · ' . $m->notes : ''),
            'badge'    => $m->is_active
                ? ['label' => self::TYPES[$m->type] ?? 'Aktif', 'tone' => $m->type === 'income' ? 'success' : 'danger']
                : ['label' => 'Nonaktif', 'tone' => 'neutral'],
            'meta'     => Field::formatNumber($m->transactions_count) . ' transaksi',
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Kategori'),
            Field::make('type', 'Jenis')->type('select')->options(self::TYPES),
            Field::make('notes', 'Catatan'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('transactions_count', 'Jumlah Transaksi')->type('number'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Input modal web finance/categories: name, type, is_active. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Kategori')->required()->max(150),
            Field::make('type', 'Jenis')->type('select')->required()->options(self::TYPES)->default('expense'),
            Field::make('notes', 'Catatan')->max(255),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'finance.categories.store',
            'update'  => 'finance.categories.update',
            'destroy' => 'finance.categories.destroy',
        ];
    }

    /** Web menolak hapus kategori yang sudah dipakai transaksi. */
    public function allows(string $ability, Model $m): bool
    {
        return $ability !== 'delete' || (int) $m->transactions_count === 0;
    }
}
