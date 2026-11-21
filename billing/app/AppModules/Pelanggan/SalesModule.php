<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\Sales;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Sales → Sales (SalesController): master daftar sales. Tambah (sales.store), hapus (sales.destroy),
 * aksi global "Ambil dari data yang ada" (sales.import). Web tidak punya form ubah.
 */
class SalesModule extends PelangganModule
{
    public function key(): string { return 'sales'; }
    public function menuRoutes(): array { return ['sales.index']; }
    public function title(): string { return 'Sales'; }
    public function icon(): string { return 'fa-user-tie'; }

    public function query(User $user, Request $request): Builder
    {
        return Sales::with('user');
    }

    public function searchable(): array { return ['name', 'phone']; }
    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'created_at' => 'Tanggal dibuat']; }

    public function filters(): array
    {
        return [Field::make('is_active', 'Aktif')->type('toggle')];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->phone ?: null,
            'badge'    => $model->is_active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'neutral'],
            'meta'     => $model->user ? 'Akun: ' . $model->user->name : null,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('phone', 'No. HP')->type('phone'),
            Field::make('user', 'Akun Terhubung')->value(fn ($m) => $m->user?->name),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Input sama dengan form tambah di sales/index.blade.php (name, phone). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Sales')->required()->max(150),
            Field::make('phone', 'No. HP')->type('phone')->max(30),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'sales.store', 'destroy' => 'sales.destroy'];
    }

    public function actions(): array
    {
        return [
            Action::make('import', 'Ambil dari Data yang Ada')->route('sales.import')->icon('fa-file-import')->tone('neutral')->global()
                ->confirm('Tambahkan semua nama sales yang sudah ada di sistem (user sales, lead, pelanggan)?'),
        ];
    }
}
