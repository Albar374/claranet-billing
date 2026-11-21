<?php

namespace App\AppModules\Keuangan;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\FinanceAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Finance → Akun Kas & Bank (FinanceController::accounts*): saldo = saldo awal + mutasi. */
class FinanceAccountModule extends AppModule
{
    public const TYPES = ['cash' => 'Kas Tunai', 'bank' => 'Rekening Bank', 'ewallet' => 'E-Wallet', 'other' => 'Lainnya'];

    public function key(): string { return 'finance-accounts'; }
    public function menuRoutes(): array { return ['finance.accounts.index']; }
    public function title(): string { return 'Akun Kas & Bank'; }
    public function icon(): string { return 'fa-wallet'; }

    /** Sama dengan FinanceController::accounts (urut sort_order, nama). */
    public function query(User $user, Request $request): Builder
    {
        return FinanceAccount::query()->orderBy('sort_order');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'sort_order' => 'Urutan', 'created_at' => 'Dibuat']; }
    public function searchable(): array { return ['name', 'bank_name', 'account_number', 'account_holder']; }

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
            'subtitle' => (self::TYPES[$m->type] ?? $m->type)
                . ($m->bank_name ? ' · ' . $m->bank_name : '') . ($m->account_number ? ' ' . $m->account_number : ''),
            'badge'    => $m->is_active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'neutral'],
            'meta'     => 'Saldo ' . Field::formatMoney($m->balance()),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Akun'),
            Field::make('type', 'Jenis')->type('select')->options(self::TYPES),
            Field::make('balance', 'Saldo Saat Ini')->type('money')->value(fn ($m) => $m->balance()),
            Field::make('opening_balance', 'Saldo Awal')->type('money'),
            Field::make('bank_name', 'Nama Bank / E-Wallet'),
            Field::make('account_number', 'No. Rekening'),
            Field::make('account_holder', 'Atas Nama'),
            Field::make('notes', 'Catatan'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Input modal web finance/accounts: name, type, opening_balance, bank_name, account_number, account_holder, notes, is_active. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Akun')->required()->max(150)->placeholder('cth: Kas Kantor'),
            Field::make('type', 'Jenis')->type('select')->required()->options(self::TYPES)->default('cash'),
            Field::make('opening_balance', 'Saldo Awal')->type('money')->min(0)->default(0),
            Field::make('bank_name', 'Nama Bank / E-Wallet')->max(150)->showIf('type', '!=', 'cash'),
            Field::make('account_number', 'No. Rekening')->max(100)->showIf('type', '!=', 'cash'),
            Field::make('account_holder', 'Atas Nama')->max(150)->showIf('type', '!=', 'cash'),
            Field::make('notes', 'Catatan')->max(255),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'finance.accounts.store',
            'update'  => 'finance.accounts.update',
            'destroy' => 'finance.accounts.destroy',
        ];
    }
}
