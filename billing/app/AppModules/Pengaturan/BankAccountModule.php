<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Models\BankAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Pengaturan → Pengaturan Invoice → Rekening (BankAccountController). */
class BankAccountModule extends PengaturanModule
{
    public function key(): string { return 'bank-accounts'; }
    public function menuRoutes(): array { return ['bank-accounts.index']; }
    public function title(): string { return 'Rekening'; }
    public function icon(): string { return 'fa-building-columns'; }

    /** Sama dengan BankAccountController::index (terbaru dulu). */
    public function query(User $user, Request $request): Builder
    {
        return BankAccount::query();
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'bank_name' => 'Nama bank']; }
    public function searchable(): array { return ['bank_name', 'account_number', 'account_name', 'notes']; }
    public function filters(): array { return [$this->statusFilter()]; }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->bank_name . ' · ' . $model->account_number,
            'subtitle' => 'a.n. ' . $model->account_name,
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => $model->notes,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('bank_name', 'Nama Bank'),
            Field::make('account_number', 'Nomor Rekening'),
            Field::make('account_name', 'Atas Nama'),
            Field::make('notes', 'Catatan'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Input sama dengan modal web: bank_name, account_number, account_name, notes, is_active. */
    public function formFields(): array
    {
        return [
            Field::make('bank_name', 'Nama Bank')->required()->max(100)->placeholder('cth: BCA'),
            Field::make('account_number', 'Nomor Rekening')->required()->max(50),
            Field::make('account_name', 'Atas Nama')->required()->max(100),
            Field::make('notes', 'Catatan')->max(255),
            Field::make('is_active', 'Rekening aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'bank-accounts.store', 'update' => 'bank-accounts.update', 'destroy' => 'bank-accounts.destroy'];
    }
}
